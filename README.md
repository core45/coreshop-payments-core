# core45/coreshop-payments-core

Payment method registry, contracts, order-paid engine and shared admin UI for Coreshop.

This is the package every gateway package depends on. It is **not** a generic Laravel
payments package: it assumes the Coreshop kernel (`App\Models\Order`,
`App\Models\Currency`, `App\Services\StockService`, the checkout pipeline) and is
useless outside it. The `coreshop-` prefix says so deliberately.

## Installation

```bash
composer require core45/coreshop-payments-core
php artisan vendor:publish --tag=payments-core-config   # only to override defaults
php artisan shield:generate                             # permission for the overview page
```

There is no gateway to configure and no `.env` variable to set — `config/payments-core.php`
reads none. Its keys:

| Key | Default | Purpose |
|---|---|---|
| `order_model` | `App\Models\Order::class` | The order class the package looks up (lookups only; public method signatures still type-hint the concrete class) |
| `panel_id` | `'admin'` | The Filament panel `PaymentsCorePlugin` attaches to |
| `notify_jobs` | `OrderPaymentReceivedUserNotifyJob`, `OrderPaymentReceivedAdminNotifyJob` | Dispatched by `HandlePaymentConfirmed` on every successful payment |
| `routes` | `front.page.welcome`, `front.checkout.payment.success`, `front.checkout.payment.failed` | Route names the shared code redirects to |

Override with `php artisan vendor:publish --tag=payments-core-config` — needed if the
admin panel's ID is not `admin`, or the host uses different route names for those three
pages.

### Host prerequisites

This package does not run standalone; it expects the following to already exist in the
host application:

- **`App\Models\Order`** with the attributes `MarkOrderAsPaid` and `ReleaseOrderStock`
  read/write directly: `paid`, `payment_gateway_name`, `payment_gateway_order_id`,
  `payment_gateway_method_id`, `payment_gateway_statement`, `data`, `status_id`,
  `stock_confirmed_at`, `stock_reserved_at`, plus a `normalItems` relation whose items
  expose `itemable_type`, `itemable_id`, `quantity` and `is_virtual`.
- **`App\Models\Currency`** with a `code` attribute — read by
  `AbstractPaymentMethod::supportsCurrency()`.
- **`App\Services\StockService`** with `isReservationEnabled()`, `deductStock()`,
  `deductStockImmediately()` and `releaseStock()` — confirmed present in this app at
  `app/Services/StockService.php`.
- **`App\Enums\OrderStatus`** with `PROCESSING` and `COMPLETED` cases — `MarkOrderAsPaid`
  sets one of the two depending on whether the order has physical items.
- **`App\Models\Product`** — `MarkOrderAsPaid`/`ReleaseOrderStock` load it by
  `itemable_id` to pass to `StockService`.
- **`config/payment-methods.php`** — confirmed present in this app. Host entries under
  `payment-methods.methods.{id}` override package defaults **per key**; an absent
  gateway package is a silently absent method (see below).

### Verifying the install

- The Payment Methods overview page appears in the configured panel's nav (default
  `admin`) — `PaymentsCorePlugin` self-registers via `Panel::configureUsing()`, so its
  absence means either the panel ID does not match `payments-core.panel_id` or the
  panel is filament-cached (see **Deploy note** below).
- `php artisan tinker --execute 'app(Core45\Payments\PaymentMethodRegistry::class)->all();'`
  should return the registered methods — `PaymentMethodRegistry::all()` resolves every
  class registered via `extend()` or `config('payment-methods.methods')`, skipping any
  whose class does not exist.

## What it provides

| Piece | Purpose |
|---|---|
| `Contracts\PaymentMethodInterface` | Metadata and flags for a payment method |
| `Contracts\ProcessablePaymentMethodInterface` | `processPayment()` plus the `resolveOrderFromReturn()` return seam |
| `Contracts\RefundablePaymentMethodInterface` | Optional; drives the shared Filament refund action |
| `AbstractPaymentMethod` | Gateway-agnostic base class. Imports no payment SDK |
| `PaymentMethodRegistry` | Lookup and filtering, plus `extend()` for package registration |
| `Enums\PaymentMethodId` | The central integer-ID registry. Next free ID: 14 |
| `Events\{PaymentInitiated,PaymentConfirmed,PaymentFailed}` | The gateway lifecycle |
| `Actions\MarkOrderAsPaid` | The single "this order is paid" implementation |
| `Actions\ReleaseOrderStock` | Its mirror for the failure path |
| `Filament\PaymentsCorePlugin` | Self-registering admin surface |

## Registering a gateway from a package

Call `extend()` from your service provider's **`boot()`**, never `register()`:

```php
public function register(): void
{
    $this->mergeConfigFrom(__DIR__.'/../config/mygateway.php', 'mygateway');
}

public function boot(): void
{
    $this->app->make(PaymentMethodRegistry::class)->extend(
        PaymentMethodId::IngPay->value,
        IngPayPaymentMethod::class,
        [
            'active' => (bool) config('mygateway.active'),
            'show_on_frontend' => (bool) config('mygateway.show_on_frontend'),
            'pos' => false,
        ],
    );
}
```

The registry singleton is bound in `PaymentsCoreServiceProvider::register()`. Discovered
providers load alphabetically by class name, and every `register()` runs before any
`boot()`: a package that sorts before `Core45\Payments` (`Core45\IngPay`,
`Core45\OfflinePayments`) and resolves the registry from `register()` gets a throwaway
instance, and its methods silently vanish from checkout. In `boot()` the binding always
exists, whatever the package is called.

Host config overrides package defaults **per key**. Setting
`config('payment-methods.methods.12.active') = false` disables the gateway without
restating `class`, `show_on_frontend` or `pos`.

An absent package is a silently absent method: the registry guards every class with
`class_exists()`, so a per-client build that excludes a package still boots.

## Confirming a payment

Gateway packages never mutate the order themselves. They either call the action:

```php
app(MarkOrderAsPaid::class)->handle($order, 'ingpay', [
    'payment_gateway_order_id' => $transactionId,
]);
```

or emit `PaymentFailed` and let the core listener release the reservation.

`MarkOrderAsPaid::handle()` is idempotent and returns `false` when the order was
already paid, which is what makes a replayed webhook a no-op rather than a double
stock deduction.

## Admin UI

`PaymentsCorePlugin` self-registers via `Panel::configureUsing()`, so installing the
package needs no edit to `AdminPanelProvider`.

**Deploy note:** `Panel::resources()`/`pages()` silently no-op while
`bootstrap/cache/filament/panels/{id}.php` exists. Any environment that runs
`filament:optimize` must run `filament:optimize-clear` and re-cache when a payment
package is installed, removed, or toggled — otherwise the change has no effect.

Run `php artisan shield:generate` after install so the overview page gets its
permission.

## License

BSD-2-Clause. See `LICENSE`.

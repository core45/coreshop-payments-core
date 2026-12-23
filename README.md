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

There is no gateway to configure and no `.env` variable to set. `config/payments-core.php`
reads none. Its keys:

| Key | Default | Purpose |
|---|---|---|
| `order_model` | `App\Models\Order::class` | The order class the package looks up (lookups only; public method signatures still type-hint the concrete class) |
| `panel_id` | `'admin'` | The Filament panel `PaymentsCorePlugin` attaches to |
| `navigation_group` | `null` | Menu group of the Payment Methods page: a label, the key of a group registered on the panel, or an enum case. `null` shows the page outside any group |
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
  `deductStockImmediately()` and `releaseStock()` (host path `app/Services/StockService.php`).
- **`App\Enums\OrderStatus`** with `PROCESSING` and `COMPLETED` cases — `MarkOrderAsPaid`
  sets one of the two depending on whether the order has physical items.
- **`App\Models\Product`** — `MarkOrderAsPaid`/`ReleaseOrderStock` load it by
  `itemable_id` to pass to `StockService`.
- **`config/payment-methods.php`** in the host. Host entries under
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
| `Enums\PaymentMethodId` | The central integer-ID registry. Next free ID: 15. Ids are persisted in `orders.payment_method_id`: never renumber or reuse one |
| `Support\OrderReturnReference` | Signed order reference for gateway return URLs (see below) |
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

### Routes and middleware

Load the package's routes unconditionally with `loadRoutesFrom()`. Gating a webhook route
on a config flag means `route:cache` omits it once the flag is flipped on, and the gateway
then initiates payments it can never confirm. Gate the method through the registry's
`active` flag instead.

`loadRoutesFrom()` registers routes with no middleware group at all, so:

- a webhook needs no CSRF exemption and no `api/` prefix, because it never reaches the
  CSRF middleware;
- anything the customer's browser touches (return pages, selection pages) must opt into
  the `web` group explicitly, or it silently loses the session and the CSRF token.

An absent package is a silently absent method: the registry guards every class with
`class_exists()`, so a per-client build that excludes a package still boots.

## Confirming a payment

Gateway packages never mutate the order themselves. They either call the action:

```php
app(MarkOrderAsPaid::class)->handle($order, 'ingpay', [
    'payment_gateway_order_id' => $transactionId,
]);
```

or emit `PaymentFailed($order, 'ingpay', $reason)` and let the core listener release
the reservation.

`MarkOrderAsPaid::handle()` is the single implementation of "this order is paid": it
records the gateway name and the optional `payment_gateway_order_id`,
`payment_gateway_method_id` and `payment_gateway_statement` keys of the third argument,
merges an optional `data` array into the order's `data` column, deducts the order's
reserved stock, sets the order status, and emits `PaymentConfirmed` after the transaction
commits (which is what sends the payment-received notifications). It takes a row lock on
the order, so two concurrent notifications cannot both confirm it. Pass bookkeeping
through the third argument: unsaved changes on the model you hand in are discarded.

`MarkOrderAsPaid::handle()` is idempotent and returns `false` when the order was
already paid, which is what makes a replayed webhook a no-op rather than a double
stock deduction.

## Returning from a gateway without a session

A customer who pays in a bank app or on a second device, or whose session cookie expired,
comes back from the gateway with no session. `Core45\Payments\Support\OrderReturnReference`
lets the host still find the order. The reference is the order uuid plus an HMAC-SHA256 of it
(keyed with `app.key`), carried as the `order` and `order_signature` query parameters:

- `appendTo(string $url, Order $order)` appends the reference to a URL, keeping an existing
  query string.
- `localizedRoute(string $routeName, Order $order)` builds a named route's URL with the
  reference, in the language the order was placed in (`$order->locale`, when it is one of
  LaravelLocalization's supported locales).
- `resolve(Request $request)` returns the order a valid reference points to, or `null` when
  the signature is missing, malformed or wrong.

Only the uuid is signed, not the whole URL, so the reference survives the query parameters a
gateway appends and the locale redirects of a localized route group. The signature stops a
hand-written URL from driving the success flow of someone else's order.

Host duty: the checkout success and failed actions should try the session lookup first, then
`OrderReturnReference::resolve($request)`, and redirect to the homepage only when both fail.
Gateway packages put the reference on their browser return URLs; a gateway that identifies
returning customers by a private token overrides `resolveOrderFromReturn(Request): ?Order`
instead.

## Refunds

A gateway that can refund through its API implements `RefundablePaymentMethodInterface`
(`refund(Order, int $amount)` in minor units, throwing on gateway failure; `canRefund(Order)`).
`Filament\Actions\RefundOrderAction::make()` is then available to the host. **Host duty:** the host
must attach it to its order record page; implementing the interface alone does not show a button.
Once attached it is
visible only when the order's own method implements the contract and reports the order
refundable, requires the order policy's `update` ability, and caps the amount at the order
total. A gateway without refund support never shows the button.

## Subscriptions

`Core45\Payments\Subscriptions` makes product subscriptions provider-neutral. The package
holds only the contract; each provider is implemented by the host or a gateway package.
The host must have `App\Models\User`, `Product`, `ProductSubscriptionPrice` and `Subscription`.

- `Contracts\SubscriptionProvider`: what a provider implements. Optional features are declared
  through `supports(Enums\SubscriptionCapability)`; an unsupported action throws
  `UnsupportedSubscriptionAction`.
- `SubscriptionProviderRegistry`: register from a service provider's `boot()` with
  `extend('paypal', PayPalSubscriptionProvider::class)`. `get($key)` resolves the provider from the
  container on first use and returns `null` for an unknown key. `available()` lists, by key, the
  providers that accept new subscriptions.
- `Events\SubscriptionPaymentReceived`, `SubscriptionPaymentFailed`,
  `SubscriptionPaymentRefunded`, `SubscriptionStatusChanged`: what a provider reports to the host.
  `subscriptionId` and `paymentId` are the provider's own IDs, `amount` is in minor units, and
  `status` is an `Enums\SubscriptionStatus`. Dispatch and listen synchronously (no queued
  listeners), so a failure reaches the webhook response and the provider retries.
  Two IDs are optional; pass them when you know them. `SubscriptionPaymentFailed::$paymentId` lets
  the host ignore a failure that arrives after the same bill was paid.
  `SubscriptionPaymentRefunded::$subscriptionId` lets the host refuse a refund that arrives before
  its payment, so the provider sends it again.

## Stock handling by payment type (host duty)

The package's `MarkOrderAsPaid` / `ReleaseOrderStock` assume the checkout reserves stock for
online methods (`stock_reserved_at`) and settles it on payment (`stock_confirmed_at`). What the
host does for offline methods (`isOnline() === false`) is its own policy: a typical choice is to
deduct stock immediately at checkout and set `stock_confirmed_at`, so a reservation-expiry job
(`stock_reserved_at` set, `stock_confirmed_at` null) never touches those orders.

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

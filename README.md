# core45/coreshop-payments-core

Payment method registry, contracts, order-paid engine and shared admin UI for Coreshop.

This is the package every gateway package depends on. It is **not** a generic Laravel
payments package: it assumes the Coreshop kernel (`App\Models\Order`,
`App\Models\Currency`, `App\Services\StockService`, the checkout pipeline) and is
useless outside it. The `coreshop-` prefix says so deliberately.

## What it provides

| Piece | Purpose |
|---|---|
| `Contracts\PaymentMethodInterface` | Metadata and flags for a payment method |
| `Contracts\ProcessablePaymentMethodInterface` | `processPayment()` plus the `resolveOrderFromReturn()` return seam |
| `Contracts\RefundablePaymentMethodInterface` | Optional; drives the shared Filament refund action |
| `AbstractPaymentMethod` | Gateway-agnostic base class. Imports no payment SDK |
| `PaymentMethodRegistry` | Lookup and filtering, plus `extend()` for package registration |
| `Enums\PaymentMethodId` | The central integer-ID registry. Next free ID: 13 |
| `Events\{PaymentInitiated,PaymentConfirmed,PaymentFailed}` | The gateway lifecycle |
| `Actions\MarkOrderAsPaid` | The single "this order is paid" implementation |
| `Actions\ReleaseOrderStock` | Its mirror for the failure path |
| `Filament\PaymentsCorePlugin` | Self-registering admin surface |

## Registering a gateway from a package

Call `extend()` from your service provider's **`register()`**, not `boot()`:

```php
public function register(): void
{
    $this->mergeConfigFrom(__DIR__.'/../config/mygateway.php', 'mygateway');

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

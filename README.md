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
  `deductStockImmediately()`, `releaseStock()` and
  `checkAvailableStock(Product $product, int $quantity): bool` (host path `app/Services/StockService.php`).
  `checkAvailableStock()` answers whether that quantity is free: `stock_qty` minus `reserved_stock`.
- **`App\Enums\OrderStatus`**, an integer-backed enum that `status_id` is cast to, with
  `PROCESSING`, `COMPLETED`, `CANCELLED` and `REFUNDED` cases — `MarkOrderAsPaid` sets one of
  the first two depending on whether the order has physical items, and reads the last two to
  recognise a late payment. A `NEEDS_REVIEW` case is optional but recommended: see
  [Late payments](#late-payments).
- **`App\Models\Product`** — `MarkOrderAsPaid`/`ReleaseOrderStock` load it by
  `itemable_id` to pass to `StockService`.
- **Optional:** `canBeFulfilledAfterRelease(): bool` on `App\Models\Order`, when an order counts on
  more than stock. See [Late payments](#late-payments).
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
| `Events\{PaymentInitiated,PaymentConfirmed,PaymentHeldForReview,PaymentFailed,PaymentRefunded}` | The gateway lifecycle |
| `Actions\MarkOrderAsPaid` | The single "this order is paid" implementation |
| `Actions\ReleaseOrderStock` | Its mirror for the failure path |
| `Support\LatePaymentDetector` | Decides whether a payment is too late to fulfil its order |
| `Enums\LatePaymentReason` | Why a payment was late, and what is stored on the order |
| `Support\PaymentDecisionLock` | One refund or staff decision per order at a time (see Refunds) |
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

`ReleaseOrderStock` takes the same lock and leaves a paid order alone, so a failure notice for
one payment attempt cannot free the stock of an order that another attempt has paid.

### Late payments

Since 1.4.0. A payment is late when its order is still unpaid and one of these is true:

| Stored reason | `Enums\LatePaymentReason` | Condition |
|---|---|---|
| `order_cancelled` | `OrderCancelled` | The order was cancelled |
| `order_refunded` | `OrderRefunded` | The order was refunded |
| `stock_reservation_released` | `StockReservationReleased` | Stock reservations are enabled, `stock_reserved_at` and `stock_confirmed_at` are both empty, and a product is no longer available in the needed quantity, or was deleted, or the host refuses |

A released reservation alone does not make a payment late. An order that takes stock and lost its
reservation is confirmed like a payment on time (`PaymentConfirmed`, the normal status, the stock is
deducted) only when all of these are true:

- Every product is free in the needed quantity (`stock_qty` minus `reserved_stock`, quantities added
  up per product). Units reserved by other customers never count, and their reservations are not
  lowered.
- Every product still exists. A deleted product counts as gone.
- The host agrees. If `App\Models\Order` defines `canBeFulfilledAfterRelease(): bool`, it is asked
  inside the transaction, after the products were locked, and only for orders that take stock. A host
  without the method skips this step.

Otherwise the whole order is held before any stock is deducted. There is no partial confirmation.
The check and the deduction happen under row locks on the products, inside the transaction of
`MarkOrderAsPaid`.

A reservation made before reservations were switched off is still settled by the payment:
`reserved_stock` is lowered, because `MarkOrderAsPaid` looks at `stock_reserved_at` only.

A cancelled or refunded order is always held, whatever the stock. An order that never had a
reservation, for example an order made by staff, follows the same availability check. An order with
only virtual products, or products without `stock_care`, is never late because of its reservation.

`MarkOrderAsPaid::handle()` records a late payment and returns `true`, but it holds the order:

- `paid` is true, the gateway data is stored and the status is `OrderStatus::NEEDS_REVIEW`.
- No stock moves, and `stock_reserved_at` and `stock_confirmed_at` stay as they were.
- It emits `PaymentHeldForReview` (`order`, `gateway`, `reason`, `payload`) instead of
  `PaymentConfirmed`, also after the commit. No payment-received notification is sent.
- It stores this in the order's `data` column under `payment_review`:

| Key | Value |
|---|---|
| `reason` | A stored reason from the table above |
| `gateway` | The gateway name passed to `handle()` |
| `previous_status` | The integer status before the hold, or null |
| `held_at` | ISO 8601 time |

A gateway package can read `LatePaymentReason::recordedOn($order)` after `handle()` returned
`true`, for its own log. The entry stays after staff decide, as an audit trail, so check the
order's status to know whether the order is still held.

**Host duty.** Add `case NEEDS_REVIEW` to `App\Enums\OrderStatus`, listen to
`PaymentHeldForReview` to tell staff and the customer, and give staff a way to accept the order
(deduct the stock, then set the status) or to refuse it (release a live reservation, then
refund). Do not add the case without them: orders would be held and nobody would know.

Without the case, a late payment is confirmed as it was before 1.4.0, and an error is logged.

A job that releases expired reservations must lock the order row, check again that the order is
unpaid, and change the stock and `stock_reserved_at` in one transaction. Otherwise a payment
that arrives in the middle looks on time although its stock is already gone.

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

Since 1.4.0:

- A `refund()` that returns `false` is shown as failed.
- The action emits `Events\PaymentRefunded` (`order`, `gateway`, `amount`) after a refund that the gateway accepted.
  Listen to it to record the refund: the package stores nothing, and not every gateway refuses a second full refund. When
  a listener fails, staff read that the refund was sent and must not be sent again. The exception is reported, and a
  critical log entry names the order, the gateway and the amount.
- Pass the host's own rule as `RefundOrderAction::make(isAllowed: fn (Order $order): bool => ...)`, for example "no full
  refund is recorded". The action checks it, `paid`, `canRefund()` and any `hidden()` of the host again on the stored
  order just before it sends the money.
- The action holds `Support\PaymentDecisionLock` of the order, so two members of staff cannot send a refund at the same
  time. **Host duty:** code of the host that refunds or accepts a paid order must run in `PaymentDecisionLock::run()` too.
  The lock lasts 600 seconds at most and uses the default cache store, which all servers must share. Keep the timeout of
  a gateway at 100 seconds or less. `refund()` must not take this lock itself.

## Subscriptions

Since 1.3.0. `Core45\Payments\Subscriptions` makes product subscriptions provider-neutral. The package holds only the
**contract** (the interface), the registry and the events. Each provider is implemented by the host or by a gateway
package, for example `core45/coreshop-paypal`. The host creates orders, gives access and sends mails.

The host must have `App\Models\User`, `Product`, `ProductSubscriptionPrice` and `Subscription`, because the contract
uses these types.

### The contract: `Contracts\SubscriptionProvider`

| Method | Meaning |
|---|---|
| `key()`, `label()` | Stable identifier such as `paypal`, and the name shown to people |
| `acceptsNewSubscriptions()` | Switched on and fully configured |
| `supports(SubscriptionCapability)` | Which optional features work |
| `startCheckout(User, Product, ProductSubscriptionPrice): string` | URL to send the customer to |
| `confirmReturn(Request, User): ?Subscription` | The customer came back. `null` if not completed or not theirs |
| `cancel(Subscription, bool $immediately = false)` | Always supported. `false` keeps the paid period |
| `resume(Subscription)` | Undo a cancellation that has not taken effect. Needs `Resume` |
| `pause(Subscription)`, `unpause(Subscription)` | Need `Pause` |
| `changePrice(Subscription, ProductSubscriptionPrice): ?string` | Needs `ChangePrice`. Returns a URL when the customer must approve or confirm |
| `syncPrices(Product)`, `archivePrices(Product)` | Put the product's prices on sale at the provider, or take them off |

### Capabilities: `Enums\SubscriptionCapability`

| Case | The host may |
|---|---|
| `Resume` | Call `resume()` |
| `Pause` | Call `pause()` and `unpause()` |
| `ChangePrice` | Call `changePrice()` |
| `Refund` | Offer a refund. The contract has no refund method; the host implements it |
| `UpdatePaymentMethod` | Let the customer manage the payment method in the shop |

Ask `supports()` first. A provider throws `UnsupportedSubscriptionAction` for an action it does not support.

### Statuses: `Enums\SubscriptionStatus`

`Pending`, `Trialing`, `Active`, `PastDue`, `Paused`, `Canceled` (stored as `pending`, `trialing`, `active`, `past_due`,
`paused`, `canceled`). The host decides which of them gives access.

### Registry: `SubscriptionProviderRegistry`

Register from a service provider's **`boot()`**, never `register()`, for the reason given above for payment methods.

| Method | Result |
|---|---|
| `extend($key, $class)` | Registers a provider |
| `get($key)` | The provider, built by the container on first use, or `null` |
| `available()` | By key, the providers that accept new subscriptions |

Use `get()` for existing subscriptions, so they keep working when new sign-ups are off.

### Events

| Event | Properties |
|---|---|
| `Events\SubscriptionPaymentReceived` | `provider`, `subscriptionId`, `paymentId`, `amount` (minor units), `currency`, `periodEnd` (nullable), `total` (nullable, minor units) |
| `Events\SubscriptionPaymentFailed` | `provider`, `subscriptionId`, `paymentId` (nullable) |
| `Events\SubscriptionPaymentRefunded` | `provider`, `paymentId`, `subscriptionId` (nullable) |
| `Events\SubscriptionStatusChanged` | `provider`, `subscriptionId`, `status`, `endsAt` (nullable) |

`subscriptionId` and `paymentId` are the provider's own IDs.

`amount` is what was collected. Pass `total`, the amount of the bill, when the customer's credit at the provider can pay
a part or all of it: `amount` is then 0 although the period is paid. `settlesPeriod()` answers that question.

- Dispatch and listen **synchronously** (no queued listeners), so a failure reaches the webhook response and the
  provider sends the event again. Listeners must therefore be safe to repeat.
- Store the local subscription row before you send a payment event.
- Pass `paymentId` on a failure when you know it: the host can ignore a failure that arrives after the bill was paid.
- Pass `subscriptionId` on a refund when you know it: the host can refuse a refund that arrives before its payment.

### Example provider

A provider without optional features. `ExampleClient` stands for your API client.

```php
use App\Models\Product;
use App\Models\ProductSubscriptionPrice;
use App\Models\Subscription;
use App\Models\User;
use Core45\Payments\Subscriptions\Contracts\SubscriptionProvider;
use Core45\Payments\Subscriptions\Enums\SubscriptionCapability;
use Core45\Payments\Subscriptions\UnsupportedSubscriptionAction;
use Illuminate\Http\Request;

final class ExampleSubscriptionProvider implements SubscriptionProvider
{
    public function __construct(private ExampleClient $client) {}

    public function key(): string
    {
        return 'example';
    }

    public function label(): string
    {
        return 'Example';
    }

    public function acceptsNewSubscriptions(): bool
    {
        return (bool) config('example.subscriptions') && filled(config('example.secret'));
    }

    public function supports(SubscriptionCapability $capability): bool
    {
        return false;
    }

    public function startCheckout(User $user, Product $product, ProductSubscriptionPrice $price): string
    {
        return $this->client->checkoutUrl(
            $price,
            returnUrl: route('front.subscription.success', ['provider' => $this->key()]),
        );
    }

    public function confirmReturn(Request $request, User $user): ?Subscription
    {
        $subscription = Subscription::query()
            ->where('provider', $this->key())
            ->where('provider_id', $request->query('id'))
            ->where('user_id', $user->id)
            ->first();

        return $subscription !== null && $this->client->isActive($subscription->provider_id)
            ? $subscription
            : null;
    }

    public function cancel(Subscription $subscription, bool $immediately = false): void
    {
        $this->client->cancel($subscription->provider_id, $immediately);
        // Then write the new status and end date to the row.
    }

    public function resume(Subscription $subscription): void
    {
        throw new UnsupportedSubscriptionAction('Example cannot resume.');
    }

    public function pause(Subscription $subscription): void
    {
        throw new UnsupportedSubscriptionAction('Example cannot pause.');
    }

    public function unpause(Subscription $subscription): void
    {
        throw new UnsupportedSubscriptionAction('Example cannot pause.');
    }

    public function changePrice(Subscription $subscription, ProductSubscriptionPrice $price): ?string
    {
        throw new UnsupportedSubscriptionAction('Example cannot change the price.');
    }

    public function syncPrices(Product $product): void {}

    public function archivePrices(Product $product): void {}
}
```

```php
// In your service provider
public function boot(): void
{
    $this->app->make(SubscriptionProviderRegistry::class)
        ->extend('example', ExampleSubscriptionProvider::class);
}
```

This `startCheckout()` creates no row. Your webhook or return page must store the row before the first payment event.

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

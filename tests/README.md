# Tests for core45/coreshop-payments-core

The behaviour tests for this package live in the **host** suite, not here:

- `tests/Feature/Payments/PaymentMethodRegistryExtendTest.php` — `extend()`, per-key
  host-config precedence, the late-registration rebuild, `class_exists()` safety
- `tests/Feature/Payments/MarkOrderAsPaidTest.php` — the order-paid engine, its
  idempotency, the status decision, and the events
- `tests/Feature/Payments/LatePaymentHoldTest.php` — payments that arrive after the order was
  cancelled, refunded or lost its reservation: the hold, the confirmation when everything is still
  available, the stored data, the event, every gateway, and a host without the `NEEDS_REVIEW` status
- `tests/Feature/Payments/RefundOrderActionTest.php` — the shared refund action: a refund that was
  accepted, refused or answered with `false`, the event, a listener that fails, and two members of
  staff who refund the same order
- `tests/Feature/Payments/*CallbackTest.php` — the gateway callbacks that route
  through this package
- `tests/Feature/Payments/FulfilmentLinesTest.php` (kept in this directory) — which
  order lines take stock: the host's `itemsRequiringPhysicalFulfilment()` when its
  Order defines one (gift vouchers), every normal product line otherwise. Copy it into
  the host's `tests/Feature/Payments`; the gift cases skip in a shop without gifts

## Why not Testbench here

This package depends on the Coreshop kernel by design — `App\Models\Order`,
`App\Services\StockService`, the `orders` schema and the observer that reacts to
`paid` changing. A Testbench suite would have to reproduce all of that in stubs, and
would then be testing the stubs. Running against the host gives the real model, the
real stock service and the real registry, which is where the bugs actually are.

The cost is honest and worth stating: this package cannot currently be tested from a
clean checkout of its own repository. When the packages are split into real repos
(when they become standalone repositories), each will need either a dev-dependency on the host application or a small
kernel stub package, and this directory is where that suite would go.

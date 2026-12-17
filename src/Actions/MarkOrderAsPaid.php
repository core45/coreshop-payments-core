<?php

declare(strict_types=1);

namespace Core45\Payments\Actions;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Core45\Payments\Events\PaymentConfirmed;
use Core45\Payments\Support\FulfilmentLines;
use Illuminate\Support\Facades\DB;

/**
 * The single implementation of "this order has been paid".
 *
 * Before this existed, six gateway callbacks each carried their own copy of this
 * logic and the copies disagreed. Consolidating them is therefore a behaviour
 * decision, not a deduplication. The decisions taken:
 *
 * (a) Notifications are sent for EVERY gateway. Previously only P24, PayPal and
 *     RedSys sent them; Stripe-async and TubaPay orders were silent. There is
 *     deliberately no $notify flag and no per-gateway opt-out — keeping the
 *     signature free of one is what stops the old inconsistency returning.
 *     The jobs are dispatched by HandlePaymentConfirmed, off the event below.
 *
 * (b) The whole action is idempotent. P24, PayPal and RedSys had no guard, so a
 *     replayed webhook deducted stock twice. Returning early on an already-paid
 *     order is why handle() returns bool rather than void.
 *
 * (c) TubaPay orders now deduct stock. The TubaPay listener previously set `paid`
 *     and `status_id` only, so a BNPL sale left its reservation held forever.
 *
 * A fourth consequence, which follows from marking the order paid rather than from an
 * explicit decision: P24, PayPal and RedSys orders now get a status of PROCESSING
 * (or COMPLETED when nothing physical is being shipped). Those three callbacks
 * previously left status_id untouched.
 */
final class MarkOrderAsPaid
{
    public function __construct(private readonly StockService $stockService) {}

    /**
     * Mark an order paid, consume its stock reservation and announce it.
     *
     * @param  string  $gateway  Gateway identifier recorded on the order
     * @param  array<string, mixed>  $gatewayData  Optional bookkeeping. Recognised keys:
     *                                             payment_gateway_order_id,
     *                                             payment_gateway_method_id,
     *                                             payment_gateway_statement,
     *                                             data (merged into the order's data column)
     * @return bool False when the order was already paid, i.e. this was a replay.
     */
    public function handle(Order $order, string $gateway, array $gatewayData = []): bool
    {
        // The `paid` check and the write it guards have to happen under one lock.
        // Read-then-write on a detached model is a time-of-check/time-of-use race: two
        // notifications for the same order — a gateway retry landing beside the original,
        // or a queued job retried while the first attempt is still running — each read
        // `paid = false`, each read `stock_confirmed_at = null`, and both run the full
        // deduction. StockService::deductStock locks per product, which makes each
        // individual decrement atomic; it does nothing to stop the deduction happening
        // twice. The visible damage is doubled stock loss and a second PaymentConfirmed,
        // which re-sends the customer and admin payment-received mail.
        $confirmed = DB::transaction(function () use ($order, $gateway, $gatewayData): bool {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->paid) {
                return false;
            }

            // Adopt the locked row's state, so the caller keeps seeing the object it
            // passed in and sees the authoritative values.
            //
            // This discards anything the caller assigned to $order and did not save.
            // That is deliberate: callers must pass state through $gatewayData, which is
            // what all six of them do today — P24 passes its bookkeeping in $gatewayData
            // and writes nothing before calling, and RedSys' in-memory writes are on the
            // decline and cancel paths that never reach here. Merging $order->getDirty()
            // back in does not work, because `sync: true` immediately marks the merged
            // values as original and save() then writes nothing.
            $order->setRawAttributes($locked->getAttributes(), sync: true);

            return $this->confirm($order, $gateway, $gatewayData);
        });

        // Deliberately outside the transaction. Every queue connection in this
        // application has `after_commit => false`, so a listener's job is enqueued the
        // moment it is dispatched — from inside the transaction a worker could pick it
        // up and query an order row that has not committed yet, and see it unpaid.
        if ($confirmed) {
            event(new PaymentConfirmed($order, $gateway, $gatewayData));
        }

        return $confirmed;
    }

    /**
     * The confirmation itself. Always called inside handle()'s lock.
     *
     * Does not emit PaymentConfirmed — handle() does that after the commit.
     *
     * @param  array<string, mixed>  $gatewayData
     */
    private function confirm(Order $order, string $gateway, array $gatewayData): bool
    {
        $order->paid = true;
        $order->payment_gateway_name = $gateway;

        foreach (['payment_gateway_order_id', 'payment_gateway_method_id', 'payment_gateway_statement'] as $key) {
            if (array_key_exists($key, $gatewayData) && $gatewayData[$key] !== null) {
                $order->{$key} = $gatewayData[$key];
            }
        }

        if (array_key_exists('data', $gatewayData)) {
            // Merge, never assign: checkout keeps the delivery point and shipping
            // destination in this column, and a gateway payload must not wipe them.
            $order->data = array_merge($order->data ?? [], $gatewayData['data']);
        }

        $this->deductStock($order);

        $order->status_id = FulfilmentLines::hasPhysicalLines($order)
            ? OrderStatus::PROCESSING
            : OrderStatus::COMPLETED;

        $order->save();

        return true;
    }

    /**
     * Convert the order's held reservation into an actual stock deduction.
     *
     * Skipped when stock was already confirmed, so an order that somehow reaches
     * this action twice without `paid` being set cannot double-deduct either.
     */
    private function deductStock(Order $order): void
    {
        if ($order->stock_confirmed_at !== null) {
            return;
        }

        // Only the lines that take stock: a gift purchase line is deducted by the recipient's
        // redemption order, not here. See FulfilmentLines.
        foreach (FulfilmentLines::stockLines($order) as $item) {
            $product = Product::query()->whereKey($item->getAttribute('itemable_id'))->first();

            if (!$product) {
                continue;
            }

            if ($this->stockService->isReservationEnabled()) {
                $this->stockService->deductStock($product, (int) $item->getAttribute('quantity'));
            } else {
                $this->stockService->deductStockImmediately($product, (int) $item->getAttribute('quantity'));
            }
        }

        $order->stock_confirmed_at = now();
    }
}

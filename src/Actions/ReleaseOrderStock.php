<?php

declare(strict_types=1);

namespace Core45\Payments\Actions;

use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Core45\Payments\Support\FulfilmentLines;
use Illuminate\Support\Facades\DB;

/**
 * Give an order's held stock reservation back.
 *
 * The mirror of MarkOrderAsPaid's deduction, for the failure and cancellation
 * paths. Registered as a listener for PaymentFailed by the core provider, so a
 * gateway package only has to emit the event.
 *
 * A paid order keeps its stock, even when its reservation is still live: that is a late
 * payment held for review, and staff decide about its stock.
 */
final readonly class ReleaseOrderStock
{
    public function __construct(private StockService $stockService) {}

    /**
     * Decides on the locked row, as MarkOrderAsPaid does: a failure notice for one payment
     * attempt can arrive while another attempt pays the order. $order gets the state of that
     * row, so unsaved changes on it are discarded.
     *
     * @return bool False when there was nothing to release, or the order is paid.
     */
    public function handle(Order $order): bool
    {
        if (!$this->stockService->isReservationEnabled()) {
            return false;
        }

        return DB::transaction(function () use ($order): bool {
            // Without scopes, so that a deleted order still gives its stock back.
            $locked = $order->newQueryWithoutScopes()->whereKey($order->getKey())->lockForUpdate()->first();

            if (!$locked instanceof Order) {
                return false;
            }

            $order->setRawAttributes($locked->getAttributes(), sync: true);

            // Nothing held, or the reservation was already converted into a deduction.
            if ($order->paid || $order->stock_reserved_at === null || $order->stock_confirmed_at !== null) {
                return false;
            }

            $this->release($order);

            return true;
        });
    }

    /**
     * Always called inside handle()'s lock.
     */
    private function release(Order $order): void
    {
        // The same lines MarkOrderAsPaid deducts: a gift purchase line never reserved stock.
        foreach (FulfilmentLines::stockLines($order) as $item) {
            // Locked, because releaseStock() lowers the figure by what this model says is reserved.
            $product = Product::query()->whereKey($item->getAttribute('itemable_id'))->lockForUpdate()->first();

            if ($product) {
                $this->stockService->releaseStock($product, (int) $item->getAttribute('quantity'));
            }
        }

        // Clearing this is what makes the release stick, and it is also the guard at
        // the top of this method. Without it, ReleaseExpiredStockReservations still
        // matches the order — it selects on `paid = false AND stock_reserved_at IS NOT
        // NULL AND stock_confirmed_at IS NULL` — and releases the same quantity a second
        // time once the reservation window elapses, handing back capacity that other
        // pending orders are holding. Every gateway reaches this through PaymentFailed,
        // so the over-count applied to all of them.
        $order->stock_reserved_at = null;
        $order->save();
    }
}

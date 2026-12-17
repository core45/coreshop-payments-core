<?php

declare(strict_types=1);

namespace Core45\Payments\Actions;

use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Core45\Payments\Support\FulfilmentLines;

/**
 * Give an order's held stock reservation back.
 *
 * The mirror of MarkOrderAsPaid's deduction, for the failure and cancellation
 * paths. Registered as a listener for PaymentFailed by the core provider, so a
 * gateway package only has to emit the event.
 */
final class ReleaseOrderStock
{
    public function __construct(private readonly StockService $stockService) {}

    /**
     * @return bool False when there was nothing to release.
     */
    public function handle(Order $order): bool
    {
        if (!$this->stockService->isReservationEnabled()) {
            return false;
        }

        // Nothing held, or the reservation was already converted into a deduction.
        if ($order->stock_reserved_at === null || $order->stock_confirmed_at !== null) {
            return false;
        }

        // The same lines MarkOrderAsPaid deducts: a gift purchase line never reserved stock.
        foreach (FulfilmentLines::stockLines($order) as $item) {
            $product = Product::query()->whereKey($item->getAttribute('itemable_id'))->first();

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

        return true;
    }
}

<?php

declare(strict_types=1);

namespace Core45\Payments\Actions;

use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;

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

        foreach ($order->normalItems as $item) {
            if ($item->itemable_type !== Product::class) {
                continue;
            }

            $product = Product::query()->whereKey($item->itemable_id)->first();

            if ($product) {
                $this->stockService->releaseStock($product, $item->quantity);
            }
        }

        return true;
    }
}

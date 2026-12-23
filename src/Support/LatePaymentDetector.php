<?php

declare(strict_types=1);

namespace Core45\Payments\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Core45\Payments\Enums\LatePaymentReason;
use Illuminate\Database\Eloquent\Model;

/**
 * Decides whether a payment arriving now is too late to fulfil its order.
 *
 * MarkOrderAsPaid asks while it holds the lock on the order row and passes the locked state.
 * On an unlocked model the answer can be out of date as soon as it is given.
 */
final readonly class LatePaymentDetector
{
    public function __construct(private StockService $stockService) {}

    /**
     * The reason a payment for $order is late, or null when it is on time or already recorded.
     */
    public function reasonFor(Order $order): ?LatePaymentReason
    {
        if ($order->paid) {
            return null;
        }

        return match (true) {
            $order->status_id === OrderStatus::CANCELLED => LatePaymentReason::OrderCancelled,
            $order->status_id === OrderStatus::REFUNDED => LatePaymentReason::OrderRefunded,
            $this->isLateForItsReservation($order) => LatePaymentReason::StockReservationReleased,
            default => null,
        };
    }

    /**
     * The rule for an order whose stock is no longer held for it. This is the only place that
     * knows it.
     *
     * Such an order is always late, even when every item is still free. To confirm those
     * orders instead, check the availability of the products here.
     *
     * With reservations disabled no order ever has a reservation, so an empty one means
     * nothing. An order that takes no stock (webinars, downloads, products without stock
     * tracking) takes nothing from another customer, so it is never late for this reason.
     */
    private function isLateForItsReservation(Order $order): bool
    {
        return $order->stock_reserved_at === null
            && $order->stock_confirmed_at === null
            && $this->stockService->isReservationEnabled()
            && $this->takesStock($order);
    }

    /**
     * Whether at least one line would lower a stock figure. The same lines, and the same
     * exceptions, as the deduction in MarkOrderAsPaid and the host's StockService.
     */
    private function takesStock(Order $order): bool
    {
        $productIds = FulfilmentLines::stockLines($order)
            ->map(fn (Model $line): mixed => $line->getAttribute('itemable_id'))
            ->unique()
            ->all();

        return Product::query()
            ->whereKey($productIds)
            ->get()
            ->contains(fn (Product $product): bool => !$product->is_virtual && $product->stock_care);
    }
}

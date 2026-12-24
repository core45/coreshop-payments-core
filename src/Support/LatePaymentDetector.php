<?php

declare(strict_types=1);

namespace Core45\Payments\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Services\StockService;
use Core45\Payments\Enums\LatePaymentReason;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Decides whether a payment arriving now is too late to fulfil its order.
 *
 * MarkOrderAsPaid asks while it holds the lock on the order row and passes the locked state.
 * On an unlocked model, or outside a transaction, the answer can be out of date as soon as it is
 * given.
 */
final readonly class LatePaymentDetector
{
    private const string HOST_CHECK = 'canBeFulfilledAfterRelease';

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
     * Such an order is late only when something it needs is gone. When everything is still
     * there, the payment confirms it like one that arrived on time.
     *
     * With reservations disabled no order ever has a reservation, so an empty one means
     * nothing.
     */
    private function isLateForItsReservation(Order $order): bool
    {
        return $order->stock_reserved_at === null
            && $order->stock_confirmed_at === null
            && $this->stockService->isReservationEnabled()
            && $this->isSomethingGone($order);
    }

    /**
     * Whether a product of the order was deleted or is no longer free in the quantity it needs,
     * or the host says that something else the order counts on is gone. Units reserved for other
     * orders are not free.
     *
     * The products stay locked until the caller's transaction ends, so nobody can take the units
     * between this answer and the deduction. They are locked in id order, as everywhere else.
     *
     * An order that takes no stock (webinars, downloads, products without stock tracking) takes
     * nothing from another customer, so it is not late for this reason. A deleted product is the
     * exception: nobody can tell any more what it was, so staff decide.
     */
    private function isSomethingGone(Order $order): bool
    {
        $quantities = FulfilmentLines::stockLines($order)
            ->groupBy(fn (Model $line): int => (int) $line->getAttribute('itemable_id'))
            ->map(fn (Collection $lines): int => (int) $lines->sum('quantity'));

        $products = Product::query()
            ->whereKey($quantities->keys()->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($products->count() < $quantities->count()) {
            return true;
        }

        if (!$products->contains(fn (Product $product): bool => !$product->is_virtual && $product->stock_care)) {
            return false;
        }

        return $products->contains(fn (Product $product): bool => !$product->is_virtual
                && !$this->stockService->checkAvailableStock($product, (int) $quantities->get((int) $product->getKey())))
            || !$this->hostAllowsFulfilment($order);
    }

    /**
     * A host can define canBeFulfilledAfterRelease(): bool on its Order model when an order
     * counts on more than stock, for example on a gift voucher or on loyalty points that were
     * given back meanwhile. It is asked after the products were locked.
     *
     * Typed against Model for the same reason as FulfilmentLines.
     */
    private function hostAllowsFulfilment(Model $order): bool
    {
        return !method_exists($order, self::HOST_CHECK) || (bool) $order->{self::HOST_CHECK}();
    }
}

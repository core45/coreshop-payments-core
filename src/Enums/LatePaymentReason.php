<?php

declare(strict_types=1);

namespace Core45\Payments\Enums;

use App\Models\Order;

/**
 * Why a payment came too late to fulfil its order.
 *
 * The values are stored in `orders.data` and written to gateway logs: never change one.
 */
enum LatePaymentReason: string
{
    /** The key in `orders.data` that MarkOrderAsPaid writes for a held order. */
    public const string DATA_KEY = 'payment_review';

    case OrderCancelled = 'order_cancelled';
    case OrderRefunded = 'order_refunded';

    /** The reserved stock was given back, and something the order needs is gone. */
    case StockReservationReleased = 'stock_reservation_released';

    /**
     * The reason stored when a payment of $order was held, or null when none was.
     *
     * It stays after staff decide, as an audit trail, so it does not say that the order is
     * still held: the order's status does.
     */
    public static function recordedOn(Order $order): ?self
    {
        $review = ((array) $order->data)[self::DATA_KEY] ?? null;
        $reason = is_array($review) ? ($review['reason'] ?? null) : null;

        return is_string($reason) ? self::tryFrom($reason) : null;
    }
}

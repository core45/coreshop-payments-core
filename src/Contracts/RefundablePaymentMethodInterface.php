<?php

declare(strict_types=1);

namespace Core45\Payments\Contracts;

use App\Models\Order;

/**
 * Optional contract for gateways that can refund through their API.
 *
 * The shared Filament refund action is visible only for orders whose payment method
 * implements this, so a gateway without refund support simply never offers the button.
 */
interface RefundablePaymentMethodInterface extends PaymentMethodInterface
{
    /**
     * Refund an amount, in the smallest currency unit, against a paid order.
     *
     * Implementations should throw on gateway failure rather than returning false, so
     * the caller can surface the gateway's own error message.
     *
     * @param  int  $amount  Minor units. Pass the full order total for a full refund.
     */
    public function refund(Order $order, int $amount): bool;

    /**
     * Whether this order can currently be refunded through the gateway.
     */
    public function canRefund(Order $order): bool;
}

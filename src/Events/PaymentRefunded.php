<?php

declare(strict_types=1);

namespace Core45\Payments\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A gateway has accepted a refund that staff sent with RefundOrderAction.
 *
 * The money is on its way and cannot be called back, so a listener that fails is reported and
 * the refund still counts as sent. The package stores nothing about it: the host listens to
 * record it. A subscription refund has its own event, SubscriptionPaymentRefunded.
 */
final class PaymentRefunded
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  string  $gateway  Name of the payment method, as its getName() returns it, e.g. 'Tpay'
     * @param  int  $amount  Minor units, as passed to refund(). The order total or more means a full
     *                       refund: the gateway may have sent less when a part was refunded before
     */
    public function __construct(
        public Order $order,
        public string $gateway,
        public int $amount,
    ) {}
}

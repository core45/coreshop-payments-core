<?php

declare(strict_types=1);

namespace Core45\Payments\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer has been handed off to a gateway for an order.
 *
 * Fired by PaymentMethodRegistry::processPayment() before the method runs, so it
 * covers every gateway uniformly. Says nothing about the outcome.
 */
final class PaymentInitiated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Order $order,
        public string $gateway,
    ) {}
}

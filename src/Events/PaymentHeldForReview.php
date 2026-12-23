<?php

declare(strict_types=1);

namespace Core45\Payments\Events;

use App\Models\Order;
use Core45\Payments\Enums\LatePaymentReason;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A gateway has confirmed a payment that came too late, and the order is held for review.
 *
 * Emitted by MarkOrderAsPaid instead of PaymentConfirmed, after its transaction and only once
 * per payment. The money is recorded, but no stock was taken and the order must not be
 * fulfilled until staff accept it. The package sends no message about it: the host listens to
 * tell its staff and the customer.
 */
final class PaymentHeldForReview
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  string  $gateway  Gateway identifier, e.g. 'Przelewy24', 'PayPal', 'ingpay'
     * @param  array<string, mixed>  $payload  Raw gateway data, for audit and statement
     */
    public function __construct(
        public Order $order,
        public string $gateway,
        public LatePaymentReason $reason,
        public array $payload = [],
    ) {}
}

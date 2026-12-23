<?php

declare(strict_types=1);

namespace Core45\Payments\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A gateway has confirmed payment for an order.
 *
 * Emitted by MarkOrderAsPaid on the success path only, and only once per order —
 * a replayed webhook does not re-emit it. A payment that came too late to fulfil the order
 * emits PaymentHeldForReview instead, so this event always means "go ahead". Gateway
 * packages may listen for their own bookkeeping; the core listener dispatches the
 * configured notification jobs.
 */
final class PaymentConfirmed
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
        public array $payload = [],
    ) {}
}

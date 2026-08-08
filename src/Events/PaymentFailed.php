<?php

declare(strict_types=1);

namespace Core45\Payments\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A gateway has reported that payment failed, was rejected, or was cancelled.
 *
 * Carries no side effects of its own: releasing a stock reservation is done by
 * ReleaseOrderStock, which the core provider registers as a listener.
 */
final class PaymentFailed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public Order $order,
        public string $gateway,
        public ?string $reason = null,
    ) {}
}

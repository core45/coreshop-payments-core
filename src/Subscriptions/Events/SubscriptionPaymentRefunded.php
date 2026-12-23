<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscription payment has been refunded at the provider.
 *
 * Dispatched synchronously, so a listener's failure reaches the webhook response.
 */
final readonly class SubscriptionPaymentRefunded
{
    use Dispatchable;

    /**
     * @param  string  $paymentId  The provider's own payment ID
     */
    public function __construct(
        public string $provider,
        public string $paymentId,
    ) {}
}

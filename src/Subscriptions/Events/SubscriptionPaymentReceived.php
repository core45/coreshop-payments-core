<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A provider has collected a subscription payment.
 *
 * Dispatched synchronously, so a listener's failure reaches the webhook response.
 */
final readonly class SubscriptionPaymentReceived
{
    use Dispatchable;

    /**
     * @param  string  $subscriptionId  The provider's own subscription ID
     * @param  string  $paymentId  The provider's own payment ID
     * @param  int  $amount  In minor units
     */
    public function __construct(
        public string $provider,
        public string $subscriptionId,
        public string $paymentId,
        public int $amount,
        public string $currency,
        public ?CarbonImmutable $periodEnd,
    ) {}
}

<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A provider could not collect a subscription payment.
 *
 * Dispatched synchronously, so a listener's failure reaches the webhook response.
 */
final readonly class SubscriptionPaymentFailed
{
    use Dispatchable;

    /**
     * @param  string  $subscriptionId  The provider's own subscription ID
     * @param  string|null  $paymentId  The ID a successful payment of the same bill has, when the provider knows it.
     *                                  The host then ignores a failure that arrives after that payment
     */
    public function __construct(
        public string $provider,
        public string $subscriptionId,
        public ?string $paymentId = null,
    ) {}
}

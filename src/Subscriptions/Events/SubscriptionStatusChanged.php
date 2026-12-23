<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Events;

use Carbon\CarbonImmutable;
use Core45\Payments\Subscriptions\Enums\SubscriptionStatus;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A subscription changed state at the provider.
 *
 * Dispatched synchronously, so a listener's failure reaches the webhook response.
 */
final readonly class SubscriptionStatusChanged
{
    use Dispatchable;

    /**
     * @param  string  $subscriptionId  The provider's own subscription ID
     */
    public function __construct(
        public string $provider,
        public string $subscriptionId,
        public SubscriptionStatus $status,
        public ?CarbonImmutable $endsAt,
    ) {}
}

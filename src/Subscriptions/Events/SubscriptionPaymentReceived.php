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
     * @param  int  $amount  What was collected, in minor units
     * @param  int|null  $total  What the bill came to, in minor units, when the customer's credit at the provider paid
     *                           a part or all of it. Null when it is the same as the amount
     */
    public function __construct(
        public string $provider,
        public string $subscriptionId,
        public string $paymentId,
        public int $amount,
        public string $currency,
        public ?CarbonImmutable $periodEnd,
        public ?int $total = null,
    ) {}

    /**
     * Whether the customer has paid for the period, now or earlier through credit. A bill of zero, as for a trial,
     * does not count.
     */
    public function settlesPeriod(): bool
    {
        return ($this->total ?? $this->amount) > 0;
    }
}

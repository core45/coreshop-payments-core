<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Enums;

/**
 * Provider-neutral state of a subscription.
 */
enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Paused = 'paused';
    case Canceled = 'canceled';
}

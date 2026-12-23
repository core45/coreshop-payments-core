<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Enums;

/**
 * A feature that not every subscription provider offers.
 */
enum SubscriptionCapability: string
{
    case Resume = 'resume';
    case Pause = 'pause';
    case ChangePrice = 'change_price';
    case Refund = 'refund';
    case UpdatePaymentMethod = 'update_payment_method';
}

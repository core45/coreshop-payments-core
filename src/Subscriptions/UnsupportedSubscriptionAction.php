<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions;

/**
 * Thrown when a provider is asked for an action it does not support.
 */
final class UnsupportedSubscriptionAction extends \LogicException {}

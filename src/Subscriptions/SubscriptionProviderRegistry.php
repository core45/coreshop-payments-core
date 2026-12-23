<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions;

use Core45\Payments\Subscriptions\Contracts\SubscriptionProvider;

/**
 * Registry of subscription providers.
 *
 * Register from a service provider's **`boot()`**, never `register()`, for the same
 * provider-ordering reason as PaymentMethodRegistry.
 */
final class SubscriptionProviderRegistry
{
    /** @var array<string, class-string<SubscriptionProvider>> */
    private array $extensions = [];

    /** @var array<string, SubscriptionProvider> */
    private array $resolved = [];

    /**
     * @param  class-string<SubscriptionProvider>  $provider
     */
    public function extend(string $key, string $provider): void
    {
        $this->extensions[$key] = $provider;

        unset($this->resolved[$key]);
    }

    public function get(string $key): ?SubscriptionProvider
    {
        if (!isset($this->extensions[$key])) {
            return null;
        }

        return $this->resolved[$key] ??= app($this->extensions[$key]);
    }

    /**
     * @return array<string, SubscriptionProvider> only those accepting new subscriptions
     */
    public function available(): array
    {
        $available = [];

        foreach (array_keys($this->extensions) as $key) {
            $provider = $this->get($key);

            if ($provider?->acceptsNewSubscriptions()) {
                $available[$key] = $provider;
            }
        }

        return $available;
    }
}

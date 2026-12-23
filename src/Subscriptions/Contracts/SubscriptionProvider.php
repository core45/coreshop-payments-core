<?php

declare(strict_types=1);

namespace Core45\Payments\Subscriptions\Contracts;

use App\Models\Product;
use App\Models\ProductSubscriptionPrice;
use App\Models\Subscription;
use App\Models\User;
use Core45\Payments\Subscriptions\Enums\SubscriptionCapability;
use Core45\Payments\Subscriptions\UnsupportedSubscriptionAction;
use Illuminate\Http\Request;

/**
 * A payment provider that sells product subscriptions.
 *
 * Resume, pause and price changes are optional: ask supports() first, because an
 * action the provider does not support throws UnsupportedSubscriptionAction.
 */
interface SubscriptionProvider
{
    /**
     * Stable identifier, e.g. 'stripe' or 'paypal'.
     */
    public function key(): string;

    public function label(): string;

    public function acceptsNewSubscriptions(): bool;

    public function supports(SubscriptionCapability $capability): bool;

    /**
     * @return string URL to redirect the customer to
     */
    public function startCheckout(User $user, Product $product, ProductSubscriptionPrice $price): string;

    /**
     * Handle the customer's return from the provider.
     *
     * @return Subscription|null null when checkout was not completed or belongs to another user
     */
    public function confirmReturn(Request $request, User $user): ?Subscription;

    /**
     * Every provider supports this.
     *
     * @param  bool  $immediately  false keeps the subscription until the end of the paid period
     */
    public function cancel(Subscription $subscription, bool $immediately = false): void;

    /**
     * Undo a cancellation that has not taken effect yet. Needs SubscriptionCapability::Resume.
     *
     * @throws UnsupportedSubscriptionAction
     */
    public function resume(Subscription $subscription): void;

    /**
     * Stop collecting payments. Needs SubscriptionCapability::Pause.
     *
     * @throws UnsupportedSubscriptionAction
     */
    public function pause(Subscription $subscription): void;

    /**
     * Collect payments again. Needs SubscriptionCapability::Pause.
     *
     * @throws UnsupportedSubscriptionAction
     */
    public function unpause(Subscription $subscription): void;

    /**
     * Needs SubscriptionCapability::ChangePrice.
     *
     * @return string|null URL when the customer has to approve the change
     *
     * @throws UnsupportedSubscriptionAction
     */
    public function changePrice(Subscription $subscription, ProductSubscriptionPrice $price): ?string;

    /**
     * Create or update the product's prices at the provider.
     */
    public function syncPrices(Product $product): void;

    /**
     * Stop the product's prices being sold at the provider.
     */
    public function archivePrices(Product $product): void;
}

<?php

declare(strict_types=1);

namespace Core45\Payments\Support;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Which lines of an order take stock and need shipping.
 *
 * A host whose Order model defines itemsRequiringPhysicalFulfilment() decides that itself:
 * a shop selling gift vouchers keeps the buyer's gift purchase line out of it, because the
 * recipient's redemption order is the one that takes the stock. Counting the gift line here
 * deducted the same unit twice, once at purchase and again at redemption.
 *
 * A host without that method keeps the behaviour this package always had: every normal
 * (non-reward) product line takes stock, and any non-virtual normal line means shipping.
 *
 * Typed against Model rather than App\Models\Order so the method_exists() check means the
 * same thing in every host, whichever Order it ships.
 */
final class FulfilmentLines
{
    private const string HOST_RELATION = 'itemsRequiringPhysicalFulfilment';

    /**
     * The product lines whose stock is reserved, deducted and released.
     *
     * In product order, so that two payments or releases running at once lock the products in
     * the same order and cannot block each other.
     *
     * @return Collection<int, Model>
     */
    public static function stockLines(Model $order): Collection
    {
        /** @var Collection<int, Model> $lines */
        $lines = self::hostDecides($order)
            ? $order->getRelationValue(self::HOST_RELATION)
            : $order->getRelationValue('normalItems');

        return $lines
            ->filter(fn (Model $line): bool => $line->getAttribute('itemable_type') === Product::class)
            ->sortBy(fn (Model $line): int => (int) $line->getAttribute('itemable_id'))
            ->values();
    }

    /**
     * Whether anything on the order has to be shipped: PROCESSING rather than COMPLETED once paid.
     */
    public static function hasPhysicalLines(Model $order): bool
    {
        if (self::hostDecides($order)) {
            return self::relation($order, self::HOST_RELATION)->exists();
        }

        return self::relation($order, 'normalItems')->where('is_virtual', false)->exists();
    }

    private static function hostDecides(Model $order): bool
    {
        return method_exists($order, self::HOST_RELATION);
    }

    /**
     * @return HasMany<Model, Model>
     */
    private static function relation(Model $order, string $name): HasMany
    {
        /** @var HasMany<Model, Model> $relation */
        $relation = $order->{$name}();

        return $relation;
    }
}

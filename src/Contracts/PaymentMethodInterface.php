<?php

declare(strict_types=1);

namespace Core45\Payments\Contracts;

use App\Models\Currency;

/**
 * Interface for all payment methods.
 *
 * Defines the contract for payment method properties and metadata. Each payment
 * method class must implement this interface to be registered in the registry,
 * either through config/payment-methods.php or through
 * PaymentMethodRegistry::extend().
 */
interface PaymentMethodInterface
{
    /**
     * Get the unique ID for this payment method.
     *
     * This ID matches the database value stored in orders.payment_method_id.
     */
    public function getId(): int;

    /**
     * Get the human-readable name/label for display.
     */
    public function getName(): string;

    /**
     * Get remarks/description shown to customers during checkout.
     */
    public function getRemarks(): string;

    /**
     * Whether this is an online payment method requiring payment processing.
     */
    public function isOnline(): bool;

    /**
     * Whether this payment requires redirecting to an external URL.
     */
    public function requiresExternalRedirect(): bool;

    /**
     * Whether this is a bank transfer payment method.
     */
    public function isBankTransfer(): bool;

    /**
     * Whether this is a special payment method with a custom checkout flow.
     */
    public function isSpecial(): bool;

    /**
     * Get additional sub-methods supported by this payment method.
     *
     * @return array<string>
     */
    public function getMethods(): array;

    /**
     * Whether this payment method is currently active.
     */
    public function isActive(): bool;

    /**
     * Whether to show this payment method on the frontend checkout.
     */
    public function showOnFrontend(): bool;

    /**
     * Whether this payment method is available for POS transactions.
     */
    public function isPOS(): bool;

    /**
     * Convert to array format for backward compatibility.
     *
     * @return array{id: int, name: string, remarks: string, online: bool, banktransfer: bool, methods: array<string>|string, active: bool, show_on_frontend: bool, pos: bool, special: bool}
     */
    public function toArray(): array;

    /**
     * Get the list of supported currency codes.
     *
     * An empty array means all currencies are supported.
     *
     * @return array<string>
     */
    public function getSupportedCurrencies(): array;

    /**
     * Check if this payment method supports a specific currency.
     */
    public function supportsCurrency(Currency $currency): bool;
}

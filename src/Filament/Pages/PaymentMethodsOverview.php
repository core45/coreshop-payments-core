<?php

declare(strict_types=1);

namespace Core45\Payments\Filament\Pages;

use BackedEnum;
use Core45\Payments\Contracts\PaymentMethodInterface;
use Core45\Payments\Contracts\RefundablePaymentMethodInterface;
use Core45\Payments\PaymentMethodRegistry;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Operator-facing answer to "why isn't payment method X showing at checkout?".
 *
 * Every registered method with its ID, class, where the registration came from
 * (a gateway package, host config, or both), its flags and its currency policy.
 * Answering that question previously meant reading config files on the server.
 */
class PaymentMethodsOverview extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected string $view = 'payments-core::filament.pages.payment-methods-overview';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $group = config('payments-core.navigation_group');

        return $group instanceof UnitEnum || (is_string($group) && $group !== '') ? $group : null;
    }

    public static function getNavigationLabel(): string
    {
        return __('payments-core::messages.overview.navigation_label');
    }

    public function getTitle(): string
    {
        return __('payments-core::messages.overview.title');
    }

    public function getHeading(): string
    {
        return __('payments-core::messages.overview.title');
    }

    public function getSubheading(): ?string
    {
        return __('payments-core::messages.overview.subheading');
    }

    /**
     * @return array<int, array{id: int, name: string, class: string, source: string, active: bool, show_on_frontend: bool, pos: bool, online: bool, currencies: string, refundable: bool}>
     */
    public function getMethods(): array
    {
        $registry = app(PaymentMethodRegistry::class);

        return $registry->all()
            ->map(function (PaymentMethodInterface $method) use ($registry): array {
                $currencies = $method->getSupportedCurrencies();

                return [
                    'id' => $method->getId(),
                    'name' => $method->getName(),
                    'class' => $method::class,
                    'source' => $registry->sourceFor($method->getId()),
                    'active' => $method->isActive(),
                    'show_on_frontend' => $method->showOnFrontend(),
                    'pos' => $method->isPOS(),
                    'online' => $method->isOnline(),
                    'currencies' => $currencies === []
                        ? __('payments-core::messages.overview.all_currencies')
                        : implode(', ', $currencies),
                    'refundable' => $method instanceof RefundablePaymentMethodInterface,
                ];
            })
            ->values()
            ->all();
    }
}

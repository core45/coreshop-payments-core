<?php

declare(strict_types=1);

namespace Core45\Payments\Filament;

use Core45\Payments\Filament\Pages\PaymentMethodsOverview;
use Filament\Contracts\Plugin;
use Filament\Panel;

/**
 * Registers the shared payments admin surface into a Filament panel.
 *
 * The panel only auto-discovers classes under app_path('Filament/…'), so package
 * classes are never found by discovery and must be registered by a plugin.
 */
final class PaymentsCorePlugin implements Plugin
{
    public static function make(): self
    {
        return new self;
    }

    public function getId(): string
    {
        return 'coreshop-payments-core';
    }

    public function register(Panel $panel): void
    {
        $panel->pages([
            PaymentMethodsOverview::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}

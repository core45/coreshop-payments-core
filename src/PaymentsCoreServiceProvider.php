<?php

declare(strict_types=1);

namespace Core45\Payments;

use Core45\Payments\Events\PaymentConfirmed;
use Core45\Payments\Events\PaymentFailed;
use Core45\Payments\Filament\PaymentsCorePlugin;
use Core45\Payments\Listeners\HandlePaymentConfirmed;
use Core45\Payments\Listeners\HandlePaymentFailed;
use Core45\Payments\Subscriptions\SubscriptionProviderRegistry;
use Filament\Panel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class PaymentsCoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/payments-core.php', 'payments-core');

        $this->app->singleton(PaymentMethodRegistry::class);
        $this->app->singleton(SubscriptionProviderRegistry::class);

        // register(), not boot(). Filament builds its panels during
        // FilamentServiceProvider::boot(), and Laravel runs every provider's register()
        // before any boot(), so registering the callback here is the only ordering that
        // is guaranteed to run before the panel's components are read. Registering from
        // boot() would work or not depending on this package's name, because provider
        // boot order is alphabetical.
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() === config('payments-core.panel_id', 'admin')) {
                $panel->plugin(PaymentsCorePlugin::make());
            }
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/payments-core.php' => config_path('payments-core.php'),
        ], 'payments-core-config');

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'payments-core');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'payments-core');

        Event::listen(PaymentConfirmed::class, [HandlePaymentConfirmed::class, 'handle']);
        Event::listen(PaymentFailed::class, [HandlePaymentFailed::class, 'handle']);
    }
}

<?php

declare(strict_types=1);

namespace Core45\Payments;

use App\Models\Currency;
use App\Models\Order;
use Core45\Payments\Contracts\PaymentMethodInterface;
use Core45\Payments\Contracts\ProcessablePaymentMethodInterface;
use Core45\Payments\Events\PaymentInitiated;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Registry for managing all payment methods.
 *
 * Methods reach the registry two ways:
 *
 * 1. `config('payment-methods.methods')` in the host — the original mechanism.
 * 2. `extend()`, called from a gateway package's service provider **`boot()`**.
 *    Never `register()`: provider load order is alphabetical by class name and every
 *    `register()` runs before any `boot()`, so a package sorting ahead of
 *    `Core45\Payments\...` would resolve a throwaway registry and disappear from
 *    checkout with no error at all. Every shipped package does this correctly; this
 *    docblock previously said `register()` and contradicted them.
 *
 * Host config wins over package defaults **per key**, so a host can disable a
 * packaged gateway with a single `active => false` entry without restating its
 * class, `show_on_frontend` or `pos`.
 */
final class PaymentMethodRegistry
{
    /** @var array<int, PaymentMethodInterface> */
    private array $methods = [];

    /** @var array<int, array{class: class-string<PaymentMethodInterface>, defaults: array<string, mixed>}> */
    private array $extensions = [];

    private bool $initialized = false;

    /**
     * Register a payment method from a gateway package.
     *
     * Safe to call at any point in the request. The registry is a lazily-initialised
     * singleton, so a call arriving after something has already resolved a method
     * would otherwise be silently ignored; resetting the flag forces a rebuild.
     *
     * @param  class-string<PaymentMethodInterface>  $class
     * @param  array<string, mixed>  $defaults
     */
    public function extend(int $id, string $class, array $defaults = []): void
    {
        $this->extensions[$id] = ['class' => $class, 'defaults' => $defaults];

        $this->initialized = false;
        $this->methods = [];
    }

    /**
     * The merged settings for a method: package defaults, overridden per key by host config.
     *
     * AbstractPaymentMethod::getConfig() reads through this rather than hitting the
     * config repository directly. Without that, a method registered only through
     * extend() would report isActive() === false however its defaults were set.
     *
     * @return array<string, mixed>
     */
    public function settingsFor(int $id): array
    {
        return array_merge(
            ['active' => false, 'show_on_frontend' => false, 'pos' => false],
            $this->extensions[$id]['defaults'] ?? [],
            config("payment-methods.methods.{$id}", []),
        );
    }

    /**
     * Where a method's registration came from. Used by the admin overview page to
     * answer "why isn't method X showing at checkout".
     */
    public function sourceFor(int $id): string
    {
        // Any host entry counts, not just one carrying a `class` key: the whole point of
        // per-key precedence is that an override can be a single `active => false`.
        $inConfig = config("payment-methods.methods.{$id}") !== null;
        $inPackage = isset($this->extensions[$id]);

        return match (true) {
            $inPackage && $inConfig => 'package + host override',
            $inPackage => 'package',
            $inConfig => 'host config',
            default => 'unknown',
        };
    }

    private function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        // Marked initialised first: resolving a method class out of the container can
        // re-enter the registry, and without this the rebuild would recurse.
        $this->initialized = true;
        $this->methods = [];

        /** @var array<int, array<string, mixed>> $config */
        $config = config('payment-methods.methods', []);

        /** @var array<int, class-string<PaymentMethodInterface>> $classes */
        $classes = [];

        foreach ($this->extensions as $id => $extension) {
            $classes[$id] = $extension['class'];
        }

        foreach ($config as $id => $settings) {
            if (isset($settings['class'])) {
                $classes[$id] = $settings['class'];
            }
        }

        foreach ($classes as $id => $class) {
            // An absent package must be a silently absent method, never a boot failure.
            if (class_exists($class)) {
                $this->methods[$id] = app($class);
            }
        }

        ksort($this->methods);
    }

    public function get(int $id): ?PaymentMethodInterface
    {
        $this->initialize();

        return $this->methods[$id] ?? null;
    }

    public function getOrFail(int $id): PaymentMethodInterface
    {
        $method = $this->get($id);

        if (!$method) {
            throw new \InvalidArgumentException("Unknown payment method ID: {$id}");
        }

        return $method;
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function all(): Collection
    {
        $this->initialize();

        return collect($this->methods);
    }

    /**
     * @return array<int, array{id: int, name: string, remarks: string, online: bool, banktransfer: bool, methods: array<string>|string, active: bool, show_on_frontend: bool, pos: bool, special: bool}>
     */
    public function toArrayAll(): array
    {
        return $this->all()
            ->mapWithKeys(fn (PaymentMethodInterface $method) => [$method->getId() => $method->toArray()])
            ->all();
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function active(): Collection
    {
        return $this->all()->filter(fn (PaymentMethodInterface $method) => $method->isActive());
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function activeOnFrontend(): Collection
    {
        return $this->active()->filter(fn (PaymentMethodInterface $method) => $method->showOnFrontend());
    }

    /**
     * @return array<int, array{id: int, name: string, remarks: string, online: bool, banktransfer: bool, methods: array<string>|string, active: bool, show_on_frontend: bool, pos: bool, special: bool}>
     */
    public function activeOnFrontendAsArray(): array
    {
        return $this->activeOnFrontend()
            ->mapWithKeys(fn (PaymentMethodInterface $method) => [$method->getId() => $method->toArray()])
            ->all();
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function activePOS(): Collection
    {
        return $this->active()->filter(fn (PaymentMethodInterface $method) => $method->isPOS());
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function activeOnline(): Collection
    {
        return $this->active()->filter(fn (PaymentMethodInterface $method) => $method->isOnline());
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function online(): Collection
    {
        return $this->all()->filter(fn (PaymentMethodInterface $method) => $method->isOnline());
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function offline(): Collection
    {
        return $this->all()->filter(fn (PaymentMethodInterface $method) => !$method->isOnline());
    }

    /**
     * @return Collection<int, PaymentMethodInterface>
     */
    public function activeOnFrontendForCurrency(Currency $currency): Collection
    {
        return $this->activeOnFrontend()->filter(
            fn (PaymentMethodInterface $method) => $method->supportsCurrency($currency)
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeOnFrontendWithCurrencySupport(Currency $currency): array
    {
        return $this->activeOnFrontend()
            ->mapWithKeys(function (PaymentMethodInterface $method) use ($currency) {
                $data = $method->toArray();
                $data['supports_currency'] = $method->supportsCurrency($currency);

                return [$method->getId() => $data];
            })
            ->all();
    }

    /**
     * Process payment for an order using the specified payment method.
     */
    public function processPayment(int $paymentMethodId, Order $order): RedirectResponse
    {
        $method = $this->getOrFail($paymentMethodId);

        if (!$method instanceof ProcessablePaymentMethodInterface) {
            throw new \RuntimeException("Payment method {$paymentMethodId} does not support payment processing");
        }

        event(new PaymentInitiated($order, $method->getName()));

        return $method->processPayment($order);
    }

    /**
     * Ask every active method which order a gateway return request belongs to.
     *
     * First non-null answer wins; a method that knows nothing returns null and does
     * not shadow one that does.
     */
    public function resolveOrderFromReturn(Request $request): ?Order
    {
        foreach ($this->active() as $method) {
            if (!$method instanceof ProcessablePaymentMethodInterface) {
                continue;
            }

            $order = $method->resolveOrderFromReturn($request);

            if ($order !== null) {
                return $order;
            }
        }

        return null;
    }
}

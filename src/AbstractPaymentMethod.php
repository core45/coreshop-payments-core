<?php

declare(strict_types=1);

namespace Core45\Payments;

use App\Models\Currency;
use App\Models\Order;
use Core45\Payments\Contracts\PaymentMethodInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Base class for all payment methods.
 *
 * Deliberately gateway-agnostic: it must not import any payment SDK, or every
 * install of this package would drag that SDK with it. Gateway-specific error
 * detail goes through the extractGatewayErrorData() hook instead.
 */
abstract class AbstractPaymentMethod implements PaymentMethodInterface
{
    /**
     * Get payment method configuration.
     *
     * Reads through the registry rather than the config repository directly, so that
     * settings supplied by a package via extend() are honoured. Reading raw config
     * here would make every flag on a package-registered method report false.
     *
     * @return array<string, mixed>
     */
    protected function getConfig(): array
    {
        return app(PaymentMethodRegistry::class)->settingsFor($this->getId());
    }

    public function isActive(): bool
    {
        return (bool) $this->getConfig()['active'];
    }

    public function showOnFrontend(): bool
    {
        return (bool) $this->getConfig()['show_on_frontend'];
    }

    public function isPOS(): bool
    {
        return (bool) $this->getConfig()['pos'];
    }

    /**
     * Default: not a bank transfer payment method.
     */
    public function isBankTransfer(): bool
    {
        return false;
    }

    /**
     * Default: not a special payment method.
     */
    public function isSpecial(): bool
    {
        return false;
    }

    /**
     * Default: no sub-methods.
     *
     * @return array<string>
     */
    public function getMethods(): array
    {
        return [];
    }

    /**
     * Default: all currencies supported.
     *
     * @return array<string>
     */
    public function getSupportedCurrencies(): array
    {
        return [];
    }

    public function supportsCurrency(Currency $currency): bool
    {
        $supported = $this->getSupportedCurrencies();

        if (empty($supported)) {
            return true;
        }

        return in_array($currency->code, $supported, true);
    }

    /**
     * Default: this method cannot identify a returning customer.
     *
     * Declared here so all existing methods satisfy
     * ProcessablePaymentMethodInterface without change; gateways opt in one at a time.
     */
    public function resolveOrderFromReturn(Request $request): ?Order
    {
        return null;
    }

    /**
     * @return array{id: int, name: string, remarks: string, online: bool, banktransfer: bool, methods: array<string>|string, active: bool, show_on_frontend: bool, pos: bool, special: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->getId(),
            'name' => $this->getName(),
            'remarks' => $this->getRemarks(),
            'online' => $this->isOnline(),
            'banktransfer' => $this->isBankTransfer(),
            'methods' => $this->getMethods() ?: '',
            'active' => $this->isActive(),
            'show_on_frontend' => $this->showOnFrontend(),
            'pos' => $this->isPOS(),
            'special' => $this->isSpecial(),
        ];
    }

    /**
     * Store the order session ID in the user's session.
     */
    protected function storeOrderSessionId(Order $order): void
    {
        session()->forget('order_session_id');
        session()->put('order_session_id', $order->session_id);
    }

    /**
     * Handle payment processing errors.
     */
    protected function handleError(\Exception $e, string $context, ?Order $order = null): RedirectResponse
    {
        $errorData = [
            'context' => $context,
            'message' => $e->getMessage(),
            'exception_class' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ];

        if ($order) {
            $errorData['order'] = [
                'id' => $order->id,
                'uuid' => $order->uuid,
                'total' => $order->total,
                'currency' => $order->currency_code,
                'contact_email' => $order->contact_email,
                'payment_method_id' => $order->payment_method_id,
            ];
        }

        $gatewayErrorData = $this->extractGatewayErrorData($e);

        if ($gatewayErrorData !== []) {
            $errorData = array_merge($errorData, $gatewayErrorData);
        }

        Log::error("PAYMENT ERROR [{$context}]: {$e->getMessage()}", $errorData);

        alert()->error(
            'Ups. An error occurred.',
            'On-line payment system error. Try again later or contact us by e-mail or phone. We apologize for inconvenience.'
        );

        return new RedirectResponse(route(config('payments-core.routes.welcome', 'front.page.welcome')));
    }

    /**
     * Extract gateway-specific diagnostic data from a failed payment exception.
     *
     * The base class returns nothing. A payment method that can recognise its own
     * SDK's exceptions overrides this and returns a keyed array which handleError()
     * merges into the log context.
     *
     * @return array<string, mixed>
     */
    protected function extractGatewayErrorData(\Exception $e): array
    {
        return [];
    }
}

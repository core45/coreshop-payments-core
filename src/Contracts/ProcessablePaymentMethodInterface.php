<?php

declare(strict_types=1);

namespace Core45\Payments\Contracts;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Interface for payment methods that can process payments.
 */
interface ProcessablePaymentMethodInterface extends PaymentMethodInterface
{
    /**
     * Process the payment for the given order.
     *
     * For online payments: redirects to the external payment gateway.
     * For offline payments: stores session data and redirects to a success page.
     */
    public function processPayment(Order $order): RedirectResponse;

    /**
     * Resolve the order a customer is returning with, from a gateway return request.
     *
     * The shared return controller asks every active method in turn and takes the
     * first non-null answer, so a gateway that identifies its returning customers by
     * a private token (a Stripe session id, say) can do that lookup inside its own
     * package instead of forcing gateway-specific code into the host.
     *
     * AbstractPaymentMethod returns null, so a method that has nothing to say never
     * shadows one that does.
     */
    public function resolveOrderFromReturn(Request $request): ?Order;
}

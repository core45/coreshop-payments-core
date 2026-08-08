<?php

declare(strict_types=1);

namespace Core45\Payments\Listeners;

use Core45\Payments\Actions\ReleaseOrderStock;
use Core45\Payments\Events\PaymentFailed;
use Illuminate\Support\Facades\Log;

/**
 * Releases the stock reservation held for an order whose payment failed.
 */
final class HandlePaymentFailed
{
    public function __construct(private readonly ReleaseOrderStock $releaseOrderStock) {}

    public function handle(PaymentFailed $event): void
    {
        $released = $this->releaseOrderStock->handle($event->order);

        Log::info('payments-core: payment failed', [
            'order' => $event->order->uuid,
            'gateway' => $event->gateway,
            'reason' => $event->reason,
            'stock_released' => $released,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace Core45\Payments\Listeners;

use Core45\Payments\Events\PaymentConfirmed;
use Illuminate\Support\Facades\Log;

/**
 * Dispatches the configured payment-received notification jobs.
 *
 * This is the single place notifications are triggered from, for every gateway.
 * Stock deduction deliberately stays inside MarkOrderAsPaid — it must happen
 * synchronously, in the same request or queued job that confirmed the payment,
 * whereas notifications are free to go through the event so gateway packages can
 * add listeners of their own.
 */
final class HandlePaymentConfirmed
{
    public function handle(PaymentConfirmed $event): void
    {
        /** @var array<class-string> $jobs */
        $jobs = config('payments-core.notify_jobs', []);

        foreach ($jobs as $job) {
            if (!class_exists($job)) {
                Log::warning('payments-core: configured notify job does not exist', [
                    'job' => $job,
                    'order' => $event->order->uuid,
                ]);

                continue;
            }

            dispatch(new $job($event->order));
        }
    }
}

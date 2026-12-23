<?php

declare(strict_types=1);

namespace Core45\Payments\Support;

use App\Models\Order;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Lets only one decision about the payment of an order run at a time.
 *
 * A gateway can need many seconds for a refund, and until it answers nothing on the order shows
 * that money is on its way. RefundOrderAction runs under this lock. A host that refunds or
 * accepts a paid order in another way must use it too.
 *
 * Read the order again inside the callback: it may have changed while the page was open. Do not
 * nest it: a second call for the same order finds the lock taken.
 */
final class PaymentDecisionLock
{
    /**
     * Longer than the slowest refund: Stripe waits up to 80 seconds, and the other gateways make
     * up to five calls of 10 seconds each. That still fits when their timeout is raised to 100
     * seconds. Too short a lock could let a second refund start while the first is on its way. Too
     * long a lock only makes staff wait when PHP was killed during a refund.
     */
    private const int SECONDS = 600;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @param  Closure(): TResult  $whenBusy  runs instead when another decision holds the lock
     * @return TResult
     */
    public static function run(Order $order, Closure $callback, Closure $whenBusy): mixed
    {
        $lock = Cache::lock('held-order:'.$order->getKey(), self::SECONDS);

        if (!$lock->get()) {
            return $whenBusy();
        }

        try {
            return $callback();
        } finally {
            // A lock that cannot be released expires by itself. It must not replace the message
            // about a sent refund.
            rescue(fn (): bool => $lock->release());
        }
    }
}

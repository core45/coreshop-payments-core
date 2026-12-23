<?php

declare(strict_types=1);

namespace Core45\Payments\Filament\Actions;

use App\Models\Order;
use Closure;
use Core45\Payments\Contracts\RefundablePaymentMethodInterface;
use Core45\Payments\Events\PaymentRefunded;
use Core45\Payments\PaymentMethodRegistry;
use Core45\Payments\Support\PaymentDecisionLock;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Log;

/**
 * Shared refund action, driven entirely by RefundablePaymentMethodInterface.
 *
 * Visible only when the order's own payment method both implements that contract
 * and reports the order as refundable, so a gateway with no refund support simply
 * never shows the button and no host code needs to know which gateways those are.
 *
 * Usage in a resource: RefundOrderAction::make() on an Order record.
 */
final class RefundOrderAction
{
    /**
     * @param  (Closure(Order): bool)|null  $isAllowed  The host's own rule. Prefer it to visible() and hidden(): it is
     *                                                  also checked on the stored order just before the money is sent,
     *                                                  and staff are told when it no longer allows the refund
     */
    public static function make(string $name = 'refundPayment', ?Closure $isAllowed = null): Action
    {
        return Action::make($name)
            ->label(__('payments-core::messages.refund.label'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('danger')
            ->requiresConfirmation()
            // An open dialog stays available when the order changes in the meantime. Filament would only close it,
            // and staff would not know whether the refund was sent.
            ->visible(fn (Order $record, Action $action, HasActions $livewire): bool => self::isMounted($action, $livewire)
                || self::refundableMethodFor($record, $isAllowed) !== null)
            // Refunding moves real money, so it is gated on the order policy's `update`
            // ability rather than on panel access alone — a staff member who may look at
            // orders is not automatically someone who may refund one.
            ->authorize(fn (Order $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->schema([
                TextInput::make('amount')
                    ->label(__('payments-core::messages.refund.amount'))
                    ->helperText(__('payments-core::messages.refund.amount_help'))
                    ->numeric()
                    ->minValue(1)
                    // Upper bound matters as much as the lower one: without it a typo
                    // sends the gateway a refund larger than the order was ever charged.
                    ->maxValue(fn (Order $record): int => (int) $record->total)
                    ->required()
                    ->default(fn (Order $record): int => (int) $record->total),
            ])
            ->mountUsing(function (Order $record, Action $action, ?Schema $schema) use ($isAllowed): void {
                if (self::refundableMethodFor($record, $isAllowed) === null) {
                    self::refuse('not_allowed');

                    $action->cancel();
                }

                // This callback replaces the one of Filament that fills in the default values.
                $schema?->fill();
            })
            ->action(function (array $data, Order $record, Action $action) use ($isAllowed): void {
                PaymentDecisionLock::run(
                    $record,
                    function () use ($data, $record, $action, $isAllowed): void {
                        // Another member of staff may have refunded the order since this page read it.
                        $record->refresh();
                        $method = $action->isHidden() ? null : self::refundableMethodFor($record, $isAllowed);

                        if ($method === null) {
                            self::refuse('not_allowed');

                            return;
                        }

                        self::refund($record, $method, (int) $data['amount']);
                    },
                    fn () => self::refuse('busy'),
                );
            });
    }

    private static function refund(Order $order, RefundablePaymentMethodInterface $method, int $amount): void
    {
        $failure = null;

        try {
            $isRefunded = $method->refund($order, $amount);
        } catch (\Throwable $e) {
            $isRefunded = false;
            $failure = $e->getMessage();
        }

        if (!$isRefunded) {
            Log::error('payments-core: refund failed', [
                'order' => $order->uuid,
                'gateway' => $method->getName(),
                'message' => $failure ?? 'refund() returned false',
            ]);

            Notification::make()
                ->title(__('payments-core::messages.refund.failed'))
                ->body($failure)
                ->danger()
                ->send();

            return;
        }

        try {
            PaymentRefunded::dispatch($order, $method->getName(), $amount);
        } catch (\Throwable $e) {
            self::warnThatRefundIsNotRecorded($order, $method, $amount, $e);

            return;
        }

        Notification::make()
            ->title(__('payments-core::messages.refund.succeeded'))
            ->success()
            ->send();
    }

    /**
     * The money is on its way, but the shop may not know it, so nothing stops a second refund but staff. The log entry
     * has no exception message, as that may hold personal data.
     */
    private static function warnThatRefundIsNotRecorded(Order $order, RefundablePaymentMethodInterface $method, int $amount, \Throwable $exception): void
    {
        Log::critical('payments-core: refund was sent but could not be recorded - do not refund it again', [
            'order' => $order->uuid,
            'gateway' => $method->getName(),
            'amount' => $amount,
            'exception' => $exception::class,
        ]);

        Notification::make()
            ->title(__('payments-core::messages.refund.sent_not_recorded'))
            ->danger()
            ->persistent()
            ->send();

        report($exception);
    }

    /**
     * @param  'busy'|'not_allowed'  $reason
     */
    private static function refuse(string $reason): void
    {
        Notification::make()
            ->title(__('payments-core::messages.refund.'.$reason))
            ->danger()
            ->send();
    }

    private static function isMounted(Action $action, HasActions $livewire): bool
    {
        return in_array($action->getName(), array_column($livewire->mountedActions ?? [], 'name'), true);
    }

    /**
     * @param  (Closure(Order): bool)|null  $isAllowed
     */
    private static function refundableMethodFor(Order $order, ?Closure $isAllowed): ?RefundablePaymentMethodInterface
    {
        if (!$order->paid || ($isAllowed !== null && !$isAllowed($order))) {
            return null;
        }

        $method = app(PaymentMethodRegistry::class)->get((int) $order->payment_method_id);

        if (!$method instanceof RefundablePaymentMethodInterface) {
            return null;
        }

        return $method->canRefund($order) ? $method : null;
    }
}

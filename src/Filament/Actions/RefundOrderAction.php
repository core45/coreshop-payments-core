<?php

declare(strict_types=1);

namespace Core45\Payments\Filament\Actions;

use App\Models\Order;
use Core45\Payments\Contracts\RefundablePaymentMethodInterface;
use Core45\Payments\Events\PaymentRefunded;
use Core45\Payments\PaymentMethodRegistry;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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
    public static function make(string $name = 'refundPayment'): Action
    {
        return Action::make($name)
            ->label(__('payments-core::messages.refund.label'))
            ->icon(Heroicon::OutlinedReceiptRefund)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Order $record): bool => self::refundableMethodFor($record) !== null)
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
            ->action(function (array $data, Order $record): void {
                $method = self::refundableMethodFor($record);

                if ($method === null) {
                    Notification::make()
                        ->title(__('payments-core::messages.refund.unsupported'))
                        ->danger()
                        ->send();

                    return;
                }

                $amount = (int) $data['amount'];
                $failure = null;

                try {
                    $isRefunded = $method->refund($record, $amount);
                } catch (\Throwable $e) {
                    $isRefunded = false;
                    $failure = $e->getMessage();
                }

                if (!$isRefunded) {
                    Log::error('payments-core: refund failed', [
                        'order' => $record->uuid,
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

                // The money is on its way. A listener that fails must not make staff send it again.
                try {
                    PaymentRefunded::dispatch($record, $method->getName(), $amount);
                } catch (\Throwable $e) {
                    report($e);
                }

                Notification::make()
                    ->title(__('payments-core::messages.refund.succeeded'))
                    ->success()
                    ->send();
            });
    }

    private static function refundableMethodFor(Order $order): ?RefundablePaymentMethodInterface
    {
        if (!$order->paid) {
            return null;
        }

        $method = app(PaymentMethodRegistry::class)->get((int) $order->payment_method_id);

        if (!$method instanceof RefundablePaymentMethodInterface) {
            return null;
        }

        return $method->canRefund($order) ? $method : null;
    }
}

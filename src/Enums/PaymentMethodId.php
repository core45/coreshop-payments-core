<?php

declare(strict_types=1);

namespace Core45\Payments\Enums;

/**
 * The central registry of payment method IDs.
 *
 * These integers are persisted in orders.payment_method_id and are historical data:
 * a value must never be renumbered or reused once orders carry it. Add new methods
 * with the next free ID only.
 *
 * Next free ID: 15.
 *
 * Not used as an Eloquent cast on orders.payment_method_id — the column is compared
 * against raw integers in Blade views and Livewire state, so casting it would turn
 * every `=== 1` into a type error. Use ->value at call sites.
 */
enum PaymentMethodId: int
{
    /** Sentinel for Cashier subscription orders — not a real payment method. */
    case Subscription = 0;

    case P24 = 1;
    case CashOnDelivery = 2;
    case BankTransfer = 3;
    case Leasing = 4;
    case RedSys = 5;
    case PayPal = 6;
    case Cash = 7;
    case CreditCard = 8;
    case Stripe = 9;
    case Paczkomat = 10;
    case TubaPay = 11;
    case IngPay = 12;
    case Tpay = 13;
    case Revolut = 14;
}

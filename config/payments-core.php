<?php

declare(strict_types=1);
use App\Jobs\OrderPaymentReceivedAdminNotifyJob;
use App\Jobs\OrderPaymentReceivedUserNotifyJob;
use App\Models\Order;

/*
|--------------------------------------------------------------------------
| Coreshop Payments Core
|--------------------------------------------------------------------------
|
| This package depends on the Coreshop kernel by design — the `coreshop-`
| prefix declares it. The values below exist so the package never hard-imports
| a host class it only needs to *look up*, which is what lets package tests run
| against a stub.
|
*/

return [

    /*
    | The order model the package queries. Public method signatures still type-hint
    | the concrete class; this is for lookups only.
    */
    'order_model' => Order::class,

    /*
    | The Filament panel that payment plugins attach themselves to.
    */
    'panel_id' => 'admin',

    /*
    | Navigation group of the "Payment Methods" page: a label, the key of a group
    | registered on the panel, or an enum case. null = no group.
    */
    'navigation_group' => null,

    /*
    | Dispatched by HandlePaymentConfirmed on every successful payment, for every
    | gateway.
    */
    'notify_jobs' => [
        OrderPaymentReceivedUserNotifyJob::class,
        OrderPaymentReceivedAdminNotifyJob::class,
    ],

    /*
    | Route names the shared code needs. Kept as config so the package does not
    | assume the host's route naming.
    */
    'routes' => [
        'welcome' => 'front.page.welcome',
        'checkout_success' => 'front.checkout.payment.success',
        'checkout_failed' => 'front.checkout.payment.failed',
    ],

];

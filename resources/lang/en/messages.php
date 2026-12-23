<?php

declare(strict_types=1);

return [

    'overview' => [
        'navigation_label' => 'Payment Methods',
        'title' => 'Payment Methods',
        'subheading' => 'Every registered payment method, where its registration came from, and why it does or does not appear at checkout.',
        'all_currencies' => 'All',
        'column' => [
            'id' => 'ID',
            'name' => 'Name',
            'source' => 'Registered by',
            'active' => 'Active',
            'frontend' => 'Checkout',
            'pos' => 'POS',
            'online' => 'Online',
            'currencies' => 'Currencies',
            'refundable' => 'Refundable',
            'class' => 'Class',
        ],
    ],

    'refund' => [
        'label' => 'Refund payment',
        'amount' => 'Amount',
        'amount_help' => 'In the smallest currency unit, for example 1000 for 10,00.',
        'succeeded' => 'Refund submitted to the payment gateway.',
        'failed' => 'The payment gateway rejected the refund.',
        'not_allowed' => 'Nothing was sent. This order cannot be refunded here now. Reload the page to see what changed.',
        'busy' => 'Nothing was sent. This order is being accepted or refunded right now. Wait a moment, then reload the page.',
        'sent_not_recorded' => 'The refund was sent, but the shop could not finish recording it. Do not send it again. Contact the administrator.',
    ],

    'payment_error' => [
        'title' => 'Ups. An error occurred.',
        'text' => 'On-line payment system error. Try again later or contact us by e-mail or phone. We apologize for inconvenience.',
    ],

];

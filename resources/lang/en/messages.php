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
        'unsupported' => 'This payment method does not support refunds.',
    ],

    'payment_error' => [
        'title' => 'Ups. An error occurred.',
        'text' => 'On-line payment system error. Try again later or contact us by e-mail or phone. We apologize for inconvenience.',
    ],

];

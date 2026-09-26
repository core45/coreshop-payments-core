<?php

declare(strict_types=1);

return [

    'overview' => [
        'navigation_label' => 'Metody płatności',
        'title' => 'Metody płatności',
        'subheading' => 'Wszystkie zarejestrowane metody płatności, źródło ich rejestracji oraz powód, dla którego pojawiają się lub nie pojawiają się w koszyku.',
        'all_currencies' => 'Wszystkie',
        'column' => [
            'id' => 'ID',
            'name' => 'Nazwa',
            'source' => 'Zarejestrowana przez',
            'active' => 'Aktywna',
            'frontend' => 'Koszyk',
            'pos' => 'POS',
            'online' => 'Online',
            'currencies' => 'Waluty',
            'refundable' => 'Zwrot możliwy',
            'class' => 'Klasa',
        ],
    ],

    'refund' => [
        'label' => 'Zwrot płatności',
        'amount' => 'Kwota',
        'amount_help' => 'W najmniejszej jednostce waluty, na przykład 1000 dla 10,00.',
        'succeeded' => 'Zwrot został przekazany do bramki płatniczej.',
        'failed' => 'Bramka płatnicza odrzuciła zwrot.',
        'unsupported' => 'Ta metoda płatności nie obsługuje zwrotów.',
    ],

    'payment_error' => [
        'title' => 'Ups. Wystąpił błąd.',
        'text' => 'Błąd systemu płatności on-line. Spróbuj ponownie później lub skontaktuj się z nami e-mailem lub telefonicznie. Przepraszamy za utrudnienia.',
    ],

];

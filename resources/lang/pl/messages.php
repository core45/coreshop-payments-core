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
        'not_allowed' => 'Nic nie wysłano. Zwrot płatności za to zamówienie nie jest tu teraz możliwy. Odśwież stronę, aby zobaczyć, co się zmieniło.',
        'busy' => 'Nic nie wysłano. To zamówienie jest właśnie akceptowane albo trwa zwrot płatności. Odczekaj chwilę i odśwież stronę.',
        'sent_not_recorded' => 'Zwrot został wysłany, ale sklep nie zdołał go w pełni zapisać. Nie wysyłaj go ponownie. Skontaktuj się z administratorem.',
    ],

    'payment_error' => [
        'title' => 'Ups. Wystąpił błąd.',
        'text' => 'Błąd systemu płatności on-line. Spróbuj ponownie później lub skontaktuj się z nami e-mailem lub telefonicznie. Przepraszamy za utrudnienia.',
    ],

];

<?php
declare(strict_types=1);

return [
    'telegram' => [
        'name' => 'Telegram Stars',
        'icon' => 'star',
        'description' => 'Оплата цифровых товаров в Telegram. Валюта счёта — XTR.',
        'website' => 'https://telegram.org/',
        'docs' => 'https://core.telegram.org/bots/payments-stars',
        'settings' => ['SOFTLINE_TELEGRAM_BOT_TOKEN' => 'Токен бота'],
    ],
    'heleket' => [
        'name' => 'Heleket',
        'icon' => 'wallet',
        'description' => 'Приём криптовалюты через платёжную страницу Heleket.',
        'website' => 'https://heleket.hk/',
        'docs' => 'https://doc.heleket.money/general/getting-api-keys',
        'settings' => [
            'SOFTLINE_HELEKET_MERCHANT_ID' => 'UUID мерчанта',
            'SOFTLINE_HELEKET_PAYMENT_KEY' => 'Платёжный API-ключ',
        ],
    ],
    '2328' => [
        'name' => '2328.io',
        'icon' => 'wallet',
        'description' => 'Приём криптовалюты через платёжную страницу 2328.io.',
        'website' => 'https://2328.io/',
        'docs' => 'https://2328.io/api/general',
        'settings' => [
            'SOFTLINE_2328_PROJECT_UUID' => 'UUID проекта',
            'SOFTLINE_2328_API_KEY' => 'Платёжный API-ключ',
        ],
    ],
];

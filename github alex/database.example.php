<?php
declare(strict_types=1);

// Скопируйте файл как database.php на уровень выше папки сайта.
return [
    'dsn' => 'pgsql:host=127.0.0.1;port=5432;dbname=softline;connect_timeout=5',
    'user' => 'softline_reader',
    'password' => '',
    'admin_setup_key' => '',
];

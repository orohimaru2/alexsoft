<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';

$message = '';
try {
    $envKey = getenv('SOFTLINE_ADMIN_SETUP_KEY');
    $hasEnvKey = $envKey !== false && trim($envKey) !== '';
    $key = $hasEnvKey ? $envKey : (databaseConfig()['admin_setup_key'] ?? '');
    if (!is_string($key) || strlen($key) < 32) {
        error_log($hasEnvKey
            ? 'Softline admin setup: SOFTLINE_ADMIN_SETUP_KEY is shorter than 32 bytes.'
            : 'Softline admin setup: no usable environment key; check admin_setup_key in database.php one level above the site root.');
        http_response_code(404);
        page('Первичная настройка недоступна',
            '<p>Задайте ключ длиной не менее 32 символов в переменной SOFTLINE_ADMIN_SETUP_KEY '
            . 'или в поле admin_setup_key файла database.php. Затем обновите страницу.</p>');
        exit;
    }
    $db = database();
    if ($db->query("SELECT id FROM softline.accounts WHERE role = 'admin'")->fetchColumn() !== false) {
        http_response_code(409);
        page('Первичная настройка завершена', '<p>Администратор уже создан. <a href="account.php">Войти</a></p>');
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        if (!hash_equals($key, post('setup_key'))) {
            http_response_code(403);
            $message = '<p role="alert">Неверный ключ настройки.</p>';
        } else {
            [$email, $password] = credentials();
            if (!createAccount($db, $email, $password, 'admin')) {
                throw new DomainException('Аккаунт не создан. Администратор уже существует или адрес занят.');
            }
            redirect('account.php?created=1');
        }
    }
} catch (DomainException $error) {
    http_response_code(422);
    $message = '<p role="alert">' . e($error->getMessage()) . '</p>';
} catch (Throwable $error) {
    unavailable($error);
    exit;
}

page('Регистрация первого администратора', $message . '<form method="post" action="admin-setup.php">'
    . csrfField() . accountFields('new-password')
    . '<label>Ключ первичной настройки<input type="password" name="setup_key" required autocomplete="off"></label>'
    . '<p>Используйте пароль длиной от 12 до 72 байт.</p><button>Создать администратора</button></form>');

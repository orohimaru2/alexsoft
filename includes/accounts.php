<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('softline_session');
session_set_cookie_params([
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

const ROLES = ['user' => 'Пользователь', 'client' => 'Клиент', 'admin' => 'Администратор'];

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post(string $field): string
{
    return is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
}

function csrfField(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function checkCsrf(): void
{
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], post('csrf'))) {
        http_response_code(403);
        page('Запрос отклонён', '<p>Откройте форму заново и повторите действие.</p>');
        exit;
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function credentials(): array
{
    $email = strtolower(trim(post('email')));
    $password = post('password');
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new DomainException('Укажите действующий адрес электронной почты.');
    }
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new DomainException('Пароль должен занимать от 12 до 72 байт.');
    }
    return [$email, $password];
}

function createAccount(PDO $db, string $email, string $password, string $role): bool
{
    $query = $db->prepare(
        'INSERT INTO softline.accounts (email, password_hash, role)
         VALUES (:email, :hash, :role) ON CONFLICT DO NOTHING RETURNING id'
    );
    $query->execute(['email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'role' => $role]);
    return $query->fetchColumn() !== false;
}

function currentAccount(PDO $db): ?array
{
    if (!isset($_SESSION['account_id'])) {
        return null;
    }
    $query = $db->prepare('SELECT id, email, role, provider FROM softline.accounts WHERE id = :id');
    $query->execute(['id' => $_SESSION['account_id']]);
    return $query->fetch() ?: null;
}

function accountFields(string $autocomplete): string
{
    return '<label>Электронная почта<input type="email" name="email" maxlength="254" autocomplete="email" required></label>'
        . '<label>Пароль<input type="password" name="password" autocomplete="' . e($autocomplete) . '" required></label>';
}

function page(string $title, string $body): void
{
    $title = e($title);
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title
        . ' — Softline Studio</title><link rel="stylesheet" href="accounts.css"></head><body><main>'
        . '<nav><a href="index.html">Каталог</a><a href="account.php">Личный кабинет</a></nav>'
        . '<h1>' . $title . '</h1>' . $body . '</main></body></html>';
}

function unavailable(Throwable $error): void
{
    $code = $error instanceof PDOException
        ? (string) ($error->errorInfo[0] ?? $error->getCode())
        : '';
    $sqlState = preg_match('/^[0-9A-Z]{5}$/D', $code) ? ', SQLSTATE ' . $code : '';
    error_log('Softline accounts unavailable (' . $error::class . $sqlState . ').');
    http_response_code(503);
    page('Раздел временно недоступен', '<p>Попробуйте позже.</p>');
}

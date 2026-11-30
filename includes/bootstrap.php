<?php
declare(strict_types=1);

const DB_HOST = '127.0.0.1';
const DB_PORT = '5432';
const DB_NAME = 'softhub';
const DB_USER = 'postgres';
const DB_PASS = 'softhub_local';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('softhub');
    session_start();
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $pdo = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=%s;connect_timeout=2', DB_HOST, DB_PORT, DB_NAME),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    return $pdo;
}

function csrfToken(): string
{
    if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrfOk(): bool
{
    $sent = $_POST['csrf'] ?? '';

    return is_string($sent) && isset($_SESSION['csrf']) && is_string($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function safeNext(?string $next): string
{
    if (!is_string($next)) {
        return 'account.php';
    }
    if (preg_match('#^(account|checkout|index|manage|admin)\.php$#', $next) !== 1) {
        return 'account.php';
    }

    return $next;
}

function currentUser(bool $refresh = false): ?array
{
    static $loaded = false;
    static $user = null;
    if ($refresh) {
        $loaded = false;
        $user = null;
    }
    if ($loaded) {
        return $user;
    }
    $loaded = true;

    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
        return null;
    }

    try {
        $stmt = db()->prepare('SELECT id, email, name, role, created_at FROM users WHERE id = :id');
        $stmt->execute(['id' => (int) $id]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if (!$row) {
        unset($_SESSION['user_id']);
        return null;
    }

    $user = $row;

    return $user;
}

function isAdmin(?array $user = null): bool
{
    $user ??= currentUser();

    return is_array($user) && ($user['role'] ?? '') === 'admin';
}

function loginUser(int $id): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    currentUser(true);
}

function normalizeEmail(string $email): string
{
    return function_exists('mb_strtolower') ? mb_strtolower(trim($email), 'UTF-8') : strtolower(trim($email));
}

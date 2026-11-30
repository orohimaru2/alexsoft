<?php
declare(strict_types=1);

const PAY2328_PROJECT = '';
const PAY2328_KEY = '';
const PAY2328_PUBLIC_URL = '';

function payStore(bool $refresh = false): array
{
    static $cache = null;
    if ($refresh) {
        $cache = null;
    }
    if (is_array($cache)) {
        return $cache;
    }

    $envProject = getenv('PAY2328_PROJECT');
    $envKey = getenv('PAY2328_KEY');
    $envPublic = getenv('PAY2328_PUBLIC_URL');
    $store = [
        'public_url' => rtrim(is_string($envPublic) && $envPublic !== '' ? $envPublic : PAY2328_PUBLIC_URL, '/'),
        'crypto_enabled' => '1',
        'telegram_enabled' => '1',
        'stars_enabled' => '0',
        'pay2328_project' => is_string($envProject) && $envProject !== '' ? $envProject : PAY2328_PROJECT,
        'pay2328_key' => is_string($envKey) && $envKey !== '' ? $envKey : PAY2328_KEY,
        'stars_bot_token' => '',
        'stars_rub' => '2',
        'stars_secret' => '',
    ];
    try {
        if (function_exists('db')) {
            foreach (db()->query('SELECT name, value FROM settings')->fetchAll() as $row) {
                $name = (string) $row['name'];
                if (array_key_exists($name, $store) && (string) $row['value'] !== '') {
                    $store[$name] = (string) $row['value'];
                }
            }
        }
    } catch (Throwable $e) {
        // Таблицы settings может ещё не быть: остаются значения по умолчанию.
    }
    if (is_string($envProject) && $envProject !== '') {
        $store['pay2328_project'] = $envProject;
    }
    if (is_string($envKey) && $envKey !== '') {
        $store['pay2328_key'] = $envKey;
    }
    if (is_string($envPublic) && $envPublic !== '') {
        $store['public_url'] = rtrim($envPublic, '/');
    }
    $cache = $store;

    return $store;
}

function paySettings(): array
{
    $store = payStore();

    return [
        'project' => $store['pay2328_project'],
        'key' => $store['pay2328_key'],
        'public' => rtrim($store['public_url'], '/'),
    ];
}

function paySave(array $pairs): void
{
    $allowed = array_fill_keys(array_keys(payStore()), true);
    $stmt = db()->prepare(
        'INSERT INTO settings (name, value, updated_at)
         VALUES (:name, :value, now())
         ON CONFLICT (name) DO UPDATE SET value = EXCLUDED.value, updated_at = now()'
    );
    foreach ($pairs as $name => $value) {
        if (!isset($allowed[$name])) {
            continue;
        }
        $text = trim((string) $value);
        if (strlen($text) > 500) {
            throw new RuntimeException('Слишком длинное значение.');
        }
        $stmt->execute(['name' => $name, 'value' => $text]);
    }
}

function payHttpsReady(string $url): bool
{
    return preg_match('#^https://#', $url) === 1;
}

function payChannelReady(string $channel): bool
{
    $store = payStore();
    if ($channel === 'stars') {
        return $store['stars_enabled'] === '1'
            && $store['stars_bot_token'] !== ''
            && payHttpsReady($store['public_url']);
    }
    if (!in_array($channel, ['crypto', 'telegram'], true)) {
        return false;
    }
    $flag = $channel === 'telegram' ? 'telegram_enabled' : 'crypto_enabled';

    return $store[$flag] === '1'
        && $store['pay2328_project'] !== ''
        && $store['pay2328_key'] !== ''
        && payHttpsReady($store['public_url']);
}

function payReady(): bool
{
    return payChannelReady('crypto') || payChannelReady('telegram');
}

function payChannelError(string $channel): string
{
    $store = payStore();
    if ($channel === 'stars') {
        if ($store['stars_enabled'] !== '1') {
            return 'Оплата звёздами выключена в настройках.';
        }

        return 'Звёзды не настроены. В админке укажите токен бота и публичный HTTPS-адрес.';
    }
    $flag = $channel === 'telegram' ? 'telegram_enabled' : 'crypto_enabled';
    if ($store[$flag] !== '1') {
        return 'Этот способ выключен в настройках оплаты.';
    }

    return 'Крипта не настроена. В админке откройте раздел «Крипта» и укажите проект 2328, API-ключ и публичный HTTPS-адрес.';
}

function paySign(string $json, string $key): string
{
    return hash_hmac('sha256', base64_encode($json), $key);
}

function payRequest(string $path, array $body): array
{
    $settings = paySettings();
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Не удалось собрать запрос к 2328.');
    }

    $handle = curl_init('https://api.2328.io/api' . $path);
    if ($handle === false) {
        throw new RuntimeException('На сервере нет cURL.');
    }
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'User-Agent: SoftHub/1.0 (+https://2328.io)',
            'project: ' . $settings['project'],
            'sign: ' . paySign($json, $settings['key']),
        ],
    ]);
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    if (!is_string($raw) || $raw === '') {
        throw new RuntimeException('2328 не ответил.');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('2328 вернул непонятный ответ.');
    }
    if ($status >= 400 || (isset($decoded['state']) && (int) $decoded['state'] !== 0)) {
        $message = '2328 отклонил счёт.';
        if (isset($decoded['message']) && is_string($decoded['message'])) {
            $message = $decoded['message'];
        }
        throw new RuntimeException($message);
    }

    return is_array($decoded['result'] ?? null) ? $decoded['result'] : $decoded;
}

function payWebhookValid(array $payload): bool
{
    $settings = paySettings();
    $received = $payload['sign'] ?? '';
    if (!is_string($received) || $received === '' || $settings['key'] === '') {
        return false;
    }
    unset($payload['sign']);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }

    return hash_equals(paySign($json, $settings['key']), $received);
}

function payLicenseKey(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $last = strlen($alphabet) - 1;
    $parts = [];
    for ($part = 0; $part < 3; $part++) {
        $chunk = '';
        for ($i = 0; $i < 4; $i++) {
            $chunk .= $alphabet[random_int(0, $last)];
        }
        $parts[] = $chunk;
    }

    return 'SH-' . implode('-', $parts);
}

function payIssue(PDO $pdo, int $orderId, string $paymentStatus): void
{
    if (!in_array($paymentStatus, ['paid', 'overpaid'], true)) {
        return;
    }

    $pdo->beginTransaction();
    $order = $pdo->prepare('SELECT id, status FROM orders WHERE id = :id FOR UPDATE');
    $order->execute(['id' => $orderId]);
    $row = $order->fetch();
    if (!$row) {
        $pdo->rollBack();
        return;
    }
    if ($row['status'] === 'issued') {
        $pdo->prepare("UPDATE payments SET status = :status, paid_at = COALESCE(paid_at, now()) WHERE order_id = :id")
            ->execute(['status' => $paymentStatus, 'id' => $orderId]);
        $pdo->commit();
        return;
    }
    if ($row['status'] !== 'pending') {
        $pdo->rollBack();
        return;
    }

    $items = $pdo->prepare(
        'SELECT id, quantity FROM order_items WHERE order_id = :id ORDER BY id'
    );
    $items->execute(['id' => $orderId]);
    $key = $pdo->prepare('INSERT INTO licenses (order_item_id, key_code) VALUES (:item_id, :key_code)');
    foreach ($items->fetchAll() as $item) {
        $qty = (int) $item['quantity'];
        for ($n = 0; $n < $qty; $n++) {
            $key->execute(['item_id' => (int) $item['id'], 'key_code' => payLicenseKey()]);
        }
    }
    $pdo->prepare("UPDATE orders SET status = 'issued' WHERE id = :id")->execute(['id' => $orderId]);
    $pdo->prepare("UPDATE payments SET status = :status, paid_at = now() WHERE order_id = :id")
        ->execute(['status' => $paymentStatus, 'id' => $orderId]);
    $pdo->commit();
    try {
        require_once __DIR__ . '/mail.php';
        mailOrder($pdo, $orderId);
    } catch (Throwable $e) {
        // Ключ уже выдан. Сбой почты не отменяет заказ.
    }
}

function payOpenInvoice(PDO $pdo, int $orderId, string $publicId, string $amount, string $description): array
{
    $existing = $pdo->prepare('SELECT uuid, pay_url, tg_url, status FROM payments WHERE order_id = :id');
    $existing->execute(['id' => $orderId]);
    $payment = $existing->fetch();
    if ($payment && is_string($payment['uuid']) && $payment['uuid'] !== '') {
        return $payment;
    }

    $public = paySettings()['public'];
    $result = payRequest('/v1/payment', [
        'amount' => $amount,
        'currency' => 'RUB',
        'order_id' => $publicId,
        'description' => $description,
        'url_callback' => $public . '/pay-callback.php',
        'url_return' => $public . '/pay.php?order=' . rawurlencode($publicId),
        'ttl_seconds' => 3600,
    ]);
    $pdo->prepare(
        'UPDATE payments
         SET uuid = :uuid, pay_url = :pay_url, tg_url = :tg_url, status = :status
         WHERE order_id = :id'
    )->execute([
        'uuid' => (($result['uuid'] ?? '') !== '') ? (string) $result['uuid'] : null,
        'pay_url' => (string) ($result['url'] ?? ''),
        'tg_url' => (string) ($result['tg_deeplink'] ?? ''),
        'status' => (string) ($result['payment_status'] ?? 'check'),
        'id' => $orderId,
    ]);

    return [
        'uuid' => (string) ($result['uuid'] ?? ''),
        'pay_url' => (string) ($result['url'] ?? ''),
        'tg_url' => (string) ($result['tg_deeplink'] ?? ''),
        'status' => (string) ($result['payment_status'] ?? 'check'),
    ];
}

function payHttps(?string $url): string
{
    return is_string($url) && preg_match('#^https://#', $url) === 1 ? $url : '';
}

function payRefresh(PDO $pdo, int $orderId, string $publicId): string
{
    $result = payRequest('/v1/payment/info', ['order_id' => $publicId]);
    $status = (string) ($result['payment_status'] ?? '');
    $pdo->prepare(
        'UPDATE payments
         SET status = :status,
             uuid = CASE WHEN uuid IS NULL OR uuid = \'\' THEN :uuid ELSE uuid END,
             pay_url = CASE WHEN pay_url IS NULL OR pay_url = \'\' THEN :pay_url ELSE pay_url END,
             tg_url = CASE WHEN tg_url IS NULL OR tg_url = \'\' THEN :tg_url ELSE tg_url END
         WHERE order_id = :id'
    )->execute([
        'status' => $status !== '' ? $status : 'check',
        'uuid' => (($result['uuid'] ?? '') !== '') ? (string) $result['uuid'] : null,
        'pay_url' => (string) ($result['url'] ?? ''),
        'tg_url' => (string) ($result['tg_deeplink'] ?? ''),
        'id' => $orderId,
    ]);
    payIssue($pdo, $orderId, $status);

    return $status;
}

function payStarsCount(float $rubles): int
{
    $rate = (float) payStore()['stars_rub'];
    if ($rate <= 0) {
        $rate = 2.0;
    }

    return max(1, (int) ceil($rubles / $rate));
}

function payTelegram(string $method, array $body): array
{
    $token = payStore()['stars_bot_token'];
    if (preg_match('/^\d+:[A-Za-z0-9_-]+$/', $token) !== 1) {
        throw new RuntimeException('Токен бота для звёзд выглядит неверно.');
    }
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('Не удалось собрать запрос к Telegram.');
    }
    $handle = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    if ($handle === false) {
        throw new RuntimeException('На сервере нет cURL.');
    }
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: SoftHub/1.0'],
    ]);
    $raw = curl_exec($handle);
    curl_close($handle);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($decoded) || empty($decoded['ok'])) {
        $message = 'Telegram отклонил запрос.';
        if (is_array($decoded) && isset($decoded['description']) && is_string($decoded['description'])) {
            $message = $decoded['description'];
        }
        throw new RuntimeException($message);
    }

    return $decoded;
}

function payStarsOpen(PDO $pdo, int $orderId, string $publicId, float $rubles, string $description): string
{
    $existing = $pdo->prepare("SELECT provider, pay_url FROM payments WHERE order_id = :id");
    $existing->execute(['id' => $orderId]);
    $payment = $existing->fetch();
    if ($payment && $payment['provider'] === 'stars' && payHttps($payment['pay_url'] ?? '') !== '') {
        return (string) $payment['pay_url'];
    }
    if (strlen($description) > 250 || $description === '') {
        $description = 'Лицензия SoftHub';
    }
    $stars = payStarsCount($rubles);
    $result = payTelegram('createInvoiceLink', [
        'title' => 'SoftHub',
        'description' => $description,
        'payload' => $publicId,
        'currency' => 'XTR',
        'prices' => [['label' => 'Лицензия', 'amount' => $stars]],
    ]);
    $link = (string) ($result['result'] ?? '');
    if (payHttps($link) === '') {
        throw new RuntimeException('Telegram не вернул ссылку на счёт в звёздах.');
    }
    $pdo->prepare(
        "UPDATE payments SET provider = 'stars', pay_url = :pay_url, status = 'check' WHERE order_id = :id"
    )->execute(['pay_url' => $link, 'id' => $orderId]);

    return $link;
}

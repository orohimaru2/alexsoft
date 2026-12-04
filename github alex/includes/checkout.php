<?php
declare(strict_types=1);

require_once __DIR__ . '/payment-settings.php';

const CHECKOUT_GATEWAYS = [
    'heleket' => ['Heleket', 'SOFTLINE_HELEKET_MERCHANT_ID', 'SOFTLINE_HELEKET_PAYMENT_KEY'],
    '2328' => ['2328.io', 'SOFTLINE_2328_PROJECT_UUID', 'SOFTLINE_2328_API_KEY'],
];

function checkoutBase(): string
{
    $base = rtrim((string) getenv('SOFTLINE_CHECKOUT_URL'), '/');
    $url = parse_url($base);
    return ($url['scheme'] ?? '') === 'https' && isset($url['host'])
        && !isset($url['user']) && !isset($url['pass']) && !isset($url['query']) && !isset($url['fragment'])
        ? $base : '';
}

function productFile(string $id): ?string
{
    $directory = (string) getenv('SOFTLINE_DOWNLOAD_DIR');
    $root = $directory !== '' && str_starts_with($directory, '/') ? realpath($directory) : false;
    $publicRoot = realpath(dirname(__DIR__));
    if (!$root || !$publicRoot || $root === $publicRoot || str_starts_with($root, $publicRoot . DIRECTORY_SEPARATOR)
        || !preg_match('/^[a-z0-9-]+$/D', $id)) {
        return null;
    }
    $path = realpath($root . '/' . $id . '.zip');
    return $path && dirname($path) === $root && is_file($path) && is_readable($path) ? $path : null;
}

function checkoutOrder(PDO $db, string $id): ?array
{
    if (!preg_match('/^[0-9a-f]{32}$/D', $id)) {
        return null;
    }
    $query = $db->prepare('SELECT * FROM softline.orders WHERE id = :id');
    $query->execute(['id' => $id]);
    return $query->fetch() ?: null;
}

function checkoutCredentials(PDO $db, string $gateway): ?array
{
    [, $idName, $keyName] = CHECKOUT_GATEWAYS[$gateway];
    $id = readPaymentSetting($db, $idName);
    $key = readPaymentSetting($db, $keyName);
    return preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $id) && $key !== '' ? [$id, $key] : null;
}

function checkoutMoney(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

function gatewayRequest(PDO $db, string $gateway, array $data, bool $info = false): array
{
    $credentials = checkoutCredentials($db, $gateway);
    if (!$credentials) {
        throw new RuntimeException('Payment gateway is not configured.');
    }
    [$id, $key] = $credentials;
    $body = json_encode($data, JSON_THROW_ON_ERROR);
    $encoded = base64_encode($body);
    $heleket = $gateway === 'heleket';
    $base = $heleket ? 'https://api.heleket.hk' : 'https://api.2328.io/api';
    $curl = curl_init($base . '/v1/payment' . ($info ? '/info' : ''));
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            $heleket ? 'merchant: ' . $id : 'project: ' . $id,
            'sign: ' . ($heleket ? md5($encoded . $key) : hash_hmac('sha256', $encoded, $key)),
        ],
        CURLOPT_USERAGENT => 'Softline Studio Checkout/1.0',
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $result = is_string($response) && $status >= 200 && $status < 300 ? json_decode($response, true) : null;
    if (!is_array($result['result'] ?? null)) {
        error_log('Softline checkout: gateway request failed for ' . $gateway . ' (HTTP ' . $status . ').');
        throw new RuntimeException('Payment gateway request failed.');
    }
    return $result['result'];
}

function verifyInvoice(array $invoice, array $order): bool
{
    $amount = $invoice['amount'] ?? '';
    return ($invoice['order_id'] ?? null) === $order['id']
        && ($invoice['currency'] ?? null) === 'USD'
        && is_scalar($amount) && preg_match('/^\d+(?:\.\d{1,2}0*|\.0+)?$/D', (string) $amount)
        && rtrim(rtrim(str_contains((string) $amount, '.') ? (string) $amount : $amount . '.0', '0'), '.')
            === rtrim(rtrim(checkoutMoney((int) $order['total_cents']), '0'), '.');
}

function checkoutInvoice(PDO $db, array $order): string
{
    if ($order['invoice_url']) {
        return $order['invoice_url'];
    }
    $base = checkoutBase();
    $invoice = gatewayRequest($db, $order['gateway'], [
        'amount' => checkoutMoney((int) $order['total_cents']),
        'currency' => 'USD',
        'order_id' => $order['id'],
        'url_return' => $base . '/checkout.php?order=' . $order['id'],
        'url_callback' => $base . '/api/order-payment.php?order=' . $order['id'] . '&token=' . $order['callback_token'],
    ]);
    $url = $invoice['url'] ?? '';
    $host = parse_url($url, PHP_URL_HOST);
    $hosts = $order['gateway'] === 'heleket'
        ? ['pay.heleket.hk', 'new-pay.heleket.hk', 'pay.heleket.com', 'new-pay.heleket.com']
        : ['2328.io', 'pay.2328.io'];
    $uuid = $invoice['uuid'] ?? null;
    if (!verifyInvoice($invoice, $order) || !is_string($uuid) || $uuid === ''
        || parse_url($url, PHP_URL_SCHEME) !== 'https' || !in_array($host, $hosts, true)) {
        throw new RuntimeException('Unexpected gateway invoice.');
    }
    $query = $db->prepare('UPDATE softline.orders SET provider_id = :provider, invoice_url = :url WHERE id = :id');
    $query->execute(['provider' => $uuid, 'url' => $url, 'id' => $order['id']]);
    return $url;
}

function refreshCheckoutPayment(PDO $db, array $order): void
{
    if ($order['paid_at'] || !$order['provider_id']) {
        return;
    }
    $invoice = gatewayRequest($db, $order['gateway'], ['uuid' => $order['provider_id']], true);
    $statuses = $order['gateway'] === 'heleket' ? ['paid', 'paid_over'] : ['paid', 'overpaid'];
    if (!in_array($invoice['payment_status'] ?? $invoice['status'] ?? null, $statuses, true)) {
        return;
    }
    if (($invoice['uuid'] ?? null) !== $order['provider_id'] || !verifyInvoice($invoice, $order)) {
        throw new RuntimeException('Confirmed invoice does not match order.');
    }
    $db->beginTransaction();
    try {
        $query = $db->prepare("UPDATE softline.orders SET paid_at = now(), access_until = now() + interval '1 year'
                               WHERE id = :id AND paid_at IS NULL");
        $query->execute(['id' => $order['id']]);
        $query = $db->prepare("UPDATE softline.accounts SET role = 'client' WHERE id = :id AND role = 'user'");
        $query->execute(['id' => $order['account_id']]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

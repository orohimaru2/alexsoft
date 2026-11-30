<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/pay.php';

$secret = payStore()['stars_secret'];
$given = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if ($secret === '' || !is_string($given) || !hash_equals($secret, $given)) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'bad secret';
    exit;
}

$raw = file_get_contents('php://input');
$update = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($update)) {
    http_response_code(422);
    echo 'bad json';
    exit;
}

try {
    if (isset($update['pre_checkout_query']) && is_array($update['pre_checkout_query'])) {
        $query = $update['pre_checkout_query'];
        $payload = trim((string) ($query['invoice_payload'] ?? ''));
        $found = false;
        if (preg_match('/^[0-9a-f-]{36}$/i', $payload) === 1) {
            $stmt = db()->prepare(
                "SELECT o.id
                 FROM orders o
                 JOIN payments p ON p.order_id = o.id
                 WHERE o.public_id::text = :public_id AND o.status = 'pending' AND p.provider = 'stars'"
            );
            $stmt->execute(['public_id' => $payload]);
            $found = (bool) $stmt->fetch();
        }
        $answer = [
            'pre_checkout_query_id' => (string) ($query['id'] ?? ''),
            'ok' => $found,
        ];
        if (!$found) {
            $answer['error_message'] = 'Заказ не найден.';
        }
        payTelegram('answerPreCheckoutQuery', $answer);
        echo 'ok';
        exit;
    }

    $payment = $update['message']['successful_payment'] ?? null;
    if (!is_array($payment) || ($payment['currency'] ?? '') !== 'XTR') {
        echo 'ok';
        exit;
    }
    $payload = trim((string) ($payment['invoice_payload'] ?? ''));
    $stmt = db()->prepare(
        "SELECT o.id
         FROM orders o
         JOIN payments p ON p.order_id = o.id
         WHERE o.public_id::text = :public_id AND p.provider = 'stars'"
    );
    $stmt->execute(['public_id' => $payload]);
    $orderId = $stmt->fetchColumn();
    if ($orderId) {
        $charge = trim((string) ($payment['telegram_payment_charge_id'] ?? ''));
        if ($charge !== '') {
            db()->prepare('UPDATE payments SET uuid = :uuid WHERE order_id = :id AND (uuid IS NULL OR uuid = \'\')')
                ->execute(['uuid' => $charge, 'id' => (int) $orderId]);
        }
        payIssue(db(), (int) $orderId, 'paid');
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'error';
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo 'ok';

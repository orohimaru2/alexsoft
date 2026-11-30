<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/pay.php';

$raw = file_get_contents('php://input');
$payload = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($payload) || !payWebhookValid($payload)) {
    http_response_code(401);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'bad sign';
    exit;
}

$orderRef = trim((string) ($payload['order_id'] ?? ''));
$uuid = trim((string) ($payload['uuid'] ?? ''));
$status = trim((string) ($payload['payment_status'] ?? ''));
if ($orderRef === '' && $uuid === '') {
    http_response_code(422);
    echo 'no order';
    exit;
}

try {
    $pdo = db();
    if ($uuid !== '') {
        $find = $pdo->prepare(
            'SELECT order_id FROM payments WHERE order_ref = :order_ref OR uuid = :uuid LIMIT 1'
        );
        $find->execute(['order_ref' => $orderRef, 'uuid' => $uuid]);
    } else {
        $find = $pdo->prepare('SELECT order_id FROM payments WHERE order_ref = :order_ref LIMIT 1');
        $find->execute(['order_ref' => $orderRef]);
    }
    $payment = $find->fetch();
    if (!$payment) {
        http_response_code(404);
        echo 'unknown';
        exit;
    }
    $orderId = (int) $payment['order_id'];
    if ($status !== '') {
        $pdo->prepare(
            'UPDATE payments
             SET status = :status,
                 uuid = COALESCE(NULLIF(:uuid, \'\'), uuid)
             WHERE order_id = :id'
        )->execute(['status' => $status, 'uuid' => $uuid, 'id' => $orderId]);
    }
    payIssue($pdo, $orderId, $status);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'error';
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo 'ok';

<?php
declare(strict_types=1);

require __DIR__ . '/../includes/database.php';
require __DIR__ . '/../includes/checkout.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$id = $_GET['order'] ?? '';
$token = $_GET['token'] ?? '';
if (!is_string($id) || !is_string($token) || !preg_match('/^[0-9a-f]{32}$/D', $id)
    || !preg_match('/^[0-9a-f]{32}$/D', $token)) {
    http_response_code(404);
    exit;
}

try {
    $db = database();
    $order = checkoutOrder($db, $id);
    if (!$order || !hash_equals($order['callback_token'], $token)) {
        http_response_code(404);
        exit;
    }
    if (!$order['provider_id']) {
        http_response_code(503);
        exit;
    }
    refreshCheckoutPayment($db, $order);
    echo 'OK';
} catch (Throwable $failure) {
    error_log('Softline checkout: payment notification failed (' . $failure::class . ').');
    http_response_code(503);
}

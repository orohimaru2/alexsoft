<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/checkout.php';

try {
    $db = database();
    $account = currentAccount($db);
    $id = $_GET['order'] ?? '';
    $product = $_GET['item'] ?? '';
    $order = $account && is_string($id) ? checkoutOrder($db, $id) : null;
    if ($order && (string) $order['account_id'] === (string) $account['id']
        && $order['kind'] === 'purchase' && $order['paid_at']
        && strtotime($order['access_until']) > time() && is_string($product)) {
        $items = json_decode($order['items'], true, 512, JSON_THROW_ON_ERROR);
        $position = array_search($product, array_column($items, 'id'), true);
        if ($position !== false && ($file = productFile($product, $items[$position]['download_key'] ?? null))) {
            $handle = fopen($file, 'rb');
            if ($handle !== false) {
                session_write_close();
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $product . '.zip"');
                fpassthru($handle);
                fclose($handle);
                exit;
            }
        }
    }
    http_response_code(404);
    page('Файл недоступен', '<p><a href="checkout.php">Мои заказы</a></p>');
} catch (Throwable $failure) {
    unavailable($failure);
}

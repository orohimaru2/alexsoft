<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/product-files.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

try {
    $db = database();
    $products = $db->query(
        'SELECT id, title, category, summary, description, price_usd, version, platforms,
                jsonb_array_length(images) AS image_count, download_key
         FROM softline.catalog_products WHERE published ORDER BY sort_order, id'
    )->fetchAll();

    foreach ($products as &$product) {
        $product['available'] = productFile($product['id'], $product['download_key']) !== null;
        unset($product['download_key']);
    }
    unset($product);
    echo json_encode($products, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    error_log('Softline catalogue database unavailable (' . $error::class . ').');
    http_response_code(503);
    echo '{"error":"Каталог PostgreSQL временно недоступен."}';
}

<?php
declare(strict_types=1);

require __DIR__ . '/../includes/database.php';
require __DIR__ . '/../includes/site-settings.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
try {
    echo json_encode(['name' => siteName(database())], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable) {
    http_response_code(503);
    echo '{}';
}

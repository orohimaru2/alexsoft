<?php
declare(strict_types=1);

require __DIR__ . '/../includes/database.php';
require __DIR__ . '/../includes/product-files.php';

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");

$id = $_GET['id'] ?? '';
$index = $_GET['n'] ?? '0';
if (is_string($id) && preg_match('/^[a-z0-9-]{1,80}$/D', $id)
    && is_string($index) && preg_match('/^[0-4]$/D', $index)) {
    try {
        $query = database()->prepare('SELECT images FROM softline.catalog_products WHERE id = :id AND published');
        $query->execute(['id' => $id]);
        $images = json_decode((string) $query->fetchColumn(), true);
        $name = $images[(int) $index] ?? '';
        $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $type = $types[pathinfo($name, PATHINFO_EXTENSION)] ?? null;
        if ($type && ($file = privateProductFile($name)) !== null) {
            header('Content-Type: ' . $type);
            header('Cache-Control: public, max-age=300');
            readfile($file);
            exit;
        }
    } catch (Throwable $error) {
        error_log('Softline catalogue image unavailable.');
        http_response_code(503);
        exit;
    }
}
http_response_code(404);

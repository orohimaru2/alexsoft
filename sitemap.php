<?php
declare(strict_types=1);

require __DIR__ . '/includes/database.php';
require __DIR__ . '/includes/site-seo.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache');
try {
    $url = loadSiteSeo(database())['canonical'];
} catch (Throwable) {
    http_response_code(503);
    exit;
}
if ($url === '') {
    http_response_code(404);
    exit;
}
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>'
    . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url></urlset>';

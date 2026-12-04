<?php
declare(strict_types=1);

require __DIR__ . '/includes/database.php';
require __DIR__ . '/includes/site-seo.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache');

try {
    $seo = loadSiteSeo(database());
} catch (Throwable) {
    $seo = siteSeo([], 'Softline Studio');
}

$template = file_get_contents(__DIR__ . '/index.html');
if ($template === false) {
    http_response_code(503);
    exit;
}
$template = preg_replace_callback(
    '~<!-- seo:start -->.*?<!-- seo:end -->~s',
    static fn (): string => renderSeoHead($seo),
    $template,
    1
);
echo str_replace(
    ['data-site-name>Softline Studio<', '<html lang="ru">'],
    ['data-site-name>' . seoEscape($seo['name']) . '<', '<html lang="ru" data-server-seo>'],
    $template
);

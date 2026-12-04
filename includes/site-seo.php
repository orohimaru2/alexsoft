<?php
declare(strict_types=1);

require_once __DIR__ . '/site-settings.php';

const SITE_SEO_FIELDS = [
    'SITE_SEO_TITLE' => ['Заголовок страницы', 120, 'Пустое поле использует название сайта и тип страницы.'],
    'SITE_SEO_DESCRIPTION' => ['Метаописание', 320, 'Кратко опишите каталог и программы, которые в нём представлены.'],
    'SITE_SEO_CANONICAL' => ['Канонический URL', 500, 'Полный HTTPS-адрес публичной главной страницы.'],
    'SITE_SEO_IMAGE' => ['Изображение для соцсетей', 500, 'Полный HTTPS-адрес изображения для предпросмотра ссылки.'],
];

function seoEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function seoUrl(string $value): bool
{
    $url = parse_url($value);
    return filter_var($value, FILTER_VALIDATE_URL) !== false && ($url['scheme'] ?? '') === 'https'
        && isset($url['host']) && !isset($url['user']) && !isset($url['pass']) && !isset($url['fragment']);
}

function siteSeo(array $settings, string $name): array
{
    $canonical = $settings['SITE_SEO_CANONICAL'] ?? '';
    $image = $settings['SITE_SEO_IMAGE'] ?? '';
    return [
        'name' => $name,
        'title' => ($settings['SITE_SEO_TITLE'] ?? '') ?: $name . ' — каталог программ для Windows, macOS и Linux',
        'description' => ($settings['SITE_SEO_DESCRIPTION'] ?? '') ?: 'Каталог программ для разработки, графики, работы с файлами, диагностики сети и цифровой безопасности.',
        'canonical' => seoUrl($canonical) ? $canonical : '',
        'image' => seoUrl($image) ? $image : '',
    ];
}

function loadSiteSeo(PDO $db): array
{
    $settings = [];
    foreach (SITE_SEO_FIELDS as $field => $metadata) {
        $settings[$field] = readPaymentSetting($db, $field);
    }
    return siteSeo($settings, siteName($db));
}

function renderSeoHead(array $seo): string
{
    $tags = [
        '<title>' . seoEscape($seo['title']) . '</title>',
        '<meta name="description" content="' . seoEscape($seo['description']) . '">',
        '<meta property="og:type" content="website">',
    ];
    foreach (['site_name' => 'name', 'title' => 'title', 'description' => 'description',
        'url' => 'canonical', 'image' => 'image'] as $property => $field) {
        if ($seo[$field] !== '') {
            $tags[] = '<meta property="og:' . $property . '" content="' . seoEscape($seo[$field]) . '">';
        }
    }
    if ($seo['canonical'] !== '') {
        $tags[] = '<link rel="canonical" href="' . seoEscape($seo['canonical']) . '">';
    }
    return implode("\n", $tags);
}

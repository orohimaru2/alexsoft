<?php
declare(strict_types=1);

/**
 * Главная SoftHub.
 * Читает каталог из PostgreSQL 18. Если база недоступна, показывает те же данные из резерва.
 * Установщики PHP и PostgreSQL этот файл не запускает.
 * Каталог: таблицы categories, products и plans в базе softhub.
 */

require __DIR__ . '/includes/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function hexColor(string $value, string $fallback = '#8b7cff'): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : $fallback;
}

function iconKey(string $icon): string
{
    $icon = str_replace("\u{FE0F}", '', trim($icon));
    $map = [
        'palette' => 'palette',
        'code' => 'code',
        'chart' => 'chart',
        'video' => 'video',
        'music' => 'music',
        'shield' => 'shield',
        'cube' => 'cube',
        'cloud' => 'cloud',
        'bot' => 'bot',
        'camera' => 'camera',
        'checks' => 'checks',
        'database' => 'database',
        'spark' => 'spark',
        '🎨' => 'palette',
        '💻' => 'code',
        '📊' => 'chart',
        '🎬' => 'video',
        '🎵' => 'music',
        '🛡' => 'shield',
        '🧊' => 'cube',
        '📸' => 'camera',
        '✍' => 'bot',
        '☁' => 'cloud',
        '🗄' => 'database',
        '✅' => 'checks',
    ];

    return $map[$icon] ?? 'box';
}

function accentPair(string $accent): array
{
    $pairs = [
        'violet' => ['#8b5cf6', '#c084fc'],
        'blue' => ['#3b82f6', '#22d3ee'],
        'amber' => ['#f59e0b', '#fb7185'],
        'rose' => ['#ec4899', '#fb7185'],
        'green' => ['#10b981', '#84cc16'],
        'cyan' => ['#06b6d4', '#3b82f6'],
        'slate' => ['#64748b', '#94a3b8'],
    ];

    return $pairs[$accent] ?? ['#8b7cff', '#3ee0c5'];
}

function categoryAccent(string $slug): string
{
    $accents = [
        'design' => '#c084fc',
        'dev' => '#60a5fa',
        'business' => '#34d399',
        'video' => '#fb923c',
        'audio' => '#f472b6',
        'security' => '#a78bfa',
        'utility' => '#34d399',
        'photo' => '#fb7185',
    ];

    return $accents[$slug] ?? '#8b7cff';
}

function money(float $amount): string
{
    $decimals = abs($amount - round($amount)) < 0.001 ? 0 : 2;

    return number_format($amount, $decimals, ',', ' ') . ' ₽';
}

function ratingLabel(float $rating): string
{
    return number_format($rating, 1, ',', ' ');
}

function plainCount(int $count): string
{
    return number_format($count, 0, ',', ' ');
}

function icon(string $name, int $size = 22): string
{
    static $paths = [
        'spark' => '<path d="M12 2.2 13.8 8.2 20 10l-6.2 1.8L12 17.8 10.2 11.8 4 10l6.2-1.8Z"/><path d="M18 14.5 18.6 16.4 19.6 17l-1 .6L18 19.5l-.6-1.9-1-.6 1-.6Z"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18h1.4a2.2 2.2 0 0 0 0-4.4h-1a1.6 1.6 0 0 1 0-3.2h.5A7 7 0 0 0 12 3Z"/><path d="M7.5 10.2h.01M10 7.2h.01M13.2 7h.01M7.2 13.6h.01"/>',
        'code' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M13 5l-2 14"/>',
        'chart' => '<path d="M4 19V5M4 19h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
        'video' => '<rect x="3.5" y="6" width="11" height="12" rx="2"/><path d="m14.5 10.5 6-3v9l-6-3Z"/>',
        'music' => '<path d="M9 18.5a2.5 2.5 0 1 1-2-2.45V6l12-2v9.2"/><path d="M19 15.5a2.5 2.5 0 1 1-2-2.45"/>',
        'shield' => '<path d="M12 3 20 6v6c0 4.8-3.2 7.6-8 9-4.8-1.4-8-4.2-8-9V6Z"/>',
        'cube' => '<path d="M12 3 20 7.5v9L12 21 4 16.5v-9Z"/><path d="M12 12 20 7.5M12 12v9M12 12 4 7.5"/>',
        'cloud' => '<path d="M7 18h10a4 4 0 0 0 .3-8 5.5 5.5 0 0 0-10.6 1.6A3.4 3.4 0 0 0 7 18Z"/>',
        'bot' => '<path d="M12 8V4M9 4h6"/><rect x="5" y="8" width="14" height="11" rx="3"/><path d="M9 13.5h.01M15 13.5h.01"/>',
        'camera' => '<path d="M4 8h3.2L9 6h6l1.8 2H20v10H4Z"/><circle cx="12" cy="13" r="3"/>',
        'checks' => '<path d="m9 7 2 2 4-4M9 14l2 2 4-4M4 8h2M4 15h2"/>',
        'database' => '<ellipse cx="12" cy="6" rx="7" ry="2.6"/><path d="M5 6v6c0 1.5 3.1 2.6 7 2.6s7-1.1 7-2.6V6"/><path d="M5 12v6c0 1.5 3.1 2.6 7 2.6s7-1.1 7-2.6v-6"/>',
        'zap' => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/>',
        'lock' => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
        'gem' => '<path d="M12 21 3 9l5-5h8l5 5-9 12Z"/><path d="M3 9h18M8.5 4 7 9l5 12 5-12-1.5-5"/>',
        'headset' => '<path d="M4 13a8 8 0 0 1 16 0"/><path d="M4 13v3a2 2 0 0 0 2 2h2v-7H6a2 2 0 0 0-2 2ZM20 13v3a2 2 0 0 1-2 2h-2v-7h2a2 2 0 0 1 2 2Z"/>',
        'refresh' => '<path d="M20 12a8 8 0 1 1-2.2-5.5"/><path d="M20 4v5h-5"/>',
        'rocket' => '<path d="M14 15s.6 3.4-2 5c0 0 .2-2.8 1.2-4.2"/><path d="M5 15c1.5-4 5-8 9.5-10.2C18 3.2 21 3 21 3s-.2 3-1.8 6.5C17 14 13 17.5 9 19l-4 .5L5 15Z"/><path d="M9 15H5.5A6 6 0 0 1 9 10"/><circle cx="14.5" cy="9.5" r="1"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
        'bag' => '<path d="M6.5 8h11l-.8 12H7.3Z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>',
        'user' => '<circle cx="12" cy="8" r="3.2"/><path d="M5 19.2a7 7 0 0 1 14 0"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'check' => '<path d="m5 12 5 5L20 7"/>',
        'box' => '<path d="M4 8.5 12 4l8 4.5v7L12 20l-8-4.5Z"/><path d="M12 12 20 8.5M12 12v8M12 12 4 8.5"/>',
    ];

    $body = $paths[$name] ?? $paths['box'];

    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function stars(float $rating): string
{
    $html = '<span class="stars" aria-label="Оценка ' . h(ratingLabel($rating)) . ' из 5">';
    $path = 'M12 2.7 14.5 8.2 20.5 8.8 16 12.8 17.3 18.7 12 15.7 6.7 18.7 8 12.8 3.5 8.8 9.5 8.2Z';

    for ($i = 1; $i <= 5; $i++) {
        $class = $rating >= ($i - 0.25) ? ' class="on"' : '';
        $html .= '<svg' . $class . ' viewBox="0 0 24 24" aria-hidden="true"><path d="' . $path . '"/></svg>';
    }

    return $html . '</span>';
}

function seedCatalog(): array
{
    return [
        'categories' => [
            ['slug' => 'design', 'name' => 'Дизайн', 'icon' => 'palette', 'accent' => '#c084fc'],
            ['slug' => 'dev', 'name' => 'Разработка', 'icon' => 'code', 'accent' => '#60a5fa'],
            ['slug' => 'business', 'name' => 'Бизнес', 'icon' => 'chart', 'accent' => '#34d399'],
            ['slug' => 'video', 'name' => 'Видео', 'icon' => 'video', 'accent' => '#fb923c'],
            ['slug' => 'audio', 'name' => 'Аудио', 'icon' => 'music', 'accent' => '#f472b6'],
            ['slug' => 'security', 'name' => 'Безопасность', 'icon' => 'shield', 'accent' => '#a78bfa'],
        ],
        'apps' => [
            ['name' => 'PixelForge Pro', 'developer' => 'Creative Labs', 'description' => 'Редактор растровой и векторной графики для коммерческих макетов', 'icon' => 'palette', 'category' => 'design', 'category_name' => 'Дизайн', 'color_a' => '#8b5cf6', 'color_b' => '#ec4899', 'rating' => 4.9, 'reviews' => 2847, 'price' => 4990, 'old_price' => 8990, 'tag' => 'hot'],
            ['name' => 'CodeMaster IDE', 'developer' => 'DevTools Inc', 'description' => 'Среда разработки с подсказками, отладчиком и проектами на несколько репозиториев', 'icon' => 'code', 'category' => 'dev', 'category_name' => 'Разработка', 'color_a' => '#3b82f6', 'color_b' => '#06b6d4', 'rating' => 4.8, 'reviews' => 5120, 'price' => 6990, 'old_price' => null, 'tag' => 'new'],
            ['name' => 'VideoCut Studio', 'developer' => 'MediaPro', 'description' => 'Монтаж, цвет и экспорт видео вплоть до 8K без отдельного рендер-сервера', 'icon' => 'video', 'category' => 'video', 'category_name' => 'Видео', 'color_a' => '#f59e0b', 'color_b' => '#ef4444', 'rating' => 4.7, 'reviews' => 1893, 'price' => 3990, 'old_price' => 5990, 'tag' => 'sale'],
            ['name' => 'SoundWave DAW', 'developer' => 'AudioTech', 'description' => 'Аудиостудия для записи, сведения и выпуска треков', 'icon' => 'music', 'category' => 'audio', 'category_name' => 'Аудио', 'color_a' => '#ec4899', 'color_b' => '#f43f5e', 'rating' => 4.9, 'reviews' => 3241, 'price' => 7990, 'old_price' => null, 'tag' => 'hot'],
            ['name' => 'DataViz Analytics', 'developer' => 'BizSoft', 'description' => 'Дашборды и отчёты по продажам, складу и маркетингу', 'icon' => 'chart', 'category' => 'business', 'category_name' => 'Бизнес', 'color_a' => '#10b981', 'color_b' => '#84cc16', 'rating' => 4.6, 'reviews' => 982, 'price' => 2990, 'old_price' => 4990, 'tag' => 'sale'],
            ['name' => 'SecureVault Pro', 'developer' => 'CyberShield', 'description' => 'Шифрование дисков и менеджер секретов для команды', 'icon' => 'shield', 'category' => 'security', 'category_name' => 'Безопасность', 'color_a' => '#6366f1', 'color_b' => '#8b5cf6', 'rating' => 4.8, 'reviews' => 1547, 'price' => 1990, 'old_price' => null, 'tag' => 'new'],
            ['name' => '3DBuilder Max', 'developer' => 'RenderLab', 'description' => 'Моделирование, свет и рендер для упаковки, интерьеров и сцен', 'icon' => 'cube', 'category' => 'design', 'category_name' => 'Дизайн', 'color_a' => '#06b6d4', 'color_b' => '#3b82f6', 'rating' => 4.9, 'reviews' => 4210, 'price' => 9990, 'old_price' => 14990, 'tag' => 'hot'],
            ['name' => 'CloudSync Pro', 'developer' => 'NetWorks', 'description' => 'Общее облако, версии файлов и доступ по ролям', 'icon' => 'cloud', 'category' => 'business', 'category_name' => 'Бизнес', 'color_a' => '#0ea5e9', 'color_b' => '#6366f1', 'rating' => 4.7, 'reviews' => 2103, 'price' => 990, 'old_price' => null, 'tag' => null],
            ['name' => 'AI Writer Pro', 'developer' => 'NeuralSoft', 'description' => 'Черновики текстов, правок и описаний продуктов на русском и английском', 'icon' => 'bot', 'category' => 'dev', 'category_name' => 'Разработка', 'color_a' => '#a855f7', 'color_b' => '#ec4899', 'rating' => 4.8, 'reviews' => 6782, 'price' => 2490, 'old_price' => 3990, 'tag' => 'hot'],
            ['name' => 'PhotoMaster AI', 'developer' => 'VisionLabs', 'description' => 'Ретушь, маски и пакетная обработка фотографий', 'icon' => 'camera', 'category' => 'design', 'category_name' => 'Дизайн', 'color_a' => '#f43f5e', 'color_b' => '#f59e0b', 'rating' => 4.9, 'reviews' => 3891, 'price' => 3490, 'old_price' => null, 'tag' => 'new'],
            ['name' => 'TaskFlow Manager', 'developer' => 'ProductiveCo', 'description' => 'Доски задач, сроки и загрузка команды в одном окне', 'icon' => 'checks', 'category' => 'business', 'category_name' => 'Бизнес', 'color_a' => '#10b981', 'color_b' => '#06b6d4', 'rating' => 4.6, 'reviews' => 1245, 'price' => 1490, 'old_price' => 2490, 'tag' => 'sale'],
            ['name' => 'DatabasePro SQL', 'developer' => 'DataSystems', 'description' => 'Клиент PostgreSQL: схема, запросы и план выполнения', 'icon' => 'database', 'category' => 'dev', 'category_name' => 'Разработка', 'color_a' => '#64748b', 'color_b' => '#94a3b8', 'rating' => 4.7, 'reviews' => 876, 'price' => 5990, 'old_price' => null, 'tag' => null],
        ],
    ];
}

function normalizeApp(array $row): array
{
    $tag = $row['tag'] ?? null;
    if (!in_array($tag, ['hot', 'new', 'sale'], true)) {
        $tag = null;
    }

    $old = $row['old_price'];
    $oldPrice = ($old === null || $old === '') ? null : (float) $old;
    $price = (float) $row['price'];
    if ($oldPrice !== null && $oldPrice <= $price) {
        $oldPrice = null;
    }

    return [
        'name' => (string) $row['name'],
        'developer' => (string) $row['developer'],
        'description' => (string) $row['description'],
        'icon' => (string) $row['icon'],
        'category' => (string) $row['category'],
        'category_name' => (string) ($row['category_name'] ?? ''),
        'color_a' => hexColor((string) $row['color_a']),
        'color_b' => hexColor((string) $row['color_b']),
        'rating' => (float) $row['rating'],
        'reviews' => (int) $row['reviews'],
        'price' => $price,
        'old_price' => $oldPrice,
        'tag' => $tag,
    ];
}

function withCounts(array $categories, array $apps): array
{
    $counts = [];
    foreach ($apps as $app) {
        $slug = $app['category'];
        $counts[$slug] = ($counts[$slug] ?? 0) + 1;
    }

    foreach ($categories as &$category) {
        $category['accent'] = hexColor((string) $category['accent']);
        $category['app_count'] = $counts[$category['slug']] ?? 0;
    }
    unset($category);

    return $categories;
}

$seed = seedCatalog();
$categories = $seed['categories'];
$apps = array_map('normalizeApp', $seed['apps']);
$source = 'seed';
$notice = null;
$pgVersion = null;
$pgMajor = null;
$pdo = null;

try {
    $pdo = new PDO(
        sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;connect_timeout=2',
            DB_HOST,
            DB_PORT,
            DB_NAME
        ),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $pgVersion = (string) $pdo->query('SHOW server_version')->fetchColumn();
    if (preg_match('/^(\d+)/', $pgVersion, $versionMatch) === 1) {
        $pgMajor = (int) $versionMatch[1];
    }

    $categoryRows = $pdo->query(
        'SELECT slug, name, icon
         FROM categories
         ORDER BY sort_order, name'
    )->fetchAll();

    $appRows = $pdo->query(
        'SELECT p.name, p.developer, p.summary AS description, p.icon,
                c.slug AS category, c.name AS category_name,
                p.accent, p.rating, p.review_count AS reviews,
                pl.price, pl.old_price, p.tag
         FROM products p
         JOIN categories c ON c.id = p.category_id
         LEFT JOIN LATERAL (
             SELECT price, old_price
             FROM plans
             WHERE product_id = p.id
             ORDER BY is_default DESC, price
             LIMIT 1
         ) pl ON true
         ORDER BY p.rating DESC, p.review_count DESC, p.name'
    )->fetchAll();

    if ($categoryRows) {
        $categories = array_map(static function (array $row): array {
            return [
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'icon' => iconKey((string) $row['icon']),
                'accent' => categoryAccent((string) $row['slug']),
            ];
        }, $categoryRows);
        $apps = array_map(static function (array $row): array {
            [$colorA, $colorB] = accentPair((string) $row['accent']);
            $row['icon'] = iconKey((string) $row['icon']);
            $row['color_a'] = $colorA;
            $row['color_b'] = $colorB;
            $row['price'] = $row['price'] ?? 0;

            return normalizeApp($row);
        }, $appRows);
        $source = 'postgres';
        if ($pgMajor !== null && $pgMajor < 18) {
            $notice = 'old';
        }
    } else {
        $notice = 'schema';
    }
} catch (Throwable $e) {
    $message = $e->getMessage();
    if ($pdo instanceof PDO) {
        $notice = 'schema';
    } elseif (stripos($message, 'could not find driver') !== false) {
        $notice = 'driver';
    } else {
        $notice = 'offline';
    }
}

usort($apps, static function (array $a, array $b): int {
    return [$b['rating'], $b['reviews'], $a['name']] <=> [$a['rating'], $a['reviews'], $b['name']];
});

$categories = withCounts($categories, $apps);
$featured = $apps[0] ?? null;
$appCount = count($apps);
$reviewCount = 0;
$ratingSum = 0.0;
foreach ($apps as $app) {
    $reviewCount += $app['reviews'];
    $ratingSum += $app['rating'];
}
$avgRating = $appCount > 0 ? $ratingSum / $appCount : 0.0;

$tagLabels = [
    'hot' => 'Хит',
    'new' => 'Новинка',
    'sale' => 'Скидка',
];

$features = [
    ['icon' => 'zap', 'title' => 'Мгновенная доставка', 'text' => 'Ключ и ссылка на дистрибутив приходят сразу после оплаты, в почту и в кабинет.'],
    ['icon' => 'lock', 'title' => 'Официальные лицензии', 'text' => 'Ключи идут от издателей. Активация не слетает на следующем обновлении.'],
    ['icon' => 'gem', 'title' => 'Цены ниже полки', 'text' => 'Скидки держатся на карточках: старая цена остаётся рядом, пока акция жива.'],
    ['icon' => 'headset', 'title' => 'Поддержка 24/7', 'text' => 'Поможем поставить софт и активировать лицензию, в том числе ночью и в выходные.'],
    ['icon' => 'refresh', 'title' => 'Возврат 30 дней', 'text' => 'Если программа не подошла, деньги возвращаются в течение месяца.'],
    ['icon' => 'rocket', 'title' => 'Обновления в комплекте', 'text' => 'Год обновлений уже входит в лицензию, отдельно продлевать не нужно.'],
];

$notices = [
    'offline' => 'PostgreSQL не отвечает на ' . DB_HOST . ':' . DB_PORT . '. На экране резервный каталог. Логин и пароль — в начале index.php.',
    'driver' => 'В PHP нет расширения pdo_pgsql, поэтому база не прочитана. На экране резервный каталог.',
    'schema' => 'Соединение с PostgreSQL есть, но каталог categories и products не прочитался.',
    'old' => 'Сервер ответил версией ' . ($pgVersion ?? 'ниже 18') . '. Схема рассчитана на PostgreSQL 18: в ней ключи строятся через uuidv7().',
];

$pillLabel = $source === 'postgres'
    ? 'PostgreSQL ' . (string) ($pgMajor ?? '')
    : 'PostgreSQL 18';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#070814">
<title>SoftHub — Премиум софт для профессионалов</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%236d5ef5'/%3E%3Cpath d='M16 6.5 18.2 13 25 15l-6.8 2L16 23.5 13.8 17 7 15l6.8-2Z' fill='white'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Unbounded:wght@500;700&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #070814;
    --ink-2: #101322;
    --text: #f5f7fb;
    --muted: #9aa3b8;
    --line: rgba(255, 255, 255, 0.1);
    --violet: #8b7cff;
    --violet-deep: #6d5ef5;
    --mint: #3ee0c5;
    --gold: #f5c16c;
    --danger: #ff8fab;
    --card: rgba(16, 19, 36, 0.72);
    --shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
    --radius: 22px;
  }

  * { box-sizing: border-box; }
  html { scroll-behavior: smooth; }
  body {
    margin: 0;
    min-height: 100vh;
    color: var(--text);
    background: var(--ink);
    font-family: Manrope, "Segoe UI", sans-serif;
    line-height: 1.55;
  }
  body::before,
  body::after {
    content: "";
    position: fixed;
    inset: auto;
    z-index: 0;
    width: 46vw;
    height: 46vw;
    border-radius: 50%;
    filter: blur(40px);
    pointer-events: none;
  }
  body::before {
    top: -12vw;
    left: -8vw;
    background: radial-gradient(circle, rgba(109, 94, 245, 0.45), transparent 68%);
    animation: drift 22s ease-in-out infinite alternate;
  }
  body::after {
    right: -10vw;
    bottom: -14vw;
    background: radial-gradient(circle, rgba(62, 224, 197, 0.22), transparent 70%);
    animation: drift 26s ease-in-out infinite alternate-reverse;
  }
  @keyframes drift {
    from { transform: translate3d(0, 0, 0) scale(1); }
    to { transform: translate3d(4vw, 3vw, 0) scale(1.08); }
  }
  .orb {
    position: fixed;
    z-index: 0;
    width: 28vw;
    height: 28vw;
    right: 18vw;
    top: 8vh;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(255, 107, 154, 0.22), transparent 68%);
    filter: blur(30px);
    pointer-events: none;
    animation: drift 18s ease-in-out infinite alternate;
  }
  .grid-bg {
    position: fixed;
    inset: 0;
    z-index: 0;
    pointer-events: none;
    background-image:
      linear-gradient(rgba(255, 255, 255, 0.035) 1px, transparent 1px),
      linear-gradient(90deg, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
    background-size: 72px 72px;
    mask-image: radial-gradient(ellipse at 50% 20%, #000 20%, transparent 75%);
  }
  .grain {
    position: fixed;
    inset: 0;
    z-index: 0;
    width: 100%;
    height: 100%;
    opacity: 0.18;
    pointer-events: none;
    mix-blend-mode: overlay;
  }
  a { color: inherit; }
  button, input { font: inherit; color: inherit; }
  .wrap {
    width: min(1180px, calc(100% - 40px));
    margin: 0 auto;
  }
  .page { position: relative; z-index: 1; }
  .sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    border: 0;
  }

  .nav {
    position: sticky;
    top: 0;
    z-index: 20;
    backdrop-filter: blur(18px);
    background: rgba(7, 8, 20, 0.72);
    border-bottom: 1px solid var(--line);
  }
  .nav-inner {
    width: min(1180px, calc(100% - 40px));
    margin: 0 auto;
    min-height: 74px;
    display: flex;
    align-items: center;
    gap: 18px;
  }
  .logo {
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    font-family: Unbounded, Manrope, sans-serif;
    font-weight: 700;
    letter-spacing: -0.04em;
  }
  .logo-mark {
    width: 36px;
    height: 36px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    color: white;
    background: linear-gradient(160deg, #b7b0ff, var(--violet-deep) 55%, #3ee0c5);
    box-shadow: 0 8px 24px rgba(109, 94, 245, 0.45);
  }
  .nav-links {
    display: flex;
    gap: 22px;
    list-style: none;
    margin: 0;
    padding: 0;
  }
  .nav-links a {
    text-decoration: none;
    color: var(--muted);
    font-size: 14px;
    font-weight: 600;
  }
  .nav-links a:hover { color: var(--text); }
  .search {
    margin-left: auto;
    width: min(280px, 28vw);
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 12px;
    height: 42px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--line);
    color: var(--muted);
  }
  .search input {
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--text);
  }
  .search input::placeholder { color: #7f8798; }
  .nav-actions { display: flex; align-items: center; gap: 10px; }
  .menu-btn { display: none; }

  .btn {
    border: 0;
    cursor: pointer;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 42px;
    padding: 0 16px;
    border-radius: 12px;
    font-weight: 700;
    font-size: 14px;
    transition: transform 0.2s ease, background 0.2s ease, border-color 0.2s ease;
  }
  .btn:hover { transform: translateY(-1px); }
  .btn-primary {
    color: white;
    background: linear-gradient(180deg, #9d96ff, var(--violet-deep));
    box-shadow: 0 10px 24px rgba(109, 94, 245, 0.35);
  }
  .btn-ghost {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid var(--line);
  }
  .btn-lg { height: 50px; padding: 0 20px; border-radius: 14px; }
  .icon-btn {
    width: 42px;
    padding: 0;
    position: relative;
  }
  .cart-count {
    position: absolute;
    top: -6px;
    right: -6px;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    border-radius: 99px;
    background: var(--mint);
    color: #06231e;
    font-size: 11px;
    line-height: 18px;
    font-weight: 800;
  }
  .cart-count[hidden] { display: none; }
  .db-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 28px;
    padding: 0 10px;
    border-radius: 99px;
    border: 1px solid var(--line);
    color: var(--muted);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.01em;
  }
  .db-pill i {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #6b7280;
  }
  .db-pill.is-on { color: #b7ffe7; border-color: rgba(62, 224, 197, 0.35); }
  .db-pill.is-on i { background: var(--mint); box-shadow: 0 0 10px var(--mint); }

  .notice {
    width: min(1180px, calc(100% - 40px));
    margin: 14px auto 0;
    padding: 12px 14px;
    border-radius: 14px;
    border: 1px solid rgba(245, 193, 108, 0.35);
    background: rgba(245, 193, 108, 0.08);
    color: #f8e2b8;
    font-size: 14px;
  }

  .hero {
    display: grid;
    grid-template-columns: 1.15fr 0.85fr;
    gap: 42px;
    align-items: center;
    padding: 54px 0 18px;
  }
  .eyebrow {
    margin: 0 0 12px;
    color: #c9c4ff;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.16em;
    text-transform: uppercase;
  }
  h1, h2, h3 { font-family: Unbounded, Manrope, sans-serif; letter-spacing: -0.04em; }
  h1 {
    margin: 0 0 16px;
    font-size: clamp(40px, 5vw, 68px);
    line-height: 0.98;
    font-weight: 700;
  }
  h1 span {
    background: linear-gradient(120deg, #c4b5fd 10%, #3ee0c5 55%, #f5c16c);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
  }
  .lede {
    margin: 0 0 26px;
    max-width: 540px;
    color: var(--muted);
    font-size: 18px;
  }
  .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
  .trust {
    display: flex;
    flex-wrap: wrap;
    gap: 14px 18px;
    margin: 0;
    padding: 0;
    list-style: none;
    color: var(--muted);
    font-size: 13px;
    font-weight: 600;
  }
  .trust li { display: flex; align-items: center; gap: 8px; }
  .trust svg { color: var(--mint); }

  .spotlight {
    position: relative;
    padding: 18px;
    border-radius: 28px;
    background:
      radial-gradient(420px 180px at 20% 0%, color-mix(in srgb, var(--a) 45%, transparent), transparent 70%),
      linear-gradient(180deg, rgba(255, 255, 255, 0.06), rgba(255, 255, 255, 0.02));
    border: 1px solid var(--line);
    box-shadow: var(--shadow);
    overflow: hidden;
  }
  .spotlight-kicker {
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: var(--muted);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
  }
  .spotlight-main {
    display: flex;
    gap: 14px;
    align-items: center;
    margin: 18px 0 8px;
  }
  .app-icon, .modal-icon {
    width: 64px;
    height: 64px;
    border-radius: 18px;
    display: grid;
    place-items: center;
    color: white;
    background: linear-gradient(145deg, var(--a), var(--b));
    box-shadow: 0 12px 28px color-mix(in srgb, var(--a) 35%, transparent);
    flex: none;
  }
  .spotlight h2 { margin: 0 0 4px; font-size: 26px; }
  .muted { color: var(--muted); }
  .spotlight p { margin: 10px 0 0; color: #d5dbeb; }
  .spot-meta {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: end;
    margin-top: 18px;
  }
  .price { display: flex; align-items: baseline; gap: 8px; }
  .price strong { font-size: 22px; font-family: Unbounded, Manrope, sans-serif; }
  .price s { color: var(--muted); font-size: 13px; }

  .stats {
    margin: 28px 0 10px;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    border: 1px solid var(--line);
    border-radius: 20px;
    background: rgba(10, 12, 24, 0.7);
    overflow: hidden;
  }
  .stat { padding: 18px 20px; }
  .stat + .stat { border-left: 1px solid var(--line); }
  .stat b {
    display: block;
    font-family: Unbounded, Manrope, sans-serif;
    font-size: 28px;
    letter-spacing: -0.04em;
  }
  .stat span { color: var(--muted); font-size: 13px; }

  section { padding: 64px 0; }
  .section-head {
    display: flex;
    justify-content: space-between;
    gap: 20px;
    align-items: end;
    margin-bottom: 22px;
  }
  .section-head h2 { margin: 0; font-size: clamp(28px, 3vw, 40px); }
  .section-head p { margin: 8px 0 0; color: var(--muted); }
  .result-count { margin: 0; color: var(--muted); font-weight: 700; }

  .chips {
    display: flex;
    gap: 10px;
    overflow-x: auto;
    padding-bottom: 8px;
    margin-bottom: 22px;
  }
  .chip {
    border: 1px solid var(--line);
    background: rgba(255, 255, 255, 0.03);
    color: var(--text);
    border-radius: 999px;
    height: 44px;
    padding: 0 14px 0 8px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    white-space: nowrap;
    font-weight: 700;
  }
  .chip-icon {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: color-mix(in srgb, var(--a, var(--violet)) 22%, transparent);
    color: var(--a, var(--violet));
  }
  .chip em {
    font-style: normal;
    color: var(--muted);
    font-size: 12px;
  }
  .chip.is-active {
    background: var(--text);
    color: #141824;
    border-color: transparent;
  }
  .chip.is-active em,
  .chip.is-active .chip-icon { color: #141824; }
  .chip.is-active .chip-icon { background: rgba(20, 24, 36, 0.08); }

  .gallery {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
  }
  .card {
    display: flex;
    flex-direction: column;
    gap: 14px;
    padding: 16px;
    border-radius: var(--radius);
    background: var(--card);
    border: 1px solid var(--line);
    min-height: 250px;
    cursor: pointer;
    transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
  }
  .card[hidden] { display: none !important; }
  .card:hover {
    transform: translateY(-4px);
    border-color: color-mix(in srgb, var(--a) 55%, white 10%);
    box-shadow: var(--shadow);
  }
  .card-top, .card-bottom, .modal-top { display: flex; gap: 12px; align-items: flex-start; }
  .card h3 { margin: 2px 0 2px; font-size: 16px; }
  .card .app-icon { width: 52px; height: 52px; border-radius: 16px; }
  .dev, .desc { margin: 0; color: var(--muted); font-size: 13px; }
  .desc { flex: 1; }
  .tag {
    margin-left: auto;
    padding: 4px 8px;
    border-radius: 99px;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.04em;
    text-transform: uppercase;
  }
  .tag-hot { color: #ffb4cb; background: rgba(255, 143, 171, 0.12); }
  .tag-new { color: #b6ffe8; background: rgba(62, 224, 197, 0.12); }
  .tag-sale { color: #f8e2b8; background: rgba(245, 193, 108, 0.12); }
  .rating { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; }
  .stars { display: inline-flex; gap: 2px; }
  .stars svg { width: 14px; height: 14px; fill: #2a3148; }
  .stars svg.on { fill: var(--gold); }
  .card-bottom {
    align-items: center;
    justify-content: space-between;
    margin-top: auto;
    padding-top: 12px;
    border-top: 1px solid var(--line);
  }
  .buy, .more {
    border: 0;
    cursor: pointer;
    border-radius: 11px;
    font-weight: 800;
  }
  .buy {
    height: 36px;
    padding: 0 12px;
    color: white;
    background: linear-gradient(180deg, color-mix(in srgb, var(--a) 75%, white 15%), var(--b));
  }
  .empty {
    grid-column: 1 / -1;
    padding: 40px 16px;
    text-align: center;
    color: var(--muted);
    border: 1px dashed var(--line);
    border-radius: var(--radius);
  }

  .bento {
    display: grid;
    grid-template-columns: 1.3fr 1fr 1fr;
    gap: 14px;
  }
  .feature {
    padding: 22px;
    border-radius: var(--radius);
    border: 1px solid var(--line);
    background: rgba(16, 19, 36, 0.65);
  }
  .feature:first-child {
    grid-row: span 2;
    background:
      radial-gradient(320px 180px at 0% 0%, rgba(109, 94, 245, 0.35), transparent 70%),
      rgba(16, 19, 36, 0.8);
  }
  .feature-icon {
    width: 46px;
    height: 46px;
    border-radius: 14px;
    display: grid;
    place-items: center;
    margin-bottom: 16px;
    color: #d9d6ff;
    background: rgba(139, 124, 255, 0.14);
    border: 1px solid rgba(139, 124, 255, 0.28);
  }
  .feature h3 { margin: 0 0 8px; font-size: 18px; }
  .feature p { margin: 0; color: var(--muted); }

  .cta {
    padding: 28px;
    border-radius: 30px;
    text-align: center;
    border: 1px solid rgba(139, 124, 255, 0.35);
    background:
      radial-gradient(500px 180px at 50% 0%, rgba(139, 124, 255, 0.28), transparent 70%),
      linear-gradient(180deg, rgba(255, 255, 255, 0.04), rgba(255, 255, 255, 0.02));
  }
  .cta h2 { margin: 0 0 8px; font-size: clamp(28px, 4vw, 42px); }
  .cta p { margin: 0 auto 18px; max-width: 520px; color: var(--muted); }
  .cta .hero-actions { justify-content: center; }

  footer { padding: 28px 0 40px; border-top: 1px solid var(--line); }
  .footer-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr 1fr 1fr;
    gap: 28px;
  }
  .footer-grid h3 {
    margin: 0 0 12px;
    font-size: 13px;
    letter-spacing: 0.12em;
    text-transform: uppercase;
  }
  .footer-grid ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
  .footer-grid a { color: var(--muted); text-decoration: none; font-size: 14px; }
  .footer-grid a:hover { color: var(--text); }
  .legal {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-top: 28px;
    padding-top: 16px;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 13px;
  }

  .cart-pop, .modal {
    border: 1px solid var(--line);
    background: rgba(12, 14, 28, 0.96);
    box-shadow: var(--shadow);
  }
  .cart-wrap { position: relative; }
  .cart-pop {
    position: absolute;
    right: 0;
    top: calc(100% + 10px);
    width: 300px;
    padding: 14px;
    border-radius: 16px;
    z-index: 30;
  }
  .cart-pop[hidden] { display: none; }
  .cart-pop h3 { margin: 0 0 10px; font-size: 16px; }
  .cart-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; max-height: 220px; overflow: auto; }
  .cart-list li { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; }
  .cart-total {
    display: flex;
    justify-content: space-between;
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px solid var(--line);
    font-weight: 800;
  }
  .cart-note { margin: 8px 0 0; color: var(--muted); font-size: 12px; }
  .cart-go { width: 100%; margin-top: 12px; }

  .modal-back {
    position: fixed;
    inset: 0;
    z-index: 40;
    display: grid;
    place-items: center;
    padding: 20px;
    background: rgba(4, 5, 12, 0.72);
  }
  .modal-back[hidden] { display: none; }
  .modal { width: min(560px, 100%); padding: 20px; border-radius: 24px; }
  .modal-top { align-items: center; }
  .modal h3 { margin: 0 0 4px; font-size: 24px; }
  .modal-desc { color: #d5dbeb; }
  .modal-actions { display: flex; justify-content: space-between; gap: 12px; align-items: center; margin-top: 18px; }

  .toast {
    position: fixed;
    left: 50%;
    bottom: 18px;
    transform: translateX(-50%) translateY(20px);
    z-index: 50;
    padding: 12px 16px;
    border-radius: 999px;
    background: #f5f7fb;
    color: #141824;
    font-weight: 800;
    opacity: 0;
    pointer-events: none;
    transition: 0.25s ease;
  }
  .toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

  :focus-visible {
    outline: 2px solid var(--mint);
    outline-offset: 2px;
  }

  @media (max-width: 980px) {
    .hero, .gallery, .bento, .footer-grid, .stats { grid-template-columns: 1fr 1fr; }
    .feature:first-child { grid-row: auto; }
    .search { width: 180px; }
  }
  @media (max-width: 760px) {
    .nav-links, .db-pill, .btn-login, .search { display: none; }
    .menu-btn { display: inline-flex; }
    .search.open {
      display: flex;
      position: absolute;
      left: 16px;
      right: 16px;
      top: 78px;
      width: auto;
      z-index: 3;
      background: #121524;
    }
    .nav-links.open {
      display: flex;
      flex-direction: column;
      position: absolute;
      left: 16px;
      right: 16px;
      top: 132px;
      padding: 14px;
      border-radius: 16px;
      background: rgba(12, 14, 28, 0.97);
      border: 1px solid var(--line);
    }
    .hero, .gallery, .bento, .footer-grid, .stats { grid-template-columns: 1fr; }
    .stat + .stat { border-left: 0; border-top: 1px solid var(--line); }
    .section-head, .legal { flex-direction: column; align-items: flex-start; }
    .wrap, .nav-inner, .notice { width: min(1180px, calc(100% - 28px)); }
  }
  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
      animation: none !important;
      transition: none !important;
    }
  }
</style>
</head>
<body>
<div class="orb" aria-hidden="true"></div>
<div class="grid-bg" aria-hidden="true"></div>
<svg class="grain" aria-hidden="true">
  <filter id="grain">
    <feTurbulence type="fractalNoise" baseFrequency="0.85" numOctaves="4" stitchTiles="stitch"/>
  </filter>
  <rect width="100%" height="100%" filter="url(#grain)"/>
</svg>

<div class="page">
  <?php $viewer = currentUser(); ?>
  <header class="nav">
    <div class="nav-inner">
      <a class="logo" href="#top">
        <span class="logo-mark"><?= icon('spark', 18) ?></span>
        SoftHub
      </a>
      <ul class="nav-links" id="nav-links">
        <li><a href="#catalog">Каталог</a></li>
        <li><a href="#categories">Категории</a></li>
        <li><a href="#features">Преимущества</a></li>
        <li><a href="#support">Поддержка</a></li>
        <li><a href="account.php">Кабинет</a></li>
        <?php if (isAdmin($viewer)): ?><li><a href="admin.php">Админка</a></li><?php endif; ?>
      </ul>
      <label class="search" id="search-box">
        <span class="sr-only">Поиск по каталогу</span>
        <?= icon('search', 18) ?>
        <input id="search" type="search" placeholder="Поиск по каталогу" autocomplete="off">
      </label>
      <div class="nav-actions">
        <span class="db-pill<?= $source === 'postgres' ? ' is-on' : '' ?>" title="<?= $source === 'postgres' ? 'Каталог прочитан из базы softhub' : 'Резервный каталог, база не подключена' ?>">
          <i></i><?= h($pillLabel) ?>
        </span>
        <?php if ($viewer): ?>
          <a class="btn btn-ghost" href="account.php"><?= icon('user', 16) ?><?= h($viewer['name']) ?></a>
        <?php else: ?>
          <a class="btn btn-ghost" href="login.php">Войти</a>
          <a class="btn btn-primary" href="register.php">Регистрация</a>
        <?php endif; ?>
        <div class="cart-wrap">
          <button class="btn btn-ghost icon-btn" id="cart-btn" type="button" aria-expanded="false" aria-controls="cart-pop">
            <span class="sr-only">Корзина</span>
            <?= icon('bag', 18) ?>
            <span class="cart-count" id="cart-count" hidden>0</span>
          </button>
          <div class="cart-pop" id="cart-pop" hidden>
            <h3>Корзина</h3>
            <ul class="cart-list" id="cart-list"></ul>
            <div class="cart-total"><span>Итого</span><strong id="cart-sum">0 ₽</strong></div>
            <button class="btn btn-primary cart-go" id="checkout-btn" type="button">Оформить</button>
            <p class="cart-note">Ключи появятся в кабинете после входа.</p>
          </div>
        </div>
        <button class="btn btn-ghost icon-btn menu-btn" id="menu-btn" type="button" aria-label="Меню" aria-expanded="false">
          <?= icon('menu', 18) ?>
        </button>
      </div>
    </div>
  </header>

  <?php if ($notice !== null && isset($notices[$notice])): ?>
    <div class="notice"><?= h($notices[$notice]) ?></div>
  <?php endif; ?>

  <main id="top">
    <div class="wrap hero">
      <div>
        <p class="eyebrow">Маркетплейс лицензий</p>
        <h1>Премиум софт<br><span>для профессионалов</span></h1>
        <p class="lede"><?= $source === 'postgres'
            ? 'Проверенные программы для дизайна, разработки и бизнеса. Цены, рейтинги и категории на этой странице прочитаны из PostgreSQL.'
            : 'Проверенные программы для дизайна, разработки и бизнеса. Пока база не отвечает, каталог ниже собран из резервных данных.' ?></p>
        <div class="hero-actions">
          <a class="btn btn-primary btn-lg" href="#catalog">Смотреть каталог <?= icon('arrow', 16) ?></a>
          <a class="btn btn-ghost btn-lg" href="#features">Почему SoftHub</a>
        </div>
        <ul class="trust">
          <li><?= icon('lock', 16) ?> Официальные ключи</li>
          <li><?= icon('zap', 16) ?> Доставка сразу</li>
          <li><?= icon('refresh', 16) ?> Возврат 30 дней</li>
        </ul>
      </div>

      <?php if ($featured): ?>
        <aside class="spotlight" style="--a: <?= h($featured['color_a']) ?>; --b: <?= h($featured['color_b']) ?>;">
          <div class="spotlight-kicker">
            <span>Сейчас в топе</span>
            <span><?= h($featured['category_name']) ?></span>
          </div>
          <div class="spotlight-main">
            <div class="app-icon"><?= icon($featured['icon'], 30) ?></div>
            <div>
              <h2><?= h($featured['name']) ?></h2>
              <div class="muted"><?= h($featured['developer']) ?></div>
            </div>
          </div>
          <p><?= h($featured['description']) ?></p>
          <div class="rating">
            <?= stars($featured['rating']) ?>
            <span><?= h(ratingLabel($featured['rating'])) ?></span>
            <span class="muted"><?= h(plainCount($featured['reviews'])) ?> отзывов</span>
          </div>
          <div class="spot-meta">
            <div class="price">
              <strong><?= h(money($featured['price'])) ?></strong>
              <?php if ($featured['old_price']): ?><s><?= h(money($featured['old_price'])) ?></s><?php endif; ?>
            </div>
            <button
              class="btn btn-primary buy"
              type="button"
              data-name="<?= h($featured['name']) ?>"
              data-price="<?= h(number_format($featured['price'], 2, '.', '')) ?>"
            >В корзину</button>
          </div>
        </aside>
      <?php endif; ?>
    </div>

    <div class="wrap">
      <div class="stats">
        <div class="stat"><b><?= h(plainCount($appCount)) ?></b><span>приложений в каталоге</span></div>
        <div class="stat"><b><?= h(plainCount($reviewCount)) ?></b><span>отзывов покупателей</span></div>
        <div class="stat"><b><?= h(ratingLabel($avgRating)) ?></b><span>средняя оценка</span></div>
        <div class="stat"><b>24/7</b><span>поддержка активации</span></div>
      </div>
    </div>

    <section id="categories">
      <div class="wrap">
        <div class="section-head">
          <div>
            <p class="eyebrow">Категории</p>
            <h2>Куда смотреть</h2>
            <p>Фильтр сразу сужает карточки ниже. Счётчик берётся из каталога.</p>
          </div>
        </div>
        <div class="chips" id="chips">
          <button class="chip is-active" type="button" data-category="all">
            <span class="chip-icon" style="--a: #8b7cff"><?= icon('spark', 15) ?></span>
            <span>Все</span>
            <em><?= h((string) $appCount) ?></em>
          </button>
          <?php foreach ($categories as $category): ?>
            <button class="chip" type="button" data-category="<?= h($category['slug']) ?>">
              <span class="chip-icon" style="--a: <?= h($category['accent']) ?>"><?= icon((string) $category['icon'], 15) ?></span>
              <span><?= h($category['name']) ?></span>
              <em><?= h((string) $category['app_count']) ?></em>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <section id="catalog">
      <div class="wrap">
        <div class="section-head">
          <div>
            <p class="eyebrow">Каталог</p>
            <h2>Популярные приложения</h2>
          </div>
          <p class="result-count" id="result-count"></p>
        </div>
        <div class="gallery" id="gallery">
          <?php foreach ($apps as $app): ?>
            <?php
              $searchBlob = $app['name'] . ' ' . $app['developer'] . ' ' . $app['description'] . ' ' . $app['category_name'];
            ?>
            <article
              class="card"
              tabindex="0"
              style="--a: <?= h($app['color_a']) ?>; --b: <?= h($app['color_b']) ?>;"
              data-category="<?= h($app['category']) ?>"
              data-search="<?= h($searchBlob) ?>"
              data-name="<?= h($app['name']) ?>"
              data-developer="<?= h($app['developer']) ?>"
              data-description="<?= h($app['description']) ?>"
              data-category-name="<?= h($app['category_name']) ?>"
              data-rating="<?= h(ratingLabel($app['rating'])) ?>"
              data-reviews="<?= h(plainCount($app['reviews'])) ?>"
              data-price="<?= h(number_format($app['price'], 2, '.', '')) ?>"
              data-price-label="<?= h(money($app['price'])) ?>"
              data-old-label="<?= $app['old_price'] ? h(money($app['old_price'])) : '' ?>"
            >
              <div class="card-top">
                <div class="app-icon"><?= icon($app['icon'], 26) ?></div>
                <div>
                  <h3><?= h($app['name']) ?></h3>
                  <p class="dev"><?= h($app['developer']) ?></p>
                </div>
                <?php if ($app['tag']): ?>
                  <span class="tag tag-<?= h($app['tag']) ?>"><?= h($tagLabels[$app['tag']]) ?></span>
                <?php endif; ?>
              </div>
              <p class="desc"><?= h($app['description']) ?></p>
              <div class="rating">
                <?= stars($app['rating']) ?>
                <span><?= h(ratingLabel($app['rating'])) ?></span>
                <span class="muted"><?= h(plainCount($app['reviews'])) ?></span>
              </div>
              <div class="card-bottom">
                <div class="price">
                  <strong><?= h(money($app['price'])) ?></strong>
                  <?php if ($app['old_price']): ?><s><?= h(money($app['old_price'])) ?></s><?php endif; ?>
                </div>
                <button class="buy" type="button" data-name="<?= h($app['name']) ?>" data-price="<?= h(number_format($app['price'], 2, '.', '')) ?>">Купить</button>
              </div>
            </article>
          <?php endforeach; ?>
          <div class="empty" id="empty" hidden>Ничего не нашлось. Смените категорию или запрос.</div>
        </div>
      </div>
    </section>

    <section id="features">
      <div class="wrap">
        <div class="section-head">
          <div>
            <p class="eyebrow">Преимущества</p>
            <h2>Покупка без лишней возни</h2>
          </div>
        </div>
        <div class="bento">
          <?php foreach ($features as $feature): ?>
            <article class="feature">
              <div class="feature-icon"><?= icon($feature['icon'], 22) ?></div>
              <h3><?= h($feature['title']) ?></h3>
              <p><?= h($feature['text']) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <div class="wrap">
      <div class="cta">
        <h2>Соберите набор под задачу</h2>
        <p>Откройте каталог, отфильтруйте категорию и положите лицензии в корзину этой вкладки.</p>
        <div class="hero-actions">
          <a class="btn btn-primary btn-lg" href="#catalog">Выбрать софт <?= icon('arrow', 16) ?></a>
          <a class="btn btn-ghost btn-lg" href="#support">Написать в поддержку</a>
        </div>
      </div>
    </div>
  </main>

  <footer id="support">
    <div class="wrap footer-grid">
      <div>
        <a class="logo" href="#top"><span class="logo-mark"><?= icon('spark', 18) ?></span> SoftHub</a>
        <p class="muted">Витрина лицензий. Каталог читается из PostgreSQL 18, база <b>softhub</b>.</p>
      </div>
      <div>
        <h3>Каталог</h3>
        <ul>
          <?php foreach ($categories as $category): ?>
            <li><a href="#catalog" data-jump="<?= h($category['slug']) ?>"><?= h($category['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div>
        <h3>Компания</h3>
        <ul>
          <li><a href="#features">О сервисе</a></li>
          <li><a href="#catalog">Приложения</a></li>
          <li><a href="#support">Контакты</a></li>
        </ul>
      </div>
      <div>
        <h3>Поддержка</h3>
        <ul>
          <li><a href="mailto:help@softhub.local">help@softhub.local</a></li>
          <li><a href="#features">Возврат 30 дней</a></li>
          <li><a href="#top">Наверх</a></li>
        </ul>
      </div>
    </div>
    <div class="wrap legal">
      <span>© <?= date('Y') ?> SoftHub</span>
      <span><?= $source === 'postgres' ? 'Данные из PostgreSQL' : 'Резервный каталог' ?></span>
    </div>
  </footer>
</div>

<div class="modal-back" id="modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="modal-top">
      <div class="modal-icon" id="modal-icon"></div>
      <div>
        <h3 id="modal-title"></h3>
        <div class="muted" id="modal-dev"></div>
      </div>
      <button class="btn btn-ghost icon-btn" id="modal-close" type="button" aria-label="Закрыть"><?= icon('x', 18) ?></button>
    </div>
    <p class="modal-desc" id="modal-desc"></p>
    <div class="rating" id="modal-rating"></div>
    <div class="modal-actions">
      <div class="price"><strong id="modal-price"></strong><s id="modal-old"></s></div>
      <button class="btn btn-primary buy" id="modal-buy" type="button">В корзину</button>
    </div>
  </div>
</div>
<div class="toast" id="toast" role="status"></div>

<script>
  const cards = Array.from(document.querySelectorAll('.card'));
  const chips = Array.from(document.querySelectorAll('.chip'));
  const search = document.getElementById('search');
  const empty = document.getElementById('empty');
  const resultCount = document.getElementById('result-count');
  const cart = [];
  let category = 'all';
  try {
    const savedCart = JSON.parse(sessionStorage.getItem('softhub-cart') || '[]');
    if (Array.isArray(savedCart)) {
      savedCart.forEach((row) => {
        if (row && typeof row.name === 'string') {
          cart.push({ name: row.name, price: Number(row.price) || 0, qty: Math.max(1, Math.min(10, Number(row.qty) || 1)) });
        }
      });
    }
  } catch (error) {}

  function persistCart() {
    sessionStorage.setItem('softhub-cart', JSON.stringify(cart));
  }

  const money = (value) => new Intl.NumberFormat('ru-RU').format(Math.round(value)) + ' ₽';

  function noun(count) {
    const mod10 = count % 10;
    const mod100 = count % 100;
    if (mod10 === 1 && mod100 !== 11) return 'приложение';
    if (mod10 >= 2 && mod10 <= 4 && (mod100 < 12 || mod100 > 14)) return 'приложения';
    return 'приложений';
  }

  function applyFilter() {
    const query = search.value.trim().toLowerCase();
    let visible = 0;
    cards.forEach((card) => {
      const haystack = (card.dataset.search || '').toLowerCase();
      const categoryOk = category === 'all' || card.dataset.category === category;
      const show = categoryOk && haystack.includes(query);
      card.hidden = !show;
      if (show) visible += 1;
    });
    empty.hidden = visible !== 0;
    resultCount.textContent = visible + ' ' + noun(visible);
  }

  function setCategory(next) {
    category = next;
    chips.forEach((chip) => chip.classList.toggle('is-active', chip.dataset.category === next));
    applyFilter();
  }

  chips.forEach((chip) => {
    chip.addEventListener('click', () => setCategory(chip.dataset.category));
  });
  search.addEventListener('input', applyFilter);

  document.querySelectorAll('[data-jump]').forEach((link) => {
    link.addEventListener('click', () => setCategory(link.dataset.jump));
  });

  function toast(text) {
    const node = document.getElementById('toast');
    node.textContent = text;
    node.classList.add('show');
    clearTimeout(toast._t);
    toast._t = setTimeout(() => node.classList.remove('show'), 1600);
  }

  function renderCart() {
    const list = document.getElementById('cart-list');
    const count = document.getElementById('cart-count');
    const sumNode = document.getElementById('cart-sum');
    list.replaceChildren();
    if (cart.length === 0) {
      const item = document.createElement('li');
      item.textContent = 'Пока пусто';
      list.appendChild(item);
      count.hidden = true;
      sumNode.textContent = '0 ₽';
      return;
    }
    let qty = 0;
    let sum = 0;
    cart.forEach((row) => {
      qty += row.qty;
      sum += row.price * row.qty;
      const item = document.createElement('li');
      const name = document.createElement('span');
      name.textContent = row.name + ' × ' + row.qty;
      const price = document.createElement('span');
      price.textContent = money(row.price * row.qty);
      item.append(name, price);
      list.appendChild(item);
    });
    count.hidden = false;
    count.textContent = String(qty);
    sumNode.textContent = money(sum);
    persistCart();
  }

  function addToCart(name, price) {
    const row = cart.find((item) => item.name === name);
    if (row) row.qty += 1;
    else cart.push({ name, price, qty: 1 });
    renderCart();
    toast(name + ' в корзине');
  }

  document.addEventListener('click', (event) => {
    const buy = event.target.closest('.buy');
    if (buy) {
      event.stopPropagation();
      addToCart(buy.dataset.name, Number(buy.dataset.price));
      return;
    }
    const toastButton = event.target.closest('[data-toast]');
    if (toastButton) toast(toastButton.dataset.toast);
  });

  document.getElementById('checkout-btn').addEventListener('click', () => {
    if (cart.length === 0) {
      toast('Корзина пуста');
      return;
    }
    persistCart();
    location.href = 'checkout.php';
  });

  const cartPop = document.getElementById('cart-pop');
  const cartBtn = document.getElementById('cart-btn');
  cartBtn.addEventListener('click', () => {
    const open = cartPop.hidden;
    cartPop.hidden = !open;
    cartBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  });
  document.addEventListener('click', (event) => {
    if (!event.target.closest('.cart-wrap')) {
      cartPop.hidden = true;
      cartBtn.setAttribute('aria-expanded', 'false');
    }
  });

  const modal = document.getElementById('modal');
  const modalIcon = document.getElementById('modal-icon');
  function openModal(card) {
    const sourceIcon = card.querySelector('.app-icon');
    const toneA = card.style.getPropertyValue('--a');
    const toneB = card.style.getPropertyValue('--b');
    modalIcon.innerHTML = sourceIcon.innerHTML;
    modal.querySelector('.modal').style.setProperty('--a', toneA);
    modal.querySelector('.modal').style.setProperty('--b', toneB);
    modalIcon.style.setProperty('--a', toneA);
    modalIcon.style.setProperty('--b', toneB);
    document.getElementById('modal-title').textContent = card.dataset.name;
    document.getElementById('modal-dev').textContent = card.dataset.developer + ' · ' + card.dataset.categoryName;
    document.getElementById('modal-desc').textContent = card.dataset.description;
    document.getElementById('modal-rating').textContent = card.dataset.rating + ' · ' + card.dataset.reviews + ' отзывов';
    document.getElementById('modal-price').textContent = card.dataset.priceLabel;
    document.getElementById('modal-old').textContent = card.dataset.oldLabel || '';
    const buy = document.getElementById('modal-buy');
    buy.dataset.name = card.dataset.name;
    buy.dataset.price = card.dataset.price;
    modal.hidden = false;
  }
  function closeModal() { modal.hidden = true; }
  cards.forEach((card) => {
    card.addEventListener('click', (event) => {
      if (event.target.closest('.buy')) return;
      openModal(card);
    });
    card.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') openModal(card);
    });
  });
  document.getElementById('modal-close').addEventListener('click', closeModal);
  modal.addEventListener('click', (event) => {
    if (event.target === modal) closeModal();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeModal();
  });

  const menuBtn = document.getElementById('menu-btn');
  const navLinks = document.getElementById('nav-links');
  menuBtn.addEventListener('click', () => {
    const open = navLinks.classList.toggle('open');
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.getElementById('search-box').classList.toggle('open', open);
  });
  navLinks.addEventListener('click', (event) => {
    if (event.target.closest('a')) {
      navLinks.classList.remove('open');
      document.getElementById('search-box').classList.remove('open');
    }
  });

  renderCart();
  applyFilter();
</script>
</body>
</html>

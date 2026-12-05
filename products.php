<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/product-editor.php';

try {
    if (!isset($_SESSION['account_id'])) {
        redirect('account.php');
    }
    $db = database();
    if ((currentAccount($db)['role'] ?? '') !== 'admin') {
        http_response_code(403);
        page('Доступ закрыт', '<p>Этот раздел доступен администратору.</p>');
        exit;
    }
    $message = '';
    $saved = ($_GET['saved'] ?? '') === '1';
    $editing = isset($_GET['id']);
    $product = [];
    if ($editing) {
        $id = is_string($_GET['id']) ? $_GET['id'] : '';
        $query = $db->prepare('SELECT * FROM softline.catalog_products WHERE id = :id');
        $query->execute(['id' => $id]);
        $product = $query->fetch();
        if (!$product) {
            http_response_code(404);
            page('Товар не найден', '<p><a href="products.php">Каталог</a></p>');
            exit;
        }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (!$_POST && !empty($_SERVER['CONTENT_LENGTH'])) {
                throw new DomainException('Запрос превышает лимит загрузки PHP или веб-сервера.');
            }
            checkCsrf();
            if ((post('editing') === '1') !== $editing || ($editing && post('id') !== $product['id'])) {
                throw new DomainException('Откройте карточку товара заново.');
            }
            $id = saveProduct($db);
            redirect('products.php?id=' . rawurlencode($id) . '&saved=1');
        } catch (DomainException $error) {
            http_response_code(422);
            $message = $error->getMessage();
        }
    }
    $products = $db->query('SELECT id, title, published FROM softline.catalog_products ORDER BY sort_order, id');
    $fields = ['id' => ['Идентификатор', 80], 'title' => ['Название', 100], 'category' => ['Категория', 60],
        'summary' => ['Краткое описание', 220], 'version' => ['Версия', 40], 'platforms' => ['Платформы', 160],
        'price' => ['Цена в USD', 9]];
    $failed = $message !== '' && !empty($_POST);
    $published = $failed ? post('published') === '1' : (bool) ($product['published'] ?? false);
    $hasFile = $editing && productFile($product['id'], $product['download_key']) !== null;
    $imageCount = $editing ? count(json_decode($product['images'], true, 16, JSON_THROW_ON_ERROR)) : 0;
} catch (Throwable $error) {
    unavailable($error);
    exit;
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Товары — Администрирование</title>
  <link rel="stylesheet" href="accounts.css">
</head>
<body class="admin settings-page">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="admin.php"><span>S/</span> Администрирование</a>
    <nav aria-label="Навигация администратора">
      <a href="admin.php">Аккаунты</a>
      <a href="admin-orders.php">Заказы и платежи</a>
      <a href="products.php" aria-current="page">Товары</a>
      <a href="settings.php">Настройки сайта</a>
    </nav>
  </aside>
  <main class="admin-main">
    <header class="admin-heading"><h1>Товары</h1><a href="products.php">Добавить товар</a></header>
    <section class="settings-card product-directory" aria-label="Каталог товаров">
      <?php foreach ($products as $item): ?>
        <a href="?id=<?= e($item['id']) ?>"<?= ($product['id'] ?? '') === $item['id'] ? ' aria-current="page"' : '' ?>>
          <?= e($item['title']) ?> <small><?= $item['published'] ? 'Опубликован' : 'Черновик' ?></small>
        </a>
      <?php endforeach; ?>
    </section>
    <?php if ($message): ?><p class="settings-notice" role="alert"><?= e($message) ?></p>
    <?php elseif ($saved): ?><p class="settings-notice" role="status">Товар сохранён.</p><?php endif; ?>
    <form class="settings-form" method="post" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="editing" value="<?= $editing ? '1' : '0' ?>">
      <section class="settings-card">
        <h2><?= $editing ? 'Редактировать товар' : 'Новый товар' ?></h2>
        <div class="settings-grid">
          <?php foreach ($fields as $field => [$label, $limit]): ?>
            <?php $value = $failed && !($editing && $field === 'id') ? post($field) : (string) ($product[$field === 'price' ? 'price_usd' : $field] ?? ''); ?>
            <label><?= e($label) ?>
              <input name="<?= e($field) ?>" value="<?= e($value) ?>" maxlength="<?= $limit ?>" required<?= $editing && $field === 'id' ? ' readonly' : '' ?>>
            </label>
          <?php endforeach; ?>
        </div>
        <label class="product-description">Подробное описание
          <textarea name="description" rows="7" maxlength="6000"><?= e($failed ? post('description') : ($product['description'] ?? '')) ?></textarea>
        </label>
      </section>
      <section class="settings-card">
        <h2>Файлы</h2>
        <div class="settings-grid">
          <label>Изображения товара
            <input type="file" name="pictures[]" accept="image/jpeg,image/png,image/webp" multiple>
            <small>До пяти изображений, по 8 МБ. Первое станет обложкой. Новые изображения заменят галерею. Сейчас: <?= $imageCount ?>.</small>
          </label>
          <label>ZIP-файл приложения
            <input type="file" name="archive" accept=".zip,application/zip">
            <small><?= $hasFile ? 'Файл доступен. Новый ZIP будет использоваться в следующих заказах.' : 'Файл ещё не загружен. Максимум 250 МБ.' ?></small>
          </label>
        </div>
        <?php if ($imageCount): ?><label class="product-check"><input type="checkbox" name="clear_pictures" value="1"> Удалить текущую галерею</label><?php endif; ?>
      </section>
      <div class="settings-actions product-actions">
        <label class="product-check"><input type="checkbox" name="published" value="1"<?= $published ? ' checked' : '' ?>> Опубликовать в каталоге</label>
        <button>Сохранить товар</button>
      </div>
    </form>
  </main>
</body>
</html>

<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';

$user = currentUser();
if (!$user) {
    header('Location: login.php?next=manage.php');
    exit;
}
if (!isAdmin($user)) {
    header('Location: account.php');
    exit;
}

$icons = [
    '🎨' => 'Дизайн',
    '💻' => 'Код',
    '📊' => 'Графики',
    '🎬' => 'Видео',
    '🎵' => 'Музыка',
    '🛡️' => 'Защита',
    '🧊' => '3D',
    '📸' => 'Фото',
    '✍️' => 'Текст',
    '☁️' => 'Облако',
    '🗄️' => 'База',
    '✅' => 'Задачи',
];
$accents = [
    'violet' => 'Фиолетовый',
    'blue' => 'Синий',
    'amber' => 'Янтарный',
    'rose' => 'Розовый',
    'green' => 'Зелёный',
    'cyan' => 'Бирюзовый',
    'slate' => 'Серый',
];

function slugify(string $value): string
{
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '',
        'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'А' => 'a', 'Б' => 'b', 'В' => 'v', 'Г' => 'g', 'Д' => 'd', 'Е' => 'e', 'Ё' => 'e',
        'Ж' => 'zh', 'З' => 'z', 'И' => 'i', 'Й' => 'y', 'К' => 'k', 'Л' => 'l', 'М' => 'm',
        'Н' => 'n', 'О' => 'o', 'П' => 'p', 'Р' => 'r', 'С' => 's', 'Т' => 't', 'У' => 'u',
        'Ф' => 'f', 'Х' => 'h', 'Ц' => 'ts', 'Ч' => 'ch', 'Ш' => 'sh', 'Щ' => 'sch', 'Ъ' => '',
        'Ы' => 'y', 'Ь' => '', 'Э' => 'e', 'Ю' => 'yu', 'Я' => 'ya',
    ];
    $value = strtr(trim($value), $map);
    $value = strtolower($value);
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    if (strlen($value) > 48) {
        $value = rtrim(substr($value, 0, 48), '-');
    }

    return $value !== '' ? $value : 'item';
}

function uniqueSlug(PDO $pdo, string $table, string $base): string
{
    if (!in_array($table, ['categories', 'products'], true)) {
        throw new RuntimeException('Неизвестная таблица.');
    }
    $check = $pdo->prepare('SELECT 1 FROM ' . $table . ' WHERE slug = :slug');
    $slug = $base;
    for ($i = 2; $i < 40; $i++) {
        $check->execute(['slug' => $slug]);
        if (!$check->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $i;
    }

    throw new RuntimeException('Не удалось подобрать адрес.');
}

function moneyInput(string $raw): ?float
{
    $raw = str_replace(',', '.', trim($raw));
    if ($raw === '' || !is_numeric($raw)) {
        return null;
    }

    return round((float) $raw, 2);
}

$errors = [];
$notice = null;
if (isset($_GET['ok']) && $_GET['ok'] === 'category') {
    $notice = 'Категория добавлена и уже видна в каталоге.';
}
if (isset($_GET['ok']) && $_GET['ok'] === 'product') {
    $notice = 'Программа добавлена. Цена записана в тариф по умолчанию.';
}

$categoryName = '';
$categoryBlurb = '';
$categoryIcon = '🎨';
$productName = '';
$developer = '';
$summary = '';
$priceRaw = '';
$oldRaw = '';
$productIcon = '💻';
$accent = 'violet';
$categoryId = 0;
$tag = '';
$licenseKind = 'perpetual';

try {
    $categories = db()->query('SELECT id, name, slug FROM categories ORDER BY sort_order, name')->fetchAll();
    $catalog = db()->query(
        'SELECT c.name AS category, p.name, pl.price
         FROM products p
         JOIN categories c ON c.id = p.category_id
         LEFT JOIN plans pl ON pl.product_id = p.id AND pl.is_default
         ORDER BY c.sort_order, p.name'
    )->fetchAll();
} catch (Throwable $e) {
    $categories = [];
    $catalog = [];
    $errors[] = 'Категории не прочитались.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = (string) ($_POST['form'] ?? '');
    if (!csrfOk()) {
        $errors[] = 'Сессия устарела. Отправьте форму ещё раз.';
    } elseif ($form === 'category') {
        $categoryName = trim((string) ($_POST['name'] ?? ''));
        $categoryBlurb = trim((string) ($_POST['blurb'] ?? ''));
        $categoryIcon = (string) ($_POST['icon'] ?? '');
        if (preg_match('/^[\p{L}\p{N} ._+-]{2,80}$/u', $categoryName) !== 1) {
            $errors[] = 'Название категории: от 2 до 80 символов.';
        }
        if (preg_match('/^[\p{L}\p{N} .,!?:+-]{2,160}$/u', $categoryBlurb) !== 1) {
            $errors[] = 'Короткое описание категории: от 2 до 160 символов.';
        }
        if (!isset($icons[$categoryIcon])) {
            $errors[] = 'Выберите иконку категории.';
        }
        if (!$errors) {
            try {
                $pdo = db();
                $slug = uniqueSlug($pdo, 'categories', slugify($categoryName));
                $sort = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories')->fetchColumn();
                $stmt = $pdo->prepare(
                    'INSERT INTO categories (slug, name, icon, blurb, sort_order)
                     VALUES (:slug, :name, :icon, :blurb, :sort_order)'
                );
                $stmt->execute([
                    'slug' => $slug,
                    'name' => $categoryName,
                    'icon' => $categoryIcon,
                    'blurb' => $categoryBlurb,
                    'sort_order' => $sort,
                ]);
                header('Location: manage.php?ok=category');
                exit;
            } catch (Throwable $e) {
                $errors[] = 'Категория не записалась.';
            }
        }
    } elseif ($form === 'product') {
        $productName = trim((string) ($_POST['name'] ?? ''));
        $developer = trim((string) ($_POST['developer'] ?? ''));
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $priceRaw = trim((string) ($_POST['price'] ?? ''));
        $oldRaw = trim((string) ($_POST['old_price'] ?? ''));
        $productIcon = (string) ($_POST['icon'] ?? '');
        $accent = (string) ($_POST['accent'] ?? '');
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $tag = (string) ($_POST['tag'] ?? '');
        $licenseKind = (string) ($_POST['license_kind'] ?? '');
        $price = moneyInput($priceRaw);
        $oldPrice = $oldRaw === '' ? null : moneyInput($oldRaw);
        $knownCategory = false;
        foreach ($categories as $category) {
            if ((int) $category['id'] === $categoryId) {
                $knownCategory = true;
            }
        }

        if (preg_match('/^[\p{L}\p{N} ._+-]{2,80}$/u', $productName) !== 1) {
            $errors[] = 'Название программы: от 2 до 80 символов.';
        }
        if (preg_match('/^[\p{L}\p{N} ._+-]{2,80}$/u', $developer) !== 1) {
            $errors[] = 'Укажите разработчика.';
        }
        if (preg_match('/^[\p{L}\p{N} .,!?:+()\-]{10,240}$/u', $summary) !== 1) {
            $errors[] = 'Описание: от 10 до 240 символов.';
        }
        if (!$knownCategory) {
            $errors[] = 'Выберите категорию.';
        }
        if (!isset($icons[$productIcon])) {
            $errors[] = 'Выберите иконку программы.';
        }
        if (!isset($accents[$accent])) {
            $errors[] = 'Выберите цвет карточки.';
        }
        if (!in_array($tag, ['', 'new', 'hot', 'sale'], true)) {
            $errors[] = 'Неизвестная метка.';
        }
        if (!in_array($licenseKind, ['perpetual', 'subscription'], true)) {
            $errors[] = 'Выберите тип лицензии.';
        }
        if ($price === null || $price <= 0 || $price > 10000000) {
            $errors[] = 'Цена должна быть больше нуля.';
        }
        if ($oldRaw !== '' && ($oldPrice === null || $price === null || $oldPrice <= $price)) {
            $errors[] = 'Старая цена должна быть больше текущей.';
        }

        if (!$errors && $price !== null) {
            try {
                $pdo = db();
                $pdo->beginTransaction();
                $slug = uniqueSlug($pdo, 'products', slugify($productName));
                $product = $pdo->prepare(
                    'INSERT INTO products (
                        category_id, slug, name, developer, summary, description, icon, accent,
                        rating, review_count, tag, license_kind, platforms, version, featured
                     ) VALUES (
                        :category_id, :slug, :name, :developer, :summary, :description, :icon, :accent,
                        0, 0, :tag, :license_kind, ARRAY[\'Windows\'], \'1.0\', false
                     ) RETURNING id'
                );
                $product->execute([
                    'category_id' => $categoryId,
                    'slug' => $slug,
                    'name' => $productName,
                    'developer' => $developer,
                    'summary' => $summary,
                    'description' => $summary,
                    'icon' => $productIcon,
                    'accent' => $accent,
                    'tag' => $tag === '' ? null : $tag,
                    'license_kind' => $licenseKind,
                ]);
                $productId = (int) $product->fetchColumn();
                $plan = $pdo->prepare(
                    'INSERT INTO plans (product_id, code, name, price, old_price, period, seats, perks, is_default)
                     VALUES (:product_id, \'personal\', :name, :price, :old_price, :period, 1, ARRAY[\'Один ключ\'], true)'
                );
                $plan->execute([
                    'product_id' => $productId,
                    'name' => $licenseKind === 'subscription' ? 'Год' : 'Личная',
                    'price' => number_format($price, 2, '.', ''),
                    'old_price' => $oldPrice === null ? null : number_format($oldPrice, 2, '.', ''),
                    'period' => $licenseKind === 'subscription' ? 'year' : 'once',
                ]);
                $pdo->commit();
                header('Location: manage.php?ok=product');
                exit;
            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Программа не записалась.';
            }
        }
    }
}

pageOpen('Новая позиция');
?>
<main class="panel wide">
  <h1>Категории и программы</h1>
  <p class="muted">Новая запись сразу попадает на главную. У программы создаётся тариф, чтобы её можно было купить.</p>
  <?php if ($notice): ?><p class="ok"><?= h($notice) ?></p><?php endif; ?>
  <?php foreach ($errors as $error): ?><p class="error"><?= h($error) ?></p><?php endforeach; ?>
  <div class="forms">
    <form class="card-form" method="post" action="manage.php">
      <h2>Категория</h2>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="form" value="category">
      <label for="category-name">Название</label>
      <input id="category-name" name="name" type="text" required maxlength="80" value="<?= h($categoryName) ?>">
      <label for="category-blurb">Коротко</label>
      <input id="category-blurb" name="blurb" type="text" required maxlength="160" value="<?= h($categoryBlurb) ?>">
      <label for="category-icon">Иконка</label>
      <select id="category-icon" name="icon">
        <?php foreach ($icons as $emoji => $label): ?>
          <option value="<?= h($emoji) ?>"<?= $emoji === $categoryIcon ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-primary submit" type="submit">Создать категорию</button>
    </form>

    <form class="card-form" method="post" action="manage.php">
      <h2>Программа</h2>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="form" value="product">
      <label for="product-category">Категория</label>
      <select id="product-category" name="category_id" required>
        <?php foreach ($categories as $category): ?>
          <option value="<?= h((string) $category['id']) ?>"<?= (int) $category['id'] === $categoryId ? ' selected' : '' ?>><?= h($category['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="product-name">Название</label>
      <input id="product-name" name="name" type="text" required maxlength="80" value="<?= h($productName) ?>">
      <label for="product-developer">Разработчик</label>
      <input id="product-developer" name="developer" type="text" required maxlength="80" value="<?= h($developer) ?>">
      <label for="product-summary">Описание</label>
      <textarea id="product-summary" name="summary" required maxlength="240"><?= h($summary) ?></textarea>
      <label for="product-price">Цена, ₽</label>
      <input id="product-price" name="price" type="text" inputmode="decimal" required value="<?= h($priceRaw) ?>">
      <label for="product-old">Старая цена, если есть скидка</label>
      <input id="product-old" name="old_price" type="text" inputmode="decimal" value="<?= h($oldRaw) ?>">
      <label for="product-icon">Иконка</label>
      <select id="product-icon" name="icon">
        <?php foreach ($icons as $emoji => $label): ?>
          <option value="<?= h($emoji) ?>"<?= $emoji === $productIcon ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="product-accent">Цвет</label>
      <select id="product-accent" name="accent">
        <?php foreach ($accents as $code => $label): ?>
          <option value="<?= h($code) ?>"<?= $code === $accent ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="product-kind">Лицензия</label>
      <select id="product-kind" name="license_kind">
        <option value="perpetual"<?= $licenseKind === 'perpetual' ? ' selected' : '' ?>>Разовая</option>
        <option value="subscription"<?= $licenseKind === 'subscription' ? ' selected' : '' ?>>Подписка на год</option>
      </select>
      <label for="product-tag">Метка</label>
      <select id="product-tag" name="tag">
        <option value=""<?= $tag === '' ? ' selected' : '' ?>>Без метки</option>
        <option value="new"<?= $tag === 'new' ? ' selected' : '' ?>>Новинка</option>
        <option value="hot"<?= $tag === 'hot' ? ' selected' : '' ?>>Хит</option>
        <option value="sale"<?= $tag === 'sale' ? ' selected' : '' ?>>Скидка</option>
      </select>
      <button class="btn btn-primary submit" type="submit">Создать программу</button>
    </form>
  </div>
  <h2>Уже в каталоге</h2>
  <table class="table">
    <thead>
      <tr><th>Категория</th><th>Программа</th><th>Цена</th></tr>
    </thead>
    <tbody>
      <?php foreach ($catalog as $row): ?>
        <tr>
          <td><?= h($row['category']) ?></td>
          <td><?= h($row['name']) ?></td>
          <td><?= $row['price'] === null ? '—' : h(number_format((float) $row['price'], 0, ',', ' ') . ' ₽') ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</main>
<?php pageClose(); ?>

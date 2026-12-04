<?php
declare(strict_types=1);

require_once __DIR__ . '/product-files.php';

const PRODUCT_TEXT_FIELDS = [
    'title' => ['Название', 100],
    'category' => ['Категория', 60],
    'summary' => ['Краткое описание', 220],
    'description' => ['Подробное описание', 6000],
    'version' => ['Версия', 40],
    'platforms' => ['Платформы', 160],
];

function validateProductText(string $field, string $input): string
{
    [$label, $limit] = PRODUCT_TEXT_FIELDS[$field];
    $multiline = $field === 'description';
    $value = trim(str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $input));
    if (!$multiline && $value === '') {
        throw new DomainException('Заполните поле «' . $label . '».');
    }

    $length = strlen($value) <= $limit * 4 ? preg_match_all('/./us', $value) : $limit + 1;
    if ($length === false) {
        throw new DomainException('Введите корректный текст в поле «' . $label . '».');
    }
    if ($length > $limit) {
        throw new DomainException('Поле «' . $label . '» должно содержать не более ' . $limit . ' символов.');
    }
    $singleLine = $multiline ? str_replace("\n", '', $value) : $value;
    if (preg_match('/\p{Cc}/u', $singleLine)) {
        throw new DomainException('Поле «' . $label . '» содержит недопустимые управляющие символы или переносы строк.');
    }
    return $value;
}

function storeProductUpload(array $file, bool $archive, array &$createdFiles): ?string
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $size = $file['size'] ?? 0;
    $tmp = $file['tmp_name'] ?? '';
    if ($error !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)
        || $size < 1 || $size > ($archive ? 250 * 1024 * 1024 : 8 * 1024 * 1024)) {
        throw new DomainException($archive ? 'Не удалось загрузить ZIP. Максимум 250 МБ.' : 'Не удалось загрузить изображение. Максимум 8 МБ на файл.');
    }
    $root = privateProductDirectory();
    if ($root === null || !is_writable($root)) {
        throw new DomainException('Настройте доступную для записи закрытую папку SOFTLINE_DOWNLOAD_DIR.');
    }

    if ($archive) {
        if (!class_exists(ZipArchive::class)) {
            throw new DomainException('Для загрузки приложения включите расширение PHP zip.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new DomainException('Приложение должно быть исправным ZIP-архивом.');
        }
        $hasEntries = $zip->numFiles > 0;
        $zip->close();
        if (!$hasEntries) {
            throw new DomainException('ZIP-архив пуст.');
        }
        $name = 'release-' . bin2hex(random_bytes(16)) . '.zip';
    } else {
        $image = @getimagesize($tmp);
        $formats = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        $extension = $formats[$image[2] ?? 0] ?? null;
        if (!$extension || $image[0] > 6000 || $image[1] > 6000) {
            throw new DomainException('Добавьте изображение JPG, PNG или WebP размером до 6000 × 6000.');
        }
        $name = 'image-' . bin2hex(random_bytes(16)) . '.' . $extension;
    }

    $target = $root . '/' . $name;
    if (!move_uploaded_file($tmp, $target)) {
        throw new RuntimeException('Product upload could not be stored.');
    }
    $createdFiles[] = $target;
    if (!chmod($target, 0640)) {
        throw new RuntimeException('Product upload permissions could not be restricted.');
    }
    return $name;
}

function saveProduct(PDO $db): string
{
    $id = trim(post('id'));
    $editing = post('editing') === '1';
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) || strlen($id) > 80) {
        throw new DomainException('Укажите идентификатор из строчных латинских букв, цифр и дефисов.');
    }
    $values = ['id' => $id, 'published' => post('published') === '1' ? 'true' : 'false'];
    foreach (array_keys(PRODUCT_TEXT_FIELDS) as $field) {
        $values[$field] = validateProductText($field, post($field));
    }
    $price = str_replace(',', '.', trim(post('price')));
    if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $price) || (float) $price < 0.01) {
        throw new DomainException('Укажите цену в USD от 0,01 до 999 999,99.');
    }
    $values['price'] = $price;
    $createdFiles = [];
    try {
        $archive = storeProductUpload($_FILES['archive'] ?? [], true, $createdFiles);
        $values['download'] = $archive === null ? null : substr($archive, 0, -4);
        $pictures = $_FILES['pictures'] ?? [];
        $images = [];
        foreach (array_slice((array) ($pictures['error'] ?? []), 0, 6, true) as $index => $error) {
            $uploaded = storeProductUpload([
                'error' => $error, 'tmp_name' => $pictures['tmp_name'][$index] ?? '', 'size' => $pictures['size'][$index] ?? 0,
            ], false, $createdFiles);
            if ($uploaded !== null) {
                $images[] = $uploaded;
            }
        }
        if (count($images) > 5 || count((array) ($pictures['error'] ?? [])) > 6) {
            throw new DomainException('Можно загрузить до пяти изображений.');
        }
        $values['images'] = $images || post('clear_pictures') === '1' ? json_encode($images, JSON_THROW_ON_ERROR) : null;
        $query = $db->prepare($editing
            ? 'UPDATE softline.catalog_products SET title = :title, category = :category, summary = :summary,
                   description = :description, price_usd = :price, version = :version, platforms = :platforms,
                   published = :published, download_key = COALESCE(:download, download_key),
                   images = COALESCE(CAST(:images AS jsonb), images) WHERE id = :id RETURNING id'
            : "INSERT INTO softline.catalog_products (id, title, category, summary, description, price_usd,
                   version, platforms, published, download_key, images)
               VALUES (:id, :title, :category, :summary, :description, :price, :version, :platforms,
                   :published, :download, COALESCE(CAST(:images AS jsonb), '[]'::jsonb))
               ON CONFLICT (id) DO NOTHING RETURNING id");
        $query->execute($values);
        if ($query->fetchColumn() === false) {
            throw new DomainException($editing ? 'Товар больше не существует.' : 'Этот идентификатор уже занят.');
        }
    } catch (Throwable $error) {
        foreach ($createdFiles as $path) {
            unlink($path);
        }
        throw $error;
    }
    return $id;
}

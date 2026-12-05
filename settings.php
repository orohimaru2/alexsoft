<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/site-settings.php';
require __DIR__ . '/includes/site-seo.php';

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
    $key = paymentEncryptionKey();
    $message = $_SESSION['site_settings_message'] ?? '';
    unset($_SESSION['site_settings_message']);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        try {
            if ($key === null) {
                throw new DomainException('Настройте ключ шифрования на сервере.');
            }
            $name = trim(post('SITE_NAME'));
            if ($name === '' || strlen($name) > 160 || !preg_match('/^[^\p{C}]+$/uD', $name)) {
                throw new DomainException('Введите название сайта длиной до 160 байт.');
            }
            $values = ['SITE_NAME' => $name];
            foreach (SITE_SEO_FIELDS as $field => [$label, $limit]) {
                $value = trim(post($field));
                if ($field === 'SITE_SEO_DESCRIPTION') {
                    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
                }
                if (!preg_match('/^[^\p{C}]{0,' . $limit . '}$/uD', $value)
                    || ($value !== '' && in_array($field, ['SITE_SEO_CANONICAL', 'SITE_SEO_IMAGE'], true) && !seoUrl($value))) {
                    throw new DomainException('Проверьте поле «' . $label . '».');
                }
                $values[$field] = $value;
            }
            foreach (SITE_OPTIONS as $field => $choices) {
                $value = post($field);
                if (!in_array($value, $choices, true)) {
                    throw new DomainException('Проверьте параметры входа и регистрации.');
                }
                $values[$field] = $value;
            }
            foreach (SITE_CREDENTIALS as $field => $label) {
                $value = trim(post($field));
                if ($value !== '') {
                    if (!preg_match('/^[!-~]{1,1024}$/D', $value)) {
                        throw new DomainException('Проверьте поле «' . $label . '».');
                    }
                    $values[$field] = $value;
                }
            }
            $required = [];
            foreach ([
                ['SITE_CAPTCHA', 'turnstile', ['SITE_TURNSTILE_PUBLIC', 'SITE_TURNSTILE_SECRET']],
                ['SITE_CAPTCHA', 'recaptcha', ['SITE_RECAPTCHA_PUBLIC', 'SITE_RECAPTCHA_SECRET']],
                ['SITE_GOOGLE_LOGIN', 'on', ['SITE_GOOGLE_CLIENT', 'SITE_GOOGLE_SECRET']],
                ['SITE_TELEGRAM_LOGIN', 'on', ['SITE_TELEGRAM_CLIENT', 'SITE_TELEGRAM_SECRET']],
            ] as [$field, $enabled, $credentials]) {
                if ($values[$field] === $enabled) {
                    $required = array_merge($required, $credentials);
                }
            }
            if ($required && (loginBase() === '' || !function_exists('curl_init')
                || (($values['SITE_GOOGLE_LOGIN'] === 'on' || $values['SITE_TELEGRAM_LOGIN'] === 'on')
                    && !function_exists('openssl_verify')))) {
                throw new DomainException('Для провайдеров настройте HTTPS-адрес, PHP cURL и OpenSSL для входа.');
            }
            foreach ($required as $field) {
                if (($values[$field] ?? readPaymentSetting($db, $field)) === '') {
                    throw new DomainException('Заполните поле «' . SITE_CREDENTIALS[$field] . '».');
                }
            }
            $encrypted = [];
            foreach ($values as $field => $value) {
                $encrypted[$field] = encryptPaymentSetting($field, $value, $key);
            }
            storeEncryptedSettings($db, $encrypted);
            $_SESSION['site_settings_message'] = 'Настройки сохранены.';
            redirect('settings.php');
        } catch (DomainException $error) {
            http_response_code(422);
            $message = $error->getMessage();
        }
    }

    $siteName = $key !== null ? siteName($db) : 'Softline Studio';
    $seo = $key !== null ? loadSiteSeo($db) : siteSeo([], $siteName);
    $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
    $settingsGroups = [
        'registration' => ['Регистрация', ['SITE_REGISTRATION' => 'Регистрация новых аккаунтов'], []],
        'captcha' => ['Защита форм', ['SITE_CAPTCHA' => 'CAPTCHA для входа и регистрации по почте'],
            ['SITE_TURNSTILE_PUBLIC', 'SITE_TURNSTILE_SECRET', 'SITE_RECAPTCHA_PUBLIC', 'SITE_RECAPTCHA_SECRET']],
        'identity' => ['Вход через сервисы', ['SITE_GOOGLE_LOGIN' => 'Вход через Google', 'SITE_TELEGRAM_LOGIN' => 'Вход через Telegram'],
            ['SITE_GOOGLE_CLIENT', 'SITE_GOOGLE_SECRET', 'SITE_TELEGRAM_CLIENT', 'SITE_TELEGRAM_SECRET']],
    ];
    $choices = ['none' => 'Выключена', 'turnstile' => 'Cloudflare Turnstile', 'recaptcha' => 'Google reCAPTCHA v2',
        'on' => 'Разрешено', 'off' => 'Выключено'];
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
  <title>Настройки сайта — <?= e($siteName) ?></title>
  <link rel="stylesheet" href="accounts.css">
</head>
<body class="admin settings-page">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="admin.php"><span>S/</span> <?= e($siteName) ?></a>
    <nav aria-label="Навигация администратора">
      <a href="admin.php">Аккаунты</a>
      <a href="admin-orders.php">Заказы и платежи</a>
      <a href="products.php">Товары</a>
      <a href="admin.php?view=payments">Платёжные шлюзы</a>
      <a href="admin.php?view=updates">Обновления сайта</a>
      <a href="settings.php" aria-current="page">Настройки сайта</a>
    </nav>
  </aside>
  <main class="admin-main">
    <header class="admin-heading"><h1>Настройки сайта</h1></header>
    <?php if ($message !== ''): ?><p class="settings-notice" role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($key === null): ?>
      <p class="settings-notice">Задайте ключ SOFTLINE_PAYMENT_SETTINGS_KEY и включите OpenSSL или Sodium.</p>
    <?php else: ?>
      <nav class="settings-sections" aria-label="Разделы настроек">
        <a href="#general">Основные</a><a href="#seo">SEO</a><a href="#registration">Регистрация</a>
        <a href="#captcha">CAPTCHA</a><a href="#identity">Вход</a>
      </nav>
      <form class="settings-form" method="post" action="settings.php">
        <?= csrfField() ?>
        <section id="general" class="settings-card">
          <h2>Основные</h2>
          <label>Название сайта<input name="SITE_NAME" required maxlength="160" value="<?= e($posted ? post('SITE_NAME') : $siteName) ?>"></label>
        </section>
        <section id="seo" class="settings-card">
          <h2>SEO главной страницы</h2>
          <div class="settings-grid">
            <?php foreach (SITE_SEO_FIELDS as $field => [$label, $limit, $hint]): ?>
              <?php $value = $posted ? post($field) : readPaymentSetting($db, $field); ?>
              <label>
                <?= e($label) ?>
                <?php if ($field === 'SITE_SEO_DESCRIPTION'): ?>
                  <textarea name="<?= e($field) ?>" rows="3" maxlength="<?= $limit ?>"><?= e($value) ?></textarea>
                <?php else: ?>
                  <input type="<?= $field === 'SITE_SEO_CANONICAL' || $field === 'SITE_SEO_IMAGE' ? 'url' : 'text' ?>" name="<?= e($field) ?>" maxlength="<?= $limit ?>" value="<?= e($value) ?>">
                <?php endif; ?>
                <small><?= e($hint) ?></small>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="settings-preview" aria-label="Предпросмотр сохранённых SEO-полей">
            <small>Предпросмотр сохранённых SEO-полей</small>
            <?php if ($seo['canonical'] !== ''): ?><span><?= e($seo['canonical']) ?></span><?php endif; ?>
            <strong><?= e($seo['title']) ?></strong>
            <p><?= e($seo['description']) ?></p>
          </div>
          <?php if ($seo['canonical'] !== ''): ?><p><a href="sitemap.php">Открыть XML-карту сайта</a></p><?php endif; ?>
        </section>
        <?php foreach ($settingsGroups as $id => [$heading, $options, $credentials]): ?>
          <section id="<?= e($id) ?>" class="settings-card">
            <h2><?= e($heading) ?></h2>
            <div class="settings-grid">
              <?php foreach ($options as $field => $label): ?>
                <?php $current = $posted ? post($field) : siteOption($db, $field); ?>
                <label><?= e($label) ?>
                  <select name="<?= e($field) ?>">
                    <?php foreach (SITE_OPTIONS[$field] as $choice): ?>
                      <option value="<?= e($choice) ?>"<?= $current === $choice ? ' selected' : '' ?>><?= e($choices[$choice]) ?></option>
                    <?php endforeach; ?>
                  </select>
                </label>
              <?php endforeach; ?>
              <?php foreach ($credentials as $field): ?>
                <label><?= e(SITE_CREDENTIALS[$field]) ?>
                  <input type="password" maxlength="1024" autocomplete="new-password" name="<?= e($field) ?>">
                  <small><?= readPaymentSetting($db, $field) !== '' ? 'Задано. Пустое поле сохранит значение.' : 'Не задано.' ?></small>
                </label>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
        <div class="settings-actions"><button>Сохранить настройки</button></div>
      </form>
    <?php endif; ?>
  </main>
</body>
</html>

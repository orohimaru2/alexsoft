<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/site-settings.php';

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

    $form = '<p><a href="admin.php">← Панель администратора</a></p>';
    if ($message !== '') {
        $form .= '<p role="status">' . e($message) . '</p>';
    }
    if ($key === null) {
        page('Настройки сайта', $form . '<p>Задайте ключ SOFTLINE_PAYMENT_SETTINGS_KEY и включите OpenSSL или Sodium.</p>');
        exit;
    }
    $form .= '<form method="post">' . csrfField()
        . '<label>Название сайта<input name="SITE_NAME" required maxlength="160" value="' . e(siteName($db)) . '"></label>';
    $labels = [
        'SITE_CAPTCHA' => 'CAPTCHA для входа и регистрации по почте',
        'SITE_GOOGLE_LOGIN' => 'Вход через Google',
        'SITE_TELEGRAM_LOGIN' => 'Вход через Telegram',
        'SITE_REGISTRATION' => 'Регистрация новых аккаунтов',
    ];
    $choices = ['none' => 'Выключена', 'turnstile' => 'Cloudflare Turnstile', 'recaptcha' => 'Google reCAPTCHA v2',
        'on' => 'Разрешено', 'off' => 'Выключено'];
    foreach (SITE_OPTIONS as $field => $options) {
        $current = siteOption($db, $field);
        $form .= '<label>' . e($labels[$field]) . '<select name="' . e($field) . '">';
        foreach ($options as $option) {
            $form .= '<option value="' . e($option) . '"' . ($current === $option ? ' selected' : '')
                . '>' . e($choices[$option]) . '</option>';
        }
        $form .= '</select></label>';
    }
    foreach (SITE_CREDENTIALS as $field => $label) {
        $form .= '<label>' . e($label) . '<small>'
            . (readPaymentSetting($db, $field) !== '' ? 'Задано. Оставьте пустым, чтобы сохранить значение.' : 'Не задано.')
            . '</small><input type="password" maxlength="1024" autocomplete="new-password" name="' . e($field) . '"></label>';
    }
    page('Настройки сайта', $form . '<button>Сохранить</button></form>');
} catch (Throwable $error) {
    unavailable($error);
}

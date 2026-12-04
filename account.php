<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/social-login.php';
require __DIR__ . '/includes/checkout.php';

$register = ($_GET['mode'] ?? '') === 'register';
$message = '';
$noticeRole = 'alert';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        if (post('action') === 'logout') {
            $_SESSION = [];
            session_regenerate_id(true);
            redirect('account.php');
        }
    }

    $db = database();
    $account = currentAccount($db);
    $balance = $account ? walletBalance($db, (string) $account['id']) : 0;
    $siteName = siteName($db);
    $registrationOpen = siteOption($db, 'SITE_REGISTRATION') === 'on';
    $captcha = $account ? 'none' : siteOption($db, 'SITE_CAPTCHA');
    $captchaSiteKey = '';
    $socialProviders = [];
    if (!$account) {
        foreach (SOCIAL_LOGIN as $id => $provider) {
            if (siteOption($db, 'SITE_' . strtoupper($id) . '_LOGIN') === 'on') {
                $socialProviders[$id] = $provider['name'];
            }
        }
        if ($captcha !== 'none') {
            $turnstile = $captcha === 'turnstile';
            $captchaSiteKey = readPaymentSetting($db, $turnstile ? 'SITE_TURNSTILE_PUBLIC' : 'SITE_RECAPTCHA_PUBLIC');
            $origins = $turnstile ? 'https://challenges.cloudflare.com' : 'https://www.google.com https://www.gstatic.com https://recaptcha.google.com';
            header("Content-Security-Policy: default-src 'none'; script-src $origins; frame-src $origins; connect-src $origins; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        }
    }
    if (!$account && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($register && !$registrationOpen) {
            throw new DomainException('Регистрация новых аккаунтов сейчас закрыта.');
        }
        verifyCaptcha($db, $captcha);
        if ($register) {
            [$email, $password] = credentials();
            if (!createAccount($db, $email, $password, 'user')) {
                throw new DomainException('Регистрация не выполнена. Если у вас уже есть аккаунт, попробуйте войти.');
            }
            redirect('account.php?created=1');
        }

        $email = strtolower(trim(post('email')));
        $password = post('password');
        $query = $db->prepare('SELECT id, password_hash FROM softline.accounts WHERE email = :email');
        $query->execute(['email' => strlen($email) <= 254 ? $email : '']);
        $candidate = $query->fetch();
        $hash = $candidate['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (strlen($password) <= 72 && password_verify($password, $hash) && $candidate) {
            $destination = $_SESSION['checkout_return'] ?? 'account.php';
            session_regenerate_id(true);
            $_SESSION = ['account_id' => $candidate['id']];
            redirect($destination);
        }
        throw new DomainException('Неверная электронная почта или пароль.');
    }
} catch (DomainException $error) {
    http_response_code(422);
    $message = $error->getMessage();
} catch (Throwable $error) {
    unavailable($error);
    exit;
}

if (!$account && !$register && !$message && ($_GET['created'] ?? '') === '1') {
    $message = 'Аккаунт создан. Войдите с вашим паролем.';
    $noticeRole = 'status';
}
$action = $register ? 'account.php?mode=register' : 'account.php';
$title = $account ? 'Личный кабинет' : ($register ? 'Создать аккаунт' : 'Вход в аккаунт');
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — <?= e($siteName) ?></title>
  <link rel="stylesheet" href="accounts.css">
  <?php if ($captcha === 'turnstile'): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
  <?php elseif ($captcha === 'recaptcha'): ?>
    <script src="https://www.google.com/recaptcha/api.js?hl=ru" async defer></script>
  <?php endif; ?>
</head>
<body class="account">
  <header class="account-header">
    <a class="account-brand" href="index.html"><span>S/</span> <?= e($siteName) ?></a>
    <a class="account-back" href="index.html">← В каталог</a>
  </header>
  <main class="account-main">
    <section class="account-card" aria-labelledby="account-title">
      <div class="account-icon">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <?php if ($account || $register): ?>
            <circle cx="12" cy="8" r="3.5"/>
            <path d="M5 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/>
          <?php else: ?>
            <rect x="5" y="10" width="14" height="11" rx="3"/>
            <path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>
          <?php endif; ?>
        </svg>
      </div>
      <h1 id="account-title"><?= e($title) ?></h1>
      <?php if ($account): ?>
        <dl class="account-details">
          <?php if ($account['email'] !== null): ?>
            <div><dt>Электронная почта</dt><dd><?= e($account['email']) ?></dd></div>
          <?php else: ?>
            <div><dt>Способ входа</dt><dd><?= e(SOCIAL_LOGIN[$account['provider']]['name']) ?></dd></div>
          <?php endif; ?>
          <div><dt>Роль</dt><dd><span class="account-role"><?= e(ROLES[$account['role']]) ?></span></dd></div>
        </dl>
        <div class="account-actions">
          <a class="account-button" href="checkout.php">Мои заказы</a>
          <a class="account-button" href="wallet.php">Баланс · $<?= checkoutMoney($balance) ?></a>
          <?php if ($account['role'] === 'admin'): ?>
            <a class="account-button" href="admin.php">Панель администратора →</a>
          <?php endif; ?>
          <form method="post" action="account.php">
            <?= csrfField() ?>
            <button class="account-secondary" name="action" value="logout">Выйти</button>
          </form>
        </div>
      <?php else: ?>
        <nav class="account-switch" aria-label="Доступ к аккаунту">
          <a href="account.php"<?= $register ? '' : ' aria-current="page"' ?>>Вход</a>
          <?php if ($registrationOpen): ?>
            <a href="account.php?mode=register"<?= $register ? ' aria-current="page"' : '' ?>>Регистрация</a>
          <?php endif; ?>
        </nav>
        <?php if ($message): ?>
          <p class="account-notice" role="<?= e($noticeRole) ?>"><?= e($message) ?></p>
        <?php endif; ?>
        <?php if ($register && !$registrationOpen): ?>
          <p>Регистрация новых аккаунтов сейчас закрыта.</p>
        <?php else: ?>
        <form class="account-form" method="post" action="<?= e($action) ?>">
          <?= csrfField() ?>
          <label>Электронная почта
            <input type="email" name="email" value="<?= e(substr(post('email'), 0, 254)) ?>" maxlength="254" autocomplete="email" required>
          </label>
          <label>Пароль
            <input type="password" name="password" autocomplete="<?= $register ? 'new-password' : 'current-password' ?>"<?= $register ? ' aria-describedby="password-hint"' : '' ?> required>
          </label>
          <?php if ($register): ?><p id="password-hint">От 12 до 72 байт.</p><?php endif; ?>
          <?php if ($captcha === 'turnstile'): ?>
            <div class="cf-turnstile" data-sitekey="<?= e($captchaSiteKey) ?>" data-action="account" data-size="compact"></div>
          <?php elseif ($captcha === 'recaptcha'): ?>
            <div class="g-recaptcha" data-sitekey="<?= e($captchaSiteKey) ?>" data-size="compact"></div>
          <?php endif; ?>
          <button class="account-button"><?= $register ? 'Создать аккаунт' : 'Войти' ?></button>
        </form>
        <?php if ($socialProviders): ?>
          <nav class="account-social" aria-label="Вход через внешний сервис">
            <?php foreach ($socialProviders as $id => $label): ?>
              <a class="account-button" href="auth.php?provider=<?= e($id) ?>">Продолжить через <?= e($label) ?></a>
            <?php endforeach; ?>
          </nav>
        <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
    </section>
    <a class="account-privacy" href="privacy.html">Политика конфиденциальности</a>
  </main>
</body>
</html>

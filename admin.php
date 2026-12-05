<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/site-settings.php';

$payments = ($_GET['view'] ?? '') === 'payments';
$updates = ($_GET['view'] ?? '') === 'updates';
$sectionTitle = $payments ? 'Платёжные шлюзы' : ($updates ? 'Обновления сайта' : 'Аккаунты');

try {
    if (!isset($_SESSION['account_id'])) {
        redirect('account.php');
    }
    $db = database();
    $account = currentAccount($db);
    if (($account['role'] ?? null) !== 'admin') {
        http_response_code(403);
        page('Доступ закрыт', '<p>Для входа в этот раздел нужна роль администратора.</p>');
        exit;
    }
    $siteName = siteName($db);

    if ($payments) {
        require_once __DIR__ . '/includes/payment-settings.php';
        $gateways = require __DIR__ . '/includes/payment-gateways.php';
        $paymentKey = paymentEncryptionKey();
        $paymentSetupIssues = [];
        if (!paymentEncryptionAvailable()) {
            $paymentSetupIssues[] = 'В PHP сайта недоступны Sodium и OpenSSL с AES-256-GCM. Включите один из модулей.';
        }
        $configuredKey = getenv('SOFTLINE_PAYMENT_SETTINGS_KEY');
        if ($configuredKey === false || $configuredKey === '') {
            $paymentSetupIssues[] = 'PHP не получил SOFTLINE_PAYMENT_SETTINGS_KEY. Проверьте поле «Окружение» у этого сайта.';
        } elseif (!preg_match('/^[a-f0-9]{64}$/iD', $configuredKey)) {
            $paymentSetupIssues[] = 'SOFTLINE_PAYMENT_SETTINGS_KEY должен состоять ровно из 64 символов 0–9 и a–f, без кавычек и пробелов.';
        }
        unset($configuredKey);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            $gateway = $gateways[post('gateway')] ?? null;
            if ($gateway === null || $paymentKey === null) {
                http_response_code(422);
                page('Сохранение недоступно', '<p><a href="admin.php?view=payments">Вернуться к платёжным шлюзам</a></p>');
                exit;
            }
            try {
                $changed = savePaymentSettings($db, $gateway['settings'], $paymentKey);
                $_SESSION['payment_status'] = $changed ? 'Реквизиты сохранены.' : 'Заполните хотя бы одно поле для сохранения.';
            } catch (DomainException $error) {
                $_SESSION['payment_status'] = $error->getMessage();
            }
            redirect('admin.php?view=payments');
        }
        $stored = $db->query('SELECT name FROM softline.payment_settings')->fetchAll(PDO::FETCH_COLUMN);
        $paymentMessage = $_SESSION['payment_status'] ?? '';
        unset($_SESSION['payment_status']);
    } elseif (!$updates && $_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $id = post('id');
        $role = post('role');
        if (!preg_match('/^[0-9]{1,18}$/D', $id) || !in_array($role, ['user', 'client'], true)) {
            http_response_code(422);
            page('Проверьте параметры', '<p><a href="admin.php">Вернуться в панель</a></p>');
            exit;
        }
        $query = $db->prepare("UPDATE softline.accounts SET role = :role WHERE id = :id AND role IN ('user', 'client')");
        $query->execute(['id' => $id, 'role' => $role]);
        $_SESSION['admin_status'] = $query->rowCount() ? 'Роль сохранена.' : 'Аккаунт недоступен для изменения.';
        $returnPage = max(1, min(1_000_000, (int) post('page')));
        redirect($returnPage === 1 ? 'admin.php' : 'admin.php?page=' . $returnPage);
    }

    if ($updates) {
        require_once __DIR__ . '/includes/deployment.php';
        $statusPath = dirname(__DIR__) . '/.' . basename(__DIR__) . '.deployment';
        $deployCommand = deploymentCommand(__DIR__);
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            checkCsrf();
            if ($deployCommand === null) {
                $_SESSION['deployment_message'] = 'Запуск не настроен. Проверьте пути к скрипту и клону Git.';
            } else {
                $_SESSION['deployment_message'] = runDeployment($deployCommand, $statusPath . '.log');
            }
            redirect('admin.php?view=updates');
        }
        $deployMessage = $_SESSION['deployment_message'] ?? '';
        unset($_SESSION['deployment_message']);
        $deployment = is_readable($statusPath) ? parse_ini_file($statusPath, false, INI_SCANNER_RAW) : [];
        $deployedCommit = $deployment['commit'] ?? '';
        $checkedAt = $deployment['checked_at'] ?? '';
        $deploymentResult = match ($deployment['result'] ?? '') {
            'updated' => 'Обновление установлено',
            'current' => 'Сайт уже использует последнюю версию',
            'failed' => 'Проверка или развёртывание завершились ошибкой',
            default => 'Обновление ещё не запускалось',
        };
    } elseif (!$payments) {
        $pageNumber = max(1, min(1_000_000, (int) ($_GET['page'] ?? 1)));
        $query = $db->prepare("SELECT id, COALESCE(email, initcap(provider) || ' #' || id) AS email, role
                               FROM softline.accounts ORDER BY id DESC LIMIT 51 OFFSET :offset");
        $query->bindValue('offset', ($pageNumber - 1) * 50, PDO::PARAM_INT);
        $query->execute();
        $accounts = $query->fetchAll();
        $counts = $db->query('SELECT role, count(*) FROM softline.accounts GROUP BY role')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
        $message = $_SESSION['admin_status'] ?? '';
        unset($_SESSION['admin_status']);
    }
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
  <title><?= e($sectionTitle) ?> — <?= e($siteName) ?></title>
  <link rel="stylesheet" href="accounts.css">
</head>
<body class="admin">
  <svg class="admin-symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="people" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m1-15a3 3 0 0 1 0 6m2 3a4 4 0 0 1 3 4v2"/></symbol>
    <symbol id="store" viewBox="0 0 24 24"><path d="M4 10v10h16V10M3 10l2-6h14l2 6H3Zm6 10v-6h6v6"/></symbol>
    <symbol id="profile" viewBox="0 0 24 24"><circle cx="12" cy="8" r="3"/><path d="M5 20v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2"/></symbol>
    <symbol id="shield" viewBox="0 0 24 24"><path d="M12 3 4 6v5c0 5 3 8 8 10 5-2 8-5 8-10V6l-8-3Zm-3 9 2 2 4-4"/></symbol>
    <symbol id="bag" viewBox="0 0 24 24"><path d="M5 8h14l1 12H4L5 8Zm4 1V6a3 3 0 0 1 6 0v3"/></symbol>
    <symbol id="wallet" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="13" rx="3"/><path d="M3 11h18m-14 4h3"/></symbol>
    <symbol id="star" viewBox="0 0 24 24"><path d="m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.4-5.7-3-5.7 3 1.1-6.4-4.6-4.5 6.4-.9Z"/></symbol>
    <symbol id="refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 0 0-14-5L3 9m0-5v5h5m-4 4a8 8 0 0 0 14 5l3-3m0 5v-5h-5"/></symbol>
  </svg>
  <aside class="admin-sidebar">
    <a class="admin-brand" href="admin.php"><span>S/</span> <?= e($siteName) ?></a>
    <nav aria-label="Навигация администратора">
      <a href="admin.php"<?= $payments || $updates ? '' : ' aria-current="page"' ?>><svg aria-hidden="true"><use href="#people"/></svg>Аккаунты</a>
      <a href="admin-orders.php"><svg aria-hidden="true"><use href="#bag"/></svg>Заказы и платежи</a>
      <a href="admin.php?view=payments"<?= $payments ? ' aria-current="page"' : '' ?>><svg aria-hidden="true"><use href="#wallet"/></svg>Платёжные шлюзы</a>
      <a href="admin.php?view=updates"<?= $updates ? ' aria-current="page"' : '' ?>><svg aria-hidden="true"><use href="#refresh"/></svg>Обновления сайта</a>
      <a href="settings.php"><svg aria-hidden="true"><use href="#shield"/></svg>Настройки сайта</a>
      <a href="products.php"><svg aria-hidden="true"><use href="#store"/></svg>Товары</a>
      <a href="index.html"><svg aria-hidden="true"><use href="#store"/></svg>Каталог</a>
      <a href="account.php"><svg aria-hidden="true"><use href="#profile"/></svg>Личный кабинет</a>
    </nav>
    <form method="post" action="account.php">
      <?= csrfField() ?>
      <button name="action" value="logout">Выйти</button>
    </form>
  </aside>
  <main class="admin-main">
    <header class="admin-heading">
      <div>
        <h1><?= $payments || $updates ? e($sectionTitle) : 'Панель администратора' ?></h1>
        <?php if (!$updates): ?>
          <p><?= $payments ? 'Реквизиты для настройки платёжных провайдеров.' : 'Просматривайте аккаунты и назначайте роль клиента.' ?></p>
        <?php endif; ?>
      </div>
      <div class="admin-identity">
        <svg aria-hidden="true"><use href="#shield"/></svg>
        <div><strong>Администратор</strong><small><?= e($account['email']) ?></small></div>
      </div>
    </header>
    <?php if ($updates): ?>
    <section class="gateway-card admin-deployment" aria-labelledby="deployment-title">
      <h2 id="deployment-title">Статус развёртывания</h2>
      <?php if ($deployMessage !== ''): ?><p role="status"><?= e($deployMessage) ?></p><?php endif; ?>
      <dl>
        <dt>Репозиторий</dt><dd><a href="https://github.com/orohimaru2/alexsoft/tree/main">orohimaru2/alexsoft · main</a></dd>
        <dt>Результат</dt><dd><?= e($deploymentResult) ?></dd>
        <?php if ($checkedAt !== ''): ?><dt>Последняя проверка (UTC)</dt><dd><time datetime="<?= e($checkedAt) ?>"><?= e($checkedAt) ?></time></dd><?php endif; ?>
        <?php if ($deployedCommit !== ''): ?><dt>Установленный коммит</dt><dd><code><?= e($deployedCommit) ?></code></dd><?php endif; ?>
      </dl>
      <?php if ($deployCommand !== null): ?>
        <form method="post" action="admin.php?view=updates"><?= csrfField() ?><button>Обновить из GitHub</button></form>
      <?php else: ?>
        <p>Для запуска задайте SOFTLINE_DEPLOY_SCRIPT и SOFTLINE_DEPLOY_REPO в окружении сайта.</p>
      <?php endif; ?>
    </section>
    <?php elseif ($payments): ?>
    <p class="gateway-note">Пустые поля оставляют ранее сохранённые значения. Heleket и 2328.io доступны при оформлении заказа с настроенными реквизитами. Telegram Stars пока только хранит токен бота.</p>
    <?php foreach ($paymentSetupIssues as $issue): ?>
      <p class="gateway-note" role="status"><?= e($issue) ?></p>
    <?php endforeach; ?>
    <?php if ($paymentMessage): ?><p class="gateway-note" role="status"><?= e($paymentMessage) ?></p><?php endif; ?>
    <div class="gateway-grid">
      <?php foreach ($gateways as $gatewayId => $gateway): ?>
        <section class="gateway-card">
          <div class="admin-avatar"><svg aria-hidden="true"><use href="#<?= e($gateway['icon']) ?>"/></svg></div>
          <h2><?= e($gateway['name']) ?></h2>
          <p><?= e($gateway['description']) ?></p>
          <form class="gateway-form" method="post" action="admin.php?view=payments" aria-label="Реквизиты <?= e($gateway['name']) ?>">
            <?= csrfField() ?>
            <input type="hidden" name="gateway" value="<?= e((string) $gatewayId) ?>">
            <?php foreach ($gateway['settings'] as $name => $label): ?>
              <label>
                <?= e($label) ?>
                <small><?= in_array($name, $stored, true) ? 'Сохранено в базе' : (trim((string) getenv($name)) !== '' ? 'Задано на сервере' : 'Не задано') ?></small>
                <input type="password" name="<?= e($name) ?>" maxlength="1024" autocomplete="new-password" spellcheck="false"<?= $paymentKey === null ? ' disabled' : '' ?>>
              </label>
            <?php endforeach; ?>
            <button type="submit"<?= $paymentKey === null ? ' disabled' : '' ?>>Сохранить</button>
          </form>
          <nav aria-label="<?= e($gateway['name']) ?>">
            <a href="<?= e($gateway['website']) ?>">Сайт</a>
            <a href="<?= e($gateway['docs']) ?>">Документация</a>
          </nav>
        </section>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
    <dl class="admin-stats">
      <?php foreach (['user' => ['Пользователи', 'people'], 'client' => ['Клиенты', 'bag'], 'admin' => ['Администраторы', 'shield']] as $role => [$label, $icon]): ?>
        <div class="admin-stat">
          <svg aria-hidden="true"><use href="#<?= e($icon) ?>"/></svg>
          <dt><?= e($label) ?></dt>
          <dd><?= (int) ($counts[$role] ?? 0) ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
    <section class="admin-directory" aria-labelledby="accounts-title">
      <header class="admin-directory-title"><h2 id="accounts-title">Аккаунты</h2></header>
      <?php if ($message): ?><p class="admin-status" role="status"><?= e($message) ?></p><?php endif; ?>
      <?php if (!$accounts): ?><p class="admin-empty">На этой странице нет аккаунтов.</p><?php endif; ?>
      <ul class="admin-list">
        <?php foreach (array_slice($accounts, 0, 50) as $item): ?>
          <?php $role = $item['role']; ?>
          <li class="admin-row">
            <div class="admin-user">
              <span class="admin-avatar"><svg aria-hidden="true"><use href="#profile"/></svg></span>
              <div><strong><?= e($item['email']) ?></strong>
                <span class="admin-role admin-role-<?= e($role) ?>"><?= e(ROLES[$role]) ?></span>
              </div>
            </div>
            <?php if ($role !== 'admin'): ?>
              <form method="post" action="admin.php">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= e((string) $item['id']) ?>">
                <input type="hidden" name="page" value="<?= $pageNumber ?>">
                <select name="role" aria-label="Роль для <?= e($item['email']) ?>">
                  <option value="user"<?= $role === 'user' ? ' selected' : '' ?>>Пользователь</option>
                  <option value="client"<?= $role === 'client' ? ' selected' : '' ?>>Клиент</option>
                </select>
                <button>Сохранить</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($pageNumber > 1 || count($accounts) > 50): ?>
        <nav class="admin-pagination" aria-label="Страницы аккаунтов">
          <?php if ($pageNumber > 1): ?><a href="?page=<?= $pageNumber - 1 ?>">← Назад</a><?php endif; ?>
          <span>Страница <?= $pageNumber ?></span>
          <?php if (count($accounts) > 50 && $pageNumber < 1_000_000): ?><a href="?page=<?= $pageNumber + 1 ?>">Далее →</a><?php endif; ?>
        </nav>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </main>
</body>
</html>

<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/checkout.php';
require __DIR__ . '/includes/site-settings.php';

$statusOptions = [
    '' => 'Любой статус', 'waiting' => 'Ожидает оплаты', 'confirming' => 'Ожидает подтверждения',
    'partial' => 'Частичная оплата', 'review' => 'Требуется проверка', 'closed' => 'Счёт закрыт', 'paid' => 'Завершён',
];
$kindOptions = ['' => 'Все операции', 'purchase' => 'Покупка', 'topup' => 'Пополнение'];
$gatewayOptions = ['' => 'Все способы', 'heleket' => 'Heleket', '2328' => '2328.io', 'balance' => 'Баланс сайта'];

try {
    if (!isset($_SESSION['account_id'])) {
        redirect('account.php');
    }
    $db = database();
    if ((currentAccount($db)['role'] ?? '') !== 'admin') {
        http_response_code(403);
        page('Доступ закрыт', '<p>Раздел доступен администратору.</p>');
        exit;
    }
    $brand = siteName($db);
    $orderId = $_GET['id'] ?? '';
    $order = null;
    if (isset($_GET['id'])) {
        if (!is_string($orderId) || !preg_match('/^[0-9a-f]{32}$/D', $orderId)) {
            http_response_code(404);
            page('Операция не найдена', '<p><a href="admin-orders.php">К списку операций</a></p>');
            exit;
        }
        $detail = $db->prepare("SELECT o.id, o.kind, o.gateway, o.provider_id, o.total_cents, o.items, o.created_at,
               o.paid_at, o.access_until, o.payment_state, o.account_id,
               COALESCE(a.email, initcap(a.provider) || ' #' || a.id) AS buyer
               FROM softline.orders o JOIN softline.accounts a ON a.id = o.account_id WHERE o.id = :id");
        $detail->execute(['id' => $orderId]);
        $order = $detail->fetch();
        if (!$order) {
            http_response_code(404);
            page('Операция не найдена', '<p><a href="admin-orders.php">К списку операций</a></p>');
            exit;
        }
    }

    $canCheck = $order && !$order['paid_at'] && $order['provider_id'] && isset(CHECKOUT_GATEWAYS[$order['gateway']]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        if (!$order) {
            http_response_code(422);
            page('Выберите операцию', '<p><a href="admin-orders.php">К списку операций</a></p>');
            exit;
        }
        if ($canCheck) {
            try {
                refreshCheckoutPayment($db, $order);
                $_SESSION['admin_order_notice'] = 'Статус проверен у платёжного провайдера.';
            } catch (Throwable $failure) {
                error_log('Softline admin orders: provider check failed (' . $failure::class . ').');
                $_SESSION['admin_order_notice'] = 'Провайдер не подтвердил статус. Повторите проверку позже.';
            }
        } else {
            $_SESSION['admin_order_notice'] = 'Для этой операции дополнительная проверка недоступна.';
        }
        redirect('admin-orders.php?id=' . $orderId);
    }
    $notice = $_SESSION['admin_order_notice'] ?? '';
    unset($_SESSION['admin_order_notice']);

    if ($order) {
        [$state, $status] = checkoutStatus($order);
        $items = json_decode($order['items'], true, 32, JSON_THROW_ON_ERROR);
        $title = $kindOptions[$order['kind']];
    } else {
        $queryText = $_GET['q'] ?? '';
        $queryText = is_string($queryText) ? trim(substr($queryText, 0, 254)) : '';
        if (!preg_match('/^[^\p{Cc}]*$/uD', $queryText)) {
            $queryText = '';
        }
        $kind = $_GET['kind'] ?? '';
        $gateway = $_GET['gateway'] ?? '';
        $filterState = $_GET['status'] ?? '';
        $kind = is_string($kind) && isset($kindOptions[$kind]) ? $kind : '';
        $gateway = is_string($gateway) && isset($gatewayOptions[$gateway]) ? $gateway : '';
        $filterState = is_string($filterState) && isset($statusOptions[$filterState]) ? $filterState : '';
        $pageNumber = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
        $conditions = [];
        $parameters = [];
        if ($queryText !== '') {
            $conditions[] = "(strpos(o.id, lower(:order_search)) > 0 OR strpos(lower(COALESCE(o.provider_id, '')), lower(:invoice_search)) > 0
                OR strpos(lower(COALESCE(a.email, '')), lower(:email_search)) > 0 OR o.account_id::text = :account_search)";
            $parameters += array_fill_keys(['order_search', 'invoice_search', 'email_search', 'account_search'], $queryText);
        }
        if ($kind !== '') {
            $conditions[] = 'o.kind = :kind';
            $parameters['kind'] = $kind;
        }
        if ($gateway !== '') {
            $conditions[] = 'o.gateway = :gateway';
            $parameters['gateway'] = $gateway;
        }
        if ($filterState === 'paid') {
            $conditions[] = 'o.paid_at IS NOT NULL';
        } elseif ($filterState !== '') {
            $conditions[] = 'o.paid_at IS NULL AND o.payment_state = :state';
            $parameters['state'] = $filterState;
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $list = $db->prepare("SELECT o.id, o.kind, o.gateway, o.provider_id, o.paid_at, o.payment_state,
                o.total_cents, o.created_at, COALESCE(a.email, initcap(a.provider) || ' #' || a.id) AS buyer
                FROM softline.orders o JOIN softline.accounts a ON a.id = o.account_id
                $where ORDER BY o.created_at DESC, o.id DESC LIMIT 31 OFFSET :row_offset");
        foreach ($parameters as $name => $value) {
            $list->bindValue($name, $value);
        }
        $list->bindValue('row_offset', ($pageNumber - 1) * 30, PDO::PARAM_INT);
        $list->execute();
        $orders = $list->fetchAll();
        $filters = ['q' => $queryText, 'kind' => $kind, 'gateway' => $gateway, 'status' => $filterState];
        $title = 'Заказы и платежи';
    }
} catch (Throwable $failure) {
    unavailable($failure);
    exit;
}

function orderDate(string $date): string
{
    $instant = new DateTimeImmutable($date);
    return $instant->setTimezone(new DateTimeZone('UTC'))->format('d.m.Y H:i') . ' UTC';
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — <?= e($brand) ?></title>
  <link rel="stylesheet" href="accounts.css">
</head>
<body class="admin settings-page">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="admin.php"><span>S/</span> <?= e($brand) ?></a>
    <nav aria-label="Навигация администратора">
      <a href="admin.php">Аккаунты</a>
      <a href="admin-orders.php" aria-current="page">Заказы и платежи</a>
      <a href="products.php">Товары</a>
      <a href="admin.php?view=payments">Платёжные шлюзы</a>
    </nav>
  </aside>
  <main class="admin-main">
    <header class="admin-heading">
      <h1><?= e($title) ?></h1>
      <?php if ($order): ?><a href="admin-orders.php">← К списку операций</a><?php endif; ?>
    </header>
    <?php if ($notice !== ''): ?><p class="settings-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($order): ?>
      <div class="admin-order-detail">
        <section class="settings-card">
          <h2>Операция</h2>
          <dl class="admin-order-data">
            <dt>Номер</dt><dd><code><?= e($orderId) ?></code></dd>
            <dt>Покупатель</dt><dd><?= e($order['buyer']) ?> · #<?= e((string) $order['account_id']) ?></dd>
            <dt>Сумма</dt><dd>$<?= checkoutMoney((int) $order['total_cents']) ?> USD</dd>
            <dt>Способ оплаты</dt><dd><?= e($gatewayOptions[$order['gateway']]) ?></dd>
            <dt>ID счёта у провайдера</dt><dd><?= e($order['provider_id'] ?? '—') ?></dd>
            <dt>Статус</dt><dd><span class="wallet-status <?= $state === 'paid' ? 'wallet-status-paid' : '' ?>"><?= e($status) ?></span></dd>
            <dt>Создан</dt><dd><?= e(orderDate($order['created_at'])) ?></dd>
            <dt>Подтверждён</dt><dd><?= $order['paid_at'] ? e(orderDate($order['paid_at'])) : '—' ?></dd>
          </dl>
          <?php if ($canCheck): ?>
            <form method="post" action="admin-orders.php?id=<?= e($orderId) ?>">
              <?= csrfField() ?>
              <button>Сверить с провайдером</button>
            </form>
          <?php endif; ?>
        </section>
        <section class="settings-card">
          <h2><?= $order['kind'] === 'topup' ? 'Зачисление на баланс' : 'Файлы и лицензия' ?></h2>
          <?php if ($order['kind'] === 'topup'): ?>
            <p><?= $order['paid_at'] ? 'Средства зачислены.' : 'Средства поступят на баланс после подтверждения оплаты.' ?></p>
          <?php else: ?>
            <p><?= $order['access_until'] ? 'Лицензия до ' . e(orderDate($order['access_until'])) : 'Лицензия ожидает подтверждения оплаты.' ?></p>
            <ul class="admin-order-items">
              <?php foreach ($items as $item): ?>
                <li><strong><?= e($item['title']) ?></strong><span><?= productFile($item['id'], $item['download_key'] ?? null) ? 'ZIP доступен на сервере' : 'ZIP отсутствует на сервере' ?></span></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>
      </div>
    <?php else: ?>
      <form class="settings-card admin-order-filters" method="get" action="admin-orders.php">
        <label>Поиск<input name="q" value="<?= e($queryText) ?>" maxlength="254" placeholder="Номер заказа, счёта или email"></label>
        <?php foreach (['kind' => [$kindOptions, 'Операция'], 'gateway' => [$gatewayOptions, 'Способ оплаты'], 'status' => [$statusOptions, 'Статус']] as $name => [$options, $label]): ?>
          <label><?= e($label) ?><select name="<?= e($name) ?>">
            <?php foreach ($options as $value => $text): ?>
              <option value="<?= e((string) $value) ?>"<?= $filters[$name] === (string) $value ? ' selected' : '' ?>><?= e($text) ?></option>
            <?php endforeach; ?>
          </select></label>
        <?php endforeach; ?>
        <div class="admin-order-search"><button>Найти</button><a href="admin-orders.php">Сбросить</a></div>
      </form>
      <section class="admin-directory" aria-label="Операции">
        <?php if (!$orders): ?><p class="admin-empty">Операции по этим условиям не найдены.</p><?php endif; ?>
        <ul class="admin-list admin-order-list">
          <?php foreach (array_slice($orders, 0, 30) as $entry): ?>
            <?php [$state, $status] = checkoutStatus($entry); ?>
            <li>
              <a class="admin-order-row" href="admin-orders.php?id=<?= e($entry['id']) ?>">
                <div><strong><?= e($kindOptions[$entry['kind']]) ?> · <?= e($entry['buyer']) ?></strong><small><?= e(substr($entry['id'], 0, 12)) ?> · <?= e(orderDate($entry['created_at'])) ?></small></div>
                <div><strong>$<?= checkoutMoney((int) $entry['total_cents']) ?></strong><small><?= e($gatewayOptions[$entry['gateway']]) ?></small></div>
                <span class="wallet-status <?= $state === 'paid' ? 'wallet-status-paid' : '' ?>"><?= e($status) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($pageNumber > 1 || count($orders) > 30): ?>
          <nav class="admin-pagination" aria-label="Страницы операций">
            <?php if ($pageNumber > 1): ?><a href="?<?= e(http_build_query($filters + ['page' => $pageNumber - 1])) ?>">← Назад</a><?php endif; ?>
            <span>Страница <?= $pageNumber ?></span>
            <?php if (count($orders) > 30 && $pageNumber < 100000): ?><a href="?<?= e(http_build_query($filters + ['page' => $pageNumber + 1])) ?>">Далее →</a><?php endif; ?>
          </nav>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>
</body>
</html>

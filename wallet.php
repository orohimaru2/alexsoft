<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/checkout.php';
require __DIR__ . '/includes/site-settings.php';

try {
    $db = database();
    $account = currentAccount($db);
    if (!$account) {
        $_SESSION['checkout_return'] = 'wallet.php';
        redirect('account.php');
    }
    $accountId = (string) $account['id'];
    $gateways = availableCheckoutGateways($db);
    $message = '';
    $gateway = '';
    $amount = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $gateway = post('gateway');
        $draft = post('draft');
        $amount = str_replace(',', '.', trim(post('amount')));
        if (!preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/D', $amount, $parts)) {
            $message = 'Введите сумму в долларах с точностью до двух знаков.';
        } else {
            $cents = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
            if ($cents < 500 || $cents > 50000) {
                $message = 'Сумма пополнения должна быть от $5 до $500.';
            } elseif (!isset($gateways[$gateway]) || !isset($_SESSION['wallet_drafts'][$draft])) {
                $message = 'Обновите страницу и выберите доступный платёжный шлюз.';
            } else {
                createCheckoutOrder($db, $draft, $accountId, $gateway, [], $cents, 'topup');
                redirect('checkout.php?order=' . $draft);
            }
        }
        http_response_code(422);
    }

    $balance = checkoutMoney(walletBalance($db, $accountId));
    $brand = siteName($db);
    if ($gateways) {
        $draft = bin2hex(random_bytes(16));
        $_SESSION['wallet_drafts'][$draft] = true;
        $_SESSION['wallet_drafts'] = array_slice($_SESSION['wallet_drafts'], -10, null, true);
    }

    $query = $db->prepare("SELECT id, kind, paid_at, total_cents, created_at, payment_state, provider_id FROM softline.orders
        WHERE account_id = :account AND (kind = 'topup' OR gateway = 'balance')
        ORDER BY created_at DESC, id DESC LIMIT 50");
    $query->execute(['account' => $accountId]);
    $orders = $query->fetchAll();
} catch (Throwable $failure) {
    unavailable($failure);
    exit;
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Баланс — <?= e($brand) ?></title>
  <link rel="stylesheet" href="accounts.css">
</head>
<body class="account wallet">
  <svg class="wallet-symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="wallet-icon" viewBox="0 0 24 24"><path d="M4 6h15a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7l13-4m5 8h-5a2 2 0 0 0 0 4h5m-5-2h.01"/></symbol>
    <symbol id="wallet-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="wallet-out" viewBox="0 0 24 24"><path d="M6 18 18 6M8 6h10v10"/></symbol>
    <symbol id="wallet-history" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 1 2.7 6.4M3 6v6h6m3-5v5l3 2"/></symbol>
    <symbol id="wallet-next" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></symbol>
  </svg>
  <header class="account-header">
    <a class="account-brand" href="./"><span>S/</span> <?= e($brand) ?></a>
    <nav class="wallet-nav" aria-label="Навигация кабинета">
      <a href="account.php">Личный кабинет</a>
      <a href="checkout.php">Мои заказы</a>
    </nav>
  </header>
  <main class="wallet-main">
    <h1>Баланс</h1>
    <div class="wallet-grid">
      <section class="wallet-balance" aria-labelledby="wallet-balance-label">
        <div class="wallet-card-icon"><svg aria-hidden="true"><use href="#wallet-icon"/></svg></div>
        <h2 id="wallet-balance-label">Доступно для покупок</h2>
        <p class="wallet-value">$<?= e($balance) ?> <span>USD</span></p>
        <a href="./#catalog">Перейти в каталог <svg aria-hidden="true"><use href="#wallet-next"/></svg></a>
      </section>
      <section class="wallet-panel" aria-labelledby="wallet-topup-label">
        <h2 id="wallet-topup-label"><svg aria-hidden="true"><use href="#wallet-plus"/></svg>Пополнить баланс</h2>
        <?php if ($message !== ''): ?><p class="account-notice" role="alert"><?= e($message) ?></p><?php endif; ?>
        <?php if ($gateways): ?>
          <form method="post" action="wallet.php" class="wallet-form">
            <?= csrfField() ?>
            <input type="hidden" name="draft" value="<?= e($draft) ?>">
            <div class="wallet-form-fields">
              <label>Сумма в USD
                <input name="amount" inputmode="decimal" maxlength="6" aria-describedby="wallet-limit" value="<?= e(substr($amount, 0, 6)) ?>" required>
                <small id="wallet-limit">От $5 до $500</small>
              </label>
              <label>Платёжный шлюз
                <select name="gateway">
                  <?php foreach ($gateways as $id => $label): ?>
                    <option value="<?= e((string) $id) ?>"<?= $gateway === (string) $id ? ' selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>
            <button class="account-button">Создать счёт <svg aria-hidden="true"><use href="#wallet-next"/></svg></button>
          </form>
        <?php else: ?>
          <p class="wallet-muted">Пополнение сейчас недоступно.</p>
        <?php endif; ?>
      </section>
    </div>
    <section class="wallet-panel wallet-history" aria-labelledby="wallet-history-label">
      <h2 id="wallet-history-label"><svg aria-hidden="true"><use href="#wallet-history"/></svg>Последние операции</h2>
      <?php if (!$orders): ?>
        <p class="wallet-muted">Операций пока нет. Пополнения и покупки с баланса появятся здесь.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($orders as $order): ?>
            <?php
            $topup = $order['kind'] === 'topup';
            [$state, $status] = checkoutStatus($order);
            $paid = $state === 'paid';
            $when = new DateTimeImmutable($order['created_at']);
            ?>
            <li>
              <a class="wallet-operation" href="checkout.php?order=<?= e($order['id']) ?>">
                <span class="wallet-operation-icon"><svg aria-hidden="true"><use href="#<?= $topup ? 'wallet-plus' : 'wallet-out' ?>"/></svg></span>
                <span class="wallet-operation-label">
                  <strong><?= $topup ? 'Пополнение' : 'Покупка с баланса' ?></strong>
                  <time datetime="<?= e($when->format(DATE_ATOM)) ?>"><?= e($when->setTimezone(new DateTimeZone('UTC'))->format('d.m.Y · H:i')) ?> UTC</time>
                </span>
                <span class="wallet-operation-total">
                  <strong class="<?= $topup && $paid ? 'wallet-credit' : '' ?>"><?= $topup ? '+' : '−' ?>$<?= checkoutMoney((int) $order['total_cents']) ?></strong>
                  <small class="wallet-status <?= $paid ? 'wallet-status-paid' : '' ?>"><?= e($status) ?></small>
                </span>
                <svg class="wallet-operation-next" aria-hidden="true"><use href="#wallet-next"/></svg>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </main>
</body>
</html>

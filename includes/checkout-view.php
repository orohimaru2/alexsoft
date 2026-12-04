<?php
declare(strict_types=1);

if (!isset($title, $brand)) {
    http_response_code(404);
    exit;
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
<body class="account wallet checkout-page">
  <svg class="wallet-symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="checkout-bag" viewBox="0 0 24 24"><path d="M5 8h14l1 12H4L5 8Zm4 1V6a3 3 0 0 1 6 0v3"/></symbol>
    <symbol id="checkout-card" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 10h18m-14 5h4"/></symbol>
    <symbol id="checkout-file" viewBox="0 0 24 24"><path d="M12 3v12m-4-4 4 4 4-4m-12 5v4h16v-4"/></symbol>
    <symbol id="checkout-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></symbol>
  </svg>
  <header class="account-header">
    <a class="account-brand" href="./"><span>S/</span> <?= e($brand) ?></a>
    <nav class="wallet-nav" aria-label="Навигация заказа">
      <a href="./#catalog">Каталог</a>
      <a href="checkout.php"<?= isset($history) ? ' aria-current="page"' : '' ?>>Мои заказы</a>
      <a href="wallet.php">Баланс</a>
    </nav>
  </header>
  <main class="wallet-main">
    <h1><?= e($title) ?></h1>
    <?php if ($message !== ''): ?><p class="account-notice" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($notice !== ''): ?><p class="account-notice" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if (isset($history)): ?>
      <section class="wallet-panel checkout-history" aria-label="Список заказов">
        <?php if (!$history): ?>
          <p class="wallet-muted">Заказов пока нет.</p>
          <p><a href="./#catalog">Посмотреть каталог</a></p>
        <?php else: ?>
          <ul class="checkout-list">
            <?php foreach ($history as $entry): ?>
              <?php
              [$state, $status] = checkoutStatus($entry);
              $purchased = json_decode($entry['items'], true, 32, JSON_THROW_ON_ERROR);
              $when = new DateTimeImmutable($entry['created_at']);
              ?>
              <li>
                <a class="wallet-operation" href="checkout.php?order=<?= e($entry['id']) ?>">
                  <span class="wallet-operation-icon"><svg aria-hidden="true"><use href="#checkout-bag"/></svg></span>
                  <span class="wallet-operation-label">
                    <strong><?= e($purchased[0]['title'] ?? 'Заказ') ?><?= count($purchased) > 1 ? ' и ещё ' . (count($purchased) - 1) : '' ?></strong>
                    <time datetime="<?= e($when->format(DATE_ATOM)) ?>"><?= e($when->setTimezone(new DateTimeZone('UTC'))->format('d.m.Y H:i')) ?> UTC</time>
                  </span>
                  <span class="wallet-operation-total">
                    <strong>$<?= checkoutMoney((int) $entry['total_cents']) ?></strong>
                    <small class="wallet-status <?= $state === 'paid' ? 'wallet-status-paid' : '' ?>"><?= e($status) ?></small>
                  </span>
                  <svg class="wallet-operation-next" aria-hidden="true"><use href="#checkout-arrow"/></svg>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    <?php else: ?>
      <?php $active = $order && !$topup && $order['paid_at'] && strtotime($order['access_until']) > time(); ?>
      <div class="checkout-grid">
        <section class="wallet-panel" aria-labelledby="checkout-items">
          <h2 id="checkout-items"><svg aria-hidden="true"><use href="#checkout-bag"/></svg><?= $items ? 'Состав заказа' : 'Пополнение' ?></h2>
          <?php if ($order): ?><p class="checkout-reference">Номер операции <code><?= e($orderId) ?></code></p><?php endif; ?>
          <?php if ($items): ?>
            <ul class="checkout-list">
              <?php foreach ($items as $item): ?>
                <li class="checkout-item">
                  <div><strong><?= e($item['title']) ?></strong><small>Лицензия на один год</small></div>
                  <?php if ($active): ?>
                    <a class="checkout-download" href="download.php?order=<?= e($orderId) ?>&amp;item=<?= rawurlencode($item['id']) ?>"><svg aria-hidden="true"><use href="#checkout-file"/></svg>Скачать ZIP</a>
                  <?php elseif (isset($item['cents'])): ?>
                    <strong>$<?= checkoutMoney((int) $item['cents']) ?></strong>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if (!$order): ?><p class="checkout-hint">Разовый платёж за лицензию на 1 год. Продление только по вашей инициативе, без автоматических списаний.</p><?php endif; ?>
        </section>
        <section class="wallet-panel checkout-payment" aria-labelledby="checkout-payment-label">
          <h2 id="checkout-payment-label"><svg aria-hidden="true"><use href="#checkout-card"/></svg>Оплата</h2>
          <div class="checkout-total"><span>Итого</span><strong>$<?= checkoutMoney($total) ?> <small>USD</small></strong></div>
          <?php if ($order): ?>
            <?php [$state, $status] = checkoutStatus($order); ?>
            <p><span class="wallet-status <?= $state === 'paid' ? 'wallet-status-paid' : '' ?>"><?= e($status) ?></span>
              <span class="checkout-method-label"><?= e(CHECKOUT_GATEWAYS[$order['gateway']][0] ?? 'Баланс сайта') ?></span></p>
            <?php if ($state === 'paid'): ?>
              <?php if ($topup): ?>
                <p>Средства зачислены на баланс.</p><a href="wallet.php">К балансу →</a>
              <?php elseif ($active): ?>
                <p>Лицензия действует до <?= e(gmdate('d.m.Y H:i', strtotime($order['access_until']))) ?> UTC.</p>
              <?php else: ?>
                <p>Срок лицензии истёк.</p>
              <?php endif; ?>
            <?php else: ?>
              <?php if ($state === 'closed'): ?>
                <p class="checkout-hint">Если вы уже отправили платёж, сначала проверьте его статус.</p>
                <a href="<?= e($topup ? 'wallet.php' : 'checkout.php?items=' . rawurlencode(implode(',', array_column($items, 'id')))) ?>">Оформить новый счёт</a>
              <?php elseif ($state === 'review'): ?>
                <p class="checkout-hint">Используйте номер операции при обращении в поддержку. Статус можно проверить повторно.</p>
              <?php elseif ($state === 'partial'): ?>
                <p class="checkout-hint">Откройте исходный счёт и проверьте условия доплаты у провайдера.</p>
              <?php endif; ?>
              <form method="post" action="<?= e($returnPath) ?>" class="checkout-form">
                <?= csrfField() ?>
                <?php if (in_array($state, ['waiting', 'partial'], true)): ?>
                  <button class="account-button" name="action" value="pay">Открыть счёт</button>
                <?php endif; ?>
                <?php if ($order['provider_id']): ?>
                  <button class="account-secondary" name="action" value="check">Проверить оплату</button>
                <?php endif; ?>
              </form>
            <?php endif; ?>
          <?php else: ?>
            <p class="checkout-hint">Баланс: $<?= checkoutMoney($balance) ?> · <a href="wallet.php">Пополнить</a></p>
            <?php if ($methods): ?>
              <form method="post" action="<?= e($returnPath) ?>" class="checkout-form">
                <?= csrfField() ?>
                <input type="hidden" name="draft" value="<?= e($draft) ?>">
                <fieldset class="checkout-methods">
                  <legend>Способ оплаты</legend>
                  <?php foreach ($methods as $id => $label): ?>
                    <label>
                      <input type="radio" name="gateway" value="<?= e((string) $id) ?>" required<?= $method === (string) $id ? ' checked' : '' ?>>
                      <span><?= e($label) ?></span>
                    </label>
                  <?php endforeach; ?>
                </fieldset>
                <label class="checkout-terms"><input type="checkbox" name="terms" value="1" required>
                  <span>Я принимаю <a href="rule.html">пользовательское соглашение</a>.</span>
                </label>
                <button class="account-button">Оплатить заказ <svg aria-hidden="true"><use href="#checkout-arrow"/></svg></button>
              </form>
            <?php else: ?>
              <p class="checkout-hint">Сейчас нет доступных способов оплаты для этой суммы.</p>
            <?php endif; ?>
          <?php endif; ?>
        </section>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>

<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';
require __DIR__ . '/includes/pay.php';

$user = currentUser();
if (!$user) {
    header('Location: login.php?next=checkout.php');
    exit;
}

$publicId = trim((string) ($_GET['order'] ?? $_POST['order'] ?? ''));
if (preg_match('/^[0-9a-f-]{36}$/i', $publicId) !== 1) {
    header('Location: account.php');
    exit;
}

$via = (string) ($_GET['via'] ?? 'crypto');
if (!in_array($via, ['crypto', 'telegram', 'stars'], true)) {
    $via = 'crypto';
}
$error = null;
$notice = null;

try {
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT o.id, o.status, o.total, p.provider, p.uuid, p.pay_url, p.tg_url, p.status AS pay_status, p.amount, p.currency
         FROM orders o
         JOIN payments p ON p.order_id = o.id
         WHERE o.public_id::text = :public_id AND o.user_id = :user_id'
    );
    $stmt->execute(['public_id' => $publicId, 'user_id' => (int) $user['id']]);
    $order = $stmt->fetch();
    if (!$order) {
        header('Location: account.php');
        exit;
    }

    $items = $pdo->prepare('SELECT product_name FROM order_items WHERE order_id = :id ORDER BY id');
    $items->execute(['id' => (int) $order['id']]);
    $names = [];
    $description = 'SoftHub';
    foreach ($items->fetchAll() as $item) {
        $next = $description === 'SoftHub' ? (string) $item['product_name'] : $description . ', ' . $item['product_name'];
        if (strlen($next) > 480) {
            break;
        }
        $description = $next;
        $names[] = (string) $item['product_name'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'check') {
        if (!csrfOk()) {
            $error = 'Сессия устарела. Обновите страницу.';
        } elseif (($order['provider'] ?? '') === 'stars') {
            $notice = 'Звёзды подтверждает Telegram. Если оплата прошла, ключ появится в кабинете.';
        } else {
            $status = payRefresh($pdo, (int) $order['id'], $publicId);
            if (in_array($status, ['paid', 'overpaid'], true)) {
                header('Location: account.php?paid=1');
                exit;
            }
            $notice = '2328 ещё не подтвердил оплату. Статус: ' . $status . '.';
            $stmt->execute(['public_id' => $publicId, 'user_id' => (int) $user['id']]);
            $order = $stmt->fetch();
        }
    } elseif ($order['status'] === 'pending' && $via === 'stars') {
        if (!payChannelReady('stars')) {
            $error = payChannelError('stars');
        } else {
            $order['pay_url'] = payStarsOpen($pdo, (int) $order['id'], $publicId, (float) $order['amount'], $description);
            $order['provider'] = 'stars';
        }
    } elseif ($order['status'] === 'pending' && (!is_string($order['uuid']) || $order['uuid'] === '')) {
        if (!payReady()) {
            $error = payChannelError($via === 'telegram' ? 'telegram' : 'crypto');
        } else {
            $invoice = payOpenInvoice(
                $pdo,
                (int) $order['id'],
                $publicId,
                number_format((float) $order['amount'], 2, '.', ''),
                $description
            );
            $order['uuid'] = $invoice['uuid'];
            $order['pay_url'] = $invoice['pay_url'];
            $order['tg_url'] = $invoice['tg_url'];
            $order['pay_status'] = $invoice['status'];
        }
    }
} catch (Throwable $e) {
    $error = $e instanceof RuntimeException
        ? $e->getMessage()
        : 'Не удалось открыть счёт 2328.';
    $order = $order ?? null;
    $names = $names ?? [];
}

if (!isset($order) || !$order) {
    pageOpen('Оплата');
    echo '<main class="panel"><h1>Оплата</h1><p class="error">' . h($error ?? 'Заказ не найден.') . '</p></main>';
    pageClose();
    exit;
}

$cryptoUrl = payHttps($order['pay_url'] ?? '');
$telegramUrl = payHttps($order['tg_url'] ?? '');
$amount = number_format((float) $order['total'], 2, '.', ' ');

pageOpen('Оплата');
?>
<main class="panel">
  <h1>Оплата</h1>
  <p class="muted"><?= h(implode(', ', $names)) ?> · <?= h($amount) ?> ₽</p>
  <?php if ($order['status'] === 'issued'): ?>
    <p class="ok">Оплата подтверждена. Ключ уже в кабинете.</p>
    <p><a class="btn btn-primary" href="account.php">Открыть кабинет</a></p>
  <?php else: ?>
    <?php if (($order['provider'] ?? '') === 'stars'): ?>
      <p class="muted">Счёт на <?= (int) payStarsCount((float) $order['total']) ?> звёзд. Ключ запишется, когда Telegram подтвердит оплату.</p>
    <?php else: ?>
      <p class="muted">Крипта открывается на странице 2328. Telegram — это тот же счёт в их боте.</p>
    <?php endif; ?>
    <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p class="muted"><?= h($notice) ?></p><?php endif; ?>
    <div class="pay-actions">
      <?php if (($order['provider'] ?? '') === 'stars' && $cryptoUrl !== ''): ?>
        <a class="btn btn-primary submit" href="<?= h($cryptoUrl) ?>">Оплатить звёздами</a>
      <?php elseif ($via === 'telegram' && $telegramUrl !== ''): ?>
        <a class="btn btn-primary submit" href="<?= h($telegramUrl) ?>">Оплатить в Telegram</a>
        <?php if ($cryptoUrl !== ''): ?><a class="btn submit" href="<?= h($cryptoUrl) ?>">Оплатить криптой</a><?php endif; ?>
      <?php else: ?>
        <?php if ($cryptoUrl !== ''): ?><a class="btn btn-primary submit" href="<?= h($cryptoUrl) ?>">Оплатить криптой</a><?php endif; ?>
        <?php if ($telegramUrl !== ''): ?><a class="btn submit" href="<?= h($telegramUrl) ?>">Оплатить в Telegram</a><?php endif; ?>
      <?php endif; ?>
    </div>
    <?php if ($cryptoUrl !== '' || $telegramUrl !== ''): ?>
      <form method="post" action="pay.php?order=<?= h(rawurlencode($publicId)) ?>&amp;via=<?= h($via) ?>">
        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
        <input type="hidden" name="order" value="<?= h($publicId) ?>">
        <input type="hidden" name="action" value="check">
        <button class="btn submit" type="submit">Я оплатил, проверить</button>
      </form>
    <?php endif; ?>
  <?php endif; ?>
  <p class="switch"><a href="account.php">В кабинет</a></p>
</main>
<script>
  sessionStorage.removeItem('softhub-cart');
</script>
<?php pageClose(); ?>

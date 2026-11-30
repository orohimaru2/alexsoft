<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';

$user = currentUser();
if (!$user) {
    header('Location: login.php?next=account.php');
    exit;
}

$licenses = [];
$pending = [];
$dbError = null;
try {
    $waiting = db()->prepare(
        'SELECT public_id::text AS public_id, total, created_at
         FROM orders
         WHERE user_id = :user_id AND status = :status
         ORDER BY created_at DESC'
    );
    $waiting->execute(['user_id' => (int) $user['id'], 'status' => 'pending']);
    $pending = $waiting->fetchAll();
    $stmt = db()->prepare(
        'SELECT l.key_code, oi.product_name, oi.plan_name, o.created_at, o.public_id
         FROM licenses l
         JOIN order_items oi ON oi.id = l.order_item_id
         JOIN orders o ON o.id = oi.order_id
         WHERE o.user_id = :user_id
         ORDER BY o.created_at DESC, l.id DESC'
    );
    $stmt->execute(['user_id' => (int) $user['id']]);
    $licenses = $stmt->fetchAll();
} catch (Throwable $e) {
    $dbError = 'Не удалось прочитать лицензии.';
}

pageOpen('Кабинет');
?>
<main class="panel wide">
  <h1>Кабинет</h1>
  <p class="muted"><?= h($user['name']) ?> · <?= h($user['email']) ?> · <?= isAdmin($user) ? 'Администратор' : 'Клиент' ?></p>
  <?php if (isAdmin($user)): ?><p><a class="btn btn-primary" href="admin.php">Админ-панель</a></p><?php endif; ?>
  <?php if (isset($_GET['paid'])): ?><p class="ok">Оплата прошла. Ключ лежит ниже.</p><?php endif; ?>
  <?php if ($dbError): ?><p class="error"><?= h($dbError) ?></p><?php endif; ?>
  <?php if ($pending): ?>
    <div class="licenses">
      <?php foreach ($pending as $order): ?>
        <article class="license">
          <div>
            <h2>Ждёт оплату</h2>
            <div class="muted"><?= h(number_format((float) $order['total'], 2, '.', ' ')) ?> ₽ · <?= h((new DateTimeImmutable($order['created_at']))->format('d.m.Y H:i')) ?></div>
          </div>
          <a class="btn btn-primary" href="pay.php?order=<?= h(rawurlencode($order['public_id'])) ?>">Оплатить</a>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (!$licenses && !$pending): ?>
    <div class="empty">
      <p>Пока нет купленного софта. Выберите программу в каталоге и оформите корзину — ключ появится здесь.</p>
      <a class="btn btn-primary" href="index.php#catalog">Перейти в каталог <?= uiIcon('arrow', 16) ?></a>
    </div>
  <?php else: ?>
    <div class="licenses">
      <?php foreach ($licenses as $license): ?>
        <article class="license">
          <div>
            <h2><?= h($license['product_name']) ?></h2>
            <div class="muted"><?= h($license['plan_name']) ?> · <?= h((new DateTimeImmutable($license['created_at']))->format('d.m.Y H:i')) ?></div>
            <div class="key"><?= h($license['key_code']) ?></div>
          </div>
          <button class="btn copy" type="button" data-key="<?= h($license['key_code']) ?>">Копировать ключ</button>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<script>
  if (location.search.indexOf('ordered=1') !== -1) sessionStorage.removeItem('softhub-cart');
  document.querySelectorAll('.copy').forEach((button) => {
    button.addEventListener('click', async () => {
      const key = button.dataset.key || '';
      let copied = false;
      try {
        await navigator.clipboard.writeText(key);
        copied = true;
      } catch (error) {
        const area = document.createElement('textarea');
        area.value = key;
        document.body.appendChild(area);
        area.select();
        copied = document.execCommand('copy');
        area.remove();
      }
      button.textContent = copied ? 'Скопировано' : 'Ключ уже на карточке';
      setTimeout(() => { button.textContent = 'Копировать ключ'; }, 1400);
    });
  });
</script>
<?php pageClose(); ?>

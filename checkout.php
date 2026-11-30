<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';
require __DIR__ . '/includes/pay.php';

$user = currentUser();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$user) {
        header('Location: login.php?next=checkout.php');
        exit;
    }
    if (!csrfOk()) {
        $error = 'Сессия устарела. Обновите страницу и отправьте корзину снова.';
    } else {
        $raw = (string) ($_POST['items'] ?? '');
        $items = json_decode($raw, true);
        if (!is_array($items) || $items === [] || strlen($raw) > 8000) {
            $error = 'Корзина пустая или повреждена.';
        } else {
            $wanted = [];
            foreach (array_slice($items, 0, 12) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string) ($item['name'] ?? ''));
                $qty = (int) ($item['qty'] ?? 1);
                if ($name === '' || strlen($name) > 160) {
                    continue;
                }
                $qty = max(1, min(10, $qty));
                $wanted[$name] = min(10, ($wanted[$name] ?? 0) + $qty);
            }
            $channel = (string) ($_POST['channel'] ?? 'crypto');
            if (!in_array($channel, ['crypto', 'telegram', 'stars'], true)) {
                $channel = 'crypto';
            }
            if (!$wanted) {
                $error = 'В корзине нет программ.';
            } elseif (!payChannelReady($channel)) {
                $error = payChannelError($channel);
            } else {
                try {
                    $pdo = db();
                    $find = $pdo->prepare(
                        'SELECT p.id AS product_id, p.name, pl.id AS plan_id, pl.name AS plan_name, pl.price
                         FROM products p
                         JOIN plans pl ON pl.product_id = p.id
                         WHERE p.name = :name
                         ORDER BY pl.is_default DESC, pl.price
                         LIMIT 1'
                    );
                    $lines = [];
                    foreach ($wanted as $name => $qty) {
                        $find->execute(['name' => $name]);
                        $product = $find->fetch();
                        if (!$product) {
                            throw new RuntimeException('В каталоге нет «' . $name . '».');
                        }
                        $product['qty'] = $qty;
                        $lines[] = $product;
                    }

                    $pdo->beginTransaction();
                    $total = 0.0;
                    foreach ($lines as $line) {
                        $total += (float) $line['price'] * $line['qty'];
                    }
                    $amount = number_format($total, 2, '.', '');
                    $order = $pdo->prepare(
                        'INSERT INTO orders (customer_name, email, total, status, user_id)
                         VALUES (:name, :email, :total, :status, :user_id)
                         RETURNING id, public_id::text AS public_id'
                    );
                    $order->execute([
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'total' => $amount,
                        'status' => 'pending',
                        'user_id' => (int) $user['id'],
                    ]);
                    $created = $order->fetch();
                    $orderId = (int) $created['id'];
                    $publicId = (string) $created['public_id'];

                    $itemStmt = $pdo->prepare(
                        'INSERT INTO order_items (order_id, product_id, plan_id, product_name, plan_name, quantity, unit_price)
                         VALUES (:order_id, :product_id, :plan_id, :product_name, :plan_name, :quantity, :unit_price)'
                    );
                    foreach ($lines as $line) {
                        $itemStmt->execute([
                            'order_id' => $orderId,
                            'product_id' => $line['product_id'],
                            'plan_id' => $line['plan_id'],
                            'product_name' => $line['name'],
                            'plan_name' => $line['plan_name'],
                            'quantity' => $line['qty'],
                            'unit_price' => $line['price'],
                        ]);
                    }
                    $pdo->prepare(
                        'INSERT INTO payments (order_id, order_ref, amount, currency)
                         VALUES (:order_id, :order_ref, :amount, :currency)'
                    )->execute([
                        'order_id' => $orderId,
                        'order_ref' => $publicId,
                        'amount' => $amount,
                        'currency' => 'RUB',
                    ]);
                    $pdo->commit();
                    header('Location: pay.php?order=' . rawurlencode($publicId) . '&via=' . $channel);
                    exit;
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Заказ не записался. Проверьте соединение с PostgreSQL.';
                }
            }
        }
    }
}

pageOpen('Оформление');
?>
<main class="panel">
  <h1>Оформление</h1>
  <?php if (!$user): ?>
    <p class="muted">Войдите, чтобы оплатить заказ. Корзина сохранится в этой вкладке.</p>
    <p><a class="btn btn-primary" href="login.php?next=checkout.php">Войти и продолжить</a></p>
    <p class="switch">Нет аккаунта? <a href="register.php?next=<?= h(rawurlencode('checkout.php')) ?>">Зарегистрироваться</a></p>
  <?php else: ?>
    <p class="muted">Цена берётся из базы. Крипта и Telegram идут через 2328, звёзды — отдельным ботом. Ключ появится в кабинете после оплаты.</p>
    <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
    <ul class="muted" id="preview"></ul>
    <?php
      $payButtons = [];
      if (payStore()['crypto_enabled'] === '1') {
          $payButtons['crypto'] = 'Оплатить криптой';
      }
      if (payStore()['telegram_enabled'] === '1') {
          $payButtons['telegram'] = 'Оплатить в Telegram';
      }
      if (payStore()['stars_enabled'] === '1') {
          $payButtons['stars'] = 'Оплатить звёздами';
      }
    ?>
    <?php if (!$payButtons): ?>
      <p class="error">Все способы оплаты выключены. Включите их в настройках админки.</p>
    <?php else: ?>
    <form method="post" action="checkout.php" id="order-form">
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="items" id="items" value="">
      <div class="pay-actions">
        <?php $first = true; foreach ($payButtons as $code => $label): ?>
          <button class="btn<?= $first ? ' btn-primary' : '' ?> submit place" type="submit" name="channel" value="<?= h($code) ?>"><?= h($label) ?></button>
          <?php $first = false; ?>
        <?php endforeach; ?>
      </div>
    </form>
    <?php endif; ?>
    <p class="switch"><a href="index.php#catalog">Вернуться в каталог</a></p>
  <?php endif; ?>
</main>
<script>
  const raw = sessionStorage.getItem('softhub-cart') || '[]';
  let cart = [];
  try { cart = JSON.parse(raw); } catch (error) { cart = []; }
  if (!Array.isArray(cart)) cart = [];
  const preview = document.getElementById('preview');
  const items = document.getElementById('items');
  const places = document.querySelectorAll('.place');
  if (preview) {
    if (cart.length === 0) {
      preview.textContent = 'Корзина пуста.';
      places.forEach((button) => { button.disabled = true; });
    } else {
      cart.forEach((row) => {
        const li = document.createElement('li');
        li.textContent = (row.name || 'Программа') + ' × ' + (row.qty || 1);
        preview.appendChild(li);
      });
    }
  }
  if (items) items.value = JSON.stringify(cart.map((row) => ({ name: row.name, qty: row.qty || 1 })));
</script>
<?php pageClose(); ?>

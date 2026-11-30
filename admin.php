<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';

$user = currentUser();
if (!$user) {
    header('Location: login.php?next=admin.php');
    exit;
}
if (!isAdmin($user)) {
    header('Location: account.php');
    exit;
}

$notice = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetId = (int) ($_POST['user_id'] ?? 0);
    $role = (string) ($_POST['role'] ?? '');
    if (!csrfOk()) {
        $error = 'Сессия устарела. Обновите страницу.';
    } elseif (!in_array($role, ['client', 'admin'], true) || $targetId <= 0) {
        $error = 'Не удалось сменить роль.';
    } else {
        try {
            $pdo = db();
            $current = $pdo->prepare('SELECT role FROM users WHERE id = :id');
            $current->execute(['id' => $targetId]);
            $previous = $current->fetchColumn();
            if (!is_string($previous)) {
                $error = 'Пользователь не найден.';
            } elseif ($previous === 'admin' && $role === 'client') {
                $admins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                if ($admins <= 1) {
                    $error = 'Нельзя снять роль с последнего администратора.';
                }
            }
            if ($error === null && is_string($previous) && $previous !== $role) {
                $update = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                $update->execute(['role' => $role, 'id' => $targetId]);
                $notice = 'Роль обновлена.';
                if ($targetId === (int) $user['id'] && $role === 'client') {
                    header('Location: account.php');
                    exit;
                }
            }
        } catch (Throwable $e) {
            $error = 'База не сохранила роль.';
        }
    }
}

$stats = ['users' => 0, 'clients' => 0, 'admins' => 0, 'products' => 0, 'categories' => 0, 'orders' => 0];
$people = [];
$orders = [];
try {
    $row = db()->query(
        "SELECT
            (SELECT COUNT(*) FROM users) AS users,
            (SELECT COUNT(*) FROM users WHERE role = 'client') AS clients,
            (SELECT COUNT(*) FROM users WHERE role = 'admin') AS admins,
            (SELECT COUNT(*) FROM products) AS products,
            (SELECT COUNT(*) FROM categories) AS categories,
            (SELECT COUNT(*) FROM orders) AS orders"
    )->fetch();
    if ($row) {
        foreach ($stats as $key => $value) {
            $stats[$key] = (int) $row[$key];
        }
    }
    $people = db()->query(
        "SELECT id, name, email, role, created_at
         FROM users
         ORDER BY CASE WHEN role = 'admin' THEN 0 ELSE 1 END, id"
    )->fetchAll();
    $orders = db()->query(
        "SELECT customer_name, email, total, status, created_at
         FROM orders
         ORDER BY created_at DESC
         LIMIT 12"
    )->fetchAll();
} catch (Throwable $e) {
    $error = $error ?? 'Часть данных панели не прочиталась.';
}

$roleLabel = ['client' => 'Клиент', 'admin' => 'Администратор'];
$statusLabel = ['pending' => 'Ждёт оплату', 'issued' => 'Выдан', 'cancelled' => 'Отменён'];

pageOpen('Админка');
?>
<main class="panel wide">
  <h1>Админ-панель</h1>
  <p class="muted"><?= h($user['name']) ?>, вы вошли как администратор.</p>
  <?php if ($notice): ?><p class="ok"><?= h($notice) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

  <div class="stats">
    <div class="stat-box"><b><?= $stats['clients'] ?></b><span class="muted">Клиенты</span></div>
    <div class="stat-box"><b><?= $stats['admins'] ?></b><span class="muted">Администраторы</span></div>
    <div class="stat-box"><b><?= $stats['products'] ?></b><span class="muted">Программы</span></div>
    <div class="stat-box"><b><?= $stats['orders'] ?></b><span class="muted">Заказы</span></div>
  </div>

  <p class="actions">
    <a class="btn btn-primary" href="manage.php">Категории и программы</a>
    <a class="btn" href="settings.php">Настройки оплаты</a>
  </p>

  <h2>Пользователи</h2>
  <table class="table">
    <thead>
      <tr><th>Имя</th><th>Почта</th><th>С</th><th>Роль</th></tr>
    </thead>
    <tbody>
      <?php foreach ($people as $person): ?>
        <tr>
          <td><?= h($person['name']) ?></td>
          <td><?= h($person['email']) ?></td>
          <td><?= h((new DateTimeImmutable($person['created_at']))->format('d.m.Y')) ?></td>
          <td>
            <form class="inline" method="post" action="admin.php">
              <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
              <input type="hidden" name="user_id" value="<?= (int) $person['id'] ?>">
              <select name="role" aria-label="Роль <?= h($person['name']) ?>">
                <?php foreach ($roleLabel as $code => $label): ?>
                  <option value="<?= h($code) ?>"<?= $person['role'] === $code ? ' selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn" type="submit">Сохранить</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <h2>Последние заказы</h2>
  <?php if (!$orders): ?>
    <p class="muted">Заказов пока нет.</p>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr><th>Клиент</th><th>Почта</th><th>Сумма</th><th>Статус</th><th>Дата</th></tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $order): ?>
          <tr>
            <td><?= h($order['customer_name']) ?></td>
            <td><?= h($order['email']) ?></td>
            <td><?= h(number_format((float) $order['total'], 0, ',', ' ')) ?> ₽</td>
            <td><?= h($statusLabel[$order['status']] ?? $order['status']) ?></td>
            <td><?= h((new DateTimeImmutable($order['created_at']))->format('d.m.Y H:i')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</main>
<?php pageClose(); ?>

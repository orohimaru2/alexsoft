<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';

if ($already = currentUser()) {
    $next = safeNext($_GET['next'] ?? 'account.php');
    header('Location: ' . ($next === 'account.php' && isAdmin($already) ? 'admin.php' : $next));
    exit;
}

$errors = [];
$email = '';
$next = safeNext($_POST['next'] ?? $_GET['next'] ?? 'account.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = normalizeEmail((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrfOk()) {
        $errors[] = 'Сессия устарела. Отправьте форму ещё раз.';
    } elseif ($email === '' || $password === '') {
        $errors[] = 'Введите почту и пароль.';
    } else {
        try {
            $stmt = db()->prepare('SELECT id, password_hash, role FROM users WHERE email = :email');
            $stmt->execute(['email' => $email]);
            $row = $stmt->fetch();
            if (!$row || !password_verify($password, (string) $row['password_hash'])) {
                $errors[] = 'Неверная почта или пароль.';
            } else {
                loginUser((int) $row['id']);
                if ($next === 'account.php' && ($row['role'] ?? '') === 'admin') {
                    $next = 'admin.php';
                }
                header('Location: ' . $next);
                exit;
            }
        } catch (Throwable $e) {
            $errors[] = 'База сейчас недоступна.';
        }
    }
}

pageOpen('Вход');
?>
<main class="panel">
  <h1>Вход</h1>
  <p class="muted">Ключи от купленного софта лежат в кабинете.</p>
  <?php foreach ($errors as $error): ?><p class="error"><?= h($error) ?></p><?php endforeach; ?>
  <form method="post" action="login.php">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label for="email">Почта</label>
    <input id="email" name="email" type="email" required maxlength="160" autocomplete="email" value="<?= h($email) ?>">
    <label for="password">Пароль</label>
    <input id="password" name="password" type="password" required maxlength="72" autocomplete="current-password">
    <button class="btn btn-primary submit" type="submit">Войти</button>
  </form>
  <p class="switch">Нет аккаунта? <a href="register.php?next=<?= h(rawurlencode($next)) ?>">Зарегистрироваться</a></p>
</main>
<?php pageClose(); ?>

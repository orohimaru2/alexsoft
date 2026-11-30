<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';

if (currentUser()) {
    header('Location: account.php');
    exit;
}

$errors = [];
$name = '';
$email = '';
$next = safeNext($_POST['next'] ?? $_GET['next'] ?? 'account.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = normalizeEmail((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $again = (string) ($_POST['password_again'] ?? '');

    if (!csrfOk()) {
        $errors[] = 'Сессия устарела. Отправьте форму ещё раз.';
    }
    if (preg_match('/^[\p{L}\p{N} ._-]{2,80}$/u', $name) !== 1) {
        $errors[] = 'Имя: от 2 до 80 букв, без служебных символов.';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 160) {
        $errors[] = 'Нужна обычная почта, не длиннее 160 символов.';
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Пароль: от 8 до 72 символов.';
    }
    if ($password !== $again) {
        $errors[] = 'Пароли не совпадают.';
    }

    if (!$errors) {
        try {
            $stmt = db()->prepare(
                'INSERT INTO users (email, name, password_hash)
                 VALUES (:email, :name, :hash)
                 RETURNING id'
            );
            $stmt->execute([
                'email' => $email,
                'name' => $name,
                'hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            $id = (int) $stmt->fetchColumn();
            loginUser($id);
            header('Location: ' . $next);
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                $errors[] = 'Такая почта уже зарегистрирована. Войдите.';
            } else {
                $errors[] = 'База не записала аккаунт. Проверьте, что PostgreSQL запущен.';
            }
        }
    }
}

pageOpen('Регистрация');
?>
<main class="panel">
  <h1>Регистрация</h1>
  <p class="muted">Аккаунт нужен, чтобы забрать ключи в личный кабинет.</p>
  <?php foreach ($errors as $error): ?><p class="error"><?= h($error) ?></p><?php endforeach; ?>
  <form method="post" action="register.php">
    <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label for="name">Имя</label>
    <input id="name" name="name" type="text" required maxlength="80" autocomplete="name" value="<?= h($name) ?>">
    <label for="email">Почта</label>
    <input id="email" name="email" type="email" required maxlength="160" autocomplete="email" value="<?= h($email) ?>">
    <label for="password">Пароль</label>
    <input id="password" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password">
    <label for="password_again">Пароль ещё раз</label>
    <input id="password_again" name="password_again" type="password" required minlength="8" maxlength="72" autocomplete="new-password">
    <button class="btn btn-primary submit" type="submit">Создать аккаунт</button>
  </form>
  <p class="switch">Уже есть аккаунт? <a href="login.php?next=<?= h(rawurlencode($next)) ?>">Войти</a></p>
</main>
<?php pageClose(); ?>

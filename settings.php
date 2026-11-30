<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/ui.php';
require __DIR__ . '/includes/pay.php';

$user = currentUser();
if (!$user) {
    header('Location: login.php?next=admin.php');
    exit;
}
if (!isAdmin($user)) {
    header('Location: account.php');
    exit;
}

$parts = [
    'crypto' => 'Крипта',
    'telegram' => 'Telegram',
    'stars' => 'Звёзды',
];
$part = (string) ($_GET['part'] ?? $_POST['part'] ?? 'crypto');
if (!isset($parts[$part])) {
    $part = 'crypto';
}

$notice = null;
$error = null;
if (($_GET['ok'] ?? '') === 'saved') {
    $notice = 'Раздел «' . $parts[$part] . '» сохранён.';
}
if (($_GET['ok'] ?? '') === 'connect') {
    $notice = 'Настройки звёзд сохранены, бот подключён к адресу сайта.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfOk()) {
        $error = 'Сессия устарела. Откройте раздел ещё раз.';
    } else {
        try {
            $store = payStore();
            $public = rtrim(trim((string) ($_POST['public_url'] ?? $store['public_url'])), '/');
            if ($public !== '' && preg_match('#^https://\S+$#', $public) !== 1) {
                throw new RuntimeException('Публичный адрес должен начинаться с https://');
            }
            if ($part === 'crypto') {
                $project = trim((string) ($_POST['pay2328_project'] ?? ''));
                if ($project !== '' && preg_match('/^[0-9a-fA-F-]{8,64}$/', $project) !== 1) {
                    throw new RuntimeException('UUID проекта 2328 состоит из цифр, латинских букв и дефисов.');
                }
                $pairs = [
                    'crypto_enabled' => (($_POST['crypto_enabled'] ?? '') === '1') ? '1' : '0',
                    'public_url' => $public,
                    'pay2328_project' => $project,
                ];
                $key = trim((string) ($_POST['pay2328_key'] ?? ''));
                if ($key !== '') {
                    $pairs['pay2328_key'] = $key;
                }
                paySave($pairs);
            } elseif ($part === 'telegram') {
                paySave([
                    'telegram_enabled' => (($_POST['telegram_enabled'] ?? '') === '1') ? '1' : '0',
                ]);
            } else {
                $rub = str_replace(',', '.', trim((string) ($_POST['stars_rub'] ?? '2')));
                if (!is_numeric($rub) || (float) $rub <= 0 || (float) $rub > 10000) {
                    throw new RuntimeException('Цена одной звезды должна быть больше нуля.');
                }
                $secret = $store['stars_secret'] !== '' ? $store['stars_secret'] : bin2hex(random_bytes(16));
                $pairs = [
                    'stars_enabled' => (($_POST['stars_enabled'] ?? '') === '1') ? '1' : '0',
                    'public_url' => $public,
                    'stars_rub' => number_format((float) $rub, 2, '.', ''),
                    'stars_secret' => $secret,
                ];
                $token = trim((string) ($_POST['stars_bot_token'] ?? ''));
                if ($token !== '') {
                    if (preg_match('/^\d+:[A-Za-z0-9_-]+$/', $token) !== 1) {
                        throw new RuntimeException('Токен бота выглядит как число, двоеточие и секрет.');
                    }
                    $pairs['stars_bot_token'] = $token;
                }
                paySave($pairs);
                if (isset($_POST['connect'])) {
                    $saved = payStore(true);
                    if ($saved['stars_bot_token'] === '' || !payHttpsReady($saved['public_url'])) {
                        throw new RuntimeException('Чтобы подключить бота, сохраните токен и публичный HTTPS-адрес.');
                    }
                    payTelegram('setWebhook', [
                        'url' => $saved['public_url'] . '/pay-stars.php',
                        'secret_token' => $saved['stars_secret'],
                        'allowed_updates' => ['message', 'pre_checkout_query'],
                    ]);
                    header('Location: settings.php?part=stars&ok=connect');
                    exit;
                }
            }
            header('Location: settings.php?part=' . rawurlencode($part) . '&ok=saved');
            exit;
        } catch (Throwable $e) {
            $error = $e instanceof RuntimeException ? $e->getMessage() : 'Настройки не записались.';
        }
    }
}

$store = payStore();
$webhook = $store['public_url'] !== '' ? $store['public_url'] . '/pay-stars.php' : '';

pageOpen('Настройки оплаты');
?>
<main class="panel wide">
  <h1>Настройки оплаты</h1>
  <p class="muted">Разделы сохраняются отдельно. Ключи в страницу обратно не подставляются.</p>
  <p><a class="btn" href="admin.php">К панели</a></p>
  <?php if ($notice): ?><p class="ok"><?= h($notice) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

  <nav class="section-nav">
    <?php foreach ($parts as $code => $label): ?>
      <a href="settings.php?part=<?= h($code) ?>"<?= $code === $part ? ' class="is-on"' : '' ?>><?= h($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($part === 'crypto'): ?>
    <form class="card-form" method="post" action="settings.php?part=crypto">
      <h2>Крипта через 2328</h2>
      <p class="hint">Покупатель выбирает монету на странице 2328. Ключ выдаётся после статуса «оплачено».</p>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="part" value="crypto">
      <label for="crypto-enabled">Приём крипты</label>
      <select id="crypto-enabled" name="crypto_enabled">
        <option value="1"<?= $store['crypto_enabled'] === '1' ? ' selected' : '' ?>>Включён</option>
        <option value="0"<?= $store['crypto_enabled'] !== '1' ? ' selected' : '' ?>>Выключен</option>
      </select>
      <label for="public-url">Публичный адрес сайта</label>
      <input id="public-url" name="public_url" type="text" maxlength="200" value="<?= h($store['public_url']) ?>" placeholder="https://shop.example">
      <p class="hint">2328 не принимает http://127.0.0.1. Сюда же придёт уведомление об оплате.</p>
      <label for="project">UUID проекта</label>
      <input id="project" name="pay2328_project" type="text" maxlength="64" value="<?= h($store['pay2328_project']) ?>" autocomplete="off">
      <label for="api-key">API-ключ</label>
      <input id="api-key" name="pay2328_key" type="password" maxlength="200" value="" autocomplete="new-password" placeholder="<?= $store['pay2328_key'] !== '' ? 'Ключ уже сохранён' : 'Ключ из кабинета 2328' ?>">
      <button class="btn btn-primary submit" type="submit">Сохранить крипту</button>
    </form>
  <?php elseif ($part === 'telegram'): ?>
    <form class="card-form" method="post" action="settings.php?part=telegram">
      <h2>Telegram</h2>
      <p class="hint">Это тот же счёт 2328, только ссылка открывает их бота. Проект, ключ и адрес сайта берутся из раздела «Крипта». Это не звёзды Telegram.</p>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="part" value="telegram">
      <label for="telegram-enabled">Кнопка в оформлении</label>
      <select id="telegram-enabled" name="telegram_enabled">
        <option value="1"<?= $store['telegram_enabled'] === '1' ? ' selected' : '' ?>>Включена</option>
        <option value="0"<?= $store['telegram_enabled'] !== '1' ? ' selected' : '' ?>>Выключена</option>
      </select>
      <p class="hint"><?= payChannelReady('telegram') ? 'Сейчас кнопка может создать счёт.' : 'Кнопка появится в оформлении, а счёт создастся после заполненного раздела «Крипта».' ?></p>
      <button class="btn btn-primary submit" type="submit">Сохранить Telegram</button>
    </form>
  <?php else: ?>
    <form class="card-form" method="post" action="settings.php?part=stars">
      <h2>Звёзды Telegram</h2>
      <p class="hint">Отдельный бот и валюта XTR. Цена в рублях переводится в звёзды по курсу ниже. 2328 звёзды не принимает.</p>
      <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
      <input type="hidden" name="part" value="stars">
      <label for="stars-enabled">Приём звёзд</label>
      <select id="stars-enabled" name="stars_enabled">
        <option value="1"<?= $store['stars_enabled'] === '1' ? ' selected' : '' ?>>Включён</option>
        <option value="0"<?= $store['stars_enabled'] !== '1' ? ' selected' : '' ?>>Выключен</option>
      </select>
      <label for="stars-public">Публичный адрес сайта</label>
      <input id="stars-public" name="public_url" type="text" maxlength="200" value="<?= h($store['public_url']) ?>" placeholder="https://shop.example">
      <label for="stars-rub">Рублей за одну звезду</label>
      <input id="stars-rub" name="stars_rub" type="text" inputmode="decimal" required value="<?= h($store['stars_rub']) ?>">
      <label for="stars-token">Токен бота</label>
      <input id="stars-token" name="stars_bot_token" type="password" maxlength="200" value="" autocomplete="new-password" placeholder="<?= $store['stars_bot_token'] !== '' ? 'Токен уже сохранён' : '123456:AA...' ?>">
      <p class="hint">Вебхук: <?= $webhook !== '' ? h($webhook) : 'появится после публичного адреса' ?></p>
      <div class="actions">
        <button class="btn btn-primary submit" type="submit">Сохранить звёзды</button>
        <button class="btn submit" type="submit" name="connect" value="1">Сохранить и подключить бота</button>
      </div>
    </form>
  <?php endif; ?>
</main>
<?php pageClose(); ?>

<?php
declare(strict_types=1);

function uiIcon(string $name, int $size = 18): string
{
    $paths = [
        'spark' => '<path d="M12 2.2 13.8 8.2 20 10l-6.2 1.8L12 17.8 10.2 11.8 4 10l6.2-1.8Z"/>',
        'user' => '<circle cx="12" cy="8" r="3.2"/><path d="M5 19.2a7 7 0 0 1 14 0"/>',
        'key' => '<circle cx="8" cy="15" r="3.2"/><path d="M11 15h9l-2 2 2 2h-3"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    ];
    $body = $paths[$name] ?? $paths['spark'];

    return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function pageOpen(string $title): void
{
    $user = currentUser();
    ?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#070814">
<title><?= h($title) ?> — SoftHub</title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%236d5ef5'/%3E%3Cpath d='M16 6.5 18.2 13 25 15l-6.8 2L16 23.5 13.8 17 7 15l6.8-2Z' fill='white'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Unbounded:wght@500;700&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #070814;
    --text: #f5f7fb;
    --muted: #9aa3b8;
    --line: rgba(255, 255, 255, 0.1);
    --violet: #6d5ef5;
    --mint: #3ee0c5;
    --gold: #f5c16c;
  }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    min-height: 100vh;
    color: var(--text);
    background: var(--ink);
    font-family: Manrope, "Segoe UI", sans-serif;
    line-height: 1.5;
  }
  body::before, body::after {
    content: "";
    position: fixed;
    width: 46vw;
    height: 46vw;
    border-radius: 50%;
    filter: blur(40px);
    pointer-events: none;
    z-index: 0;
  }
  body::before { top: -12vw; left: -8vw; background: radial-gradient(circle, rgba(109, 94, 245, 0.45), transparent 68%); }
  body::after { right: -10vw; bottom: -14vw; background: radial-gradient(circle, rgba(62, 224, 197, 0.2), transparent 70%); }
  a { color: inherit; }
  button, input { font: inherit; color: inherit; }
  .page { position: relative; z-index: 1; }
  .nav {
    position: sticky;
    top: 0;
    z-index: 5;
    backdrop-filter: blur(18px);
    background: rgba(7, 8, 20, 0.72);
    border-bottom: 1px solid var(--line);
  }
  .nav-inner, .wrap { width: min(1180px, calc(100% - 40px)); margin: 0 auto; }
  .nav-inner { min-height: 74px; display: flex; align-items: center; gap: 18px; }
  .logo {
    display: flex; align-items: center; gap: 10px; text-decoration: none;
    font-family: Unbounded, Manrope, sans-serif; font-weight: 700; letter-spacing: -0.04em;
  }
  .logo-mark {
    width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center; color: white;
    background: linear-gradient(160deg, #b7b0ff, var(--violet) 55%, var(--mint));
  }
  .nav-links { display: flex; gap: 18px; list-style: none; margin: 0; padding: 0; }
  .nav-links a { color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 700; }
  .nav-links a:hover { color: var(--text); }
  .nav-actions { margin-left: auto; display: flex; gap: 10px; align-items: center; }
  .btn {
    border: 0; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center;
    gap: 8px; height: 42px; padding: 0 16px; border-radius: 12px; font-weight: 700; color: var(--text); background: rgba(255,255,255,0.03);
    border: 1px solid var(--line);
  }
  .btn-primary { color: white; border: 0; background: linear-gradient(180deg, #9d96ff, var(--violet)); }
  .panel {
    width: min(480px, calc(100% - 32px));
    margin: 48px auto 64px;
    padding: 28px;
    border-radius: 24px;
    border: 1px solid var(--line);
    background: rgba(16, 19, 36, 0.78);
  }
  .wide { width: min(980px, calc(100% - 32px)); }
  h1 { margin: 0 0 8px; font-family: Unbounded, Manrope, sans-serif; letter-spacing: -0.04em; font-size: 32px; }
  .muted { color: var(--muted); }
  label { display: block; margin: 14px 0 6px; font-size: 13px; font-weight: 700; }
  input[type="text"], input[type="email"], input[type="password"], input[type="number"], select, textarea {
    width: 100%; padding: 12px; border-radius: 12px;
    border: 1px solid var(--line); background: rgba(255,255,255,0.04); outline: none;
  }
  input[type="text"], input[type="email"], input[type="password"], input[type="number"], select { height: 46px; padding: 0 12px; }
  textarea { min-height: 96px; resize: vertical; }
  input:focus, select:focus, textarea:focus { border-color: rgba(62, 224, 197, 0.7); }
  .forms { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; align-items: start; }
  .card-form { padding: 18px; border-radius: 18px; border: 1px solid var(--line); background: rgba(255,255,255,0.03); }
  .card-form h2 { margin: 0; font-family: Unbounded, Manrope, sans-serif; font-size: 20px; }
  .ok { margin: 0 0 12px; color: #b6ffe8; }
  .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 18px 0 28px; }
  .stat-box { padding: 14px; border-radius: 16px; border: 1px solid var(--line); background: rgba(255,255,255,0.03); }
  .stat-box b { display: block; font-family: Unbounded, Manrope, sans-serif; font-size: 24px; }
  .table { width: 100%; border-collapse: collapse; margin: 8px 0 28px; }
  .table th, .table td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--line); font-size: 14px; vertical-align: middle; }
  .table th { color: var(--muted); font-size: 12px; letter-spacing: 0.06em; text-transform: uppercase; }
  .inline { display: flex; gap: 8px; align-items: center; }
  .inline select { width: auto; height: 36px; }
  .error {
    margin: 0 0 12px; padding: 10px 12px; border-radius: 12px;
    background: rgba(255, 143, 171, 0.12); color: #ffc2d1; font-size: 14px;
  }
  .submit { width: 100%; margin-top: 18px; height: 48px; }
  .pay-actions { display: grid; gap: 10px; margin-top: 18px; }
  .pay-actions .submit { margin-top: 0; }
  .section-nav { display: flex; flex-wrap: wrap; gap: 8px; margin: 18px 0; }
  .section-nav a {
    text-decoration: none; color: var(--muted); border: 1px solid var(--line); border-radius: 999px;
    padding: 8px 14px; font-size: 14px; font-weight: 700;
  }
  .section-nav a.is-on { color: white; border-color: transparent; background: linear-gradient(180deg, #9d96ff, var(--violet)); }
  .hint { margin: 8px 0 0; color: var(--muted); font-size: 13px; }
  .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 18px; }
  .actions .submit { width: auto; margin-top: 0; }
  .switch { margin: 16px 0 0; font-size: 14px; }
  .switch a { color: #c9c4ff; }
  .licenses { display: grid; gap: 14px; margin-top: 22px; }
  .license {
    display: grid; grid-template-columns: 1fr auto; gap: 12px; align-items: center;
    padding: 16px; border-radius: 18px; border: 1px solid var(--line); background: rgba(255,255,255,0.03);
  }
  .license h2 { margin: 0 0 4px; font-size: 18px; font-family: Unbounded, Manrope, sans-serif; }
  .key {
    margin-top: 8px; font-family: ui-monospace, Consolas, monospace; letter-spacing: 0.04em; color: var(--gold);
  }
  .empty { padding: 28px 8px; }
  :focus-visible { outline: 2px solid var(--mint); outline-offset: 2px; }
  @media (max-width: 720px) {
    .nav-links { display: none; }
    .license, .forms, .stats { grid-template-columns: 1fr; }
  }
</style>
</head>
<body>
<div class="page">
  <header class="nav">
    <div class="nav-inner">
      <a class="logo" href="index.php"><span class="logo-mark"><?= uiIcon('spark', 18) ?></span>SoftHub</a>
      <ul class="nav-links">
        <li><a href="index.php#catalog">Каталог</a></li>
        <li><a href="account.php">Кабинет</a></li>
        <?php if (isAdmin($user)): ?><li><a href="admin.php">Админка</a></li><?php endif; ?>
      </ul>
      <div class="nav-actions">
        <?php if ($user): ?>
          <a class="btn" href="account.php"><?= uiIcon('user', 16) ?><?= h($user['name']) ?></a>
          <form method="post" action="logout.php">
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <button class="btn" type="submit">Выйти</button>
          </form>
        <?php else: ?>
          <a class="btn" href="login.php">Войти</a>
          <a class="btn btn-primary" href="register.php">Регистрация</a>
        <?php endif; ?>
      </div>
    </div>
  </header>
    <?php
}

function pageClose(): void
{
    echo '</div></body></html>';
}

<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/social-login.php';

$providerId = $_GET['provider'] ?? '';
$callback = ($_GET['step'] ?? '') === 'callback';
if (!is_string($providerId) || !isset(SOCIAL_LOGIN[$providerId])) {
    http_response_code(404);
    exit;
}

try {
    $db = database();
    if (currentAccount($db)) {
        redirect('account.php');
    }
    $provider = SOCIAL_LOGIN[$providerId];
    $prefix = 'SITE_' . strtoupper($providerId);
    $base = loginBase();
    $client = readPaymentSetting($db, $prefix . '_CLIENT');
    $secret = readPaymentSetting($db, $prefix . '_SECRET');
    if ($base === '' || $client === '' || $secret === '' || siteOption($db, $prefix . '_LOGIN') !== 'on') {
        throw new DomainException('Этот способ входа сейчас недоступен.');
    }
    $uri = $base . '/auth.php?provider=' . $providerId . '&step=callback';
    if (!$callback) {
        $state = bin2hex(random_bytes(24));
        $verifier = socialBase64(random_bytes(48));
        $nonce = $providerId === 'google' ? bin2hex(random_bytes(24)) : null;
        $_SESSION['social_login'] = ['state' => $state, 'verifier' => $verifier, 'nonce' => $nonce,
            'provider' => $providerId, 'expires' => time() + 600];
        $params = ['client_id' => $client, 'redirect_uri' => $uri, 'response_type' => 'code',
            'scope' => 'openid', 'state' => $state, 'code_challenge' => socialBase64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256'];
        if ($nonce !== null) {
            $params['nonce'] = $nonce;
        }
        redirect($provider['auth'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }

    $pending = $_SESSION['social_login'] ?? [];
    unset($_SESSION['social_login']);
    $state = $_GET['state'] ?? '';
    $code = $_GET['code'] ?? '';
    if (!is_string($state) || !is_string($code) || $code === '' || strlen($code) > 4096
        || ($pending['provider'] ?? '') !== $providerId || ($pending['expires'] ?? 0) <= time()
        || !hash_equals($pending['state'] ?? '', $state)) {
        throw new DomainException('Вход был прерван или время ожидания истекло. Попробуйте ещё раз.');
    }
    $form = ['client_id' => $client, 'redirect_uri' => $uri, 'grant_type' => 'authorization_code',
        'code' => $code, 'code_verifier' => $pending['verifier']];
    if ($providerId === 'google') {
        $form['client_secret'] = $secret;
    }
    $response = identityHttp($provider['token'], $form, $providerId === 'telegram' ? $client . ':' . $secret : null);
    $subject = socialSubject($provider, $response['id_token'] ?? '', $client, $pending['nonce']);
    $identity = ['provider' => $providerId, 'subject' => $subject];
    $query = $db->prepare('SELECT id FROM softline.accounts WHERE provider = :provider AND provider_subject = :subject');
    $query->execute($identity);
    $id = $query->fetchColumn();
    if ($id === false) {
        if (siteOption($db, 'SITE_REGISTRATION') !== 'on') {
            throw new DomainException('Регистрация новых аккаунтов сейчас закрыта.');
        }
        $create = $db->prepare("INSERT INTO softline.accounts (provider, provider_subject, role)
                                VALUES (:provider, :subject, 'user') ON CONFLICT DO NOTHING");
        $create->execute($identity);
        $query->execute($identity);
        $id = $query->fetchColumn();
        if ($id === false) {
            throw new RuntimeException('Social account creation failed.');
        }
    }
    $destination = $_SESSION['checkout_return'] ?? 'account.php';
    session_regenerate_id(true);
    $_SESSION = ['account_id' => $id];
    redirect($destination);
} catch (DomainException $error) {
    http_response_code(400);
    page('Вход через внешний сервис', '<p>' . e($error->getMessage()) . '</p><p><a href="account.php">К странице входа</a></p>');
} catch (Throwable $error) {
    unavailable($error);
}

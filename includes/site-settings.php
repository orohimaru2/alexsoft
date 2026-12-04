<?php
declare(strict_types=1);

require_once __DIR__ . '/payment-settings.php';

const SITE_OPTIONS = [
    'SITE_CAPTCHA' => ['none', 'turnstile', 'recaptcha'],
    'SITE_GOOGLE_LOGIN' => ['off', 'on'],
    'SITE_TELEGRAM_LOGIN' => ['off', 'on'],
    'SITE_REGISTRATION' => ['on', 'off'],
];

const SITE_CREDENTIALS = [
    'SITE_TURNSTILE_PUBLIC' => 'Cloudflare Turnstile · Site Key',
    'SITE_TURNSTILE_SECRET' => 'Cloudflare Turnstile · Secret Key',
    'SITE_RECAPTCHA_PUBLIC' => 'Google reCAPTCHA v2 · Site Key',
    'SITE_RECAPTCHA_SECRET' => 'Google reCAPTCHA v2 · Secret Key',
    'SITE_GOOGLE_CLIENT' => 'Google OAuth · Client ID',
    'SITE_GOOGLE_SECRET' => 'Google OAuth · Client Secret',
    'SITE_TELEGRAM_CLIENT' => 'Telegram Login · Client ID',
    'SITE_TELEGRAM_SECRET' => 'Telegram Login · Client Secret',
];

function siteName(PDO $db): string
{
    return readPaymentSetting($db, 'SITE_NAME') ?: 'Softline Studio';
}

function siteOption(PDO $db, string $name): string
{
    return readPaymentSetting($db, $name) ?: SITE_OPTIONS[$name][0];
}

function loginBase(): string
{
    $base = rtrim((string) (getenv('SOFTLINE_AUTH_URL') ?: getenv('SOFTLINE_CHECKOUT_URL')), '/');
    return preg_match('~^https://[a-z0-9.-]+(?::[0-9]+)?(?:/[a-z0-9_/-]+)?$~iD', $base) ? $base : '';
}

function identityHttp(string $url, ?array $form = null, ?string $basic = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    if ($form !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form, '', '&', PHP_QUERY_RFC3986));
    }
    if ($basic !== null) {
        curl_setopt($curl, CURLOPT_USERPWD, $basic);
        curl_setopt($curl, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
    }
    $body = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!is_string($body) || $status !== 200 || strlen($body) > 262144) {
        throw new RuntimeException('Identity provider request failed.');
    }
    $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    return is_array($data) ? $data : [];
}

function verifyCaptcha(PDO $db, string $mode): void
{
    if ($mode === 'none') {
        return;
    }

    $turnstile = $mode === 'turnstile';
    $token = post($turnstile ? 'cf-turnstile-response' : 'g-recaptcha-response');
    if ($token === '' || strlen($token) > 4096) {
        throw new DomainException('Пройдите проверку CAPTCHA.');
    }
    $secret = readPaymentSetting($db, $turnstile ? 'SITE_TURNSTILE_SECRET' : 'SITE_RECAPTCHA_SECRET');
    $host = parse_url(loginBase(), PHP_URL_HOST);
    if (!$host || $secret === '') {
        throw new RuntimeException('CAPTCHA configuration missing.');
    }
    $result = identityHttp($turnstile
        ? 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        : 'https://www.google.com/recaptcha/api/siteverify', ['secret' => $secret, 'response' => $token]);
    if (($result['success'] ?? false) !== true || strcasecmp((string) ($result['hostname'] ?? ''), $host) !== 0
        || ($turnstile && ($result['action'] ?? '') !== 'account')) {
        throw new DomainException('Не удалось подтвердить CAPTCHA. Пройдите проверку ещё раз.');
    }
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/site-settings.php';

const SOCIAL_LOGIN = [
    'google' => [
        'name' => 'Google',
        'auth' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token' => 'https://oauth2.googleapis.com/token',
        'keys' => 'https://www.googleapis.com/oauth2/v3/certs',
        'issuers' => ['https://accounts.google.com', 'accounts.google.com'],
    ],
    'telegram' => [
        'name' => 'Telegram',
        'auth' => 'https://oauth.telegram.org/auth',
        'token' => 'https://oauth.telegram.org/token',
        'keys' => 'https://oauth.telegram.org/.well-known/jwks.json',
        'issuers' => ['https://oauth.telegram.org'],
    ],
];

function socialBase64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function socialDecode(string $encoded): string
{
    $bytes = preg_match('/^[A-Za-z0-9_-]+$/D', $encoded)
        ? base64_decode(strtr($encoded, '-_', '+/'), true) : false;
    if ($bytes === false) {
        throw new RuntimeException('Invalid token encoding.');
    }
    return $bytes;
}

function socialDer(int $tag, string $value): string
{
    $length = strlen($value);
    if ($length < 128) {
        return chr($tag) . chr($length) . $value;
    }
    $bytes = ltrim(pack('N', $length), "\0");
    return chr($tag) . chr(128 | strlen($bytes)) . $bytes . $value;
}

function socialPublicKey(array $jwk): string
{
    $modulus = ltrim(socialDecode($jwk['n']), "\0");
    $exponent = ltrim(socialDecode($jwk['e']), "\0");
    if (strlen($modulus) < 256 || $exponent === '') {
        throw new RuntimeException('Invalid RSA key.');
    }
    $parts = '';
    foreach ([$modulus, $exponent] as $integer) {
        $parts .= socialDer(2, ord($integer[0]) >= 128 ? "\0" . $integer : $integer);
    }
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $der = socialDer(48, $algorithm . socialDer(3, "\0" . socialDer(48, $parts)));
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function socialSubject(array $provider, string $token, string $client, ?string $nonce): string
{
    $parts = explode('.', $token);
    if (count($parts) !== 3 || strlen($token) > 16000) {
        throw new RuntimeException('Invalid identity token.');
    }
    [$head, $body, $signature] = $parts;
    $header = json_decode(socialDecode($head), true, 16, JSON_THROW_ON_ERROR);
    if (($header['alg'] ?? '') !== 'RS256' || !is_string($header['kid'] ?? null)) {
        throw new RuntimeException('Unsupported identity token.');
    }
    $verified = false;
    foreach (identityHttp($provider['keys'])['keys'] ?? [] as $jwk) {
        if (($jwk['kid'] ?? null) === $header['kid'] && ($jwk['kty'] ?? null) === 'RSA'
            && ($jwk['use'] ?? 'sig') === 'sig' && ($jwk['alg'] ?? 'RS256') === 'RS256') {
            $verified = openssl_verify($head . '.' . $body, socialDecode($signature), socialPublicKey($jwk), OPENSSL_ALGO_SHA256) === 1;
            break;
        }
    }
    $claims = json_decode(socialDecode($body), true, 16, JSON_THROW_ON_ERROR);
    $subject = $claims['sub'] ?? null;
    $now = time();
    if (!$verified || !in_array($claims['iss'] ?? '', $provider['issuers'], true)
        || !in_array($client, (array) ($claims['aud'] ?? []), true)
        || (isset($claims['azp']) && $claims['azp'] !== $client)
        || (count((array) ($claims['aud'] ?? [])) > 1 && ($claims['azp'] ?? '') !== $client)
        || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
        || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60 || $claims['iat'] < $now - 600
        || ($nonce !== null && ($claims['nonce'] ?? '') !== $nonce)
        || !is_string($subject) || !preg_match('/^[!-~]{1,255}$/D', $subject)) {
        throw new RuntimeException('Identity token verification failed.');
    }
    return $subject;
}

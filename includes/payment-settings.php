<?php
declare(strict_types=1);

function paymentEncryptionAvailable(): bool
{
    return function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
        || (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true));
}

function paymentEncryptionKey(): ?string
{
    $hex = getenv('SOFTLINE_PAYMENT_SETTINGS_KEY');
    if (!paymentEncryptionAvailable()
        || !is_string($hex) || !preg_match('/^[a-f0-9]{64}$/iD', $hex)) {
        return null;
    }

    return hex2bin($hex);
}

function encryptPaymentSetting(string $name, string $value, string $key): string
{
    if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value, $name, $nonce, $key);
        return 'v1:' . base64_encode($nonce . $encrypted);
    }

    $nonce = random_bytes(12);
    $tag = '';
    $encrypted = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $name, 16);
    if ($encrypted === false) {
        throw new RuntimeException('Payment setting encryption failed.');
    }
    return 'v2:' . base64_encode($nonce . $tag . $encrypted);
}

function readPaymentSetting(PDO $db, string $name): string
{
    $query = $db->prepare('SELECT ciphertext FROM softline.payment_settings WHERE name = :name');
    $query->execute(['name' => $name]);
    $stored = $query->fetchColumn();
    if ($stored === false) {
        return trim((string) getenv($name));
    }

    $key = paymentEncryptionKey();
    $raw = base64_decode(substr($stored, 3), true);
    if ($key === null || $raw === false) {
        throw new RuntimeException('Invalid payment encryption configuration.');
    }
    $value = false;
    if (str_starts_with($stored, 'v1:') && strlen($raw) >= 40
        && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
        $value = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, 24), $name, substr($raw, 0, 24), $key);
    }
    if (str_starts_with($stored, 'v2:') && strlen($raw) >= 28 && function_exists('openssl_decrypt')) {
        $value = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $name);
    }
    if ($value === false) {
        throw new RuntimeException('Could not decrypt payment setting.');
    }
    return $value;
}

function savePaymentSettings(PDO $db, array $fields, string $key): int
{
    $changes = [];
    foreach ($fields as $name => $label) {
        $value = trim(post($name));
        if ($value === '') {
            continue;
        }
        if (strlen($value) > 1024 || preg_match('/[\x00-\x20\x7f]/', $value)) {
            throw new DomainException('Проверьте поле «' . $label . '». Допустимо до 1024 байт без пробелов и управляющих символов.');
        }
        $changes[$name] = encryptPaymentSetting($name, $value, $key);
    }
    return storeEncryptedSettings($db, $changes);
}

function storeEncryptedSettings(PDO $db, array $changes): int
{
    if (!$changes) {
        return 0;
    }

    $db->beginTransaction();
    try {
        $query = $db->prepare(
            'INSERT INTO softline.payment_settings (name, ciphertext) VALUES (:name, :ciphertext)
             ON CONFLICT (name) DO UPDATE SET ciphertext = EXCLUDED.ciphertext, updated_at = now()'
        );
        foreach ($changes as $name => $ciphertext) {
            $query->execute(['name' => $name, 'ciphertext' => $ciphertext]);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    return count($changes);
}

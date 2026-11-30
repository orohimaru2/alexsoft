<?php
declare(strict_types=1);

function mailStore(bool $refresh = false): array
{
    static $cache = null;
    if ($refresh) {
        $cache = null;
    }
    if (is_array($cache)) {
        return $cache;
    }

    $store = [
        'mail_enabled' => '0',
        'mail_host' => '',
        'mail_port' => '587',
        'mail_secure' => 'tls',
        'mail_user' => '',
        'mail_password' => '',
        'mail_from' => '',
        'mail_from_name' => 'SoftHub',
    ];
    try {
        if (function_exists('db')) {
            foreach (db()->query('SELECT name, value FROM settings')->fetchAll() as $row) {
                $name = (string) $row['name'];
                if (array_key_exists($name, $store) && (string) $row['value'] !== '') {
                    $store[$name] = (string) $row['value'];
                }
            }
        }
    } catch (Throwable $e) {
        // Таблицы settings может ещё не быть.
    }
    $cache = $store;

    return $store;
}

function mailSave(array $pairs): void
{
    $allowed = array_fill_keys(array_keys(mailStore()), true);
    $stmt = db()->prepare(
        'INSERT INTO settings (name, value, updated_at)
         VALUES (:name, :value, now())
         ON CONFLICT (name) DO UPDATE SET value = EXCLUDED.value, updated_at = now()'
    );
    foreach ($pairs as $name => $value) {
        if (!isset($allowed[$name])) {
            continue;
        }
        $text = trim((string) $value);
        if (strlen($text) > 500) {
            throw new RuntimeException('Слишком длинное значение.');
        }
        $stmt->execute(['name' => $name, 'value' => $text]);
    }
}

function mailReady(): bool
{
    $store = mailStore();

    return $store['mail_enabled'] === '1'
        && $store['mail_host'] !== ''
        && filter_var($store['mail_from'], FILTER_VALIDATE_EMAIL) !== false;
}

function mailEncode(string $value): string
{
    $value = str_replace(["\r", "\n"], '', $value);
    if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
        return $value;
    }

    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

function mailRead($socket): string
{
    $data = '';
    while (($line = fgets($socket, 515)) !== false) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    if ($data === '') {
        throw new RuntimeException('SMTP закрыл соединение.');
    }

    return $data;
}

function mailExpect($socket, array $codes): void
{
    $data = mailRead($socket);
    $code = (int) substr($data, 0, 3);
    if (!in_array($code, $codes, true)) {
        throw new RuntimeException('SMTP ответил ' . trim(str_replace(["\r", "\n"], ' ', $data)));
    }
}

function mailCommand($socket, string $command, array $codes): void
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Не удалось записать команду SMTP.');
    }
    mailExpect($socket, $codes);
}

function mailSend(string $to, string $subject, string $body): void
{
    $to = str_replace(["\r", "\n"], '', trim($to));
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('Некорректный адрес получателя.');
    }
    $store = mailStore();
    if (!mailReady()) {
        throw new RuntimeException('Почта не настроена. Укажите сервер и адрес отправителя.');
    }

    $secure = $store['mail_secure'];
    if (!in_array($secure, ['none', 'tls', 'ssl'], true)) {
        $secure = 'tls';
    }
    $port = (int) $store['mail_port'];
    if ($port < 1 || $port > 65535) {
        $port = 587;
    }
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $store['mail_host'] . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'SNI_enabled' => true,
        ],
    ]);
    $socket = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if ($socket === false) {
        throw new RuntimeException('Не удалось подключиться к SMTP: ' . $errstr);
    }
    stream_set_timeout($socket, 15);

    try {
        mailExpect($socket, [220]);
        mailCommand($socket, 'EHLO softhub.local', [250]);
        if ($secure === 'tls') {
            mailCommand($socket, 'STARTTLS', [220]);
            $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                throw new RuntimeException('SMTP не включил шифрование.');
            }
            mailCommand($socket, 'EHLO softhub.local', [250]);
        }
        if ($store['mail_user'] !== '') {
            mailCommand($socket, 'AUTH LOGIN', [334]);
            mailCommand($socket, base64_encode($store['mail_user']), [334]);
            mailCommand($socket, base64_encode($store['mail_password']), [235]);
        }
        mailCommand($socket, 'MAIL FROM:<' . $store['mail_from'] . '>', [250]);
        mailCommand($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
        mailCommand($socket, 'DATA', [354]);
        $fromName = mailEncode($store['mail_from_name'] !== '' ? $store['mail_from_name'] : 'SoftHub');
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . $fromName . ' <' . $store['mail_from'] . '>',
            'To: <' . $to . '>',
            'Subject: ' . mailEncode($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
        $payload = preg_replace('/^\./m', '..', $payload) ?? $payload;
        if (fwrite($socket, $payload . "\r\n.\r\n") === false) {
            throw new RuntimeException('Не удалось отправить письмо.');
        }
        mailExpect($socket, [250]);
        mailCommand($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}

function mailOrder(PDO $pdo, int $orderId): void
{
    if (!mailReady()) {
        return;
    }
    $stmt = $pdo->prepare(
        'SELECT o.email, o.customer_name, oi.product_name, oi.plan_name, l.key_code
         FROM orders o
         JOIN order_items oi ON oi.order_id = o.id
         JOIN licenses l ON l.order_item_id = oi.id
         WHERE o.id = :id
         ORDER BY oi.id, l.id'
    );
    $stmt->execute(['id' => $orderId]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return;
    }
    $lines = ['Здравствуйте, ' . (string) $rows[0]['customer_name'] . '.', '', 'Оплата прошла. Ключи:'];
    foreach ($rows as $row) {
        $lines[] = '';
        $lines[] = (string) $row['product_name'] . ' — ' . (string) $row['plan_name'];
        $lines[] = (string) $row['key_code'];
    }
    $lines[] = '';
    $lines[] = 'Те же ключи лежат в кабинете SoftHub.';
    mailSend((string) $rows[0]['email'], 'Ключи SoftHub', implode("\n", $lines));
}

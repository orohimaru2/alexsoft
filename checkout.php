<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/checkout.php';

$selection = $_GET['items'] ?? '';
$orderId = $_GET['order'] ?? '';
$selection = is_string($selection) && preg_match('/^[a-z0-9,-]{1,600}$/D', $selection) ? $selection : '';
$orderId = is_string($orderId) && preg_match('/^[0-9a-f]{32}$/D', $orderId) ? $orderId : '';
$returnPath = 'checkout.php' . ($orderId ? '?order=' . $orderId : ($selection ? '?items=' . rawurlencode($selection) : ''));
$error = '';

try {
    $db = database();
    $account = currentAccount($db);
    if (!$account) {
        $_SESSION['checkout_return'] = $returnPath;
        redirect('account.php');
    }

    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($isPost) {
        checkCsrf();
    }
    if ($orderId) {
        $order = checkoutOrder($db, $orderId);
        if (!$order || (string) $order['account_id'] !== (string) $account['id']) {
            http_response_code(404);
            page('Заказ не найден', '<p><a href="checkout.php">Мои заказы</a></p>');
            exit;
        }

        $items = json_decode($order['items'], true, 512, JSON_THROW_ON_ERROR);
        if ($isPost && !$order['paid_at']) {
            try {
                if (post('action') === 'pay' && checkoutBase() !== '') {
                    redirect(checkoutInvoice($db, $order));
                }
                refreshCheckoutPayment($db, $order);
            } catch (Throwable $failure) {
                error_log('Softline checkout: order action failed (' . $failure::class . ').');
                $error = '<p role="alert">Шлюз временно недоступен. Повторите попытку для этого заказа позже.</p>';
            }
            $order = checkoutOrder($db, $orderId);
        }
        $body = $error . '<p>Сумма: $' . checkoutMoney((int) $order['total_cents']) . '</p><ul>';
        $active = $order['paid_at'] && strtotime($order['access_until']) > time();
        foreach ($items as $item) {
            $body .= '<li>' . e($item['title']);
            if ($active) {
                $body .= '<a href="download.php?order=' . $orderId . '&amp;item=' . e($item['id']) . '">Скачать ZIP</a>';
            }
            $body .= '</li>';
        }
        $body .= '</ul>';
        if ($order['paid_at']) {
            $body .= '<p>Оплата подтверждена. Лицензия действует до '
                . e(gmdate('d.m.Y H:i', strtotime($order['access_until']))) . ' UTC.</p>';
        } else {
            $body .= '<p>Ожидаем подтверждения оплаты.</p><form method="post" action="' . e($returnPath) . '">'
                . csrfField() . '<button name="action" value="pay">Открыть счёт</button>';
            if ($order['provider_id']) {
                $body .= '<button name="action" value="check">Проверить оплату</button>';
            }
            $body .= '</form>';
        }
        page('Заказ ' . $orderId, $body . '<p><a href="checkout.php">Мои заказы</a></p>');
        exit;
    }

    if (!$selection) {
        $query = $db->prepare('SELECT id, total_cents, paid_at FROM softline.orders WHERE account_id = :account ORDER BY created_at DESC LIMIT 50');
        $query->execute(['account' => $account['id']]);
        $rows = '';
        foreach ($query as $order) {
            $rows .= '<li><a href="checkout.php?order=' . e($order['id']) . '">Заказ ' . e($order['id']) . '</a>'
                . '<span>$' . checkoutMoney((int) $order['total_cents']) . ' · '
                . ($order['paid_at'] ? 'Оплачен' : 'Ожидает оплаты') . '</span></li>';
        }
        page('Мои заказы', $rows ? '<ul>' . $rows . '</ul>' : '<p>Заказов пока нет.</p>');
        exit;
    }

    $ids = array_values(array_unique(explode(',', $selection)));
    if (count($ids) > 20) {
        throw new DomainException('В одном заказе может быть до 20 программ.');
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $query = $db->prepare("SELECT id, title, download_key, (price_usd * 100)::bigint AS cents FROM softline.catalog_products
                           WHERE published AND price_usd > 0 AND id IN ($placeholders) ORDER BY sort_order, id");
    $query->execute($ids);
    $items = $query->fetchAll();
    $total = 0;
    $rows = '';
    foreach ($items as $item) {
        if (productFile($item['id'], $item['download_key']) === null) {
            throw new DomainException('Для одной из выбранных программ ещё нет файла для скачивания.');
        }
        $total += (int) $item['cents'];
        $rows .= '<li>' . e($item['title']) . '<span>$' . checkoutMoney((int) $item['cents']) . '</span></li>';
    }
    if (count($items) !== count($ids) || $total < 1 || $total > 2_147_483_647) {
        throw new DomainException('Выбранные программы сейчас недоступны для покупки.');
    }

    $options = '';
    $enabled = [];
    if (checkoutBase() !== '' && function_exists('curl_init')) {
        foreach (CHECKOUT_GATEWAYS as $gateway => [$label]) {
            try {
                if (checkoutCredentials($db, (string) $gateway)) {
                    $enabled[] = (string) $gateway;
                    $options .= '<option value="' . e((string) $gateway) . '">' . e($label) . '</option>';
                }
            } catch (RuntimeException) {
                error_log('Softline checkout: payment credentials unavailable for ' . $gateway . '.');
            }
        }
    }

    if ($isPost) {
        $gateway = post('gateway');
        $draft = post('draft');
        $fingerprint = hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
        if (!in_array($gateway, $enabled, true) || !preg_match('/^[0-9a-f]{32}$/D', $draft)
            || ($_SESSION['checkout_drafts'][$draft] ?? '') !== $fingerprint || post('terms') !== '1') {
            throw new DomainException('Откройте корзину заново и проверьте состав заказа и условия покупки.');
        }
        $query = $db->prepare(
            'INSERT INTO softline.orders (id, account_id, gateway, items, total_cents, callback_token)
             VALUES (:id, :account, :gateway, :items, :total, :token) ON CONFLICT (id) DO NOTHING'
        );
        $query->execute(['id' => $draft, 'account' => $account['id'], 'gateway' => $gateway,
            'items' => json_encode($items, JSON_THROW_ON_ERROR), 'total' => $total, 'token' => bin2hex(random_bytes(16))]);
        redirect('checkout.php?order=' . $draft);
    }

    $draft = bin2hex(random_bytes(16));
    $_SESSION['checkout_drafts'][$draft] = hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    $_SESSION['checkout_drafts'] = array_slice($_SESSION['checkout_drafts'], -10, null, true);
    $body = '<ul>' . $rows . '</ul><h2>Итого: $' . checkoutMoney($total)
        . '</h2><p>Разовый платёж за лицензию на 1 год. Продление только по вашей инициативе, без автоматических списаний.</p>';
    if ($options) {
        $body .= '<form method="post" action="' . e($returnPath) . '">' . csrfField()
            . '<input type="hidden" name="draft" value="' . $draft . '">'
            . '<label>Способ оплаты<select name="gateway">' . $options . '</select></label>'
            . '<label class="checkout-terms"><input type="checkbox" name="terms" value="1" required>'
            . '<span>Я принимаю <a href="rule.html">пользовательское соглашение</a>.</span></label>'
            . '<button>Создать заказ</button></form>';
    } else {
        $body .= '<p>Платёжные шлюзы сейчас недоступны.</p>';
    }
    page('Оформление заказа', $body);
} catch (DomainException $failure) {
    http_response_code(422);
    page('Оформление заказа', '<p role="alert">' . e($failure->getMessage()) . '</p><p><a href="index.html">Вернуться в каталог</a></p>');
} catch (Throwable $failure) {
    unavailable($failure);
}

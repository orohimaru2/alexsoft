<?php
declare(strict_types=1);

require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/checkout.php';
require __DIR__ . '/includes/site-settings.php';

$selection = $_GET['items'] ?? '';
$orderId = $_GET['order'] ?? '';
if (!is_string($selection) || ($selection !== '' && !preg_match('/^[a-z0-9,-]{1,600}$/D', $selection))
    || !is_string($orderId) || ($orderId !== '' && !preg_match('/^[0-9a-f]{32}$/D', $orderId))) {
    http_response_code(404);
    page('Страница не найдена', '<p><a href="checkout.php">Мои заказы</a></p>');
    exit;
}
$returnPath = 'checkout.php' . ($orderId ? '?order=' . $orderId : ($selection ? '?items=' . rawurlencode($selection) : ''));
$message = '';
$notice = '';
$method = '';
$order = null;

try {
    $db = database();
    $account = currentAccount($db);
    if (!$account) {
        $_SESSION['checkout_return'] = $returnPath;
        redirect('account.php');
    }

    $accountId = (string) $account['id'];
    $brand = siteName($db);
    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
    if ($isPost) {
        checkCsrf();
    }
    if ($orderId) {
        $order = checkoutOrder($db, $orderId);
        if (!$order || (string) $order['account_id'] !== $accountId) {
            http_response_code(404);
            page('Заказ не найден', '<p><a href="checkout.php">Мои заказы</a></p>');
            exit;
        }
        $message = $_SESSION['checkout_notice'][$orderId] ?? '';
        unset($_SESSION['checkout_notice'][$orderId]);
        if ($isPost && !$order['paid_at']) {
            $action = post('action');
            try {
                if ($action === 'pay' && $order['gateway'] !== 'balance' && checkoutBase() !== ''
                    && in_array($order['payment_state'], ['waiting', 'partial'], true)) {
                    redirect(checkoutInvoice($db, $order));
                }
                if ($action === 'check' && $order['provider_id']) {
                    refreshCheckoutPayment($db, $order);
                    $notice = 'Статус платежа обновлён.';
                }
            } catch (Throwable $failure) {
                error_log('Softline checkout: order action failed (' . $failure::class . ').');
                $message = 'Не удалось связаться со шлюзом. Попробуйте ещё раз для этого же счёта.';
            }
            $order = checkoutOrder($db, $orderId);
        }
        $items = json_decode($order['items'], true, 512, JSON_THROW_ON_ERROR);
        $total = (int) $order['total_cents'];
        $topup = $order['kind'] === 'topup';
        $title = $topup ? 'Пополнение баланса' : 'Детали заказа';
    } elseif (!$selection) {
        $query = $db->prepare("SELECT id, total_cents, paid_at, payment_state, provider_id, kind, created_at, items
                               FROM softline.orders WHERE account_id = :account AND kind = 'purchase'
                               ORDER BY created_at DESC, id DESC LIMIT 50");
        $query->execute(['account' => $accountId]);
        $history = $query->fetchAll();
        $title = 'Мои заказы';
    } else {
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
        foreach ($items as $item) {
            if (productFile($item['id'], $item['download_key']) === null) {
                throw new DomainException('Для одной из выбранных программ ещё нет файла для скачивания.');
            }
            $total += (int) $item['cents'];
        }
        if (count($items) !== count($ids) || $total < 1 || $total > 2_147_483_647) {
            throw new DomainException('Выбранные программы сейчас недоступны для покупки.');
        }

        $methods = availableCheckoutGateways($db);
        $balance = walletBalance($db, $accountId);
        if ($balance >= $total) {
            $methods = ['balance' => 'Баланс сайта'] + $methods;
        }
        $fingerprint = hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
        if ($isPost) {
            $method = post('gateway');
            $draft = post('draft');
            try {
                if (!preg_match('/^[0-9a-f]{32}$/D', $draft)
                    || ($_SESSION['checkout_drafts'][$draft] ?? '') !== $fingerprint) {
                    throw new DomainException('Состав или цена заказа изменились. Проверьте заказ и подтвердите снова.');
                }
                $existing = checkoutOrder($db, $draft);
                if ($existing && (string) $existing['account_id'] === $accountId) {
                    redirect('checkout.php?order=' . $draft);
                }
                if (!isset($methods[$method])) {
                    throw new DomainException('Выберите доступный способ оплаты.');
                }
                if (post('terms') !== '1') {
                    throw new DomainException('Подтвердите согласие с пользовательским соглашением.');
                }
                createCheckoutOrder($db, $draft, $accountId, $method, $items, $total, 'purchase');
                if ($method !== 'balance') {
                    try {
                        $created = checkoutOrder($db, $draft);
                        if ($created && $created['gateway'] === $method && !$created['paid_at']) {
                            redirect(checkoutInvoice($db, $created));
                        }
                    } catch (Throwable $failure) {
                        error_log('Softline checkout: created order invoice unavailable (' . $failure::class . ').');
                        $_SESSION['checkout_notice'][$draft] = 'Заказ сохранён. Откройте счёт ещё раз, когда шлюз будет доступен.';
                    }
                }
                redirect('checkout.php?order=' . $draft);
            } catch (DomainException $failure) {
                http_response_code(422);
                $message = $failure->getMessage();
            }
        }
        $draft = bin2hex(random_bytes(16));
        $_SESSION['checkout_drafts'][$draft] = $fingerprint;
        $_SESSION['checkout_drafts'] = array_slice($_SESSION['checkout_drafts'], -10, null, true);
        $title = 'Оформление заказа';
    }

    require __DIR__ . '/includes/checkout-view.php';
} catch (DomainException $failure) {
    http_response_code(422);
    page('Оформление заказа', '<p role="alert">' . e($failure->getMessage()) . '</p><p><a href="./#catalog">Вернуться в каталог</a></p>');
} catch (Throwable $failure) {
    unavailable($failure);
}

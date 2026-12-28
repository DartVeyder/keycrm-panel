<?php
require_once(__DIR__ . '/vendor/autoload.php');
require_once(__DIR__ . '/config.php');
require_once(__DIR__ . '/class/KeyCrmV2.php');

$keyCrm = new KeyCrmV2();

// Статуси, що означають "Повернення" — беремо ВИКЛЮЧНО з refund_config.php
$statusIds = [];
if (file_exists(__DIR__ . '/refund_config.php')) {
    require(__DIR__ . '/refund_config.php');
    if (isset($refund_statuses) && is_array($refund_statuses)) {
        $statusIds = array_values(array_map('intval', $refund_statuses));
    }
}
if (empty($statusIds)) {
    echo "Список статусів для автоповернення в refund_config.php порожній. Завершення.\n";
    exit;
}
// Додаємо сортування за часом оновлення, щоб найсвіжіші були першими
$filter = "filter[status_id]=" . implode(',', $statusIds) . "&sort=-updated_at";

echo "Запуск CRON перевірки повернень: " . date('Y-m-d H:i:s') . "\n";
echo "Шукаємо замовлення зі статусами: " . implode(', ', $statusIds) . "\n";

// Беремо 4 сторінки (до 200 останніх оновлених замовлень)
$ordersList = $keyCrm->orders($filter, 4);

if (empty($ordersList)) {
    echo "Немає замовлень у статусі повернення.\n";
    exit;
}

$todayDate = date('Y-m-d');
$yesterdayDate = date('Y-m-d', strtotime('-1 day'));
$recentOrders = [];

foreach ($ordersList as $order) {
    $orderDate = substr($order['updated_at'], 0, 10);
    if ($orderDate === $todayDate || $orderDate === $yesterdayDate) {
        $recentOrders[] = $order;
    }
}

$ordersList = $recentOrders;

if (empty($ordersList)) {
    echo "За сьогодні ({$todayDate}) та вчора ({$yesterdayDate}) немає оновлених замовлень у статусі повернення.\n";
    exit;
}

$foundIds = array_column($ordersList, 'id');
echo "Всього знайдено замовлень за СЬОГОДНІ та ВЧОРА: " . count($ordersList) . " (ID: " . implode(', ', $foundIds) . ")\n\n";
$processedCount = 0;
$statusField = 'OR_1042'; // Поле "Повернення статус"
$fopField = 'OR_1047'; // Тип оплати ФОП 1
$amountField = 'OR_1038'; // Повернення сума ФОП 1
$fopField2 = 'OR_1060'; // Тип оплати ФОП 2
$amountField2 = 'OR_1059'; // Повернення сума ФОП 2
$commentField = 'OR_1046'; // Поле "Повернення коментар"

$processedLogFile = __DIR__ . '/logs/cron_processed_orders.txt';
$processedIds = file_exists($processedLogFile) ? file($processedLogFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];

$failedLogFile = __DIR__ . '/logs/cron_failed_orders.json';
$failedOrders = file_exists($failedLogFile) ? json_decode(file_get_contents($failedLogFile), true) : [];
if (!is_array($failedOrders)) {
    $failedOrders = [];
}

foreach ($ordersList as $orderData) {
    $orderId = $orderData['id'];

    if (in_array((string)$orderId, $processedIds)) {
        continue; // Вже успішно оброблено через крон
    }

    // Збираємо кастомні поля ПРЯМО зі списку, щоб не робити 50 зайвих запитів
    $order_custom_fields = array_map(
        fn($v) => is_array($v) ? reset($v) : $v,
        array_column($orderData['custom_fields'] ?? [], 'value', 'uuid')
    );

    // 0. Головне правило: має бути вказана сума повернення!
    if (empty($order_custom_fields[$amountField]) && empty($order_custom_fields[$amountField2])) {
        continue;
    }

    // 1. Перевіряємо, чи вказано ФОП (поле OR_1047 або OR_1060 не пусте)
    $hasFop = !empty($order_custom_fields[$fopField]) || !empty($order_custom_fields[$fopField2]);
    if (!$hasFop) {
        $hasAutoFop = false;
        $monoMethodsList = [21, 37, 38, 41, 42, 43, 44, 50, 51, 52, 53, 58, 90, 93, 94];
        $paypartsMethodsList = [10, 12, 15, 36];
        if (!empty($orderData['payments'])) {
            foreach ($orderData['payments'] as $payment) {
                // Визначаємо для LiqPay (id 61) або по наявності PBK
                if (($payment['payment_method_id'] ?? 0) == 61 || strpos($payment['description'] ?? '', 'PBK') !== false) {
                    $hasAutoFop = true;
                    break;
                }
                // Визначаємо для Monobank
                if (in_array((int)($payment['payment_method_id'] ?? 0), $monoMethodsList, true)) {
                    $hasAutoFop = true;
                    break;
                }
                // Визначаємо для Оплата частинами (PayParts)
                if (in_array((int)($payment['payment_method_id'] ?? 0), $paypartsMethodsList, true) ||
                    stripos($payment['description'] ?? '', 'Оплата частинами') !== false ||
                    stripos($payment['description'] ?? '', 'Оплата Частинами') !== false) {
                    $hasAutoFop = true;
                    break;
                }
            }
        }
        if (!$hasAutoFop && !empty($orderData['buyer_comment'])) {
            $bComment = trim($orderData['buyer_comment']);
            if (preg_match('/^\d+,([A-Za-z0-9\-]+)$/', $bComment) || preg_match('/^[a-zA-Z0-9\-_]{16,36}$/', $bComment)) {
                $hasAutoFop = true;
            }
        }

        if (!$hasAutoFop) {
            // Пропускаємо старі замовлення мовчки, щоб не засмічувати консоль
            continue;
        }
    }

    // 2. Перевіряємо, чи всі зазначені платежі вже успішно проведені
    $cAmount1 = !empty($order_custom_fields[$amountField]) ? (float)str_replace([' ', ','], ['', '.'], $order_custom_fields[$amountField]) : 0;
    $cAmount2 = !empty($order_custom_fields[$amountField2]) ? (float)str_replace([' ', ','], ['', '.'], $order_custom_fields[$amountField2]) : 0;

    $cComment1 = $order_custom_fields[$commentField] ?? '';
    $cComment2 = $order_custom_fields['OR_1080'] ?? '';

    $isDone1 = ($cAmount1 <= 0) || (
        strpos($cComment1, 'Платіж №AC') !== false ||
        strpos($cComment1, 'Повернення LiqPay') !== false ||
        strpos($cComment1, 'Повернення Monobank') !== false ||
        strpos($cComment1, 'Повернення Оплата частинами') !== false ||
        strpos($cComment1, 'Повернення PayParts') !== false ||
        strpos($cComment1, 'Запит відправлено LiqPay') !== false ||
        strpos($cComment1, 'Запит відправлено Monobank') !== false ||
        strpos($cComment1, 'Запит відправлено Оплата частинами') !== false ||
        strpos($cComment1, 'Запит відправлено') !== false ||
        strpos($cComment1, 'Платіж уже успішно проведено') !== false
    );

    $isDone2 = ($cAmount2 <= 0) || (
        strpos($cComment2, 'Платіж №AC') !== false ||
        strpos($cComment2, 'Повернення LiqPay') !== false ||
        strpos($cComment2, 'Повернення Monobank') !== false ||
        strpos($cComment2, 'Повернення Оплата частинами') !== false ||
        strpos($cComment2, 'Повернення PayParts') !== false ||
        strpos($cComment2, 'Запит відправлено LiqPay') !== false ||
        strpos($cComment2, 'Запит відправлено Monobank') !== false ||
        strpos($cComment2, 'Запит відправлено Оплата частинами') !== false ||
        strpos($cComment2, 'Запит відправлено') !== false ||
        strpos($cComment2, 'Платіж уже успішно проведено') !== false
    );

    if ($isDone1 && $isDone2) {
        if (!in_array((string)$orderId, $processedIds)) {
            $processedIds[] = (string)$orderId;
            @file_put_contents($processedLogFile, $orderId . "\n", FILE_APPEND);
            @chmod($processedLogFile, 0666);
        }
        continue;
    }

    // 4. Перевірка: якщо раніше була помилка, але дані замовлення в KeyCRM не змінювалися з того часу — пропускаємо, щоб не спамити API
    $orderStateHash = md5(json_encode($orderData['custom_fields'] ?? []) . ($orderData['updated_at'] ?? ''));
    if (isset($failedOrders[(string)$orderId]) && $failedOrders[(string)$orderId] === $orderStateHash) {
        continue;
    }

    // Якщо дійшли сюди - замовлення підходить! Отримуємо повні дані (покупець і тд)
    $order = $keyCrm->order($orderId);
    if (!$order) {
        continue;
    }

    echo "Знайдено замовлення #{$orderId} на повернення. Запускаємо обробку...\n";

    // Перехоплюємо вивід скрипта, щоб він не зупинив цикл
    ob_start();
    try {
        require(__DIR__ . '/refund.php');
    } catch (Exception $e) {
        echo "Помилка при обробці #{$orderId}: " . $e->getMessage() . "\n";
    }
    $output = ob_get_clean();

    echo "Результат: " . trim($output) . "\n\n";
    $processedCount++;

    if (strpos($output, 'SUCCESS') !== false && strpos($output, 'ERROR') === false) {
        // Успішно повернено — записуємо в список завершених
        $processedIds[] = (string)$orderId;
        @file_put_contents($processedLogFile, $orderId . "\n", FILE_APPEND);
        @chmod($processedLogFile, 0666);
        if (isset($failedOrders[(string)$orderId])) {
            unset($failedOrders[(string)$orderId]);
            @file_put_contents($failedLogFile, json_encode($failedOrders, JSON_PRETTY_PRINT));
            @chmod($failedLogFile, 0666);
        }
    } else {
        // Сталася помилка (наприклад, не заповнений IBAN) — зберігаємо стан помилки
        // Якщо менеджер змінить IBAN або оновить замовлення в KeyCRM, хеш зміниться і крон автоматично повторить спробу!
        $failedOrders[(string)$orderId] = $orderStateHash;
        @file_put_contents($failedLogFile, json_encode($failedOrders, JSON_PRETTY_PRINT));
        @chmod($failedLogFile, 0666);
    }

    // Невелика затримка, щоб не спамити API ПриватБанку та KeyCRM
    sleep(1);
}

echo "CRON завершено. Оброблено нових замовлень: {$processedCount}\n";

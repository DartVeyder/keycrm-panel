<?php
require_once('vendor/autoload.php');
require_once('config.php');
require_once('class/KeyCrmV2.php');

$orderId = $_GET['order_id'] ?? null;
$isModal = !empty($_GET['modal']);

if ($isModal && $orderId) {
    header('Content-Type: text/html; charset=utf-8');
    $keyCrm = new KeyCrmV2();
    $order = $keyCrm->order($orderId);

    if (!$order || !isset($order['id'])) {
        echo "<div class='alert alert-danger mb-0'><i class='fas fa-exclamation-triangle me-2'></i>Помилка: Замовлення не знайдено в KeyCRM. Перевірте ID.</div>";
        exit;
    }

    ob_start();
    try {
        $isManualRefund = true;
        require('refund.php');
    } catch (Exception $e) {
        echo "КРИТИЧНА ПОМИЛКА: " . $e->getMessage();
    }

    $output = trim(ob_get_clean());
    $isError = (strpos($output, 'ERROR') !== false || strpos($output, 'Відсутнє або пусте') !== false || strpos($output, 'Помилка') !== false || strpos($output, 'КРИТИЧНА ПОМИЛКА') !== false || strpos($output, 'WARNING') !== false);
    $isSuccess = (strpos($output, 'SUCCESS') !== false);

    if ($isSuccess) {
        $processedLogFile = __DIR__ . '/logs/cron_processed_orders.txt';
        $failedLogFile = __DIR__ . '/logs/cron_failed_orders.json';

        $refreshedOrder = $keyCrm->order($orderId);
        $rcFields = array_map(fn($v) => is_array($v) ? reset($v) : $v, array_column($refreshedOrder['custom_fields'] ?? [], 'value', 'uuid'));
        $rAmt1 = !empty($rcFields['OR_1038']) ? (float)str_replace([' ', ','], ['', '.'], $rcFields['OR_1038']) : 0;
        $rAmt2 = !empty($rcFields['OR_1059']) ? (float)str_replace([' ', ','], ['', '.'], $rcFields['OR_1059']) : 0;
        $rDone1 = ($rAmt1 <= 0) || (strpos($rcFields['OR_1046'] ?? '', 'Платіж №AC') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення LiqPay') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення Monobank') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення Оплата частинами') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення PayParts') !== false || strpos($rcFields['OR_1046'] ?? '', 'Запит відправлено') !== false);
        $rDone2 = ($rAmt2 <= 0) || (strpos($rcFields['OR_1080'] ?? '', 'Платіж №AC') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення LiqPay') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення Monobank') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення Оплата частинами') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення PayParts') !== false || strpos($rcFields['OR_1080'] ?? '', 'Запит відправлено') !== false);

        if ($rDone1 && $rDone2) {
            @file_put_contents($processedLogFile, $orderId . "\n", FILE_APPEND);
            @chmod($processedLogFile, 0666);
        }
        if (file_exists($failedLogFile)) {
            $failedOrders = json_decode(file_get_contents($failedLogFile), true);
            if (is_array($failedOrders) && isset($failedOrders[(string)$orderId])) {
                unset($failedOrders[(string)$orderId]);
                @file_put_contents($failedLogFile, json_encode($failedOrders, JSON_PRETTY_PRINT));
                @chmod($failedLogFile, 0666);
            }
        }
        echo '<div class="alert alert-success shadow-sm" style="border-left: 5px solid #198754;"><i class="fas fa-check-circle me-2"></i><strong>Успішно!</strong> Повернення пройшло вдало.</div>';
    } elseif ($isError) {
        echo '<div class="alert alert-danger shadow-sm" style="border-left: 5px solid #dc3545;"><i class="fas fa-times-circle me-2"></i><strong>Помилка!</strong> Не вдалося виконати повернення.</div>';
    }
    ?>
    <div class="bg-dark text-light p-3 rounded font-monospace small mb-3" style="white-space: pre-wrap;">Замовлення знайдено.
Ініціюємо процес транзакції...

----------------------------------------
<?= htmlspecialchars($output) ?>

----------------------------------------
Процес завершено.</div>
    <?php if (strpos($output, 'LiqPay') !== false): ?>
        <div class="text-center">
            <a href="liqpay_receipt.php?order_id=<?= urlencode($orderId) ?>" target="_blank" class="btn btn-sm btn-success me-2">
                <i class="fas fa-receipt me-1"></i> Відкрити / Надіслати квитанцію LiqPay
            </a>
            <a href="https://pb.ua/check" target="_blank" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-external-link-alt me-1"></i> Перевірка pb.ua/check
            </a>
        </div>
    <?php endif;
    exit;
}
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ручне повернення коштів</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; }
        .result-box {
            background: #212529;
            color: #e9ecef;
            padding: 20px;
            border-radius: 8px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 1.05rem;
            white-space: pre-wrap;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.5);
        }
        .text-success-custom { color: #20c997 !important; font-weight: bold; }
        .text-danger-custom { color: #ff6b6b !important; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container py-5" style="max-width: 700px;">
        <div class="card shadow border-0">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom-0">
                <h4 class="mb-0 text-primary">Обробка повернення</h4>
                <div>
                    <a href="liqpay_receipt.php" target="_blank" class="btn btn-sm btn-outline-success me-1" title="Ручна відправка квитанції LiqPay">
                        <i class="fas fa-paper-plane me-1"></i> Квитанція LiqPay
                    </a>
                    <span class="badge bg-secondary">KeyCRM</span>
                </div>
            </div>
            <div class="card-body p-4 pt-0">
                <?php if (!$orderId): ?>
                    <div class="text-center py-3">
                        <p class="text-muted">Введіть ID замовлення з KeyCRM для ручного запуску процесу повернення.</p>
                        <form method="GET" action="manual_refund.php" class="d-flex justify-content-center gap-2 mt-3 mb-4">
                            <input type="number" name="order_id" class="form-control w-50" placeholder="Наприклад: 12345" required>
                            <button type="submit" class="btn btn-primary">Запустити</button>
                        </form>
                    </div>

                    <hr>
                    <h5 class="mb-3 text-secondary">Останні замовлення на повернення</h5>
                    <?php
                        $statusIds = [];
                        if (file_exists(__DIR__ . '/refund_config.php')) {
                            require(__DIR__ . '/refund_config.php');
                            if (isset($refund_statuses) && is_array($refund_statuses)) {
                                $statusIds = array_values(array_map('intval', $refund_statuses));
                            }
                        }
                        $recentOrders = [];
                        if (!empty($statusIds)) {
                            $filter = "filter[status_id]=" . implode(',', $statusIds) . "&sort=-updated_at";
                            $keyCrm = new KeyCrmV2();
                            $recentOrders = $keyCrm->orders($filter, 1); // Завантажуємо тільки першу сторінку (до 50 замовлень)
                        }
                        
                        $statusField = 'OR_1042'; 
                        $fopField = 'OR_1047';
                        $amountField = 'OR_1038';
                        $fopField2 = 'OR_1060';
                        $amountField2 = 'OR_1059';
                    ?>
                    <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                                <tr>
                                    <th>ID</th>
                                    <th>Сума</th>
                                    <th>ФОП</th>
                                    <th>Статус</th>
                                    <th>Оновлено</th>
                                    <th class="text-end">Дія</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($recentOrders as $ro): 
                                    $cFields = array_map(fn($v) => is_array($v) ? reset($v) : $v, array_column($ro['custom_fields'] ?? [], 'value', 'uuid'));
                                    $amount1 = $cFields[$amountField] ?? '';
                                    $amount2 = $cFields[$amountField2] ?? '';
                                    
                                    $fop1 = $cFields[$fopField] ?? '';
                                    $fop2 = $cFields[$fopField2] ?? '';

                                    $comment1 = $cFields['OR_1046'] ?? '';
                                    $comment2 = $cFields['OR_1080'] ?? '';

                                    $hasAmt1 = !empty($amount1) && (float)str_replace([' ', ','], ['', '.'], $amount1) > 0;
                                    $hasAmt2 = !empty($amount2) && (float)str_replace([' ', ','], ['', '.'], $amount2) > 0;

                                    $isFop1Done = !$hasAmt1 || (strpos($comment1, 'Платіж №AC') !== false || strpos($comment1, 'Повернення LiqPay') !== false || strpos($comment1, 'Повернення Monobank') !== false || strpos($comment1, 'Повернення Оплата частинами') !== false || strpos($comment1, 'Повернення PayParts') !== false || strpos($comment1, 'Запит відправлено') !== false || strpos($comment1, 'Платіж уже успішно проведено') !== false);
                                    $isFop2Done = !$hasAmt2 || (strpos($comment2, 'Платіж №AC') !== false || strpos($comment2, 'Повернення LiqPay') !== false || strpos($comment2, 'Повернення Monobank') !== false || strpos($comment2, 'Повернення Оплата частинами') !== false || strpos($comment2, 'Повернення PayParts') !== false || strpos($comment2, 'Запит відправлено') !== false || strpos($comment2, 'Платіж уже успішно проведено') !== false);

                                    $isAllDone = ($hasAmt1 || $hasAmt2) && $isFop1Done && $isFop2Done;
                                    $isPartial = (!$isAllDone) && ($hasAmt1 && $isFop1Done && $hasAmt2 && !$isFop2Done);

                                    if ($hasAmt1 && $hasAmt2) {
                                        $amountDisplay = htmlspecialchars($amount1) . ' + ' . htmlspecialchars($amount2);
                                        $fopDisplay = '1: ' . htmlspecialchars($fop1 ?: 'Авто') . '<br>2: ' . htmlspecialchars($fop2 ?: 'Авто');
                                    } elseif ($hasAmt1) {
                                        $amountDisplay = htmlspecialchars($amount1);
                                        $fopDisplay = htmlspecialchars($fop1 ?: '-');
                                    } elseif ($hasAmt2) {
                                        $amountDisplay = htmlspecialchars($amount2);
                                        $fopDisplay = htmlspecialchars($fop2 ?: '-');
                                    } else {
                                        $amountDisplay = '-';
                                        $fopDisplay = '-';
                                    }

                                    $updated = date('d.m H:i', strtotime($ro['updated_at']));
                                ?>
                                <tr>
                                    <td><strong><a href="https://twice1.keycrm.app/app/orders/view/<?= $ro['id'] ?>" target="_blank" class="text-decoration-none">#<?= $ro['id'] ?></a></strong></td>
                                    <td><?= $amountDisplay ?></td>
                                    <td>
                                        <small class="text-muted text-truncate d-inline-block" style="max-width: 200px;">
                                            <?= $fopDisplay ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php if ($isAllDone): ?>
                                            <span class="badge bg-success">Повернено</span>
                                        <?php elseif ($isPartial): ?>
                                            <span class="badge bg-info text-dark" title="ФОП 1 повернуто, очікує ФОП 2">Очікує ФОП 2</span>
                                        <?php elseif ($hasAmt1 || $hasAmt2): ?>
                                            <span class="badge bg-warning text-dark">Очікує</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Немає суми</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small class="text-muted"><?= $updated ?></small></td>
                                    <td class="text-end text-nowrap">
                                        <?php 
                                            $isLiqpayOrder = (stripos($fop1, 'liqpay') !== false || stripos($fop2, 'liqpay') !== false || stripos($comment1, 'LiqPay') !== false || stripos($comment2, 'LiqPay') !== false);
                                        ?>
                                        <?php if (!$isAllDone && ($hasAmt1 || $hasAmt2)): ?>
                                            <a href="manual_refund.php?order_id=<?= $ro['id'] ?>" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.8rem;">Запустити</a>
                                        <?php elseif (!$hasAmt1 && !$hasAmt2): ?>
                                            <span class="text-muted small" title="Не вказана сума">Немає суми</span>
                                        <?php endif; ?>
                                        <?php if ($isLiqpayOrder): ?>
                                            <a href="liqpay_receipt.php?order_id=<?= $ro['id'] ?>" target="_blank" class="btn btn-sm btn-outline-success py-0 px-2 ms-1" style="font-size: 0.8rem;" title="Ручна відправка / перегляд квитанції LiqPay">
                                                <i class="fas fa-receipt"></i>
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($recentOrders)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-3">Замовлень не знайдено</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted mb-2">Замовлення ID: <strong><?= htmlspecialchars($orderId) ?></strong></p>
                    <?php
                    $keyCrm = new KeyCrmV2();
                    $order = $keyCrm->order($orderId);
                    
                    if (!$order || !isset($order['id'])) {
                        echo "<div class='alert alert-danger'><i class='fas fa-exclamation-triangle me-2'></i>Помилка: Замовлення не знайдено в KeyCRM. Перевірте ID.</div>";
                    } else {
                        ob_start();
                        try {
                            $isManualRefund = true;
                            require('refund.php');
                        } catch (Exception $e) {
                            echo "КРИТИЧНА ПОМИЛКА: " . $e->getMessage();
                        }
                        
                        $output = trim(ob_get_clean());
                        
                        $isError = (strpos($output, 'ERROR') !== false || strpos($output, 'Відсутнє або пусте') !== false || strpos($output, 'Помилка') !== false || strpos($output, 'КРИТИЧНА ПОМИЛКА') !== false || strpos($output, 'WARNING') !== false);
                        $isSuccess = (strpos($output, 'SUCCESS') !== false);
                        
                        if ($isSuccess) {
                            $processedLogFile = __DIR__ . '/logs/cron_processed_orders.txt';
                            $failedLogFile = __DIR__ . '/logs/cron_failed_orders.json';

                            $refreshedOrder = $keyCrm->order($orderId);
                            $rcFields = array_map(fn($v) => is_array($v) ? reset($v) : $v, array_column($refreshedOrder['custom_fields'] ?? [], 'value', 'uuid'));
                            $rAmt1 = !empty($rcFields['OR_1038']) ? (float)str_replace([' ', ','], ['', '.'], $rcFields['OR_1038']) : 0;
                            $rAmt2 = !empty($rcFields['OR_1059']) ? (float)str_replace([' ', ','], ['', '.'], $rcFields['OR_1059']) : 0;
                            $rDone1 = ($rAmt1 <= 0) || (strpos($rcFields['OR_1046'] ?? '', 'Платіж №AC') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення LiqPay') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення Monobank') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення Оплата частинами') !== false || strpos($rcFields['OR_1046'] ?? '', 'Повернення PayParts') !== false || strpos($rcFields['OR_1046'] ?? '', 'Запит відправлено') !== false);
                            $rDone2 = ($rAmt2 <= 0) || (strpos($rcFields['OR_1080'] ?? '', 'Платіж №AC') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення LiqPay') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення Monobank') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення Оплата частинами') !== false || strpos($rcFields['OR_1080'] ?? '', 'Повернення PayParts') !== false || strpos($rcFields['OR_1080'] ?? '', 'Запит відправлено') !== false);

                            if ($rDone1 && $rDone2) {
                                @file_put_contents($processedLogFile, $orderId . "\n", FILE_APPEND);
                                @chmod($processedLogFile, 0666);
                            }
                            if (file_exists($failedLogFile)) {
                                $failedOrders = json_decode(file_get_contents($failedLogFile), true);
                                if (is_array($failedOrders) && isset($failedOrders[(string)$orderId])) {
                                    unset($failedOrders[(string)$orderId]);
                                    @file_put_contents($failedLogFile, json_encode($failedOrders, JSON_PRETTY_PRINT));
                                    @chmod($failedLogFile, 0666);
                                }
                            }
                            echo '<div class="alert alert-success fs-5 shadow-sm" style="border-left: 5px solid #198754;"><i class="fas fa-check-circle me-2"></i><strong>Успішно!</strong> Повернення пройшло вдало.</div>';
                        } elseif ($isError) {
                            echo '<div class="alert alert-danger fs-5 shadow-sm" style="border-left: 5px solid #dc3545;"><i class="fas fa-times-circle me-2"></i><strong>Помилка!</strong> Не вдалося виконати повернення.</div>';
                        }
                        ?>
                        <div class="result-box mb-4">
Замовлення знайдено.
Ініціюємо процес транзакції...

----------------------------------------
<?= htmlspecialchars($output) ?>

----------------------------------------
Процес завершено.
                        </div>

                        <?php if (strpos($output, 'LiqPay') !== false): ?>
                            <div class="mb-4 text-center">
                                <a href="liqpay_receipt.php?order_id=<?= urlencode($orderId) ?>" target="_blank" class="btn btn-success me-2">
                                    <i class="fas fa-receipt me-1"></i> Відкрити / Надіслати квитанцію LiqPay
                                </a>
                                <a href="https://pb.ua/check" target="_blank" class="btn btn-outline-secondary">
                                    <i class="fas fa-external-link-alt me-1"></i> Перевірка pb.ua/check
                                </a>
                            </div>
                        <?php endif; ?>
                    <?php } ?>
                    <div class="text-center mb-3">
                        <a href="manual_refund.php" class="btn btn-outline-primary">Повернутися до списку</a>
                    </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between mt-4">
                    <div>
                        <a href="refund_settings.php" class="btn btn-outline-secondary btn-sm me-2" target="_blank">⚙️ Налаштування ФОП</a>
                        <a href="liqpay_receipt.php" class="btn btn-outline-success btn-sm" target="_blank"><i class="fas fa-paper-plane me-1"></i> Відправити квитанцію LiqPay</a>
                    </div>
                    <button onclick="window.close();" class="btn btn-primary">Закрити вікно</button>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

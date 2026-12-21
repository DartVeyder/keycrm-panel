<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/class/PrivatBankPayment.php';
require_once __DIR__ . '/class/KeyCrmV2.php';
require_once __DIR__ . '/refund_config.php';

$orderId = trim($_GET['order_id'] ?? '');
$paymentSystem = trim($_GET['fop'] ?? $_GET['payment_system'] ?? '');
$refundKey = trim($_GET['refund_key'] ?? 'DEFAULT');
$knownRef = trim($_GET['ref'] ?? '');
$amountRaw = $_GET['amount'] ?? null;
$amount = ($amountRaw !== null && $amountRaw !== '' && is_numeric($amountRaw)) ? (float)$amountRaw : null;

$privatFops = [];
foreach ($config as $name => $cfg) {
    if (($cfg['type'] ?? '') === 'privatbank' && !empty($cfg['token']) && !empty($cfg['my_iban'])) {
        $privatFops[$name] = $cfg;
    }
}

$selectedCfg = null;
$activeFopName = null;

if ($paymentSystem !== '' && isset($privatFops[$paymentSystem])) {
    $selectedCfg = $privatFops[$paymentSystem];
    $activeFopName = $paymentSystem;
} elseif ($paymentSystem !== '') {
    foreach ($privatFops as $name => $cfg) {
        if (mb_stripos($name, $paymentSystem) !== false) {
            $selectedCfg = $cfg;
            $activeFopName = $name;
            break;
        }
    }
}

// Якщо ФОП не передано, пробуємо витягти з KeyCRM
if (!$selectedCfg && $orderId !== '' && is_numeric($orderId)) {
    try {
        $keyCrm = new KeyCrmV2();
        $crmOrder = $keyCrm->order($orderId);
        if ($crmOrder) {
            $cFields = array_map(fn($v) => is_array($v) ? reset($v) : $v, array_column($crmOrder['custom_fields'] ?? [], 'value', 'uuid'));
            $fopNum = 1;
            if (preg_match('/(\d+)/', $refundKey, $fm)) {
                $fopNum = (int)$fm[1];
            }
            $fopCandidate = ($fopNum === 2) ? ($cFields['OR_1060'] ?? $cFields['OR_1047'] ?? '') : ($cFields['OR_1047'] ?? $cFields['OR_1060'] ?? '');
            if ($fopCandidate && isset($privatFops[$fopCandidate])) {
                $selectedCfg = $privatFops[$fopCandidate];
                $activeFopName = $fopCandidate;
            }
            if ($amount === null) {
                $amtField = ($fopNum === 2) ? ($cFields['OR_1059'] ?? $cFields['OR_1038'] ?? null) : ($cFields['OR_1038'] ?? $cFields['OR_1059'] ?? null);
                if (!empty($amtField)) {
                    $amount = (float)str_replace([' ', ','], ['', '.'], (string)$amtField);
                }
            }
        }
    } catch (Throwable $e) {
        // ігноруємо
    }
}

$transaction = null;
$errorMsg = null;

if ($orderId !== '') {
    $fopNum = 1;
    if (preg_match('/(\d+)/', $refundKey, $fm)) {
        $fopNum = (int)$fm[1];
    }
    $docNum = 'AC' . $orderId . ($fopNum === 2 ? '2' : '');

    if ($selectedCfg) {
        try {
            $pbApi = new PrivatBankPayment($selectedCfg['token']);
            $transaction = $pbApi->findRefundTransaction($selectedCfg['my_iban'], $orderId, $amount, $knownRef ?: null, $docNum, 30);
            if (!$transaction) {
                $errorMsg = "Транзакцію за замовленням #{$orderId} не знайдено у виписці {$activeFopName} за останні 30 днів.";
            }
        } catch (Throwable $e) {
            $errorMsg = "Помилка запиту виписки ПриватБанку: " . $e->getMessage();
        }
    } else {
        // Перебираємо всі налаштовані ФОП ПриватБанку
        foreach ($privatFops as $name => $cfg) {
            try {
                $pbApi = new PrivatBankPayment($cfg['token']);
                $tr = $pbApi->findRefundTransaction($cfg['my_iban'], $orderId, $amount, $knownRef ?: null, $docNum, 30);
                if ($tr) {
                    $transaction = $tr;
                    $selectedCfg = $cfg;
                    $activeFopName = $name;
                    break;
                }
            } catch (Throwable $e) {
                // пробуємо наступний ФОП
            }
        }
        if (!$transaction) {
            $errorMsg = "Транзакцію за замовленням #{$orderId} не знайдено у виписці ПриватБанку за останні 30 днів.";
        }
    }
}

$trRef = $transaction['REF'] ?? '-';
$trRefN = $transaction['REFN'] ?? '-';
$trDoc = $transaction['NUM_DOC'] ?? '-';
$trDate = $transaction['DATE_TIME_DAT_OD_TIM_P'] ?? '-';
$trSum = isset($transaction['SUM']) ? number_format(abs((float)$transaction['SUM']), 2, '.', ' ') : (isset($transaction['SUM_E']) ? number_format(abs((float)$transaction['SUM_E']), 2, '.', ' ') : '0.00');
$trCcy = $transaction['CCY'] ?? 'UAH';
$trOsnd = $transaction['OSND'] ?? '-';

$payerName = $transaction['AUT_MY_NAM'] ?? $activeFopName ?? '-';
$payerIban = $transaction['AUT_MY_ACC'] ?? ($selectedCfg['my_iban'] ?? '-');
$payerEdrpou = $transaction['AUT_MY_CRF'] ?? '-';
$payerMfo = $transaction['AUT_MY_MFO'] ?? '305299';

$recipName = $transaction['AUT_CNTR_NAM'] ?? '-';
$recipIban = $transaction['AUT_CNTR_ACC'] ?? '-';
$recipEdrpou = $transaction['AUT_CNTR_CRF'] ?? '-';
$recipMfo = $transaction['AUT_CNTR_MFO'] ?? '-';
?>
<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Квитанція ПриватБанк — Замовлення #<?= htmlspecialchars($orderId ?: '—') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background-color: #f0f2f5; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .main-container { max-width: 720px; margin: 28px auto; padding: 0 12px; }
        .receipt-card {
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border-top: 6px solid #198754;
            overflow: hidden;
        }
        .receipt-header {
            padding: 22px 28px;
            background: #fafbfc;
            border-bottom: 1px dashed #dee2e6;
            text-align: center;
        }
        .receipt-body { padding: 24px 28px; }
        .receipt-row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 9px 0;
            border-bottom: 1px solid #f1f3f5;
            font-size: 0.93rem;
        }
        .receipt-row:last-child { border-bottom: none; }
        .receipt-label { color: #6c757d; flex-shrink: 0; }
        .receipt-value { font-weight: 600; color: #212529; text-align: right; word-break: break-word; }
        .amount-highlight { font-size: 1.9rem; font-weight: 700; color: #198754; margin: 10px 0 4px; }
        @media print {
            body { background: #fff; }
            .main-container { margin: 0; max-width: 100%; padding: 0; }
            .receipt-card { box-shadow: none; border-top: 4px solid #198754; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
<div class="main-container">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="index.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Назад до панелі</a>
        <?php if ($transaction): ?>
            <button onclick="window.print()" class="btn btn-sm btn-success"><i class="fas fa-print me-1"></i> Друк / Зберегти PDF</button>
        <?php endif; ?>
    </div>

    <div class="card border-0 shadow-sm mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small text-muted mb-1">Номер замовлення</label>
                    <input type="text" name="order_id" class="form-control form-control-sm" value="<?= htmlspecialchars($orderId) ?>" placeholder="382749" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small text-muted mb-1">ФОП ПриватБанку (опціонально)</label>
                    <select name="fop" class="form-select form-select-sm">
                        <option value="">Автовизначення</option>
                        <?php foreach ($privatFops as $name => $cfg): ?>
                            <option value="<?= htmlspecialchars($name) ?>" <?= $name === $activeFopName ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-sm btn-primary w-100"><i class="fas fa-search me-1"></i> Знайти</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($errorMsg): ?>
        <div class="alert alert-warning shadow-sm">
            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($errorMsg) ?>
        </div>
    <?php endif; ?>

    <?php if ($transaction): ?>
        <div class="receipt-card">
            <div class="receipt-header">
                <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle px-3 py-1 mb-2">ПРОВЕДЕНО У ВИПИСЦІ ПРИВАТБАНКУ</span>
                <h5 class="mb-1 fw-bold">Платіжна інструкція (повернення коштів)</h5>
                <div class="text-muted small">Замовлення KeyCRM #<?= htmlspecialchars($orderId) ?></div>
                <div class="amount-highlight"><?= htmlspecialchars($trSum) ?> <?= htmlspecialchars($trCcy) ?></div>
                <div class="text-muted small">Дата проведення: <?= htmlspecialchars($trDate) ?></div>
            </div>
            <div class="receipt-body">
                <div class="receipt-row">
                    <span class="receipt-label">Референс (REF)</span>
                    <span class="receipt-value"><code><?= htmlspecialchars($trRef) ?></code></span>
                </div>
                <?php if ($trRefN !== '-' && $trRefN !== ''): ?>
                <div class="receipt-row">
                    <span class="receipt-label">Субреференс (REFN)</span>
                    <span class="receipt-value"><code><?= htmlspecialchars($trRefN) ?></code></span>
                </div>
                <?php endif; ?>
                <div class="receipt-row">
                    <span class="receipt-label">Номер документа</span>
                    <span class="receipt-value"><?= htmlspecialchars($trDoc) ?></span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Платник (ФОП / ТОВ)</span>
                    <span class="receipt-value"><?= htmlspecialchars($payerName) ?></span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Рахунок платника (IBAN)</span>
                    <span class="receipt-value"><code><?= htmlspecialchars($payerIban) ?></code></span>
                </div>
                <?php if ($payerEdrpou !== '-' && $payerEdrpou !== ''): ?>
                <div class="receipt-row">
                    <span class="receipt-label">ЄДРПОУ / ІПН платника</span>
                    <span class="receipt-value"><?= htmlspecialchars($payerEdrpou) ?> (МФО <?= htmlspecialchars($payerMfo) ?>)</span>
                </div>
                <?php endif; ?>
                <div class="receipt-row">
                    <span class="receipt-label">Отримувач</span>
                    <span class="receipt-value"><?= htmlspecialchars($recipName) ?></span>
                </div>
                <div class="receipt-row">
                    <span class="receipt-label">Рахунок отримувача (IBAN)</span>
                    <span class="receipt-value"><code><?= htmlspecialchars($recipIban) ?></code></span>
                </div>
                <?php if ($recipEdrpou !== '-' && $recipEdrpou !== ''): ?>
                <div class="receipt-row">
                    <span class="receipt-label">ІПН / ЄДРПОУ отримувача</span>
                    <span class="receipt-value"><?= htmlspecialchars($recipEdrpou) ?> <?= $recipMfo !== '-' ? '(МФО ' . htmlspecialchars($recipMfo) . ')' : '' ?></span>
                </div>
                <?php endif; ?>
                <div class="receipt-row">
                    <span class="receipt-label">Призначення платежу</span>
                    <span class="receipt-value"><?= htmlspecialchars($trOsnd) ?></span>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>

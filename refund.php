<?php

require_once(__DIR__ . '/vendor/autoload.php');

require_once(__DIR__ . '/config.php');
require_once(__DIR__ . '/class/Base.php');
require_once(__DIR__ . '/class/PrivatBankPayment.php');
require_once(__DIR__ . '/class/LiqPayPayment.php');
require_once(__DIR__ . '/class/MonobankPayment.php');
require_once(__DIR__ . '/class/PrivatBankPayPartsPayment.php');
require_once(__DIR__ . '/class/KeyCrmV2.php');

// 1. Налаштування (зчитані з конфігураційного файлу)
require_once(__DIR__ . '/refund_config.php');
 
$keyCrm = new KeyCrmV2();

// UUID полів
$statusField   = 'OR_1042'; // Повернення статус
$commentField1 = 'OR_1046'; // Повернення коментар (ФОП 1)
$commentField2 = 'OR_1080'; // ФОП 2 Повернення коментар

// Файл для логів
$logFile = __DIR__ . '/logs/refund.log';

if (!function_exists('logMessage')) {
    function logMessage($orderId, $message, $logFile) {
        $time = date('Y-m-d H:i:s');
        $crmStatus = $GLOBALS['currentRefundCrmStatus'] ?? null;
        $crmStatusId = (is_array($crmStatus) && isset($crmStatus['id']) && $crmStatus['id'] !== null) ? (int)$crmStatus['id'] : null;
        $crmStatusName = (is_array($crmStatus) && !empty($crmStatus['name'])) ? (string)$crmStatus['name'] : null;

        $statusTag = '';
        if ($crmStatusId !== null && $crmStatusName !== null) {
            $statusTag = " [Статус CRM: {$crmStatusName} (#{$crmStatusId})]";
        } elseif ($crmStatusId !== null) {
            $statusTag = " [Статус CRM: #{$crmStatusId}]";
        }

        @file_put_contents($logFile, "[$time] [Order #{$orderId}]{$statusTag} $message\n", FILE_APPEND);
        @chmod($logFile, 0666);

        // Зберігаємо історію повернення у базі даних
        try {
            require_once(__DIR__ . '/class/RefundRepository.php');
            static $refundRepo = null;
            if ($refundRepo === null) {
                $refundRepo = new RefundRepository();
            }
            $refundRepo->log($orderId, $message, $time, $crmStatusId, $crmStatusName);
        } catch (Throwable $e) {
            @file_put_contents(__DIR__ . '/logs/errors.log', "[" . date('Y-m-d H:i:s') . "] RefundRepository log error: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}

if (!function_exists('requireField')) {
    function requireField($array, $key, $fieldName) {
        if (!isset($array[$key]) || $array[$key] === '' || $array[$key] === null) {
            throw new Exception("Відсутнє або пусте поле: {$fieldName}");
        }
        return $array[$key];
    }
}

if (!function_exists('isFopRefundDone')) {
    function isFopRefundDone($comment) {
        if (empty($comment)) return false;
        return (
            strpos($comment, 'Платіж №AC') !== false ||
            strpos($comment, 'Повернення LiqPay') !== false ||
            strpos($comment, 'Повернення Monobank') !== false ||
            strpos($comment, 'Повернення Оплата частинами') !== false ||
            strpos($comment, 'Повернення PayParts') !== false ||
            strpos($comment, 'Запит відправлено LiqPay') !== false ||
            strpos($comment, 'Запит відправлено Monobank') !== false ||
            strpos($comment, 'Запит відправлено Оплата частинами') !== false ||
            strpos($comment, 'Запит відправлено, але ref не отримано') !== false ||
            strpos($comment, 'Платіж уже успішно проведено') !== false
        );
    }
}

if (!function_exists('formatHumanRefundError')) {
    /**
     * Перетворює технічні повідомлення про помилки платіжних API на зрозумілий український текст
     * на основі словника refund_errors.json (підтягується в коментар до замовлення KeyCRM).
     */
    function formatHumanRefundError(string $rawMessage): string {
        $msg = trim($rawMessage);
        if ($msg === '') {
            return 'Невідома помилка під час створення повернення.';
        }

        $lower = mb_strtolower($msg);

        static $flatMap = null;
        if ($flatMap === null) {
            $flatMap = [];
            $jsonPath = __DIR__ . '/refund_errors.json';
            if (file_exists($jsonPath)) {
                $decoded = json_decode((string)@file_get_contents($jsonPath), true);
                if (is_array($decoded)) {
                    foreach ($decoded as $groupOrKey => $value) {
                        if (is_array($value)) {
                            foreach ($value as $pattern => $humanText) {
                                $flatMap[mb_strtolower((string)$pattern)] = (string)$humanText;
                            }
                        } elseif (is_string($value)) {
                            $flatMap[mb_strtolower((string)$groupOrKey)] = $value;
                        }
                    }
                }
            }
        }

        foreach ($flatMap as $needle => $humanText) {
            if ($needle !== '' && strpos($lower, $needle) !== false) {
                return $humanText;
            }
        }

        // Якщо повідомлення вже українською або не потребує заміни — прибираємо лише технічні префікси
        $msg = preg_replace('/^(?:Monobank Error|PrivatBank PayParts Error|LiqPay Error):\s*/i', '', $msg);

        return $msg;
    }
}

if (!function_exists('resolveFopConfig')) {
    function resolveFopConfig($fopName, $config) {
        if (empty($fopName)) return [null, null];
        $fopName = trim($fopName);

        // 1. Прямий збіг
        if (isset($config[$fopName])) {
            return [$fopName, $config[$fopName]];
        }

        // 2. Специфічні аліаси між KeyCRM та config
        $aliases = [
            'Приват ФОП Мамочка А.' => 'Приватбанк ФОП Мамочка А.А',
            'Приват ФОП Райша' => 'ФОП Райша Приват',
            'Приват ФОП Василишин М.В' => 'ФОП Василишин М, Приват',
            'Приватбанк ФОП Василишин М.В' => 'ФОП Василишин М, Приват',
            'Приватбанк ФОП Райша' => 'ФОП Райша Приват',
            'Оплата частинами на 3 платежі ФОП Райша' => 'Оплата частинами ФОП Райша',
            'Оплата частинами на 3 платежі ФОП Василишин Т.О' => 'Оплата частинами ФОП Василишин Т.О',
        ];
        if (isset($aliases[$fopName]) && isset($config[$aliases[$fopName]])) {
            return [$aliases[$fopName], $config[$aliases[$fopName]]];
        }

        // 3. Збіг після нормалізації
        $cleanName = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $fopName));
        foreach ($config as $key => $cfg) {
            $cleanKey = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $key));
            if ($cleanName === $cleanKey) {
                return [$key, $cfg];
            }
        }

        // 4. Пошук за прізвищем/назвою та банком (ігноруючи службові слова на кшталт "Приват", "ТОВ", "ФОП")
        $stopWords = [
            'приват', 'приватбанк', 'моно', 'монобанк', 'mono', 'liqpay', 'payparts',
            'фоп', 'тов', 'передоплата', 'передоплпата', 'еквайринг', 'оплата',
            'частинами', 'розстрочка', 'миттєва', 'платежі', 'платіж', 'банк'
        ];

        $isTov = (bool)preg_match('/(?:^|[^\p{L}])тов(?:[^\p{L}]|$)/ui', $fopName);
        $isFop = (bool)preg_match('/(?:^|[^\p{L}])фоп(?:[^\p{L}]|$)/ui', $fopName);
        $isPrepay = (mb_stripos($fopName, 'передоплат') !== false || mb_stripos($fopName, 'передоплпат') !== false);

        $entityToken = null;
        if (preg_match('/(?:^|[^\p{L}])фоп\s+([\p{L}]{3,})/ui', $fopName, $m)) {
            $candidate = mb_strtolower($m[1]);
            if (!in_array($candidate, $stopWords, true)) {
                $entityToken = $candidate;
            }
        } elseif (preg_match('/(?:^|[^\p{L}])тов\s+["«\']?([\p{L}\p{N}]{2,})/ui', $fopName, $m)) {
            $candidate = mb_strtolower($m[1]);
            if (!in_array($candidate, $stopWords, true)) {
                $entityToken = $candidate;
            }
        }

        if ($entityToken === null && preg_match_all('/[\p{L}]{3,}/u', $fopName, $words)) {
            foreach ($words[0] as $w) {
                $lw = mb_strtolower($w);
                if (!in_array($lw, $stopWords, true)) {
                    $entityToken = $lw;
                    break;
                }
            }
        }

        if ($entityToken !== null) {
            $isPayparts = (mb_stripos($fopName, 'частинами') !== false || mb_stripos($fopName, 'розстрочк') !== false || mb_stripos($fopName, 'payparts') !== false);
            $isPrivat = (mb_stripos($fopName, 'приват') !== false) && !$isPayparts;
            $isLiqpay = (mb_stripos($fopName, 'liqpay') !== false);
            $isMono = (mb_stripos($fopName, 'моно') !== false || mb_stripos($fopName, 'mono') !== false);

            $candidates = [];
            foreach ($config as $key => $cfg) {
                $keyIsTov = (bool)preg_match('/(?:^|[^\p{L}])тов(?:[^\p{L}]|$)/ui', $key);
                $keyIsFop = (bool)preg_match('/(?:^|[^\p{L}])фоп(?:[^\p{L}]|$)/ui', $key);

                // Не дозволяємо змішувати ТОВ із ФОП
                if ($isTov && !$keyIsTov) continue;
                if ($isFop && $keyIsTov) continue;

                if (mb_stripos(mb_strtolower($key), $entityToken) !== false) {
                    $type = $cfg['type'] ?? '';
                    $typeMatched =
                        ($isPayparts && in_array($type, ['privat_payparts', 'payparts'], true)) ||
                        ($isPrivat && $type === 'privatbank') ||
                        ($isLiqpay && $type === 'liqpay') ||
                        ($isMono && $type === 'monobank');

                    if ($typeMatched) {
                        $candidates[$key] = $cfg;
                    }
                }
            }

            // Якщо знайдено кілька збігів (наприклад, різні ініціали або Передоплата), уточнюємо
            if (count($candidates) > 1) {
                // 1) Спроба уточнити за ознакою "Передоплата"
                $filteredPrepay = array_filter(
                    $candidates,
                    fn($cfg, $key) => (mb_stripos($key, 'передоплат') !== false) === $isPrepay,
                    ARRAY_FILTER_USE_BOTH
                );
                if (count($filteredPrepay) === 1) {
                    $candidates = $filteredPrepay;
                }
            }

            if (count($candidates) > 1) {
                // 2) Спроба уточнити за ініціалом після прізвища (наприклад, "Василишин С.І" vs "Василишин Т.О")
                if (preg_match('/' . preg_quote($entityToken, '/') . '\s+([\p{L}])(?:[\.\s,]|$)/ui', $fopName, $im)) {
                    $initial = mb_strtolower($im[1]);
                    $filteredInitial = array_filter(
                        $candidates,
                        fn($cfg, $key) => (bool)preg_match('/' . preg_quote($entityToken, '/') . '\s+' . preg_quote($initial, '/') . '(?:[\.\s,]|$)/ui', $key),
                        ARRAY_FILTER_USE_BOTH
                    );
                    if (count($filteredInitial) === 1) {
                        $candidates = $filteredInitial;
                    }
                }
            }

            // Повертаємо результат лише при однозначному збігу, щоб не відправити платіж з чужого рахунку
            if (count($candidates) === 1) {
                $matchedKey = array_key_first($candidates);
                return [$matchedKey, $candidates[$matchedKey]];
            }
        }

        return [null, null];
    }
}

if (!function_exists('detectOrderPaymentSource')) {
    /**
     * Визначає фактичний спосіб оплати замовлення (еквайринг) та суми з KeyCRM.
     *
     * @return array{type: ?string, fop: ?string, paid_amount: ?float, total_paid: float, order_total: float}
     */
    function detectOrderPaymentSource(array $order, array $config): array {
        $monoMethodsMap = [
            21 => 'Монобанк ФОП Балтарович',
            37 => 'Монобанк Еквайринг ФОП Коцур',
            38 => 'Монобанк Еквайринг ФОП Біланик М.І',
            41 => 'Монобанк ФОП Коцур',
            42 => 'Монобанк ФОП Любчинська',
            43 => 'Монобанк ФОП Біланик',
            44 => 'Монобанк Еквайринг ФОП Любчинська',
            50 => 'Монобанк еквайринг ФОП Чукас Т.',
            51 => 'Моно ФОП Чукас Т.',
            52 => 'Монобанк ФОП Тожиєва',
            53 => 'Монобанк Еквайринг ФОП Балтарович',
            58 => 'Моно ФОП Козупас Т',
            90 => 'Передоплпата Монобанк ФОП Тожиєва І',
            93 => 'Монобанк Передоплата Еквайринг ФОП Любчинська',
            94 => 'Монобанк Передоплата еквайринг ФОП Чукас Т.',
        ];

        $paypartsMethodsMap = [
            15 => 'Оплата частинами на 3 платежі ФОП Василишин Т.О',
            36 => 'Оплата частинами на 3 платежі ФОП Райша',
            10 => 'Миттєва розстрочка 2 платежі',
            12 => 'Миттєва розстрочка 4 платежі',
        ];

        $findLiqpayByPbk = static function (string $pbk) use ($config): ?string {
            $fallback = null;
            foreach ($config as $fopName => $cfg) {
                if (($cfg['type'] ?? '') === 'liqpay' && ($cfg['public_key'] ?? '') === $pbk) {
                    if (strpos($fopName, 'Передоплата') === false) {
                        return $fopName;
                    }
                    $fallback = $fopName;
                }
            }
            return $fallback;
        };

        $detectedType = null;
        $detectedFop = null;
        $detectedAmount = null;
        $totalPaid = 0.0;
        $orderTotal = (float)($order['grand_total'] ?? $order['total_price'] ?? 0);

        $payments = !empty($order['payments']) && is_array($order['payments']) ? $order['payments'] : [];

        // Спочатку аналізуємо оплачені платежі, потім — скасовані з реальною транзакцією
        $sortedPayments = $payments;
        usort($sortedPayments, static function ($a, $b) {
            $aPaid = (($a['status'] ?? '') === 'paid') ? 0 : 1;
            $bPaid = (($b['status'] ?? '') === 'paid') ? 0 : 1;
            return $aPaid <=> $bPaid;
        });

        foreach ($sortedPayments as $payment) {
            if (!empty($payment['is_expense'])) {
                continue;
            }

            $pStatus = strtolower((string)($payment['status'] ?? ''));
            $pAmount = (float)($payment['amount'] ?? 0);
            if ($pStatus === 'paid' && $pAmount > 0) {
                $totalPaid += $pAmount;
            }

            if ($detectedType !== null) {
                continue;
            }

            $desc = trim(($payment['description'] ?? '') . ' ' . ($payment['comment'] ?? ''));
            $paymentMethodId = $payment['payment_method_id'] ?? null;
            $fiscalName = $payment['fiscal_result']['payment_name'] ?? '';
            $hasTxEvidence = !empty($payment['transaction_uuid'])
                || !empty($payment['fiscal_result'])
                || stripos($desc, 'LIQPAY ID') !== false
                || stripos($desc, 'SOID') !== false
                || stripos($desc, 'PBK') !== false
                || stripos($desc, 'Оплата частинами') !== false
                || stripos($desc, 'Оплата Частинами') !== false;

            // Ігноруємо порожні невдалі/скасовані спроби без транзакції
            if ($pStatus !== 'paid' && !$hasTxEvidence) {
                continue;
            }

            // 1. LiqPay
            if ($paymentMethodId == 61 || stripos($desc, 'PBK') !== false || stripos($desc, 'LIQPAY ID') !== false) {
                $detectedType = 'liqpay';
                $detectedAmount = $pAmount > 0 ? $pAmount : null;
                if (preg_match('/PBK\s+([a-zA-Z0-9]+)/i', $desc, $pbkMatches)) {
                    $detectedFop = $findLiqpayByPbk($pbkMatches[1]);
                }
                continue;
            }

            // 2. Monobank
            if (($paymentMethodId && isset($monoMethodsMap[$paymentMethodId])) || stripos($fiscalName, 'Plata by mono') !== false) {
                $detectedType = 'monobank';
                $detectedAmount = $pAmount > 0 ? $pAmount : null;
                if ($paymentMethodId && isset($monoMethodsMap[$paymentMethodId])) {
                    list($resolvedFop) = resolveFopConfig($monoMethodsMap[$paymentMethodId], $config);
                    if ($resolvedFop) {
                        $detectedFop = $resolvedFop;
                    }
                }
                continue;
            }

            // 3. PayParts (Оплата частинами)
            if (($paymentMethodId && isset($paypartsMethodsMap[$paymentMethodId]))
                || stripos($desc, 'Оплата частинами') !== false
                || stripos($desc, 'Оплата Частинами') !== false
                || stripos($desc, 'Розрахунки "Оплата Частинами"') !== false
            ) {
                $detectedType = 'privat_payparts';
                $detectedAmount = $pAmount > 0 ? $pAmount : null;
                if ($paymentMethodId && isset($paypartsMethodsMap[$paymentMethodId])) {
                    list($resolvedFop) = resolveFopConfig($paypartsMethodsMap[$paymentMethodId], $config);
                    if ($resolvedFop) {
                        $detectedFop = $resolvedFop;
                    }
                } else {
                    foreach ($config as $cKey => $cVal) {
                        if (in_array($cVal['type'] ?? '', ['privat_payparts', 'payparts'], true)) {
                            list($resolvedFop) = resolveFopConfig($cKey, $config);
                            if ($resolvedFop) {
                                $detectedFop = $resolvedFop;
                                break;
                            }
                        }
                    }
                }
            }
        }

        // Якщо в payments не знайдено LiqPay, перевіряємо buyer_comment
        if ($detectedType === null && !empty($order['buyer_comment'])) {
            $bc = trim((string)$order['buyer_comment']);
            if (preg_match('/PBK\s+([a-zA-Z0-9]+)/i', $bc, $m)) {
                $detectedType = 'liqpay';
                $detectedFop = $findLiqpayByPbk($m[1]);
            } elseif (preg_match('/LIQPAY\s*ID\s+\d+/i', $bc)) {
                $detectedType = 'liqpay';
            }
        }

        return [
            'type' => $detectedType,
            'fop' => $detectedFop,
            'paid_amount' => $detectedAmount,
            'total_paid' => round($totalPaid, 2),
            'order_total' => round($orderTotal, 2),
        ];
    }
}

$fpLock = null;
$lockFile = null;
$lockAcquired = false;
$currentFopIndex = 1;

try {
    // ------------------------------------------------------------
    // 1. Отримання замовлення та кастомних полів
    // ------------------------------------------------------------
    $orderId = $order['id'] ?? 'UNKNOWN';
    $orderCrmStatusId = isset($order['status_id']) ? (int)$order['status_id'] : (isset($order['status']['id']) ? (int)$order['status']['id'] : null);
    $orderCrmStatusName = !empty($order['status']['name']) ? (string)$order['status']['name'] : null;
    $GLOBALS['currentRefundCrmStatus'] = [
        'id' => $orderCrmStatusId,
        'name' => $orderCrmStatusName,
    ];

    // Захист від паралельного (одночасного) виконання повернення для одного замовлення
    if ($orderId !== 'UNKNOWN') {
        $locksDir = __DIR__ . '/logs/locks';
        if (!is_dir($locksDir)) {
            @mkdir($locksDir, 0777, true);
            @chmod($locksDir, 0777);
        }
        $lockFile = $locksDir . '/refund_' . $orderId . '.lock';
        $fpLock = @fopen($lockFile, "c+");
        if ($fpLock) {
            @chmod($lockFile, 0666);
            if (!flock($fpLock, LOCK_EX | LOCK_NB)) {
                @fclose($fpLock);
                $fpLock = null;
                $msg = "WARNING: Процес повернення вже виконується іншим запитом (race condition)";
                logMessage($orderId, $msg, $logFile);
                echo $msg;
                return;
            }
            $lockAcquired = true;
        }

        // Прибираємо старий застарілий lock-файл із системного /tmp, якщо він залишився
        $oldTmpLock = sys_get_temp_dir() . '/keycrm_refund_' . $orderId . '.lock';
        if (file_exists($oldTmpLock)) {
            @unlink($oldTmpLock);
        }
    }

    // Подвійний захист: якщо запуск автоматичний (не через manual_refund.php),
    // перевіряємо актуальний статус замовлення за refund_config.php
    if (empty($isManualRefund)) {
        $allowedRefundStatuses = (isset($refund_statuses) && is_array($refund_statuses))
            ? array_values(array_map('intval', $refund_statuses))
            : [];
        if ($orderCrmStatusId !== null && !in_array($orderCrmStatusId, $allowedRefundStatuses, true)) {
            $stLabel = $orderCrmStatusName ? "«{$orderCrmStatusName}» (#{$orderCrmStatusId})" : "#{$orderCrmStatusId}";
            $msg = "WARNING: Автоповернення заблоковано — статус замовлення {$stLabel} не входить до списку дозволених у refund_config.php";
            logMessage($orderId, $msg, $logFile);
            echo $msg;
            return;
        }
    }
 
    $order_custom_fields = array_map(
        fn($v) => is_array($v) ? reset($v) : $v,
        array_column($order['custom_fields'] ?? [], 'value', 'uuid')
    );

    // Зчитуємо дані по ФОП 1 та ФОП 2
    $rawAmount1 = $order_custom_fields['OR_1038'] ?? null;
    $ibanKey1   = $order_custom_fields['OR_1047'] ?? null;
    $comment1   = $order_custom_fields[$commentField1] ?? '';

    $rawAmount2 = $order_custom_fields['OR_1059'] ?? null;
    $ibanKey2   = $order_custom_fields['OR_1060'] ?? null;
    $comment2   = $order_custom_fields[$commentField2] ?? '';

    $cleanAmount1 = !empty($rawAmount1) ? (float)str_replace([' ', ','], ['', '.'], $rawAmount1) : 0;
    $cleanAmount2 = !empty($rawAmount2) ? (float)str_replace([' ', ','], ['', '.'], $rawAmount2) : 0;

    if ($cleanAmount1 <= 0 && $cleanAmount2 <= 0) {
        throw new Exception("Відсутнє або пусте поле: Сума платежу ФОП 1 (OR_1038) або ФОП 2 (OR_1059)");
    }

    $fop1Done = ($cleanAmount1 <= 0) || isFopRefundDone($comment1);
    $fop2Done = ($cleanAmount2 <= 0) || isFopRefundDone($comment2);

    // Якщо обидва ФОП уже мають успішні повернення — нічого не робимо
    if ($fop1Done && $fop2Done) {
        $statusText  = "SUCCESS";
        $commentText = "Платіж(і) вже було ініційовано раніше (знайдено в коментарях). Новий платіж не створюється.";
        logMessage($orderId, "INFO: {$commentText}", $logFile);
        echo $statusText . " | " . $commentText;
        return;
    }

    // Визначаємо, які саме ФОП потребують обробки
    $fopsToProcess = [];
    $targetFop = isset($_GET['fop']) ? (int)$_GET['fop'] : null;

    if ($targetFop === 1) {
        if ($cleanAmount1 > 0 && !$fop1Done) $fopsToProcess[] = 1;
    } elseif ($targetFop === 2) {
        if ($cleanAmount2 > 0 && !$fop2Done) $fopsToProcess[] = 2;
    } else {
        if ($cleanAmount1 > 0 && !$fop1Done) $fopsToProcess[] = 1;
        if ($cleanAmount2 > 0 && !$fop2Done) $fopsToProcess[] = 2;
    }

    if (empty($fopsToProcess)) {
        $statusText  = "SUCCESS";
        $commentText = "Всі зазначені суми для повернення вже успішно проведено.";
        logMessage($orderId, "INFO: {$commentText}", $logFile);
        echo $statusText . " | " . $commentText;
        return;
    }

    // Історія виплат для блокування дублікатів
    $amountLockFile = __DIR__ . '/logs/refund_amounts_history.json';
    $amountsHistory = file_exists($amountLockFile) ? json_decode(file_get_contents($amountLockFile), true) : [];
    if (!is_array($amountsHistory)) $amountsHistory = [];

    $results = [];
    $hasErrors = false;

    foreach ($fopsToProcess as $usedFopIndex) {
        $currentFopIndex = $usedFopIndex;
        $amount = ($usedFopIndex === 1) ? $cleanAmount1 : $cleanAmount2;
        $ibanKey = ($usedFopIndex === 1) ? $ibanKey1 : $ibanKey2;
        $commentField = ($usedFopIndex === 1) ? $commentField1 : $commentField2;
        $fopLabel = "ФОП {$usedFopIndex}";

        try {

        // Спроба автоматично визначити ФОП для LiqPay (якщо не вибрано вручну)
        $liqpayOrderIdFromComment = null;
        $liqpayPaymentIdFromComment = null;
        $buyerComment = $order['buyer_comment'] ?? '';

        if (!empty($buyerComment)) {
            $trimmedComment = trim($buyerComment);
            if (preg_match('/^(\d+),([A-Za-z0-9\-]+)$/', $trimmedComment, $m)) {
                $liqpayPaymentIdFromComment = $m[1];
                $liqpayOrderIdFromComment = $m[2];
            } else {
                if (preg_match('/LIQPAY\s*ID\s+(\d+)/i', $trimmedComment, $m)) {
                    $liqpayPaymentIdFromComment = $m[1];
                }
                if (preg_match('/SOID\s+([A-Za-z0-9\-]+)/i', $trimmedComment, $m)) {
                    $liqpayOrderIdFromComment = $m[1];
                }
                if (preg_match('/PBK\s+([a-zA-Z0-9]+)/i', $trimmedComment, $m)) {
                    $pbk = $m[1];
                    foreach ($config as $fopName => $cfg) {
                        if (($cfg['type'] ?? '') === 'liqpay' && ($cfg['public_key'] ?? '') === $pbk) {
                            if (strpos($fopName, 'Передоплата') === false) {
                                $ibanKey = $fopName;
                                break;
                            } else {
                                $ibanKey = $fopName;
                            }
                        }
                    }
                }
            }
        }

        $detectedSource = detectOrderPaymentSource($order, $config);
        if (empty($ibanKey) && !empty($detectedSource['fop'])) {
            $ibanKey = $detectedSource['fop'];
        }

        if (empty($ibanKey)) {
            $fieldName = ($usedFopIndex === 2) ? 'Ключ ФОП 2 (OR_1060)' : 'Ключ ФОП 1 (OR_1047)';
            throw new Exception("Відсутнє або пусте поле: {$fieldName} і не вдалося визначити автоматично з оплат");
        }

        // Захист від повторного повернення однакової суми
        $amountLockKey = "fop{$usedFopIndex}_{$amount}";
        if (isset($amountsHistory[$orderId]) && in_array($amountLockKey, $amountsHistory[$orderId])) {
            $msg = "Сума {$amount} для {$fopLabel} вже була успішно повернена для замовлення {$orderId} раніше. Повторне повернення тієї ж самої суми заблоковано системою.";
            logMessage($orderId, "ERROR [{$fopLabel}]: {$msg}", $logFile);
            throw new Exception($msg);
        }

        // Пошук та валідація конфігурації ФОП
        list($matchedKey, $cfg) = resolveFopConfig($ibanKey, $config);
        if (!$cfg) {
            throw new Exception("Конфіг не знайдено для ключа: '{$ibanKey}' ({$fopLabel})");
        }
        $ibanKey = $matchedKey;
        $type = $cfg['type'] ?? 'privatbank';

        // Захист: не даємо створити повернення через ПриватБанк IBAN, якщо замовлення оплачено онлайн-еквайрингом
        // (виняток: розділене повернення, коли передоплата через еквайринг уже вказана в іншому слоті ФОП 1/2)
        $otherFopKey = ($usedFopIndex === 2) ? $ibanKey1 : $ibanKey2;
        $otherFopHandledAcquiring = false;
        if (!empty($otherFopKey)) {
            list(, $otherCfg) = resolveFopConfig($otherFopKey, $config);
            if ($otherCfg && in_array($otherCfg['type'] ?? '', ['liqpay', 'monobank', 'privat_payparts', 'payparts'], true)) {
                $otherFopHandledAcquiring = true;
            }
        }

        if ($type === 'privatbank' && !empty($detectedSource['type']) && !$otherFopHandledAcquiring) {
            $sysLabels = [
                'liqpay' => 'LiqPay',
                'monobank' => 'Monobank',
                'privat_payparts' => 'Оплата частинами (ПриватБанк)',
            ];
            $sysLabel = $sysLabels[$detectedSource['type']] ?? $detectedSource['type'];
            $fopHint = !empty($detectedSource['fop']) ? " ({$detectedSource['fop']})" : '';
            $amtHint = !empty($detectedSource['paid_amount']) ? " на суму {$detectedSource['paid_amount']} грн" : '';
            $fixHint = !empty($detectedSource['fop']) ? "на «{$detectedSource['fop']}»" : "на {$sysLabel}";
            throw new Exception("Помилка способу оплати: замовлення оплачене через {$sysLabel}{$fopHint}{$amtHint}, але вибрано «{$ibanKey}» (ПриватБанк IBAN). Змініть тип оплати {$fixHint}.");
        }

        // Захист від перевищення суми для ПриватБанк IBAN відносно суми замовлення/оплати в KeyCRM
        if ($type === 'privatbank') {
            $maxOrderAmount = max((float)($detectedSource['order_total'] ?? 0), (float)($detectedSource['total_paid'] ?? 0));
            if ($maxOrderAmount > 0 && (float)$amount > $maxOrderAmount + 0.001) {
                throw new Exception("Невірна сума повернення: запитано {$amount} грн, але сума замовлення/оплати в KeyCRM становить {$maxOrderAmount} грн");
            }
        }

        if ($type === 'privatbank') {
            $iban     = requireField($order_custom_fields, 'OR_1039', 'Рахунок отримувача (OR_1039)');
            $edrpou   = requireField($order_custom_fields, 'OR_1043', 'ЄДРПОУ отримувача (OR_1043)');
            $buyer    = requireField($order['buyer'] ?? [], 'full_name', 'ПІБ покупця');

            $iban = strtoupper(preg_replace('/\s+/', '', $iban));
            $edrpou = preg_replace('/\s+/', '', $edrpou);

            if (!preg_match('/^UA\d{27}$/', $iban)) {
                throw new Exception("Некоректний IBAN рахунок отримувача (OR_1039): «{$iban}» — має бути у форматі UA та 27 цифр (29 символів).");
            }
            if (!preg_match('/^\d{8,10}$/', $edrpou)) {
                throw new Exception("Некоректний ІПН або ЄДРПОУ отримувача (OR_1043): «{$edrpou}» — має бути 8–10 цифр (можливо, вказано МФО банку замість ІПН).");
            }

            if (empty($cfg['token']))   throw new Exception("Порожній токен API у конфігу ({$ibanKey})");
            if (empty($cfg['my_iban'])) throw new Exception("Порожній мій IBAN у конфігу ({$ibanKey})");
        } elseif ($type === 'liqpay') {
            if (empty($cfg['public_key'])) throw new Exception("Порожній public_key у конфігу ({$ibanKey})");
            if (empty($cfg['private_key'])) throw new Exception("Порожній private_key у конфігу ({$ibanKey})");
        } elseif ($type === 'monobank') {
            if (empty($cfg['token'])) throw new Exception("Порожній токен (X-Token) у конфігу ({$ibanKey})");
        } elseif ($type === 'privat_payparts' || $type === 'payparts') {
            $ppStoreId = $cfg['store_id'] ?? $cfg['public_key'] ?? '';
            $ppPassword = $cfg['password'] ?? $cfg['private_key'] ?? $cfg['token'] ?? '';
            if (empty($ppStoreId)) throw new Exception("Порожній Store ID у конфігу ({$ibanKey})");
            if (empty($ppPassword)) throw new Exception("Порожній пароль магазину (password) у конфігу ({$ibanKey})");
        }

        logMessage($orderId, "INFO: [{$fopLabel}] Вхідні дані перевірені. ФОП: {$ibanKey}, сума: {$amount}", $logFile);

        // Створення платежу
        switch ($type) {
            case 'privatbank':
                $api = new PrivatBankPayment($cfg['token']);
                $today = date('d.m.Y');
                $docSuffix = ($usedFopIndex == 2) ? "2" : "";
                $document_number = "AC{$orderId}{$docSuffix}";
                $paymentData = [
                    "document_number" => $document_number,
                    "payer_account"       => $cfg['my_iban'],
                    "recipient_account"   => $iban,
                    "recipient_nceo"      => $edrpou,
                    "payment_naming"      => $buyer,
                    "payment_amount"      => $amount,
                    "payment_destination" => "Повернення коштів за повернений товар замовлення {$orderId}",
                    "payment_ccy"         => "UAH",
                    "document_type"       => "cr",
                    "payment_date"        => $today,
                    "payment_accept_date" => $today,
                ];

                $result = $api->createWithForecast($paymentData);

                $createdAt = date('d.m.Y H:i');
                if (!empty($result['payment_ref'])) {
                    $statusText  = "SUCCESS";
                    $commentText = "Платіж №" . $document_number . " (створено {$createdAt})";
                    logMessage($orderId, "SUCCESS [{$fopLabel}]: Платіж успішно створено. Ref: " . $result['payment_ref'], $logFile);
                } else {
                    $statusText  = "SUCCESS";
                    $commentText = "Запит відправлено, але ref не отримано (створено {$createdAt}).";
                    logMessage($orderId, "WARNING [{$fopLabel}]: Ref не отримано", $logFile);
                }
                break;

            case 'liqpay':
                $api = new LiqPayPayment($cfg['public_key'], $cfg['private_key']);
                
                $liqpayOrderId = $orderId;
                $liqpayFallbackId = null;
                
                if (!empty($liqpayOrderIdFromComment) && !empty($liqpayPaymentIdFromComment)) {
                    $liqpayOrderId = $liqpayOrderIdFromComment;
                    $liqpayFallbackId = $liqpayPaymentIdFromComment;
                    logMessage($orderId, "INFO: [{$fopLabel}] Знайдено SOID ({$liqpayOrderId}) та LiqPayID ({$liqpayFallbackId}) у buyer_comment", $logFile);
                } elseif (!empty($order_custom_fields['OR_1034'])) {
                    $liqpayOrderId = trim($order_custom_fields['OR_1034']);
                    logMessage($orderId, "INFO: [{$fopLabel}] Знайдено ID LiqPay у полі OR_1034: {$liqpayOrderId}", $logFile);
                } else {
                    if (!empty($order['payments']) && is_array($order['payments'])) {
                        foreach ($order['payments'] as $payment) {
                            $pComment = $payment['description'] ?? $payment['comment'] ?? '';
                            if (preg_match('/SOID\s+([A-Za-z0-9\-]+)/i', $pComment, $matches)) {
                                $liqpayOrderId = $matches[1];
                                logMessage($orderId, "INFO: [{$fopLabel}] Знайдено SOID для LiqPay: {$liqpayOrderId}", $logFile);
                                break;
                            }
                        }
                    }
                }

                // Перевірка суми надходження в LiqPay перед поверненням
                $checkStatusIds = array_values(array_unique(array_filter([$liqpayOrderId, $liqpayFallbackId])));
                foreach ($checkStatusIds as $checkId) {
                    try {
                        $statusInfo = $api->status($checkId);
                    } catch (Exception $statusEx) {
                        logMessage($orderId, "WARNING: [{$fopLabel}] Не вдалося перевірити суму в LiqPay для {$checkId}: " . $statusEx->getMessage(), $logFile);
                        break;
                    }

                    if (!empty($statusInfo) && (!isset($statusInfo['result']) || $statusInfo['result'] !== 'error') && isset($statusInfo['amount'])) {
                        $paidAmount = (float)$statusInfo['amount'];
                        $alreadyRefunded = (float)($statusInfo['refund_amount'] ?? 0);
                        $availableAmount = round($paidAmount - $alreadyRefunded, 2);

                        if ((float)$amount > $paidAmount + 0.001) {
                            throw new Exception("Невірна сума повернення: запитано {$amount} грн, але сума надходження в LiqPay становить {$paidAmount} грн");
                        }

                        if ($alreadyRefunded > 0 && (float)$amount > $availableAmount + 0.001) {
                            throw new Exception("Невірна сума повернення: запитано {$amount} грн, але доступний залишок оплати в LiqPay становить {$availableAmount} грн (сплачено {$paidAmount} грн, вже повернено {$alreadyRefunded} грн)");
                        }

                        $liqpayOrderId = $checkId;
                        break;
                    }
                }

                try {
                    $result = $api->refund($liqpayOrderId, $amount);
                } catch (Exception $e) {
                    if ($liqpayFallbackId && strpos($e->getMessage(), 'Платіж не знайдено') !== false) {
                        logMessage($orderId, "WARNING: [{$fopLabel}] SOID не знайдено, пробуємо використати payment_id: {$liqpayFallbackId}", $logFile);
                        $result = $api->refund($liqpayFallbackId, $amount);
                    } else {
                        throw $e;
                    }
                }

                if (isset($result['status']) && in_array($result['status'], ['reversed', 'success', 'wait_accept'])) {
                    $statusText  = "SUCCESS";
                    $paymentId = $result['payment_id'] ?? $result['order_id'] ?? 'N/A';
                    
                    // Пошук email клієнта для квитанції
                    $buyerEmail = trim($order['buyer']['email'] ?? '');
                    if (empty($buyerEmail) && !empty($order['buyer_comment'])) {
                        if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $order['buyer_comment'], $mEmail)) {
                            $buyerEmail = $mEmail[0];
                        }
                    }

                    $ticketSent = false;
                    $ticketError = null;

                    if (in_array($result['status'], ['reversed', 'success'])) {
                        if (!empty($buyerEmail)) {
                            try {
                                $tResult = $api->sendTicket($liqpayOrderId, $buyerEmail, $paymentId);
                                if (isset($tResult['result']) && $tResult['result'] === 'ok') {
                                    $ticketSent = true;
                                    logMessage($orderId, "SUCCESS [{$fopLabel}]: Квитанцію LiqPay успішно надіслано на {$buyerEmail}", $logFile);
                                } else {
                                    $ticketError = $tResult['err_description'] ?? 'Помилка надсилання';
                                    logMessage($orderId, "WARNING [{$fopLabel}]: Помилка надсилання квитанції LiqPay: {$ticketError}", $logFile);
                                }
                            } catch (Exception $te) {
                                $ticketError = $te->getMessage();
                                logMessage($orderId, "WARNING [{$fopLabel}]: Помилка API ticket: {$ticketError}", $logFile);
                            }
                        } else {
                            logMessage($orderId, "INFO [{$fopLabel}]: Email покупця відсутній, квитанцію LiqPay не надіслано", $logFile);
                        }

                        // Помітка
                        if ($ticketSent) {
                            $receiptNote = "Квитанцію надіслано на email: {$buyerEmail}";
                        } elseif (!empty($buyerEmail)) {
                            $receiptNote = "Квитанція не надіслана ({$ticketError})";
                        } else {
                            $receiptNote = "Квитанція не надіслана (email відсутній)";
                        }

                        // Посилання на перевірку квитанції
                        $checkLink = "https://pb.ua/check";
                        $commentText = "Повернення LiqPay успішне (ID: {$paymentId}). [{$receiptNote}]. Перевірка квитанції: {$checkLink}";
                        logMessage($orderId, "SUCCESS [{$fopLabel}]: Повернення LiqPay успішне. Ref: {$paymentId}. {$receiptNote}", $logFile);

                    } else {
                        // wait_accept
                        $commentText = "Запит відправлено LiqPay, статус: wait_accept (ID: {$paymentId})";
                        logMessage($orderId, "WARNING [{$fopLabel}]: LiqPay повернув статус wait_accept", $logFile);
                    }

                } else {
                    $statusText  = "SUCCESS";
                    $commentText = "Запит відправлено LiqPay, статус: " . ($result['status'] ?? 'unknown');
                    logMessage($orderId, "WARNING [{$fopLabel}]: LiqPay повернув статус " . ($result['status'] ?? 'unknown'), $logFile);
                }
                break;

            case 'monobank':
                $api = new MonobankPayment($cfg['token']);

                $monoInvoiceId = null;
                $buyerComment = trim($order['buyer_comment'] ?? '');

                if (!empty($order_custom_fields['OR_1034'])) {
                    $monoInvoiceId = trim($order_custom_fields['OR_1034']);
                    logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank у полі OR_1034: {$monoInvoiceId}", $logFile);
                } elseif (!empty($buyerComment)) {
                    if (preg_match('/(?:invoiceId|invoice_id|mono|invoice|інвойс)[\s:=#]+([a-zA-Z0-9\-_]{10,40})/i', $buyerComment, $m)) {
                        $monoInvoiceId = $m[1];
                        logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank у buyer_comment по префіксу: {$monoInvoiceId}", $logFile);
                    } elseif (preg_match('/^[a-zA-Z0-9\-_]{16,36}$/', $buyerComment)) {
                        $monoInvoiceId = $buyerComment;
                        logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank напряму у buyer_comment: {$monoInvoiceId}", $logFile);
                    } elseif (preg_match('/\b([0-9]{6}[a-zA-Z0-9\-_]{10,30})\b/', $buyerComment, $m)) {
                        $monoInvoiceId = $m[1];
                        logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank у buyer_comment за шаблоном дати: {$monoInvoiceId}", $logFile);
                    }
                }

                if (empty($monoInvoiceId) && !empty($order['payments']) && is_array($order['payments'])) {
                    foreach ($order['payments'] as $payment) {
                        if (!empty($payment['transaction_uuid'])) {
                            $monoInvoiceId = trim($payment['transaction_uuid']);
                            logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank з transaction_uuid платежу: {$monoInvoiceId}", $logFile);
                            break;
                        }
                        $desc = ($payment['description'] ?? '') . ' ' . ($payment['comment'] ?? '');
                        if (preg_match('/(?:invoiceId|invoice_id|mono|invoice|інвойс)[\s:=#]+([a-zA-Z0-9\-_]{10,40})/i', $desc, $m)) {
                            $monoInvoiceId = $m[1];
                            logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank з опису платежу: {$monoInvoiceId}", $logFile);
                            break;
                        } elseif (preg_match('/\b([0-9]{6}[a-zA-Z0-9\-_]{10,30})\b/', $desc, $m)) {
                            $monoInvoiceId = $m[1];
                            logMessage($orderId, "INFO: [{$fopLabel}] Знайдено invoiceId Monobank за шаблоном дати: {$monoInvoiceId}", $logFile);
                            break;
                        }
                    }
                }

                if (empty($monoInvoiceId)) {
                    throw new Exception("Не знайдено ідентифікатор інвойсу Monobank (invoiceId). Вкажіть його у полі payment order id (OR_1034) або у коментарі покупця");
                }

                // Перевірка суми надходження в Monobank перед поверненням
                try {
                    $monoStatusInfo = $api->status($monoInvoiceId);
                    if (!empty($monoStatusInfo['amount']) && (int)$monoStatusInfo['amount'] > 0) {
                        $monoPaidAmount = round(((int)$monoStatusInfo['amount']) / 100, 2);
                        if ((float)$amount > $monoPaidAmount + 0.001) {
                            throw new Exception("Невірна сума повернення: запитано {$amount} грн, але сума надходження в Monobank становить {$monoPaidAmount} грн");
                        }
                    }
                } catch (Exception $monoStatusEx) {
                    if (strpos($monoStatusEx->getMessage(), 'Невірна сума повернення:') === 0) {
                        throw $monoStatusEx;
                    }
                    logMessage($orderId, "WARNING: [{$fopLabel}] Не вдалося перевірити суму в Monobank для {$monoInvoiceId}: " . $monoStatusEx->getMessage(), $logFile);
                }

                $extRef = "REF-{$orderId}-{$usedFopIndex}";
                $result = $api->cancel($monoInvoiceId, $amount, $extRef);

                $monoStatus = $result['status'] ?? 'processing';
                $statusText = "SUCCESS";
                $commentText = "Повернення Monobank успішне (ID: {$monoInvoiceId}, статус: {$monoStatus})";
                logMessage($orderId, "SUCCESS [{$fopLabel}]: {$commentText}", $logFile);
                break;

            case 'privat_payparts':
            case 'payparts':
                $ppStoreId = $cfg['store_id'] ?? $cfg['public_key'] ?? '';
                $ppPassword = $cfg['password'] ?? $cfg['private_key'] ?? $cfg['token'] ?? '';
                $ppRecipientId = $cfg['recipient_id'] ?? null;
                $api = new PrivatBankPayPartsPayment($ppStoreId, $ppPassword, $ppRecipientId);

                $paypartsOrderId = null;
                $buyerComment = trim($order['buyer_comment'] ?? '');

                // 1. Пошук в OR_1034 (payment order id)
                if (!empty($order_custom_fields['OR_1034'])) {
                    $paypartsOrderId = trim($order_custom_fields['OR_1034']);
                    logMessage($orderId, "INFO: [{$fopLabel}] Знайдено orderId PayParts у полі OR_1034: {$paypartsOrderId}", $logFile);
                }

                // 2. Пошук в payments (в описі платежу: Замовлення_ORDER-... або ORDER-...)
                if (empty($paypartsOrderId) && !empty($order['payments']) && is_array($order['payments'])) {
                    foreach ($order['payments'] as $payment) {
                        $pDesc = ($payment['description'] ?? '') . ' ' . ($payment['comment'] ?? '');
                        if (preg_match('/(?:Замовлення_|order_id[:\s=]+|\b)(ORDER-[A-Za-z0-9\-]+)/i', $pDesc, $matches)) {
                            $paypartsOrderId = $matches[1];
                            logMessage($orderId, "INFO: [{$fopLabel}] Знайдено orderId PayParts з опису платежу (ORDER-...): {$paypartsOrderId}", $logFile);
                            break;
                        } elseif (preg_match('/Замовлення_([A-Za-z0-9\-]+)/i', $pDesc, $matches)) {
                            $paypartsOrderId = $matches[1];
                            logMessage($orderId, "INFO: [{$fopLabel}] Знайдено orderId PayParts з опису платежу (Замовлення_...): {$paypartsOrderId}", $logFile);
                            break;
                        }
                    }
                }

                // 3. Пошук у buyer_comment
                if (empty($paypartsOrderId) && !empty($buyerComment)) {
                    if (preg_match('/(?:order_id[:\s=]+|\b)(ORDER-[A-Za-z0-9\-]+)/i', $buyerComment, $matches)) {
                        $paypartsOrderId = $matches[1];
                        logMessage($orderId, "INFO: [{$fopLabel}] Знайдено orderId PayParts з buyer_comment: {$paypartsOrderId}", $logFile);
                    }
                }

                // 4. Пошук через PrestaShop order id та токен з buyer_comment
                if (empty($paypartsOrderId) && !empty($order['global_source_uuid']) && !empty($buyerComment)) {
                    $gsParts = explode('-', $order['global_source_uuid']);
                    if (!empty($gsParts[1])) {
                        $psOrderId = $gsParts[1];
                        if (preg_match('/^[A-Fa-f0-9]{10,20}$/', trim(explode(',', $buyerComment)[0]), $mToken)) {
                            $candidateId = "ORDER-{$psOrderId}-" . $mToken[0];
                            logMessage($orderId, "INFO: [{$fopLabel}] Згенеровано потенційний orderId PayParts: {$candidateId}", $logFile);
                            $paypartsOrderId = $candidateId;
                        }
                    }
                }

                if (empty($paypartsOrderId)) {
                    throw new Exception("Не знайдено ідентифікатор замовлення Оплата частинами (orderId). Вкажіть його у полі payment order id (OR_1034) або у коментарі замовлення");
                }

                logMessage($orderId, "INFO: [{$fopLabel}] Відправка запиту на повернення в Оплата частинами ПриватБанку (orderId: {$paypartsOrderId}, сума: {$amount})", $logFile);

                try {
                    $result = $api->decline($paypartsOrderId, $amount);
                } catch (Exception $e) {
                    // Якщо платіж не знайдено, а ID не починався з ORDER-, спробуємо з префіксом ORDER-
                    if (stripos($e->getMessage(), 'не знайдено') !== false || stripos($e->getMessage(), 'not found') !== false) {
                        if (strpos($paypartsOrderId, 'ORDER-') !== 0) {
                            $altId = 'ORDER-' . $paypartsOrderId;
                            logMessage($orderId, "WARNING: [{$fopLabel}] Спроба з префіксом ORDER-: {$altId}", $logFile);
                            $result = $api->decline($altId, $amount);
                            $paypartsOrderId = $altId;
                        } else {
                            throw $e;
                        }
                    } else {
                        throw $e;
                    }
                }

                $statusText = "SUCCESS";
                $resMsg = !empty($result['message']) ? " ({$result['message']})" : "";
                $commentText = "Повернення Оплата частинами успішне (ID: {$paypartsOrderId}){$resMsg}";
                logMessage($orderId, "SUCCESS [{$fopLabel}]: {$commentText}", $logFile);
                break;

            default:
                throw new Exception("Непідтримуваний тип конфігу: {$type}");
        }

        // Запис успішного повернення
        if ($statusText === 'SUCCESS') {
            $amountsHistory[$orderId][] = $amountLockKey;
            @file_put_contents($amountLockFile, json_encode($amountsHistory, JSON_PRETTY_PRINT));
            @chmod($amountLockFile, 0666);
        }

        // Оновлюємо коментар у KeyCRM для конкретного ФОП (статус залишаємо ERROR, якщо попередній ФОП впав)
        $orderStatusValue = $hasErrors ? 'ERROR' : $statusText;
        $keyCrm->updateOrder($orderId, [
            'custom_fields' => [
                ["uuid" => $statusField, "value" => $orderStatusValue],
                ["uuid" => $commentField, "value" => $commentText]
            ]
        ]);

        $results[] = "[{$fopLabel}] {$statusText} | {$commentText}";
        } catch (\Throwable $fopEx) {
            $hasErrors = true;
            $errMsg = formatHumanRefundError($fopEx->getMessage());

            if ($orderId !== 'UNKNOWN') {
                try {
                    $keyCrm->updateOrder($orderId, [
                        'custom_fields' => [
                            ["uuid" => $statusField, "value" => 'ERROR'],
                            ["uuid" => $commentField, "value" => $errMsg]
                        ]
                    ]);
                } catch (\Throwable $ue) {
                    @file_put_contents(__DIR__ . '/logs/errors.log', "[" . date('Y-m-d H:i:s') . "] KeyCRM updateOrder error: " . $ue->getMessage() . "\n", FILE_APPEND);
                }
            }

            $logText = $errMsg;
            if (!empty($ibanKey)) {
                $logText .= " | ФОП: {$ibanKey}";
            }
            logMessage($orderId, "ERROR [{$fopLabel}]: {$logText}", $logFile);
            $results[] = "[{$fopLabel}] ERROR | {$errMsg}";
        }
    }

    echo implode("\n", $results);

} catch (\Throwable $e) {
    $statusText  = "ERROR";
    $commentText = formatHumanRefundError($e->getMessage());

    $orderIdForError = $order['id'] ?? 'UNKNOWN';
    $errCommentField = ($currentFopIndex === 2) ? $commentField2 : $commentField1;

    if ($orderIdForError !== 'UNKNOWN') {
        try {
            $keyCrm->updateOrder($orderIdForError, [
                'custom_fields' => [
                    ["uuid" => $statusField, "value" => $statusText],
                    ["uuid" => $errCommentField, "value" => $commentText]
                ]
            ]);
        } catch (\Throwable $ue) {
            @file_put_contents(__DIR__ . '/logs/errors.log', "[" . date('Y-m-d H:i:s') . "] KeyCRM updateOrder error: " . $ue->getMessage() . "\n", FILE_APPEND);
        }
    }

    $logText = $commentText;
    if (!empty($ibanKey)) {
        $logText .= " | ФОП: {$ibanKey}";
    }
    $fopTag = ($currentFopIndex === 1 || $currentFopIndex === 2) ? " [ФОП {$currentFopIndex}]" : '';
    logMessage($orderIdForError, "ERROR{$fopTag}: {$logText}", $logFile);
    echo $statusText . " | " . $commentText;

} finally {
    unset($GLOBALS['currentRefundCrmStatus']);
    if (is_resource($fpLock)) {
        if ($lockAcquired) {
            @flock($fpLock, LOCK_UN);
        }
        @fclose($fpLock);
        $fpLock = null;
    }
    if ($lockAcquired && $lockFile && file_exists($lockFile)) {
        @unlink($lockFile);
    }
}

<?php
require_once(__DIR__ . '/vendor/autoload.php');
require_once(__DIR__ . '/config.php');
require_once(__DIR__ . '/class/KeyCrmV2.php');
require_once(__DIR__ . '/class/LiqPayPayment.php');
require_once(__DIR__ . '/class/PrivatBankPayment.php');
require_once(__DIR__ . '/class/RefundRepository.php');
require_once(__DIR__ . '/refund_config.php');
require_once(__DIR__ . '/class/SyncLogger.php');

$logger = new SyncLogger(__DIR__ . '/logs', true, true, 'liqpay_check_');
$keyCrm = new KeyCrmV2();
$refundRepo = new RefundRepository();

// Статуси, що означають "Повернення" — беремо ВИКЛЮЧНО з refund_config.php
$statusIds = (isset($refund_statuses) && is_array($refund_statuses))
    ? array_values(array_map('intval', $refund_statuses))
    : [];
if (empty($statusIds)) {
    $logger->info("Список статусів повернення в refund_config.php порожній. Завершення.");
    exit;
}
// Додаємо сортування за часом оновлення, щоб найсвіжіші були першими
$filter = "filter[status_id]=" . implode(',', $statusIds) . "&sort=-updated_at";

$logger->info("Запуск CRON перевірки ЗАВИСЛИХ платежів LiqPay та ПриватБанк");

// Беремо 10 сторінок (до 500 останніх оновлених замовлень)
$ordersList = $keyCrm->orders($filter, 10);

if (empty($ordersList)) {
    $logger->info("Немає замовлень у статусах повернення.");
    exit;
}

$processedLogFile = __DIR__ . '/logs/cron_processed_orders.txt';
$failedLogFile = __DIR__ . '/logs/cron_failed_orders.json';

// Функція для пошуку конфігу ФОП (скопійована з refund.php)
function resolveFopConfigLocal($fopName, $config) {
    if (empty($fopName)) return [null, null];
    $fopName = trim($fopName);
    if (isset($config[$fopName])) return [$fopName, $config[$fopName]];
    
    $aliases = [
        'Приват ФОП Мамочка А.' => 'Приватбанк ФОП Мамочка А.А',
        'Приват ФОП Райша' => 'ФОП Райша Приват',
        'Приват ФОП Василишин М.В' => 'ФОП Василишин М, Приват',
        'Приватбанк ФОП Василишин М.В' => 'ФОП Василишин М, Приват',
        'Приватбанк ФОП Райша' => 'ФОП Райша Приват',
    ];
    if (isset($aliases[$fopName]) && isset($config[$aliases[$fopName]])) return [$aliases[$fopName], $config[$aliases[$fopName]]];
    
    $cleanName = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $fopName));
    foreach ($config as $key => $cfg) {
        $cleanKey = mb_strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $key));
        if ($cleanName === $cleanKey) return [$key, $cfg];
    }
    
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
        $isPrivat = (mb_stripos($fopName, 'приват') !== false);
        $isLiqpay = (mb_stripos($fopName, 'liqpay') !== false);

        $candidates = [];
        foreach ($config as $key => $cfg) {
            $keyIsTov = (bool)preg_match('/(?:^|[^\p{L}])тов(?:[^\p{L}]|$)/ui', $key);
            if ($isTov && !$keyIsTov) continue;
            if ($isFop && $keyIsTov) continue;

            if (mb_stripos(mb_strtolower($key), $entityToken) !== false) {
                $type = $cfg['type'] ?? '';
                if (($isPrivat && $type === 'privatbank') || ($isLiqpay && $type === 'liqpay')) {
                    $candidates[$key] = $cfg;
                }
            }
        }

        if (count($candidates) > 1) {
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

        if (count($candidates) === 1) {
            $matchedKey = array_key_first($candidates);
            return [$matchedKey, $candidates[$matchedKey]];
        }
    }
    return [null, null];
}

$failedOrders = file_exists($failedLogFile) ? json_decode(file_get_contents($failedLogFile), true) : [];
if (!is_array($failedOrders)) $failedOrders = [];
$failedChanged = false;

foreach ($ordersList as $order) {
    $orderId = $order['id'];

    $customFields = array_map(
        fn($v) => is_array($v) ? reset($v) : $v,
        array_column($order['custom_fields'] ?? [], 'value', 'uuid')
    );

    $comment1 = $customFields['OR_1046'] ?? '';
    $comment2 = $customFields['OR_1080'] ?? '';

    $isPending1 = strpos($comment1, 'Запит відправлено LiqPay, статус:') !== false && strpos($comment1, 'success') === false && strpos($comment1, 'reversed') === false && strpos($comment1, 'ПОМИЛКА') === false;
    $isPending2 = strpos($comment2, 'Запит відправлено LiqPay, статус:') !== false && strpos($comment2, 'success') === false && strpos($comment2, 'reversed') === false && strpos($comment2, 'ПОМИЛКА') === false;

    $isPrivatCheckNeeded = function (string $comment, ?string $ibanKey) use ($config): bool {
        if ($comment === '' || strpos($comment, '[ПриватБанк: проведено') !== false || strpos($comment, 'Успішно проведено у ПриватБанку') !== false) {
            return false;
        }
        $looksPrivatComment = (
            strpos($comment, 'Платіж №AC') !== false ||
            strpos($comment, 'Запит відправлено, але ref не отримано') !== false ||
            strpos($comment, 'ACM0006') !== false ||
            strpos($comment, 'Uncaught error') !== false ||
            strpos($comment, 'Тимчасовий збій') !== false ||
            stripos($comment, 'таймаут') !== false
        );
        if (!$looksPrivatComment) {
            return false;
        }
        if (empty($ibanKey)) {
            return false;
        }
        list(, $cfg) = resolveFopConfigLocal($ibanKey, $config);
        return $cfg && (($cfg['type'] ?? '') === 'privatbank') && !empty($cfg['token']) && !empty($cfg['my_iban']);
    };

    $isPrivat1 = $isPrivatCheckNeeded($comment1, $customFields['OR_1047'] ?? null);
    $isPrivat2 = $isPrivatCheckNeeded($comment2, $customFields['OR_1060'] ?? null);

    if (!$isPending1 && !$isPending2 && !$isPrivat1 && !$isPrivat2) {
        continue;
    }

    // Окремо перевіряємо повернення ПриватБанку через виписку Автоклієнта
    $privatFopsToCheck = [];
    if ($isPrivat1) $privatFopsToCheck[1] = ['ibanField' => 'OR_1047', 'commentField' => 'OR_1046', 'amountField' => 'OR_1038', 'comment' => $comment1];
    if ($isPrivat2) $privatFopsToCheck[2] = ['ibanField' => 'OR_1060', 'commentField' => 'OR_1080', 'amountField' => 'OR_1059', 'comment' => $comment2];

    foreach ($privatFopsToCheck as $pbFopIndex => $pbFields) {
        $pbIbanKey = $customFields[$pbFields['ibanField']] ?? '';
        list($pbMatchedKey, $pbCfg) = resolveFopConfigLocal($pbIbanKey, $config);
        if (!$pbCfg || empty($pbCfg['token']) || empty($pbCfg['my_iban'])) {
            continue;
        }

        $rawAmt = $customFields[$pbFields['amountField']] ?? null;
        $pbAmount = !empty($rawAmt) ? (float)str_replace([' ', ','], ['', '.'], (string)$rawAmt) : null;
        $docSuffix = ($pbFopIndex === 2) ? '2' : '';
        $docNum = "AC{$orderId}{$docSuffix}";

        try {
            $pbApi = new PrivatBankPayment($pbCfg['token']);
            $tr = $pbApi->findRefundTransaction($pbCfg['my_iban'], $orderId, $pbAmount, null, $docNum, 14);
            if ($tr) {
                $pbRef = trim((string)($tr['REF'] ?? 'N/A'));
                $pbDate = trim((string)($tr['DATE_TIME_DAT_OD_TIM_P'] ?? date('d.m.Y H:i')));
                $checkedAt = date('d.m.Y H:i');
                $note = "[Перевірено кроном {$checkedAt}: Успішно проведено у ПриватБанку, REF: {$pbRef}, дата операції: {$pbDate}]";
                $newComment = trim($pbFields['comment'] . ' ' . $note);

                $updateFields = [
                    ['uuid' => $pbFields['commentField'], 'value' => $newComment]
                ];

                $otherComment = ($pbFopIndex === 1) ? $comment2 : $comment1;
                $otherHasError = (stripos($otherComment, 'помилка') !== false || stripos($otherComment, 'error') !== false);
                if (($customFields['OR_1042'] ?? '') === 'ERROR' && !$otherHasError) {
                    $updateFields[] = ['uuid' => 'OR_1042', 'value' => 'SUCCESS'];
                }

                $keyCrm->updateOrder($orderId, ['custom_fields' => $updateFields]);
                $refundRepo->log($orderId, "SUCCESS [ФОП {$pbFopIndex}]: Підтверджено у виписці ПриватБанку. Ref: {$pbRef}, дата: {$pbDate} | ФОП: {$pbMatchedKey}");
                $logger->success("ПриватБанк #{$orderId} (ФОП {$pbFopIndex}) підтверджено у виписці. REF: {$pbRef}");
            } else {
                $logger->info("ПриватБанк #{$orderId} (ФОП {$pbFopIndex}) ще не знайдено у виписці за 14 днів.");
            }
        } catch (Throwable $pbEx) {
            $logger->warning("ПриватБанк перевірка виписки #{$orderId} (ФОП {$pbFopIndex}): " . $pbEx->getMessage());
        }
        sleep(1);
    }

    if (!$isPending1 && !$isPending2) {
        continue;
    }

    $logger->info("Знайдено зависле замовлення #{$orderId}");
    
    // Отримуємо повне замовлення для доступу до payments та buyer_comment
    $fullOrder = $keyCrm->order($orderId);
    if (!$fullOrder) continue;
    
    $fopsToCheck = [];
    if ($isPending1) $fopsToCheck[1] = ['ibanField' => 'OR_1047', 'commentField' => 'OR_1046'];
    if ($isPending2) $fopsToCheck[2] = ['ibanField' => 'OR_1060', 'commentField' => 'OR_1080'];

    foreach ($fopsToCheck as $fopIndex => $fields) {
        $logger->info("Перевіряємо ФОП {$fopIndex}...");
        $ibanKey = $customFields[$fields['ibanField']] ?? null;
        
        $liqpayOrderId = $orderId;
        $liqpayFallbackId = null;
        
        $buyerComment = $fullOrder['buyer_comment'] ?? '';
        if (preg_match('/^(\d+),([A-Za-z0-9\-]+)$/', trim($buyerComment), $m)) {
            $liqpayFallbackId = $m[1];
            $liqpayOrderId = $m[2];
        } else {
            if (preg_match('/SOID\s+([A-Za-z0-9\-]+)/i', $buyerComment, $m)) $liqpayOrderId = $m[1];
            if (preg_match('/LIQPAY\s*ID\s+(\d+)/i', $buyerComment, $m)) $liqpayFallbackId = $m[1];
        }

        if (!empty($customFields['OR_1034'])) {
            $liqpayOrderId = trim($customFields['OR_1034']);
        } else {
            if (!empty($fullOrder['payments']) && is_array($fullOrder['payments'])) {
                foreach ($fullOrder['payments'] as $payment) {
                    $pComment = $payment['description'] ?? $payment['comment'] ?? '';
                    if (preg_match('/SOID\s+([A-Za-z0-9\-]+)/i', $pComment, $matches)) {
                        $liqpayOrderId = $matches[1];
                        break;
                    }
                }
            }
        }
        
        if (empty($ibanKey) && !empty($fullOrder['payments'])) {
            foreach ($fullOrder['payments'] as $payment) {
                $desc = $payment['description'] ?? $payment['comment'] ?? '';
                $paymentMethodId = $payment['payment_method_id'] ?? null;
                if (($paymentMethodId == 61 || strpos($desc, 'PBK') !== false) && preg_match('/PBK\s+([a-zA-Z0-9]+)/i', $desc, $pbkMatches)) {
                    $pbk = $pbkMatches[1];
                    foreach ($config as $fopName => $cfg) {
                        if (($cfg['type'] ?? '') === 'liqpay' && ($cfg['public_key'] ?? '') === $pbk) {
                            $ibanKey = $fopName;
                            break 2;
                        }
                    }
                }
            }
        }

        if (empty($ibanKey)) {
            $logger->error("Не знайдено ключ ФОП для замовлення {$orderId}");
            continue;
        }

        list($matchedKey, $cfg) = resolveFopConfigLocal($ibanKey, $config);
        if (!$cfg || ($cfg['type'] ?? '') !== 'liqpay') {
            $logger->error("Конфіг не знайдено або це не LiqPay ({$ibanKey})");
            continue;
        }

        $api = new LiqPayPayment($cfg['public_key'], $cfg['private_key']);
        
        try {
            $result = $api->status($liqpayOrderId);
            $liqStatus = $result['status'] ?? 'unknown';

            if ($liqStatus === 'error' && $liqpayFallbackId) {
                $res2 = $api->status($liqpayFallbackId);
                if (isset($res2['status']) && $res2['status'] !== 'error') {
                    $result = $res2;
                    $liqStatus = $result['status'];
                }
            }

            $logger->info("Статус LiqPay: {$liqStatus}");

            if (in_array($liqStatus, ['reversed', 'success'])) {
                $paymentId = $result['payment_id'] ?? $result['order_id'] ?? 'N/A';

                // Пошук email клієнта для квитанції
                $buyerEmail = trim($fullOrder['buyer']['email'] ?? '');
                if (empty($buyerEmail) && !empty($fullOrder['buyer_comment'])) {
                    if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $fullOrder['buyer_comment'], $mEmail)) {
                        $buyerEmail = $mEmail[0];
                    }
                }

                $ticketSent = false;
                $ticketError = null;
                if (!empty($buyerEmail)) {
                    try {
                        $tRes = $api->sendTicket($liqpayOrderId, $buyerEmail, $paymentId);
                        if (isset($tRes['result']) && $tRes['result'] === 'ok') {
                            $ticketSent = true;
                            $logger->success("Квитанцію LiqPay успішно надіслано на {$buyerEmail}");
                        } else {
                            $ticketError = $tRes['err_description'] ?? 'Помилка надсилання';
                            $logger->warning("Помилка надсилання квитанції: {$ticketError}");
                        }
                    } catch (Exception $te) {
                        $ticketError = $te->getMessage();
                        $logger->warning("Помилка API ticket: {$ticketError}");
                    }
                }

                // Помітка
                if ($ticketSent) {
                    $receiptNote = "Квитанцію надіслано на email: {$buyerEmail}";
                } elseif (!empty($buyerEmail)) {
                    $receiptNote = "Квитанція не надіслана ({$ticketError})";
                } else {
                    $receiptNote = "Квитанція не надіслана (email відсутній)";
                }

                $checkLink = "https://pb.ua/check";
                $checkedAt = date('d.m.Y H:i');
                $commentText = "Платіж уже успішно проведено (перевірено кроном {$checkedAt}). Ref: {$paymentId}. [{$receiptNote}]. Перевірка квитанції: {$checkLink}";
                $keyCrm->updateOrder($orderId, [
                    'custom_fields' => [
                        ["uuid" => $fields['commentField'], "value" => $commentText]
                    ]
                ]);
                $logger->success("Оновлено коментар на SUCCESS з поміткою квитанції");
                
                // Додаємо в список успішних
                @file_put_contents($processedLogFile, $orderId . "\n", FILE_APPEND);
                @chmod($processedLogFile, 0666);
                
                if (isset($failedOrders[(string)$orderId])) {
                    unset($failedOrders[(string)$orderId]);
                    $failedChanged = true;
                }
                
            } elseif (in_array($liqStatus, ['error', 'failure'])) {
                $errDesc = $result['err_description'] ?? 'Unknown error';
                $commentText = "ПОМИЛКА: LiqPay повернув статус {$liqStatus} - {$errDesc}";
                $keyCrm->updateOrder($orderId, [
                    'custom_fields' => [
                        ["uuid" => $fields['commentField'], "value" => $commentText]
                    ]
                ]);
                
                if (isset($failedOrders[(string)$orderId])) {
                    unset($failedOrders[(string)$orderId]);
                    $failedChanged = true;
                }
                
                $logger->error("Оновлено коментар на ПОМИЛКА");
            } else {
                $logger->warning("Статус досі {$liqStatus}, нічого не змінюємо.");
            }

        } catch (Exception $e) {
            $logger->error("Помилка API LiqPay для {$orderId}: " . $e->getMessage());
        }
    }
    
    // Невелика затримка, щоб не спамити API
    sleep(1);
}

if ($failedChanged) {
    @file_put_contents($failedLogFile, json_encode($failedOrders, JSON_PRETTY_PRINT));
    @chmod($failedLogFile, 0666);
}

$logger->info("CRON перевірки ЗАВИСЛИХ платежів завершено.");

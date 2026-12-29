<?php
ignore_user_abort(true);
set_time_limit(0);
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? '';

function formatSizeUnits($bytes) {
    if ($bytes >= 1073741824) { $bytes = number_format($bytes / 1073741824, 2) . ' GB'; }
    elseif ($bytes >= 1048576) { $bytes = number_format($bytes / 1048576, 2) . ' MB'; }
    elseif ($bytes >= 1024) { $bytes = number_format($bytes / 1024, 2) . ' KB'; }
    elseif ($bytes > 1) { $bytes = $bytes . ' bytes'; }
    elseif ($bytes == 1) { $bytes = $bytes . ' byte'; }
    else { $bytes = '0 bytes'; }
    return $bytes;
}

function addScriptLog($scriptName, $status, $duration) {
    $file = __DIR__ . '/logs/script_history.json';
    $history = [];
    if (file_exists($file)) {
        $history = json_decode(file_get_contents($file), true) ?: [];
    }
    
    array_unshift($history, [
        'script' => $scriptName,
        'date' => date('Y-m-d H:i:s'),
        'duration' => $duration,
        'status' => $status
    ]);
    
    // Зберігаємо тільки останні 1000 записів для економії місця
    $history = array_slice($history, 0, 1000);
    file_put_contents($file, json_encode($history, JSON_UNESCAPED_UNICODE));
}

if ($action === 'get_script_history') {
    $file = __DIR__ . '/logs/script_history.json';
    $history = [];
    if (file_exists($file)) {
        $history = json_decode(file_get_contents($file), true) ?: [];
    }
    echo json_encode(['success' => true, 'history' => $history]);
    exit;
}

if ($action === 'get_logs') {
    $logDir = __DIR__ . '/logs';
    $logs = [];
    if (is_dir($logDir)) {
        foreach (scandir($logDir) as $file) {
            if ($file !== '.' && $file !== '..') {
                $filePath = $logDir . '/' . $file;
                if (is_file($filePath)) {
                    $logs[] = [
                        'name' => $file,
                        'size' => formatSizeUnits(filesize($filePath)),
                        'mtime' => date('Y-m-d H:i:s', filemtime($filePath))
                    ];
                }
            }
        }
    }
    echo json_encode(['success' => true, 'logs' => $logs]);
    exit;
}

if ($action === 'get_refund_history') {
    require_once __DIR__ . '/class/RefundRepository.php';
    $repo = new RefundRepository();

    // Автоматичний первинний імпорт з файлу refund.log, якщо таблиця БД ще порожня
    $check = $repo->getPaginatedHistory(1, 1);
    if (($check['pagination']['total_records'] ?? 0) === 0) {
        $repo->importFromLogFile(__DIR__ . '/logs/refund.log');
    }

    $page          = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $perPage       = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
    $search        = isset($_GET['search']) ? trim($_GET['search']) : '';
    $status        = isset($_GET['status']) ? trim($_GET['status']) : '';
    $systemType    = isset($_GET['system_type']) ? trim($_GET['system_type']) : '';
    $refundKey     = isset($_GET['refund_key']) ? trim($_GET['refund_key']) : '';
    $paymentSystem = isset($_GET['payment_system']) ? trim($_GET['payment_system']) : '';
    $dateFrom      = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
    $dateTo        = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
    $amountMin     = isset($_GET['amount_min']) ? trim($_GET['amount_min']) : '';
    $amountMax     = isset($_GET['amount_max']) ? trim($_GET['amount_max']) : '';
    $errorReason   = isset($_GET['error_reason']) ? trim($_GET['error_reason']) : '';

    $filters = [
        'search'         => $search,
        'status'         => $status,
        'system_type'    => $systemType,
        'refund_key'     => $refundKey,
        'payment_system' => $paymentSystem,
        'date_from'      => $dateFrom,
        'date_to'        => $dateTo,
        'amount_min'     => $amountMin,
        'amount_max'     => $amountMax,
        'error_reason'   => $errorReason,
    ];

    $result = $repo->getPaginatedHistory($page, $perPage, $filters);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'get_current_crm_statuses') {
    require_once __DIR__ . '/vendor/autoload.php';
    require_once __DIR__ . '/config.php';

    $rawIds = trim((string)($_GET['order_ids'] ?? $_POST['order_ids'] ?? ''));
    $force = !empty($_GET['force']);

    $ids = array_values(array_unique(array_filter(
        array_map('trim', explode(',', $rawIds)),
        static fn($v) => preg_match('/^\d+$/', $v) === 1
    )));
    $ids = array_slice($ids, 0, 100);

    if (empty($ids)) {
        echo json_encode(['success' => true, 'statuses' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cacheFile = __DIR__ . '/logs/keycrm_current_status_cache.json';
    $cache = [];
    if (file_exists($cacheFile)) {
        $decoded = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($decoded)) {
            $cache = $decoded;
        }
    }

    $now = time();
    $ttl = 60; // 60 секунд кешу, щоб не спамити KeyCRM API при перемиканні сторінок
    $resultStatuses = [];
    $toFetch = [];

    foreach ($ids as $id) {
        if (!$force && isset($cache[$id]['ts']) && ($now - (int)$cache[$id]['ts']) < $ttl) {
            $resultStatuses[$id] = [
                'id' => $cache[$id]['id'] ?? null,
                'name' => $cache[$id]['name'] ?? null,
            ];
        } else {
            $toFetch[] = $id;
        }
    }

    if (!empty($toFetch)) {
        $client = new \GuzzleHttp\Client([
            'base_uri' => rtrim(KEYCRM_API_URL, '/') . '/',
            'timeout' => 10,
            'headers' => [
                'Authorization' => 'Bearer ' . KEYCRM_API_TOKEN,
                'Accept' => 'application/json',
            ],
        ]);

        $requests = static function () use ($toFetch) {
            foreach ($toFetch as $id) {
                yield $id => new \GuzzleHttp\Psr7\Request('GET', 'order/' . $id . '?include=status');
            }
        };

        $pool = new \GuzzleHttp\Pool($client, $requests(), [
            'concurrency' => 5,
            'fulfilled' => static function ($response, $id) use (&$resultStatuses, &$cache, $now) {
                $data = json_decode((string)$response->getBody()->getContents(), true);
                $stId = isset($data['status_id']) ? (int)$data['status_id'] : (isset($data['status']['id']) ? (int)$data['status']['id'] : null);
                $stName = !empty($data['status']['name']) ? (string)$data['status']['name'] : null;
                $resultStatuses[(string)$id] = [
                    'id' => $stId,
                    'name' => $stName,
                ];
                $cache[(string)$id] = [
                    'id' => $stId,
                    'name' => $stName,
                    'ts' => $now,
                ];
            },
            'rejected' => static function ($reason, $id) use (&$resultStatuses) {
                $resultStatuses[(string)$id] = [
                    'id' => null,
                    'name' => null,
                    'error' => true,
                ];
            },
        ]);

        $pool->promise()->wait();

        // Очищаємо записи старше 1 години
        foreach ($cache as $cid => $cval) {
            if (!isset($cval['ts']) || ($now - (int)$cval['ts']) > 3600) {
                unset($cache[$cid]);
            }
        }
        $logsDir = dirname($cacheFile);
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0777, true);
        }
        @file_put_contents($cacheFile, json_encode($cache, JSON_UNESCAPED_UNICODE));
        @chmod($cacheFile, 0666);
    }

    echo json_encode(['success' => true, 'statuses' => $resultStatuses], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'sync_refund_history') {
    require_once __DIR__ . '/class/RefundRepository.php';
    $repo = new RefundRepository();
    $imported = $repo->importFromLogFile(__DIR__ . '/logs/refund.log');
    echo json_encode(['success' => true, 'imported' => $imported]);
    exit;
}

if ($action === 'check_privat_status') {
    require_once __DIR__ . '/class/PrivatBankPayment.php';
    require_once __DIR__ . '/class/RefundRepository.php';
    require_once __DIR__ . '/class/Base.php';
    require_once __DIR__ . '/class/KeyCrmV2.php';
    require __DIR__ . '/refund_config.php';

    $orderId = trim($_GET['order_id'] ?? $_POST['order_id'] ?? '');
    $paymentSystem = trim($_GET['payment_system'] ?? $_POST['payment_system'] ?? '');
    $refundKey = trim($_GET['refund_key'] ?? $_POST['refund_key'] ?? 'DEFAULT');
    $amountRaw = $_GET['amount'] ?? $_POST['amount'] ?? null;
    $amount = ($amountRaw !== null && $amountRaw !== '' && is_numeric($amountRaw)) ? (float)$amountRaw : null;

    if ($orderId === '' || $orderId === 'UNKNOWN' || $orderId === 'SYSTEM') {
        echo json_encode(['success' => false, 'message' => 'Некоректний номер замовлення'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cfg = $config[$paymentSystem] ?? null;
    $matchedName = $paymentSystem;
    if (!$cfg) {
        foreach ($config as $fopName => $fopCfg) {
            if (($fopCfg['type'] ?? '') === 'privatbank' && mb_stripos($fopName, $paymentSystem) !== false) {
                $cfg = $fopCfg;
                $matchedName = $fopName;
                break;
            }
        }
    }

    if (!$cfg || ($cfg['type'] ?? '') !== 'privatbank' || empty($cfg['token']) || empty($cfg['my_iban'])) {
        echo json_encode(['success' => false, 'message' => 'Не знайдено конфігурацію ПриватБанку (token / my_iban) для цього ФОП'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $fopNum = 1;
    if (preg_match('/(\d+)/', $refundKey, $fm)) {
        $fopNum = (int)$fm[1];
    }
    $docNum = 'AC' . $orderId . ($fopNum === 2 ? '2' : '');

    try {
        $repo = new RefundRepository();
        // Пробуємо знайти відомий Ref у логах для точнішого пошуку
        $knownRef = null;
        $hist = $repo->getPaginatedHistory(1, 5, ['search' => $orderId]);
        foreach ($hist['history'] ?? [] as $hRow) {
            if ((string)$hRow['order_id'] === (string)$orderId) {
                foreach ($hRow['messages'] ?? [] as $mRow) {
                    if (preg_match('/Ref:\s*([A-Za-z0-9]+)/i', $mRow['text'] ?? '', $rm)) {
                        $knownRef = $rm[1];
                        break 2;
                    }
                }
            }
        }

        $pbApi = new PrivatBankPayment($cfg['token']);
        $scannedCount = 0;
        $tr = $pbApi->findRefundTransaction($cfg['my_iban'], $orderId, $amount, $knownRef, $docNum, 14, $scannedCount);

        if ($tr) {
            $pbRef = trim((string)($tr['REF'] ?? 'N/A'));
            $pbDate = trim((string)($tr['DATE_TIME_DAT_OD_TIM_P'] ?? date('d.m.Y H:i')));
            $pbSum = $tr['SUM'] ?? $tr['SUM_E'] ?? $amount;

            $fopTag = ($fopNum === 2) ? 'ФОП 2' : 'ФОП 1';
            $repo->log($orderId, "SUCCESS [{$fopTag}]: Підтверджено у виписці ПриватБанку. Ref: {$pbRef}, сума: {$pbSum}, дата: {$pbDate} | ФОП: {$matchedName}");

            // Оновлюємо коментар у KeyCRM, якщо ще не має цієї відмітки
            try {
                $keyCrm = new KeyCrmV2();
                $crmOrder = $keyCrm->order($orderId);
                if ($crmOrder) {
                    $cFields = array_map(fn($v) => is_array($v) ? reset($v) : $v, array_column($crmOrder['custom_fields'] ?? [], 'value', 'uuid'));
                    $commentField = ($fopNum === 2) ? 'OR_1080' : 'OR_1046';
                    $existingComment = (string)($cFields[$commentField] ?? '');
                    if (strpos($existingComment, '[ПриватБанк: проведено') === false && strpos($existingComment, 'Успішно проведено у ПриватБанку') === false) {
                        $checkedAt = date('d.m.Y H:i');
                        $note = "[Перевірено вручну {$checkedAt}: Успішно проведено у ПриватБанку, REF: {$pbRef}, дата операції: {$pbDate}]";
                        $updateFields = [
                            ['uuid' => $commentField, 'value' => trim($existingComment . ' ' . $note)]
                        ];
                        if (($cFields['OR_1042'] ?? '') === 'ERROR') {
                            $updateFields[] = ['uuid' => 'OR_1042', 'value' => 'SUCCESS'];
                        }
                        $keyCrm->updateOrder($orderId, ['custom_fields' => $updateFields]);
                    }
                }
            } catch (Throwable $crmEx) {
                // Ігноруємо помилку оновлення KeyCRM, щоб не блокувати відповідь
            }

            echo json_encode([
                'success' => true,
                'found' => true,
                'message' => "Платіж знайдено у виписці ПриватБанку! REF: {$pbRef} ({$pbDate}, {$pbSum} грн)",
                'transaction' => [
                    'ref' => $pbRef,
                    'date' => $pbDate,
                    'sum' => $pbSum,
                    'doc' => $tr['NUM_DOC'] ?? $docNum,
                ]
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => true,
                'found' => false,
                'scanned_count' => $scannedCount,
                'message' => "У виписці за останні 14 днів перевірено {$scannedCount} операцій — платіж не знайдено (можливо, ще очікує підпису/проведення в Приват24 або не був створений)."
            ], JSON_UNESCAPED_UNICODE);
        }
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if ($action === 'read_log') {
    $file = $_GET['file'] ?? '';
    $file = basename($file); // Prevent directory traversal
    $filePath = __DIR__ . '/logs/' . $file;
    if (file_exists($filePath) && is_file($filePath)) {
        $content = file_get_contents($filePath);
        if (strlen($content) > 100000) {
            $content = "... (truncated) ...\n" . substr($content, -100000);
        }
        echo json_encode(['success' => true, 'content' => htmlspecialchars($content)]);
    } else {
        echo json_encode(['success' => false, 'message' => 'File not found.']);
    }
    exit;
}

if ($action === 'clear_log') {
    $file = $_GET['file'] ?? '';
    $file = basename($file);
    $filePath = __DIR__ . '/logs/' . $file;
    if (file_exists($filePath) && is_file($filePath)) {
        file_put_contents($filePath, '');
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'File not found.']);
    }
    exit;
}

if ($action === 'clear_stop_flag') {
    $flag = __DIR__ . '/stop.flag';
    if (file_exists($flag)) {
        unlink($flag);
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'set_stop_flag') {
    file_put_contents(__DIR__ . '/stop.flag', 'stop');
    // Оновлюємо прогрес, щоб фронтенд відразу побачив
    file_put_contents(__DIR__ . '/sync_progress.json', json_encode(['percent' => 100, 'text' => 'Переривання процесу...'], JSON_UNESCAPED_UNICODE));
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'get_settings') {
    require_once __DIR__ . '/config.php';
    echo json_encode([
        'success' => true,
        'settings' => [
            'KASTA' => defined('KASTA') ? KASTA : false,
            'INTERTOP' => defined('INTERTOP') ? INTERTOP : false,
            'PRESTASHOP' => defined('PRESTASHOP') ? PRESTASHOP : false,
            'PRESTASHOP_UPDATE_PRICE' => defined('PRESTASHOP_UPDATE_PRICE') ? PRESTASHOP_UPDATE_PRICE : false,
            'PRESTASHOP_IMPORT_PRODUCT' => defined('PRESTASHOP_IMPORT_PRODUCT') ? PRESTASHOP_IMPORT_PRODUCT : false,
            'UPDATE_STOCK_PRICE_CHANGE_STATUS' => defined('UPDATE_STOCK_PRICE_CHANGE_STATUS') ? UPDATE_STOCK_PRICE_CHANGE_STATUS : false,
        ]
    ]);
    exit;
}

if ($action === 'save_settings') {
    $input = json_decode(file_get_contents('php://input'), true);
    if ($input && isset($input['settings'])) {
        $configFile = __DIR__ . '/config.php';
        $content = file_get_contents($configFile);
        
        $keys = ['KASTA', 'INTERTOP', 'PRESTASHOP', 'PRESTASHOP_UPDATE_PRICE', 'PRESTASHOP_IMPORT_PRODUCT', 'UPDATE_STOCK_PRICE_CHANGE_STATUS'];
        foreach ($keys as $key) {
            if (isset($input['settings'][$key])) {
                $val = $input['settings'][$key] ? 'true' : 'false';
                $content = preg_replace("/const\s+{$key}\s*=\s*(true|false);/i", "const {$key} = {$val};", $content);
            }
        }
        
        file_put_contents($configFile, $content);
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Некоректні дані']);
    }
    exit;
}

if ($action === 'get_uploads') {
    $currentDir = $_GET['dir'] ?? '';
    // Basic protection against path traversal
    $currentDir = trim(str_replace('..', '', $currentDir), '/');
    
    $items = [];
    
    if (empty($currentDir)) {
        // Virtual root
        $items[] = [
            'type' => 'folder',
            'name' => 'uploads',
            'path' => 'uploads',
            'size' => '-',
            'mtime' => '-'
        ];
        $items[] = [
            'type' => 'folder',
            'name' => 'xlsx',
            'path' => 'xlsx',
            'size' => '-',
            'mtime' => '-'
        ];
    } else {
        $realPath = __DIR__ . '/' . $currentDir;
        if (is_dir($realPath)) {
            // Add "go up" directory if we are inside a folder
            $parentDir = dirname($currentDir);
            if ($parentDir === '.') $parentDir = '';
            
            $items[] = [
                'type' => 'folder',
                'name' => '..',
                'path' => $parentDir,
                'size' => '-',
                'mtime' => '-'
            ];
            
            foreach (scandir($realPath) as $item) {
                if ($item !== '.' && $item !== '..') {
                    $itemPath = $realPath . '/' . $item;
                    $relPath = $currentDir . '/' . $item;
                    
                    if (is_dir($itemPath)) {
                        $items[] = [
                            'type' => 'folder',
                            'name' => $item,
                            'path' => $relPath,
                            'size' => '-',
                            'mtime' => date('Y-m-d H:i:s', filemtime($itemPath))
                        ];
                    } else if (is_file($itemPath)) {
                        $items[] = [
                            'type' => 'file',
                            'name' => $item,
                            'path' => $relPath,
                            'size' => formatSizeUnits(filesize($itemPath)),
                            'mtime' => date('Y-m-d H:i:s', filemtime($itemPath))
                        ];
                    }
                }
            }
        }
    }
    
    // Sort items: folders first (with '..' at the very top), then files sorted by date descending
    usort($items, function($a, $b) {
        if ($a['name'] === '..') return -1;
        if ($b['name'] === '..') return 1;
        if ($a['type'] !== $b['type']) {
            return $a['type'] === 'folder' ? -1 : 1;
        }
        if ($a['mtime'] === '-' || $b['mtime'] === '-') {
            return strcmp($a['name'], $b['name']);
        }
        return strtotime($b['mtime']) - strtotime($a['mtime']);
    });
    
    echo json_encode(['success' => true, 'items' => $items, 'current_dir' => $currentDir]);
    exit;
}

if ($action === 'delete_upload') {
    $path = $_GET['path'] ?? '';
    if ((strpos($path, 'uploads/') === 0 || strpos($path, 'xlsx/') === 0) && strpos($path, '..') === false) {
        $filePath = __DIR__ . '/' . $path;
        if (file_exists($filePath) && is_file($filePath)) {
            unlink($filePath);
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'File not found.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid path.']);
    }
    exit;
}

if ($action === 'run_script') {
    $script = $_GET['script'] ?? '';
    $script = basename($script); 
    $allowedScripts = [
        'cron_refund.php', 'cron_shipping_dates.php', 'cron_update_products.php',
        'update_products_price_stock.php', 'update_stock.php', 'update_intertop.php',
        'check_products.php', 'presta_import.php', 'presta_update_price.php',
        'import_products.php', 'import_products_intertop.php', 'import_products_kasta.php',
        'import_products_prestashop.php', 'test.php'
    ];
    
    if (in_array($script, $allowedScripts)) {
        $lockFile = __DIR__ . '/logs/run_script.lock';
        $lockFp = fopen($lockFile, 'c');
        if (!flock($lockFp, LOCK_EX | LOCK_NB)) {
            echo json_encode(['success' => false, 'message' => 'Інший скрипт або процес вже виконується. Будь ласка, дочекайтеся його завершення або зупиніть.']);
            fclose($lockFp);
            exit;
        }

        $scriptPath = __DIR__ . '/' . $script;
        if (file_exists($scriptPath)) {
            $startTime = microtime(true);
            
            // Вимикаємо буферизацію NGINX (якщо сервер використовує nginx + php-fpm)
            header('X-Accel-Buffering: no');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('Content-Encoding: none'); // Вимикаємо gzip буферизацію
            
            // Очищуємо буферизацію PHP, щоб можна було відправляти пробіли одразу
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            
            // Відправляємо 64KB пробілів, щоб точно переповнити будь-які буфери NGINX (навіть 64k)
            echo str_repeat(" ", 65536);
            flush();
            
            $tempOutput = __DIR__ . '/logs/temp_out_' . time() . '_' . rand(1000,9999) . '.log';
            $output = "";
            try {
                $descriptorspec = [
                   0 => ['pipe', 'r'],
                   1 => ['file', $tempOutput, 'w'],
                   2 => ['file', $tempOutput, 'a']
                ];
                
                $process = proc_open("php " . escapeshellarg($scriptPath), $descriptorspec, $pipes);
                
                if (is_resource($process)) {
                    fclose($pipes[0]); // Закриваємо stdin
                    
                    while (true) {
                        $status = proc_get_status($process);
                        if (!$status['running']) {
                            break;
                        }
                        echo str_repeat(" ", 4096) . "\n"; // Keep-alive with 4KB chunks
                        flush();
                        sleep(1);
                    }
                    proc_close($process);
                    
                    if (file_exists($tempOutput)) {
                        $output = file_get_contents($tempOutput);
                        @unlink($tempOutput);
                    }
                } else {
                    $output = "Error starting process.";
                }
            } catch (Exception $e) {
                $output = "Error: " . $e->getMessage();
            }
            $duration = round(microtime(true) - $startTime);
            
            $status = 'success';
            if (strpos($output, '[ABORTED]') !== false) {
                $status = 'aborted';
            } elseif (strpos(strtolower($output), 'error') !== false || strpos(strtolower($output), 'fatal') !== false || strpos(strtolower($output), 'помилка') !== false || strpos(strtolower($output), 'exception') !== false) {
                $status = 'error';
            }
            
            addScriptLog($script, $status, $duration);
            
            echo json_encode(['success' => true, 'output' => htmlspecialchars(trim($output))]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Script not found.']);
        }
        
        flock($lockFp, LOCK_UN);
        fclose($lockFp);
    } else {
        echo json_encode(['success' => false, 'message' => 'Script not allowed.']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action.']);

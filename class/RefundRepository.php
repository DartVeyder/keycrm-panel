<?php

/**
 * Клас для роботи з історією повернень у базі даних MySQL.
 * Відповідає за логування, збереження замовлень, пагінацію та фільтрацію.
 */
class RefundRepository
{
    private PDO $pdo;
    private array $refundConfig = [];
    private array $refundStatuses = [];

    public function __construct(?PDO $pdo = null)
    {
        if ($pdo !== null) {
            $this->pdo = $pdo;
        } else {
            if (!defined('HOST') || !defined('DBNAME')) {
                require_once dirname(__DIR__) . '/config.php';
            }
            $dsn = "mysql:host=" . HOST . ";dbname=" . DBNAME . ";charset=utf8mb4";
            $this->pdo = new PDO($dsn, USERNAME, PASSWORD, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }

        $configFile = dirname(__DIR__) . '/refund_config.php';
        if (file_exists($configFile)) {
            require $configFile;
            $this->refundConfig = $config ?? [];
            $this->refundStatuses = (isset($refund_statuses) && is_array($refund_statuses))
                ? array_values(array_map('intval', $refund_statuses))
                : [];
        }

        $this->ensureTables();
    }

    /**
     * Створення та міграція таблиць для логів і замовлень.
     */
    public function ensureTables(): void
    {
        $markerFile = dirname(__DIR__) . '/logs/.refund_schema_v6';
        if (file_exists($markerFile)) {
            return;
        }

        $sqlOrders = "CREATE TABLE IF NOT EXISTS refund_orders (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `order_id` VARCHAR(64) NOT NULL,
            `refund_key` VARCHAR(128) NOT NULL DEFAULT 'DEFAULT',
            `status` VARCHAR(32) NOT NULL DEFAULT 'INFO',
            `crm_status_id` INT NULL,
            `crm_status_name` VARCHAR(255) NULL,
            `payment_system` VARCHAR(255) NULL,
            `system_type` VARCHAR(64) NULL,
            `amount` DECIMAL(12,2) NULL,
            `latest_msg` TEXT NULL,
            `updated_at` DATETIME NOT NULL,
            `group_updated_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL,
            UNIQUE KEY `uniq_order_refund` (`order_id`, `refund_key`),
            INDEX `idx_order_id` (`order_id`),
            INDEX `idx_updated_at` (`updated_at`),
            INDEX `idx_group_sort` (`group_updated_at`, `order_id`, `refund_key`, `id`),
            INDEX `idx_status` (`status`),
            INDEX `idx_crm_status_id` (`crm_status_id`),
            INDEX `idx_system_type` (`system_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        $sqlLogs = "CREATE TABLE IF NOT EXISTS refund_logs (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `order_id` VARCHAR(64) NOT NULL,
            `refund_key` VARCHAR(128) NOT NULL DEFAULT 'DEFAULT',
            `status` VARCHAR(32) NOT NULL DEFAULT 'INFO',
            `crm_status_id` INT NULL,
            `crm_status_name` VARCHAR(255) NULL,
            `message` TEXT NOT NULL,
            `created_at` DATETIME NOT NULL,
            INDEX `idx_order_id` (`order_id`),
            INDEX `idx_order_refund` (`order_id`, `refund_key`),
            INDEX `idx_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        $this->pdo->exec($sqlOrders);
        $this->pdo->exec($sqlLogs);

        $this->migrateSchemaIfNeeded();

        $logsDir = dirname($markerFile);
        if (!is_dir($logsDir)) {
            @mkdir($logsDir, 0777, true);
        }
        @file_put_contents($markerFile, date('Y-m-d H:i:s'));
        @chmod($markerFile, 0666);
    }

    /**
     * Автоматична міграція зі старої схеми (1 рядок на order_id) на розділену (1 рядок на order_id + refund_key).
     */
    private function migrateSchemaIfNeeded(): void
    {
        $hasOrdersKey = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_orders LIKE 'refund_key'")->fetch();
        $hasOrdersAmount = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_orders LIKE 'amount'")->fetch();
        $hasGroupUpdated = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_orders LIKE 'group_updated_at'")->fetch();
        $hasOrdersCrmStatus = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_orders LIKE 'crm_status_id'")->fetch();
        $hasLogsKey   = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_logs LIKE 'refund_key'")->fetch();
        $hasLogsCrmStatus = (bool)$this->pdo->query("SHOW COLUMNS FROM refund_logs LIKE 'crm_status_id'")->fetch();

        if (!$hasLogsKey) {
            $this->pdo->exec("ALTER TABLE refund_logs ADD COLUMN `refund_key` VARCHAR(128) NOT NULL DEFAULT 'DEFAULT' AFTER `order_id`, ADD INDEX `idx_order_refund` (`order_id`, `refund_key`)");
        }

        if (!$hasLogsCrmStatus) {
            $this->pdo->exec("ALTER TABLE refund_logs ADD COLUMN `crm_status_id` INT NULL AFTER `status`, ADD COLUMN `crm_status_name` VARCHAR(255) NULL AFTER `crm_status_id`");
        }

        $needsRebuild = false;

        if (!$hasOrdersKey) {
            $this->pdo->exec("ALTER TABLE refund_orders DROP PRIMARY KEY, ADD COLUMN `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ADD COLUMN `refund_key` VARCHAR(128) NOT NULL DEFAULT 'DEFAULT' AFTER `order_id`, ADD UNIQUE KEY `uniq_order_refund` (`order_id`, `refund_key`), ADD INDEX `idx_order_id` (`order_id`)");
            $needsRebuild = true;
        }

        if (!$hasOrdersAmount) {
            $this->pdo->exec("ALTER TABLE refund_orders ADD COLUMN `amount` DECIMAL(12,2) NULL AFTER `system_type`");
            $needsRebuild = true;
        }

        if (!$hasGroupUpdated) {
            $this->pdo->exec("ALTER TABLE refund_orders ADD COLUMN `group_updated_at` DATETIME NULL AFTER `updated_at`, ADD INDEX `idx_group_sort` (`group_updated_at`, `order_id`, `refund_key`, `id`)");
        }

        if (!$hasOrdersCrmStatus) {
            $this->pdo->exec("ALTER TABLE refund_orders ADD COLUMN `crm_status_id` INT NULL AFTER `status`, ADD COLUMN `crm_status_name` VARCHAR(255) NULL AFTER `crm_status_id`, ADD INDEX `idx_crm_status_id` (`crm_status_id`)");
        }

        if ($needsRebuild) {
            $this->rebuildOrdersFromLogs();
        } else {
            // Самолікування: якщо раніше загальна назва ('LiqPay' тощо) перезаписала конкретний ФОП,
            // або для одного (order_id, payment_system) створилися два рядки (напр. 'ФОП 2' і назва ФОП) — перебудуємо з логів
            $needsFixFop = (bool)$this->pdo->query("
                SELECT 1 FROM refund_orders ro
                INNER JOIN refund_logs rl ON rl.order_id = ro.order_id AND rl.refund_key = ro.refund_key
                WHERE ro.payment_system IN ('LiqPay', 'ПриватБанк', 'Monobank', 'Оплата частинами (Приват)')
                  AND rl.message LIKE '%ФОП:%'
                LIMIT 1
            ")->fetchColumn();
            $needsMergeDupFop = (bool)$this->pdo->query("
                SELECT 1 FROM refund_orders
                WHERE payment_system IS NOT NULL AND payment_system != ''
                GROUP BY order_id, payment_system
                HAVING COUNT(*) > 1
                LIMIT 1
            ")->fetchColumn();
            if ($needsFixFop || $needsMergeDupFop) {
                $this->rebuildOrdersFromLogs();
            } elseif (!$hasGroupUpdated) {
                $this->syncGroupUpdatedAt();
            }
        }
    }

    /**
     * Заповнює group_updated_at для швидкого сортування груп без підзапитів.
     */
    private function syncGroupUpdatedAt(): void
    {
        $this->pdo->exec("
            UPDATE refund_orders r
            INNER JOIN (
                SELECT `order_id`, MAX(`updated_at`) AS `max_updated`
                FROM refund_orders
                GROUP BY `order_id`
            ) m ON m.`order_id` = r.`order_id`
            SET r.`group_updated_at` = m.`max_updated`
        ");
    }

    /**
     * Перебудова зведеної таблиці refund_orders з refund_logs (розділення ФОП 1 / ФОП 2 тощо).
     */
    public function rebuildOrdersFromLogs(): void
    {
        $this->pdo->exec("TRUNCATE TABLE refund_orders");

        $stmt = $this->pdo->query("SELECT `id`, `order_id`, `status`, `crm_status_id`, `crm_status_name`, `message`, `created_at` FROM refund_logs ORDER BY `created_at` ASC, `id` ASC");
        $logs = $stmt->fetchAll();

        $updateLog = $this->pdo->prepare("UPDATE refund_logs SET `refund_key` = ? WHERE `id` = ?");
        $systemToKey = [];

        // Попередній прохід: зв'язуємо (order_id, payment_system) -> [ФОП 1/2], щоб старі ERROR до INFO теж потрапили у свій слот
        foreach ($logs as $log) {
            if (preg_match('/\[(ФОП\s*\d+)\]/ui', $log['message'], $m)) {
                $fopSlot = mb_strtoupper(preg_replace('/\s+/', ' ', trim($m[1])));
                list($sys) = $this->detectSystem($log['message']);
                if ($sys !== null && !isset($systemToKey[$log['order_id']][$sys])) {
                    $systemToKey[$log['order_id']][$sys] = $fopSlot;
                }
            }
        }

        foreach ($logs as $log) {
            $oid = $log['order_id'];
            $msg = $log['message'];
            $date = $log['created_at'];
            $status = $log['status'];
            $crmStatusId = $log['crm_status_id'] !== null ? (int)$log['crm_status_id'] : null;
            $crmStatusName = $log['crm_status_name'] ?: null;
            if ($crmStatusId === null && $crmStatusName === null) {
                list($crmStatusId, $crmStatusName) = $this->extractCrmStatus($msg);
            }

            list($detectedSystem, $detectedType) = $this->detectSystem($msg);
            $detectedAmount = $this->extractAmount($msg);
            $refundKey = $this->resolveRefundKeyFromMemory($oid, $msg, $detectedSystem, $systemToKey);

            if ($detectedSystem !== null && !isset($systemToKey[$oid][$detectedSystem])) {
                $systemToKey[$oid][$detectedSystem] = $refundKey;
            }

            $updateLog->execute([$refundKey, $log['id']]);
            $this->upsertOrderSummary($oid, $refundKey, $status, $detectedSystem, $detectedType, $detectedAmount, $msg, $date, false, $crmStatusId, $crmStatusName);
        }

        $this->syncGroupUpdatedAt();
    }

    /**
     * Запис події повернення в базу даних (в таблицю логів і зведену таблицю замовлень).
     *
     * @param string|int $orderId
     * @param string $message
     * @param string|null $date
     * @return void
     */
    public function log($orderId, string $message, ?string $date = null, ?int $crmStatusId = null, ?string $crmStatusName = null): void
    {
        $orderId = trim((string)$orderId);
        if ($orderId === '') {
            $orderId = 'UNKNOWN';
        }

        if ($crmStatusId === null && $crmStatusName === null) {
            list($crmStatusId, $crmStatusName) = $this->extractCrmStatus($message);
        }

        $date = $date ?? date('Y-m-d H:i:s');
        $status = $this->extractStatus($message);
        $cleanMessage = $this->cleanMessageText($message);

        // 1. Отримуємо платіжну систему, суму та ключ повернення (ФОП 1 / ФОП 2 / система)
        list($detectedSystem, $detectedType) = $this->detectSystem($message);
        $detectedAmount = $this->extractAmount($message);
        $refundKey = $this->resolveRefundKey($orderId, $message, $detectedSystem);

        // 2. Запис у повний журнал подій
        $stmtLog = $this->pdo->prepare("INSERT INTO refund_logs (`order_id`, `refund_key`, `status`, `crm_status_id`, `crm_status_name`, `message`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmtLog->execute([$orderId, $refundKey, $status, $crmStatusId, $crmStatusName, $cleanMessage, $date]);

        // 3. Оновлення / створення запису в зведеній таблиці refund_orders
        $this->upsertOrderSummary($orderId, $refundKey, $status, $detectedSystem, $detectedType, $detectedAmount, $cleanMessage, $date, true, $crmStatusId, $crmStatusName);
    }

    /**
     * Визначає ключ повернення (refund_key), щоб розділяти кілька повернень у межах одного замовлення.
     */
    private function resolveRefundKey(string $orderId, string $message, ?string $detectedSystem): string
    {
        if (preg_match('/\[(ФОП\s*\d+)\]/ui', $message, $m)) {
            return mb_strtoupper(preg_replace('/\s+/', ' ', trim($m[1])));
        }

        if ($detectedSystem !== null) {
            $stmt = $this->pdo->prepare("SELECT `refund_key` FROM refund_orders WHERE `order_id` = ? AND `payment_system` = ? LIMIT 1");
            $stmt->execute([$orderId, $detectedSystem]);
            $existingKey = $stmt->fetchColumn();
            if ($existingKey !== false && $existingKey !== '') {
                return (string)$existingKey;
            }

            if (preg_match('/\[(ФОП\s*\d+)\]/ui', $message, $m)) {
                return mb_strtoupper(preg_replace('/\s+/', ' ', trim($m[1])));
            }

            return mb_substr($detectedSystem, 0, 128);
        }

        return 'DEFAULT';
    }

    /**
     * Варіант resolveRefundKey для швидкої перебудови таблиці з пам'яті.
     */
    private function resolveRefundKeyFromMemory(string $orderId, string $message, ?string $detectedSystem, array $systemToKey): string
    {
        if (preg_match('/\[(ФОП\s*\d+)\]/ui', $message, $m)) {
            return mb_strtoupper(preg_replace('/\s+/', ' ', trim($m[1])));
        }

        if ($detectedSystem !== null) {
            if (isset($systemToKey[$orderId][$detectedSystem])) {
                return $systemToKey[$orderId][$detectedSystem];
            }
            if (preg_match('/\[(ФОП\s*\d+)\]/ui', $message, $m)) {
                return mb_strtoupper(preg_replace('/\s+/', ' ', trim($m[1])));
            }
            return mb_substr($detectedSystem, 0, 128);
        }

        return 'DEFAULT';
    }

    /**
     * Створює або оновлює рядок у зведеній таблиці refund_orders для пари (order_id, refund_key).
     */
    private function upsertOrderSummary(
        string $orderId,
        string $refundKey,
        string $status,
        ?string $detectedSystem,
        ?string $detectedType,
        ?float $detectedAmount,
        string $cleanMessage,
        string $date,
        bool $updateGroupTime = true,
        ?int $crmStatusId = null,
        ?string $crmStatusName = null
    ): void {
        $existing = $this->pdo->prepare("SELECT * FROM refund_orders WHERE `order_id` = ? AND `refund_key` = ? LIMIT 1");
        $existing->execute([$orderId, $refundKey]);
        $row = $existing->fetch();

        $ranks = ['INFO' => 1, 'WARNING' => 2, 'ERROR' => 3, 'SUCCESS' => 4];

        if (!$row) {
            $stmtInsert = $this->pdo->prepare("INSERT INTO refund_orders 
                (`order_id`, `refund_key`, `status`, `crm_status_id`, `crm_status_name`, `payment_system`, `system_type`, `amount`, `latest_msg`, `created_at`, `updated_at`, `group_updated_at`) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmtInsert->execute([
                $orderId,
                $refundKey,
                $status,
                $crmStatusId,
                $crmStatusName,
                $detectedSystem,
                $detectedType,
                $detectedAmount,
                $cleanMessage,
                $date,
                $date,
                $date
            ]);
        } else {
            $currentRank = $ranks[$row['status']] ?? 1;
            $newRank = $ranks[$status] ?? 1;

            // Зберігаємо важливіший статус (наприклад, якщо був SUCCESS або став SUCCESS для цього конкретного повернення)
            $finalStatus = $row['status'];
            if ($status === 'SUCCESS' || ($newRank >= $currentRank && $row['status'] !== 'SUCCESS')) {
                $finalStatus = $status;
            }

            $genericSystems = ['LiqPay', 'ПриватБанк', 'Monobank', 'Оплата частинами (Приват)'];
            $existingSystem = $row['payment_system'];
            $isExistingSpecific = !empty($existingSystem) && !in_array($existingSystem, $genericSystems, true);
            $isDetectedGeneric = !empty($detectedSystem) && in_array($detectedSystem, $genericSystems, true);

            // Не перезаписуємо конкретну назву ФОП (напр. "Liqpay ФОП Луцик Н") загальною ("LiqPay")
            if ($isExistingSpecific && ($detectedSystem === null || $isDetectedGeneric)) {
                $finalSystem = $existingSystem;
            } else {
                $finalSystem = $detectedSystem ?: $existingSystem;
            }

            $finalType = ($detectedType && $detectedType !== 'unknown') ? $detectedType : $row['system_type'];
            $finalAmount = $detectedAmount !== null ? $detectedAmount : $row['amount'];
            $finalCrmStatusId = $crmStatusId !== null ? $crmStatusId : ($row['crm_status_id'] ?? null);
            $finalCrmStatusName = ($crmStatusName !== null && $crmStatusName !== '') ? $crmStatusName : ($row['crm_status_name'] ?? null);

            $stmtUpdate = $this->pdo->prepare("UPDATE refund_orders SET 
                `status` = ?, 
                `crm_status_id` = ?, 
                `crm_status_name` = ?, 
                `payment_system` = ?, 
                `system_type` = ?, 
                `amount` = ?, 
                `latest_msg` = ?, 
                `updated_at` = ? 
                WHERE `id` = ?");
            $stmtUpdate->execute([
                $finalStatus,
                $finalCrmStatusId,
                $finalCrmStatusName,
                $finalSystem,
                $finalType,
                $finalAmount,
                $cleanMessage,
                $date,
                $row['id']
            ]);
        }

        if ($updateGroupTime) {
            $stmtGrp = $this->pdo->prepare("UPDATE refund_orders SET `group_updated_at` = GREATEST(COALESCE(`group_updated_at`, ?), ?) WHERE `order_id` = ?");
            $stmtGrp->execute([$date, $date, $orderId]);
        }
    }

    /**
     * Отримання списку замовлень з пагінацією та фільтрацією.
     *
     * @param int $page
     * @param int $perPage
     * @param array $filters ['search' => string, 'status' => string, 'system_type' => string]
     * @return array
     */
    public function getPaginatedHistory(int $page = 1, int $perPage = 25, array $filters = []): array
    {
        $page = max(1, $page);
        $perPage = max(5, min(200, $perPage));

        $where = [];
        $params = [];

        // Пошук по order_id або тексту повідомлення
        if (!empty($filters['search'])) {
            $search = '%' . trim($filters['search']) . '%';
            $where[] = "(`order_id` LIKE ? OR `latest_msg` LIKE ? OR `payment_system` LIKE ?)";
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        // Фільтр за статусом
        if (!empty($filters['status'])) {
            $statusFilter = strtoupper(trim($filters['status']));
            if ($statusFilter === 'CREATED_IN_BANK') {
                $where[] = "`status` = 'SUCCESS'";
                $where[] = "((`latest_msg` LIKE '%успішно створено%' OR `latest_msg` LIKE '%запит відправлено%' OR `latest_msg` LIKE '%wait_accept%' OR `latest_msg` LIKE '%processing%') AND `latest_msg` NOT LIKE '%підтверджено у виписці%' AND `latest_msg` NOT LIKE '%проведено у виписці%')";
            } elseif (in_array($statusFilter, ['SUCCESS', 'ERROR', 'WARNING', 'INFO'], true)) {
                $where[] = "`status` = ?";
                $params[] = $statusFilter;
            }
        }

        // Фільтр за типом платіжної системи
        if (!empty($filters['system_type']) && $filters['system_type'] !== 'all') {
            $where[] = "`system_type` = ?";
            $params[] = trim($filters['system_type']);
        }

        // Фільтр за слотом ФОП (ФОП 1 / ФОП 2 / DEFAULT)
        if (!empty($filters['refund_key']) && $filters['refund_key'] !== 'all') {
            $where[] = "`refund_key` = ?";
            $params[] = trim($filters['refund_key']);
        }

        // Фільтр за конкретним ФОП / рахунком
        if (!empty($filters['payment_system']) && $filters['payment_system'] !== 'all') {
            $where[] = "`payment_system` = ?";
            $params[] = trim($filters['payment_system']);
        }

        // Фільтр за датою (з / по)
        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'])) {
            $where[] = "`updated_at` >= ?";
            $params[] = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'])) {
            $where[] = "`updated_at` <= ?";
            $params[] = $filters['date_to'] . ' 23:59:59';
        }

        // Фільтр за сумою (від / до)
        if (isset($filters['amount_min']) && $filters['amount_min'] !== '' && is_numeric($filters['amount_min'])) {
            $where[] = "`amount` >= ?";
            $params[] = (float)$filters['amount_min'];
        }
        if (isset($filters['amount_max']) && $filters['amount_max'] !== '' && is_numeric($filters['amount_max'])) {
            $where[] = "`amount` <= ?";
            $params[] = (float)$filters['amount_max'];
        }

        // Фільтр за причиною помилки
        if (!empty($filters['error_reason']) && $filters['error_reason'] !== 'all') {
            $reason = trim($filters['error_reason']);
            $reasonPatterns = [
                'acm0006'         => ['ACM0006', 'Uncaught error'],
                'invalid_account' => ['PMTSRV0113', 'invalid account', 'MFO_B', 'ERR_WRONG_ACCOUNT', 'ACCOUNT_B', 'IBAN', 'рахунок отримувача'],
                'invalid_edrpou'  => ['ЄДРПОУ', 'ІПН', 'nceo', 'edrpou', 'okpo', 'OKPO_B', '8 and 10 characters'],
                'missing_fields'     => ['Відсутнє або пусте поле'],
                'wrong_payment_type' => ['Помилка способу оплати', 'Невідповідність способу оплати', 'оплачене через'],
                'invalid_amount'     => ['WRONG_CANCEL_AMOUNT', 'err_wrong_amount', 'wrong_amount', 'wrong_amount_currency', 'amount_limit', 'payment_amount', 'invalid amount', 'wrong amount', 'cancel amount', 'refund amount', 'невірна сума', 'некоректна сума', 'неправильна сума', 'сума повернення', 'залишок оплати', 'перевищує суму', 'більше суми'],
                'limit_exceeded'  => ['ліміт', 'limit', 'insufficient', 'недостатньо'],
                'not_found'       => ['не знайдено', 'not found', 'не найден', 'order_id_empty'],
                'token_auth'      => ['token', 'токен', 'err_auth', 'err_access', 'signature', 'підпис', 'авторизац'],
                'duplicate'       => ['вже була успішно повернена', 'duplicate', 'дублюван'],
                'network'         => ['CURL', 'timed out', "з'єднання", 'тимчасово недоступн', 'PAC02'],
            ];

            $where[] = "`status` = 'ERROR'";
            if (isset($reasonPatterns[$reason])) {
                $orParts = [];
                foreach ($reasonPatterns[$reason] as $needle) {
                    $orParts[] = "`latest_msg` LIKE ?";
                    $params[] = '%' . $needle . '%';
                }
                $where[] = '(' . implode(' OR ', $orParts) . ')';
            } else {
                $where[] = "`latest_msg` LIKE ?";
                $params[] = '%' . $reason . '%';
            }
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

        // 1. Отримуємо загальну кількість записів
        $countSql = "SELECT COUNT(*) FROM refund_orders {$whereClause}";
        $stmtCount = $this->pdo->prepare($countSql);
        $stmtCount->execute($params);
        $totalRecords = (int)$stmtCount->fetchColumn();

        $totalPages = $totalRecords > 0 ? (int)ceil($totalRecords / $perPage) : 1;
        if ($page > $totalPages && $totalRecords > 0) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        // 2. Отримуємо дані поточної сторінки (індексне сортування за group_updated_at без підзапитів)
        $dataSql = "SELECT r.* FROM refund_orders r {$whereClause} 
                    ORDER BY r.group_updated_at DESC, r.order_id DESC, r.refund_key ASC, r.id DESC 
                    LIMIT {$offset}, {$perPage}";
        $stmtData = $this->pdo->prepare($dataSql);
        $stmtData->execute($params);
        $rawOrders = $stmtData->fetchAll();

        // 3. Завантажуємо детальні логи для всіх замовлень на цій сторінці
        $orderIds = array_values(array_unique(array_column($rawOrders, 'order_id')));
        $messagesByOrder = [];

        if (!empty($orderIds)) {
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $logsSql = "SELECT `order_id`, `refund_key`, `status`, `crm_status_id`, `crm_status_name`, `message`, `created_at` 
                        FROM refund_logs 
                        WHERE `order_id` IN ({$placeholders}) 
                        ORDER BY `created_at` DESC, `id` DESC";
            $stmtLogs = $this->pdo->prepare($logsSql);
            $stmtLogs->execute($orderIds);
            $allLogs = $stmtLogs->fetchAll();

            foreach ($allLogs as $logRow) {
                $oid = $logRow['order_id'];
                $rkey = $logRow['refund_key'] ?: 'DEFAULT';
                if (!isset($messagesByOrder[$oid][$rkey])) {
                    $messagesByOrder[$oid][$rkey] = [];
                }
                $messagesByOrder[$oid][$rkey][] = [
                    'date' => $logRow['created_at'],
                    'status' => $logRow['status'],
                    'crm_status_id' => $logRow['crm_status_id'] !== null ? (int)$logRow['crm_status_id'] : null,
                    'crm_status_name' => $logRow['crm_status_name'] ?: null,
                    'text' => $logRow['message'],
                ];
            }
        }

        // 4. Формуємо відповідь, сумісну з інтерфейсом index.php
        $orders = [];
        foreach ($rawOrders as $row) {
            $oid = $row['order_id'];
            $rkey = $row['refund_key'] ?: 'DEFAULT';
            $orders[] = [
                'id' => (int)$row['id'],
                'order_id' => $oid,
                'refund_key' => $rkey,
                'date' => $row['updated_at'],
                'status' => $row['status'],
                'crm_status_id' => isset($row['crm_status_id']) && $row['crm_status_id'] !== null ? (int)$row['crm_status_id'] : null,
                'crm_status_name' => !empty($row['crm_status_name']) ? $row['crm_status_name'] : null,
                'system' => $row['payment_system'] ?: 'Невідомо',
                'system_type' => $row['system_type'] ?: 'unknown',
                'amount' => $row['amount'] !== null ? (float)$row['amount'] : null,
                'latest_msg' => $row['latest_msg'] ?? '',
                'messages' => $messagesByOrder[$oid][$rkey] ?? []
            ];
        }

        $availableSystems = $this->pdo->query("SELECT DISTINCT `payment_system` FROM refund_orders WHERE `payment_system` IS NOT NULL AND `payment_system` != '' ORDER BY `payment_system` ASC")->fetchAll(PDO::FETCH_COLUMN);

        return [
            'success' => true,
            'history' => $orders,
            'available_systems' => $availableSystems,
            'allowed_refund_statuses' => $this->refundStatuses,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total_records' => $totalRecords,
                'total_pages' => $totalPages,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages,
            ]
        ];
    }

    /**
     * Імпорт даних з файлу refund.log у базу даних.
     * Запобігає дублюванню.
     *
     * @param string|null $logFile
     * @return int Кількість імпортованих записів
     */
    public function importFromLogFile(?string $logFile = null): int
    {
        $logFile = $logFile ?? (dirname(__DIR__) . '/logs/refund.log');
        if (!file_exists($logFile)) {
            return 0;
        }

        $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (empty($lines)) {
            return 0;
        }

        $imported = 0;
        $this->pdo->beginTransaction();

        try {
            foreach ($lines as $line) {
                $date = null;
                $orderId = null;
                $message = '';

                if (preg_match('/^\[(.*?)\]\s*\[Order #(.*?)\]\s*(.*)$/', $line, $m)) {
                    $date = $m[1];
                    $orderId = trim($m[2]);
                    $message = trim($m[3]);
                } elseif (preg_match('/^\[(.*?)\]\s*Order\s*(\S+)\s*\|\s*(.*)$/', $line, $m)) {
                    $date = $m[1];
                    $orderId = trim($m[2]);
                    $message = trim($m[3]);
                } elseif (preg_match('/^\[(.*?)\]\s*(.*)$/', $line, $m)) {
                    $date = $m[1];
                    $orderId = 'SYSTEM';
                    $message = trim($m[2]);
                }

                if (!$date || !$orderId) {
                    continue;
                }

                // Перевірка на дублікат у логах
                $check = $this->pdo->prepare("SELECT 1 FROM refund_logs WHERE `order_id` = ? AND `created_at` = ? AND `message` = ? LIMIT 1");
                $check->execute([$orderId, $date, $this->cleanMessageText($message)]);
                if ($check->fetchColumn()) {
                    continue;
                }

                $this->log($orderId, $message, $date);
                $imported++;
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $imported;
    }

    /**
     * Визначення статусу повідомлення.
     *
     * @param string $message
     * @return string
     */
    private function extractStatus(string $message): string
    {
        if (preg_match('/^(SUCCESS|ERROR|WARNING|INFO)\b/i', $message, $m)) {
            return strtoupper($m[1]);
        }
        if (stripos($message, 'SUCCESS') !== false || stripos($message, 'успішно') !== false || stripos($message, 'успішне') !== false) {
            return 'SUCCESS';
        }
        if (stripos($message, 'ERROR') !== false || stripos($message, 'помилка') !== false) {
            return 'ERROR';
        }
        if (stripos($message, 'WARNING') !== false || stripos($message, 'увага') !== false) {
            return 'WARNING';
        }
        return 'INFO';
    }

    /**
     * Очищення префіксу статусу з тексту повідомлення.
     *
     * @param string $message
     * @return string
     */
    private function cleanMessageText(string $message): string
    {
        return preg_replace('/^(SUCCESS|ERROR|WARNING|INFO):\s*/i', '', trim($message));
    }

    /**
     * Визначення платіжної системи та її типу за змістом повідомлення.
     *
     * @param string $message
     * @return array [system, system_type]
     */
    private function detectSystem(string $message): array
    {
        $foundFop = null;
        if (preg_match('/ФОП:\s*(.+?)(?:,\s*сума:\s*[\d.,\s]+)?$/ui', $message, $m)) {
            $foundFop = trim($m[1]);
        } elseif (preg_match('/ключ.*?:\s*(.+?)$/ui', $message, $m)) {
            $foundFop = trim($m[1]);
        }

        if ($foundFop) {
            $system = $foundFop;
            $systemType = $this->refundConfig[$foundFop]['type'] ?? 'unknown';
            if ($systemType === 'unknown') {
                $lowerSys = mb_strtolower($foundFop);
                if (strpos($lowerSys, 'liqpay') !== false) $systemType = 'liqpay';
                elseif (strpos($lowerSys, 'частинами') !== false || strpos($lowerSys, 'payparts') !== false) $systemType = 'privat_payparts';
                elseif (strpos($lowerSys, 'приват') !== false) $systemType = 'privatbank';
                elseif (strpos($lowerSys, 'моно') !== false || strpos($lowerSys, 'monobank') !== false) $systemType = 'monobank';
            }
            return [$system, $systemType];
        }

        $lowerMsg = mb_strtolower($message);
        if (strpos($lowerMsg, 'liqpay') !== false) {
            return ['LiqPay', 'liqpay'];
        } elseif (strpos($lowerMsg, 'частинами') !== false || strpos($lowerMsg, 'payparts') !== false) {
            return ['Оплата частинами (Приват)', 'privat_payparts'];
        } elseif (strpos($lowerMsg, 'приват') !== false || strpos($lowerMsg, 'платіж №ac') !== false) {
            return ['ПриватБанк', 'privatbank'];
        } elseif (strpos($lowerMsg, 'моно') !== false || strpos($lowerMsg, 'monobank') !== false) {
            return ['Monobank', 'monobank'];
        }

        return [null, null];
    }

    /**
     * Витягує суму повернення з повідомлення логу (наприклад, "сума: 2791").
     */
    private function extractAmount(string $message): ?float
    {
        if (preg_match('/сума:\s*([\d\s.,]+)/ui', $message, $m)) {
            $num = (float)str_replace([' ', ','], ['', '.'], trim($m[1]));
            if ($num > 0) {
                return $num;
            }
        }
        return null;
    }

    /**
     * Витягує статус замовлення KeyCRM з тексту логу (наприклад, "[Статус CRM: Повернення (#34)]").
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function extractCrmStatus(string $message): array
    {
        if (preg_match('/\[Статус\s+CRM:\s*(.+?)\s*\(#(\d+)\)\]/ui', $message, $m)) {
            return [(int)$m[2], trim($m[1])];
        }
        if (preg_match('/\[Статус\s+CRM:\s*#(\d+)\]/ui', $message, $m)) {
            return [(int)$m[1], null];
        }
        return [null, null];
    }
}


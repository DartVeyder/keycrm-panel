<!DOCTYPE html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель керування KeyCRM</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --sidebar-width: 250px;
            --primary-bg: #f4f6f9;
            --sidebar-bg: #343a40;
            --sidebar-hover: #495057;
            --sidebar-active: #0d6efd;
            --text-color: #333;
        }
        body {
            background-color: var(--primary-bg);
            color: var(--text-color);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        /* Sidebar Styles */
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            background-color: var(--sidebar-bg);
            color: #fff;
            z-index: 1000;
            transition: all 0.3s;
        }
        .sidebar-header {
            padding: 20px;
            font-size: 1.25rem;
            font-weight: bold;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }
        .sidebar-nav {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .sidebar-nav li {
            width: 100%;
        }
        .sidebar-nav li a {
            display: flex;
            align-items: center;
            padding: 15px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: background 0.3s;
        }
        .sidebar-nav li a i {
            margin-right: 15px;
            width: 20px;
            text-align: center;
        }
        .sidebar-nav li a:hover {
            background-color: var(--sidebar-hover);
            color: #fff;
        }
        .sidebar-nav li a.active {
            background-color: var(--sidebar-active);
            color: #fff;
        }
        /* Main Content Styles */
        .main-content {
            margin-left: var(--sidebar-width);
            padding: 30px;
            min-height: 100vh;
        }
        .content-section {
            display: none;
            animation: fadeIn 0.4s;
        }
        .content-section.active {
            display: block;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        /* Card Styles */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            transition: transform 0.2s;
        }
        .card:hover {
            transform: translateY(-2px);
        }
        .card-header {
            background-color: #fff;
            border-bottom: 1px solid #edf2f9;
            font-weight: 600;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
        }
        /* Tables */
        .table-responsive { border-radius: 10px; overflow: hidden; }
        .table { margin-bottom: 0; }
        .table thead th { border-bottom: none; background-color: #f8f9fa; color: #555; text-transform: uppercase; font-size: 0.85rem; }
        /* Utilities */
        .cursor-pointer { cursor: pointer; }
        .log-modal-content {
            background: #2d2d2d;
            color: #a9b7c6;
            font-family: monospace;
            padding: 15px;
            max-height: 500px;
            overflow-y: auto;
            white-space: pre-wrap;
            border-radius: 5px;
        }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 1055; }
    </style>
</head>
<body>

    <!-- Sidebar -->
    <nav class="sidebar">
        <div class="sidebar-header">
            <i class="fas fa-cogs"></i> KeyCRM Panel
        </div>
        <ul class="sidebar-nav">
            <li><a href="#" class="nav-link active" data-target="dashboard"><i class="fas fa-home"></i> Головна</a></li>
            <li><a href="#" class="nav-link" data-target="scripts"><i class="fas fa-play-circle"></i> Скрипти</a></li>
            <li><a href="check_products.php" target="_blank" class="nav-link"><i class="fas fa-search"></i> Перевірка товарів</a></li>
            <li><a href="#" class="nav-link" data-target="logs" onclick="loadLogs()"><i class="fas fa-file-alt"></i> Логи</a></li>
            <li><a href="#" class="nav-link" data-target="refunds" onclick="loadRefundHistory()"><i class="fas fa-undo-alt"></i> Історія повернень</a></li>
            <li><a href="#" class="nav-link" data-target="uploads" onclick="loadUploads()"><i class="fas fa-folder-open"></i> Файли</a></li>
            <li><a href="#" class="nav-link" data-target="settings" onclick="loadSettings()"><i class="fas fa-sliders-h"></i> Налаштування</a></li>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        
        <!-- Dashboard Section -->
        <div id="dashboard" class="content-section active">
            <h2 class="mb-4">Головна панель</h2>
            <div class="row">
                <div class="col-md-3">
                    <div class="card bg-primary text-white text-center p-4 cursor-pointer" onclick="document.querySelector('.nav-link[data-target=\'scripts\']').click()">
                        <i class="fas fa-code fa-3x mb-3"></i>
                        <h4>Скрипти</h4>
                        <p class="mb-0">Запуск кронів</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-success text-white text-center p-4 cursor-pointer" onclick="document.querySelector('.nav-link[data-target=\'uploads\']').click()">
                        <i class="fas fa-file-excel fa-3x mb-3"></i>
                        <h4>Файли</h4>
                        <p class="mb-0">CSV та XLSX</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-info text-white text-center p-4 cursor-pointer" onclick="window.open('check_products.php', '_blank')">
                        <i class="fas fa-search fa-3x mb-3"></i>
                        <h4>Перевірка</h4>
                        <p class="mb-0">Сайт vs 1C</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card bg-warning text-dark text-center p-4 cursor-pointer" onclick="window.open('upload_discounts.php', '_blank')">
                        <i class="fas fa-upload fa-3x mb-3"></i>
                        <h4>Discounts</h4>
                        <p class="mb-0">Форма завантаження</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Scripts Section -->
        <div id="scripts" class="content-section">
            <h2 class="mb-4">Керування скриптами</h2>
            
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header text-primary"><i class="fas fa-clock"></i> Крон Задачі (Автоматичні)</div>
                        <ul class="list-group list-group-flush">
                            <?php
                            $cronScripts = ['cron_refund.php', 'cron_shipping_dates.php', 'cron_update_products.php', 'update_products_price_stock.php', 'update_stock.php'];
                            foreach($cronScripts as $sc) { ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo $sc; ?></strong><br>
                                    <small class="text-muted last-run-date" data-script="<?php echo $sc; ?>">Останній запуск: Невідомо</small>
                                </div>
                                <div class="d-flex gap-2 align-items-center">
                                    <button class="btn btn-sm btn-outline-info" onclick="viewHistory('<?php echo $sc; ?>')" title="Історія запусків"><i class="fas fa-history"></i></button>
                                    <button class="btn btn-sm btn-outline-primary run-script-btn" onclick="runScript('<?php echo $sc; ?>', this)"><i class="fas fa-play"></i> Запустити</button>
                                    <button class="btn btn-sm btn-outline-danger stop-script-btn" style="display:none;" onclick="stopScript()" title="Зупинити"><i class="fas fa-stop"></i></button>
                                </div>
                            </li>
                            <?php } ?>
                        </ul>
                    </div>
                </div>
                
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-header text-success"><i class="fas fa-download"></i> Імпорт та Інтеграції</div>
                        <ul class="list-group list-group-flush">
                            <?php
                            $importScripts = ['presta_import.php', 'presta_update_price.php', 'import_products.php', 'import_products_intertop.php', 'import_products_kasta.php', 'import_products_prestashop.php'];
                            foreach($importScripts as $sc) { ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo $sc; ?></strong><br>
                                    <small class="text-muted last-run-date" data-script="<?php echo $sc; ?>">Останній запуск: Невідомо</small>
                                </div>
                                <div class="d-flex gap-2 align-items-center">
                                    <button class="btn btn-sm btn-outline-info" onclick="viewHistory('<?php echo $sc; ?>')" title="Історія запусків"><i class="fas fa-history"></i></button>
                                    <button class="btn btn-sm btn-outline-success run-script-btn" onclick="runScript('<?php echo $sc; ?>', this)"><i class="fas fa-play"></i> Запустити</button>
                                    <button class="btn btn-sm btn-outline-danger stop-script-btn" style="display:none;" onclick="stopScript()" title="Зупинити"><i class="fas fa-stop"></i></button>
                                </div>
                            </li>
                            <?php } ?>
                        </ul>
                    </div>
                </div>
            </div>
            
            <div class="card mt-3" id="scriptOutputCard" style="display:none;">
                <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-terminal"></i> Результат виконання</span>
                    <button class="btn btn-sm btn-outline-light" onclick="document.getElementById('scriptOutputCard').style.display='none'"><i class="fas fa-times"></i></button>
                </div>
                <div class="card-body bg-dark text-light">
                    <pre id="scriptOutput" class="mb-0" style="white-space: pre-wrap; font-size: 0.9rem;"></pre>
                </div>
            </div>
        </div>

        <!-- Logs Section -->
        <div id="logs" class="content-section">
            <h2 class="mb-4">Системні логи</h2>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Файли в директорії /logs</span>
                    <button class="btn btn-sm btn-primary" onclick="loadLogs()"><i class="fas fa-sync"></i> Оновити</button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Назва файлу</th>
                                    <th>Розмір</th>
                                    <th>Дата зміни</th>
                                    <th class="text-end">Дії</th>
                                </tr>
                            </thead>
                            <tbody id="logsTableBody">
                                <!-- Logs will be loaded here via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Uploads Section -->
        <div id="uploads" class="content-section">
            <h2 class="mb-4">Завантажені файли</h2>
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span id="currentUploadPathText">Файли в /uploads та /xlsx</span>
                    <button class="btn btn-sm btn-primary" onclick="loadUploads(currentUploadDir)"><i class="fas fa-sync"></i> Оновити</button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Назва файлу</th>
                                    <th>Шлях</th>
                                    <th>Розмір</th>
                                    <th>Дата зміни</th>
                                    <th class="text-end">Дії</th>
                                </tr>
                            </thead>
                            <tbody id="uploadsTableBody">
                                <!-- Uploads will be loaded here via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Refund History Section -->
        <div id="refunds" class="content-section">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                <h2 class="mb-0">Історія повернень</h2>
                <div>
                    <button class="btn btn-sm btn-outline-secondary me-2" onclick="syncRefundHistory()" title="Синхронізувати нові записи з refund.log">
                        <i class="fas fa-file-import me-1"></i> Імпорт з логу
                    </button>
                    <a href="manual_refund.php" target="_blank" class="btn btn-sm btn-outline-primary">
                        <i class="fas fa-external-link-alt me-1"></i> Ручне повернення
                    </a>
                </div>
            </div>

            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <div class="row g-2 align-items-center mb-2">
                        <div class="col-md-3">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="refundSearchInput" class="form-control border-start-0" placeholder="Пошук (ID, коментар)...">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <select id="refundStatusFilter" class="form-select form-select-sm">
                                <option value="">Всі статуси</option>
                                <option value="SUCCESS">Успішно (SUCCESS)</option>
                                <option value="CREATED_IN_BANK">Створено заявку на повернення в банку</option>
                                <option value="ERROR">Помилка (ERROR)</option>
                                <option value="WARNING">Увага (WARNING)</option>
                                <option value="INFO">Інфо (INFO)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select id="refundSystemFilter" class="form-select form-select-sm">
                                <option value="all">Всі системи</option>
                                <option value="privat_payparts">Оплата частинами (Приват)</option>
                                <option value="liqpay">LiqPay</option>
                                <option value="privatbank">ПриватБанк</option>
                                <option value="monobank">Monobank</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select id="refundAccountFilter" class="form-select form-select-sm">
                                <option value="all">Всі рахунки / ФОП</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <select id="refundFopFilter" class="form-select form-select-sm">
                                <option value="all">Всі черги (ФОП 1/2)</option>
                                <option value="ФОП 1">ФОП 1</option>
                                <option value="ФОП 2">ФОП 2</option>
                                <option value="DEFAULT">Загальні</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 align-items-center">
                        <div class="col-md-2">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">З</span>
                                <input type="date" id="refundDateFrom" class="form-control" title="Дата з">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">По</span>
                                <input type="date" id="refundDateTo" class="form-control" title="Дата по">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">Сума від</span>
                                <input type="number" id="refundAmountMin" class="form-control" placeholder="0" min="0" step="1">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light text-muted">до</span>
                                <input type="number" id="refundAmountMax" class="form-control" placeholder="∞" min="0" step="1">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <select id="refundErrorReasonFilter" class="form-select form-select-sm" title="Причина помилки">
                                <option value="all">Всі причини помилок</option>
                                <option value="acm0006">ПриватБанк: ACM0006 / Uncaught</option>
                                <option value="invalid_account">Невірний IBAN / рахунок</option>
                                <option value="invalid_edrpou">Невірний ІПН / ЄДРПОУ</option>
                                <option value="missing_fields">Не заповнені поля в KeyCRM</option>
                                <option value="wrong_payment_type">Невідповідний спосіб оплати</option>
                                <option value="invalid_amount">Невірна сума</option>
                                <option value="limit_exceeded">Ліміт суми / мало коштів</option>
                                <option value="not_found">Платіж / інвойс не знайдено</option>
                                <option value="token_auth">Токен / підпис / авторизація</option>
                                <option value="duplicate">Дублювання повернення</option>
                                <option value="network">Таймаут / мережа / сервіс</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-flex justify-content-end align-items-center gap-2">
                            <div class="d-flex align-items-center gap-1">
                                <span class="small text-muted text-nowrap">По:</span>
                                <select id="refundPerPageSelect" class="form-select form-select-sm" style="width: 65px;">
                                    <option value="15">15</option>
                                    <option value="25" selected>25</option>
                                    <option value="50">50</option>
                                    <option value="100">100</option>
                                </select>
                            </div>
                            <button class="btn btn-sm btn-outline-secondary text-nowrap" onclick="resetRefundFilters()" title="Скинути всі фільтри"><i class="fas fa-times"></i></button>
                            <button class="btn btn-sm btn-primary text-nowrap" onclick="loadRefundHistory(1)" title="Оновити"><i class="fas fa-sync"></i></button>
                        </div>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 155px;">Останнє оновлення</th>
                                    <th style="width: 135px;">Замовлення</th>
                                    <th style="width: 175px;">Статус KeyCRM</th>
                                    <th style="width: 165px;">Система</th>
                                    <th style="width: 210px;">ФОП</th>
                                    <th style="width: 100px;">Сума</th>
                                    <th style="width: 105px;">Статус</th>
                                    <th>Повідомлення</th>
                                    <th style="width: 150px;" class="text-end">Дії</th>
                                </tr>
                            </thead>
                            <tbody id="refundsTableBody">
                                <!-- Refund history will be loaded here via AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-between align-items-center border-top">
                    <div id="refundPaginationInfo" class="text-muted small mb-2 mb-md-0">
                        Завантаження даних...
                    </div>
                    <nav aria-label="Пагінація історії повернень">
                        <ul id="refundPaginationNav" class="pagination pagination-sm mb-0">
                            <!-- Dynamic pagination links -->
                        </ul>
                    </nav>
                </div>
            </div>
        </div>

        <!-- Settings Section -->
        <div id="settings" class="content-section">
            <h2 class="mb-4">Налаштування системи</h2>
            <div class="row">
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1">Налаштування повернень (ФОП)</h5>
                                <p class="text-muted mb-0 small">Керування реквізитами для автоповернень</p>
                            </div>
                            <a href="refund_settings.php" target="_blank" class="btn btn-outline-primary">Перейти</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1">Налаштування ФОП (Загальні)</h5>
                                <p class="text-muted mb-0 small">fop_settings.php</p>
                            </div>
                            <a href="fop_settings.php" target="_blank" class="btn btn-outline-primary">Перейти</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1">Ручне повернення</h5>
                                <p class="text-muted mb-0 small">manual_refund.php</p>
                            </div>
                            <a href="manual_refund.php" target="_blank" class="btn btn-outline-primary">Перейти</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card border-primary">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1 text-primary"><i class="fas fa-list-alt me-2"></i>Кабінет LiqPay</h5>
                                <p class="text-muted mb-0 small">liqpay_logs.php</p>
                            </div>
                            <a href="liqpay_logs.php" target="_blank" class="btn btn-outline-primary">Відкрити</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card border-success">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1 text-success"><i class="fas fa-paper-plane me-2"></i>Ручна відправка квитанції LiqPay</h5>
                                <p class="text-muted mb-0 small">liqpay_receipt.php</p>
                            </div>
                            <a href="liqpay_receipt.php" target="_blank" class="btn btn-outline-success">Відкрити</a>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title mb-1">Форма завантаження Discounts</h5>
                                <p class="text-muted mb-0 small">upload_discounts.php</p>
                            </div>
                            <a href="upload_discounts.php" target="_blank" class="btn btn-outline-primary">Перейти</a>
                        </div>
                    </div>
                </div>
                <!-- Маркетплейси (Налаштування) -->
                <div class="col-md-12 mt-4">
                    <h2 class="mb-4">Налаштування маркетплейсів</h2>
                    <div class="card">
                        <div class="card-header bg-dark text-white"><i class="fas fa-cogs"></i> Виберіть, куди потрібно вивантажувати/оновлювати товари</div>
                        <div class="card-body">
                            <form id="settingsForm">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="setting_KASTA">
                                    <label class="form-check-label" for="setting_KASTA">Kasta (оновлення залишків і цін)</label>
                                </div>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="setting_INTERTOP">
                                    <label class="form-check-label" for="setting_INTERTOP">Intertop (оновлення залишків і цін)</label>
                                </div>
                                <hr>
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="setting_PRESTASHOP">
                                    <label class="form-check-label" for="setting_PRESTASHOP"><strong>PrestaShop (Глобальне увімкнення)</strong></label>
                                </div>
                                <div class="form-check form-switch mb-2 ms-4">
                                    <input class="form-check-input" type="checkbox" id="setting_PRESTASHOP_UPDATE_PRICE">
                                    <label class="form-check-label text-muted" for="setting_PRESTASHOP_UPDATE_PRICE">Оновлення цін</label>
                                </div>
                                <div class="form-check form-switch mb-4 ms-4">
                                    <input class="form-check-input" type="checkbox" id="setting_PRESTASHOP_IMPORT_PRODUCT">
                                    <label class="form-check-label text-muted" for="setting_PRESTASHOP_IMPORT_PRODUCT">Імпорт нових товарів</label>
                                </div>
                                <hr>
                                <div class="form-check form-switch mb-4">
                                    <input class="form-check-input" type="checkbox" id="setting_UPDATE_STOCK_PRICE_CHANGE_STATUS">
                                    <label class="form-check-label" for="setting_UPDATE_STOCK_PRICE_CHANGE_STATUS">Оновлювати статус при зміні цін/залишків (UPDATE_STOCK_PRICE_CHANGE_STATUS)</label>
                                </div>
                                <button type="button" class="btn btn-primary" onclick="saveSettings()"><i class="fas fa-save"></i> Зберегти налаштування</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- Log Viewer Modal -->
    <div class="modal fade" id="logModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logModalTitle">Перегляд логу</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="logModalContent" class="log-modal-content">Завантаження...</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Закрити</button>
                </div>
            </div>
        </div>
    </div>

    <!-- History Modal -->
    <div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="historyModalTitle">Історія запусків</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover table-striped mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>Дата та Час</th>
                                    <th>Статус</th>
                                    <th>Тривалість</th>
                                </tr>
                            </thead>
                            <tbody id="historyTableBody">
                                <!-- History loaded here -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Закрити</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Manual Refund Modal -->
    <div class="modal fade" id="manualRefundModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="manualRefundModalTitle">Ручне повернення</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="manualRefundModalBody">
                    <div class="text-center py-4 text-muted">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <div>Завантаження...</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a id="manualRefundOpenTabLink" href="#" target="_blank" class="btn btn-outline-secondary btn-sm me-auto">Відкрити в окремій вкладці</a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Закрити</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notifications -->
    <div class="toast-container">
        <div id="liveToast" class="toast align-items-center text-white bg-primary border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body" id="toastMessage">Повідомлення</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Application Logic -->
    <script>
        const API_URL = 'ajax_dashboard.php';
        let toastElList = [].slice.call(document.querySelectorAll('.toast'))
        let toastList = toastElList.map(function(toastEl) {
            return new bootstrap.Toast(toastEl)
        })

        function showToast(message, type = 'primary') {
            const toastEl = document.getElementById('liveToast');
            toastEl.className = `toast align-items-center text-white bg-${type} border-0`;
            document.getElementById('toastMessage').innerText = message;
            toastList[0].show();
        }

        // Navigation
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', function(e) {
                if (this.getAttribute('data-target')) {
                    e.preventDefault();
                    // Remove active class from all links
                    document.querySelectorAll('.nav-link').forEach(l => l.classList.remove('active'));
                    // Add active class to clicked link
                    this.classList.add('active');
                    
                    // Hide all sections
                    document.querySelectorAll('.content-section').forEach(s => s.classList.remove('active'));
                    // Show target section
                    document.getElementById(this.getAttribute('data-target')).classList.add('active');
                }
            });
        });

        // Logs Management
        async function loadLogs() {
            const tbody = document.getElementById('logsTableBody');
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></td></tr>';
            try {
                const res = await fetch(`${API_URL}?action=get_logs`);
                const data = await res.json();
                if (data.success) {
                    tbody.innerHTML = '';
                    if (data.logs.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">Логи відсутні</td></tr>';
                    } else {
                        data.logs.forEach(log => {
                            tbody.innerHTML += `
                                <tr>
                                    <td><i class="fas fa-file-alt text-secondary me-2"></i> ${log.name}</td>
                                    <td><span class="badge bg-light text-dark border">${log.size}</span></td>
                                    <td>${log.mtime}</td>
                                    <td class="text-end">
                                        <button class="btn btn-sm btn-info text-white me-1" onclick="viewLog('${log.name}')"><i class="fas fa-eye"></i></button>
                                        <button class="btn btn-sm btn-danger" onclick="clearLog('${log.name}')"><i class="fas fa-trash-alt"></i></button>
                                    </td>
                                </tr>
                            `;
                        });
                    }
                }
            } catch (err) {
                showToast('Помилка завантаження логів', 'danger');
            }
        }

        async function viewLog(fileName) {
            const modal = new bootstrap.Modal(document.getElementById('logModal'));
            document.getElementById('logModalTitle').innerText = fileName;
            const contentDiv = document.getElementById('logModalContent');
            contentDiv.innerHTML = '<div class="text-center my-4"><div class="spinner-border text-light" role="status"></div></div>';
            modal.show();

            try {
                const res = await fetch(`${API_URL}?action=read_log&file=${encodeURIComponent(fileName)}`);
                const data = await res.json();
                if (data.success) {
                    contentDiv.innerHTML = data.content || '<em>Файл порожній</em>';
                    // Scroll to bottom
                    setTimeout(() => {
                        contentDiv.scrollTop = contentDiv.scrollHeight;
                    }, 100);
                } else {
                    contentDiv.innerHTML = `<span class="text-danger">${data.message}</span>`;
                }
            } catch (err) {
                contentDiv.innerHTML = '<span class="text-danger">Помилка мережі при завантаженні логу.</span>';
            }
        }

        async function clearLog(fileName) {
            if (confirm(`Ви впевнені, що хочете очистити ${fileName}?`)) {
                try {
                    const res = await fetch(`${API_URL}?action=clear_log&file=${encodeURIComponent(fileName)}`);
                    const data = await res.json();
                    if (data.success) {
                        showToast(`Файл ${fileName} очищено`, 'success');
                        loadLogs();
                    } else {
                        showToast(data.message, 'danger');
                    }
                } catch (err) {
                    showToast('Помилка при очищенні логу', 'danger');
                }
            }
        }
        
        function loadSettings() {
            fetch(`${API_URL}?action=get_settings`)
                .then(r => r.json())
                .then(data => {
                    if (data.success && data.settings) {
                        for (const key in data.settings) {
                            const el = document.getElementById('setting_' + key);
                            if (el) el.checked = data.settings[key];
                        }
                    }
                });
        }
        
        async function saveSettings() {
            const keys = ['KASTA', 'INTERTOP', 'PRESTASHOP', 'PRESTASHOP_UPDATE_PRICE', 'PRESTASHOP_IMPORT_PRODUCT', 'UPDATE_STOCK_PRICE_CHANGE_STATUS'];
            let settings = {};
            keys.forEach(k => {
                const el = document.getElementById('setting_' + k);
                if (el) settings[k] = el.checked;
            });
            
            try {
                const res = await fetch(`${API_URL}?action=save_settings`, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({settings})
                });
                const data = await res.json();
                if (data.success) {
                    showToast('Налаштування успішно збережено!', 'success');
                } else {
                    showToast('Помилка: ' + data.message, 'danger');
                }
            } catch(e) {
                showToast('Помилка збереження', 'danger');
            }
        }

        // Refund History Management
        let currentRefundPage = 1;

        async function loadRefundHistory(page = 1) {
            currentRefundPage = page;
            const tbody = document.getElementById('refundsTableBody');
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><div class="small text-muted mt-2">Завантаження з бази даних...</div></td></tr>';
            
            const search = document.getElementById('refundSearchInput')?.value || '';
            const status = document.getElementById('refundStatusFilter')?.value || '';
            const systemType = document.getElementById('refundSystemFilter')?.value || 'all';
            const paymentSystem = document.getElementById('refundAccountFilter')?.value || 'all';
            const refundKey = document.getElementById('refundFopFilter')?.value || 'all';
            const dateFrom = document.getElementById('refundDateFrom')?.value || '';
            const dateTo = document.getElementById('refundDateTo')?.value || '';
            const amountMin = document.getElementById('refundAmountMin')?.value || '';
            const amountMax = document.getElementById('refundAmountMax')?.value || '';
            const errorReason = document.getElementById('refundErrorReasonFilter')?.value || 'all';
            const perPage = document.getElementById('refundPerPageSelect')?.value || '25';

            try {
                const params = new URLSearchParams({
                    action: 'get_refund_history',
                    page: page,
                    per_page: perPage,
                    search: search,
                    status: status,
                    system_type: systemType,
                    payment_system: paymentSystem,
                    refund_key: refundKey,
                    date_from: dateFrom,
                    date_to: dateTo,
                    amount_min: amountMin,
                    amount_max: amountMax,
                    error_reason: errorReason
                });

                const res = await fetch(`${API_URL}?${params.toString()}`);
                const data = await res.json();
                
                if (data.success) {
                    const accountSelect = document.getElementById('refundAccountFilter');
                    if (accountSelect && Array.isArray(data.available_systems)) {
                        const prevVal = accountSelect.value || 'all';
                        accountSelect.innerHTML = '<option value="all">Всі рахунки / ФОП</option>';
                        data.available_systems.forEach(sys => {
                            const opt = document.createElement('option');
                            opt.value = sys;
                            opt.textContent = sys;
                            if (sys === prevVal) opt.selected = true;
                            accountSelect.appendChild(opt);
                        });
                    }
                    tbody.innerHTML = '';
                    if (!data.history || data.history.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-inbox fa-2x mb-2 d-block"></i>Записів не знайдено</td></tr>';
                    } else {
                        const allowedRefundStatuses = Array.isArray(data.allowed_refund_statuses)
                            ? data.allowed_refund_statuses.map(Number)
                            : [];

                        const escapeHtml = (str) => String(str ?? '')
                            .replace(/&/g, '&amp;')
                            .replace(/</g, '&lt;')
                            .replace(/>/g, '&gt;')
                            .replace(/"/g, '&quot;');

                        const renderStatusPill = (cid, cname, prefix = '') => {
                            const hasId = cid !== null && cid !== undefined && cid !== '';
                            const numId = hasId ? Number(cid) : null;
                            const cleanName = (cname || '').trim();
                            if (numId === null && !cleanName) {
                                return '<span class="text-muted small">—</span>';
                            }
                            const label = cleanName
                                ? `${escapeHtml(cleanName)}${numId !== null ? ` <span class="text-muted">(#${numId})</span>` : ''}`
                                : `#${numId}`;
                            const isUnexpected = numId !== null && allowedRefundStatuses.length > 0 && !allowedRefundStatuses.includes(numId);
                            const prefixHtml = prefix ? `<span class="text-muted me-1">${prefix}</span>` : '';
                            if (isUnexpected) {
                                return `<span class="badge bg-warning bg-opacity-25 text-dark border border-warning text-wrap text-start" style="font-size: 0.74rem; line-height: 1.25;" title="Статус не входить до списку дозволених для автоповернення"><i class="fas fa-exclamation-triangle text-warning me-1"></i>${prefixHtml}${label}</span>`;
                            }
                            return `<span class="badge bg-light text-dark border text-wrap text-start" style="font-size: 0.74rem; line-height: 1.25;">${prefixHtml}${label}</span>`;
                        };

                        const buildCrmStatusBadge = (item) => {
                            const isNumericOrder = /^\d+$/.test(String(item.order_id || ''));
                            const cid = item.crm_status_id !== null && item.crm_status_id !== undefined ? Number(item.crm_status_id) : null;
                            const cname = (item.crm_status_name || '').trim();

                            const recordedHtml = (cid !== null || cname)
                                ? `<div class="mt-1" data-recorded-status="1" data-recorded-id="${cid ?? ''}" data-recorded-name="${escapeHtml(cname)}"><small class="text-muted" style="font-size: 0.68rem;">На момент повернення: ${escapeHtml(cname || ('#' + cid))}${cname && cid !== null ? ` (#${cid})` : ''}</small></div>`
                                : '';

                            if (!isNumericOrder) {
                                return (cid !== null || cname) ? renderStatusPill(cid, cname) : '<span class="text-muted small">—</span>';
                            }

                            return `
                                <div class="crm-current-status-cell" data-crm-current-status="${escapeHtml(String(item.order_id))}" data-recorded-id="${cid ?? ''}" data-recorded-name="${escapeHtml(cname)}">
                                    <span class="text-muted small"><span class="spinner-border spinner-border-sm me-1" style="width: 0.7rem; height: 0.7rem;"></span>Завантаження...</span>
                                </div>
                                ${recordedHtml}
                            `;
                        };
                        // Групуємо записи за order_id (зберігаючи порядок появи)
                        const orderGroups = [];
                        const groupMap = new Map();
                        data.history.forEach(item => {
                            if (!groupMap.has(item.order_id)) {
                                const group = { order_id: item.order_id, items: [] };
                                groupMap.set(item.order_id, group);
                                orderGroups.push(group);
                            }
                            groupMap.get(item.order_id).items.push(item);
                        });

                        const buildSystemBadge = (item) => {
                            let sysLower = (item.system || '').toLowerCase();
                            let sType = item.system_type || 'unknown';
                            if (sType === 'liqpay' || sysLower.includes('liqpay')) {
                                return `<span class="badge bg-light text-dark border"><i class="fas fa-credit-card text-success me-1"></i>LiqPay</span>`;
                            } else if (sType === 'privat_payparts' || sType === 'payparts' || sysLower.includes('частинами') || sysLower.includes('payparts')) {
                                return `<span class="badge bg-light text-dark border"><i class="fas fa-hand-holding-usd text-success me-1"></i>Оплата частинами</span>`;
                            } else if (sType === 'privatbank' || sysLower.includes('приват')) {
                                return `<span class="badge bg-light text-dark border"><i class="fas fa-university text-success me-1"></i>ПриватБанк</span>`;
                            } else if (sType === 'monobank' || sysLower.includes('моно') || sysLower.includes('monobank')) {
                                return `<span class="badge bg-light text-dark border"><i class="fas fa-university text-dark me-1"></i>Monobank</span>`;
                            }
                            return `<span class="badge bg-light text-muted border"><i class="fas fa-question-circle me-1"></i>Невідомо</span>`;
                        };

                        const buildFopCell = (item) => {
                            const sys = (item.system || '').trim();
                            const generic = ['Невідомо', 'LiqPay', 'ПриватБанк', 'Monobank', 'Оплата частинами (Приват)'];
                            if (!sys || generic.includes(sys)) {
                                return '<span class="text-muted small">—</span>';
                            }
                            return `<span class="small fw-medium text-dark"><i class="fas fa-briefcase text-primary me-1"></i>${sys}</span>`;
                        };

                        const buildStatusBadge = (item) => {
                            const status = item.status || 'INFO';
                            const msg = (item.latest_msg || '').toLowerCase();
                            const sType = item.system_type || 'unknown';

                            let mainBadge = `<span class="badge bg-secondary">${status}</span>`;
                            if (status === 'SUCCESS') mainBadge = '<span class="badge bg-success">Успішно</span>';
                            else if (status === 'ERROR') mainBadge = '<span class="badge bg-danger">Помилка</span>';
                            else if (status === 'INFO') mainBadge = '<span class="badge bg-info text-dark">Інфо</span>';
                            else if (status === 'WARNING') mainBadge = '<span class="badge bg-warning text-dark">Увага</span>';

                            let subBadge = '';
                            if (sType === 'privatbank') {
                                if (msg.includes('підтверджено у виписці') || msg.includes('проведено у виписці')) {
                                    subBadge = '<div class="mt-1"><span class="badge bg-success bg-opacity-10 text-success border border-success-subtle" style="font-size: 0.7rem;">✓ Проведено в банку</span></div>';
                                } else if (status === 'SUCCESS' && (msg.includes('успішно створено') || msg.includes('запит відправлено'))) {
                                    subBadge = '<div class="mt-1"><span class="badge bg-warning bg-opacity-10 text-dark border border-warning-subtle" style="font-size: 0.7rem;">⏳ Створено (не перевірено)</span></div>';
                                }
                            } else if (sType === 'liqpay') {
                                if (status === 'SUCCESS' && (msg.includes('успішне') || msg.includes('reversed') || msg.includes('вже успішно проведено'))) {
                                    subBadge = '<div class="mt-1"><span class="badge bg-success bg-opacity-10 text-success border border-success-subtle" style="font-size: 0.7rem;">✓ Кошти повернено</span></div>';
                                } else if (msg.includes('wait_accept') || msg.includes('processing')) {
                                    subBadge = '<div class="mt-1"><span class="badge bg-warning bg-opacity-10 text-dark border border-warning-subtle" style="font-size: 0.7rem;">⏳ В обробці LiqPay</span></div>';
                                }
                            } else if (sType === 'monobank') {
                                if (status === 'SUCCESS' && msg.includes('processing')) {
                                    subBadge = '<div class="mt-1"><span class="badge bg-warning bg-opacity-10 text-dark border border-warning-subtle" style="font-size: 0.7rem;">⏳ В обробці Monobank</span></div>';
                                }
                            }

                            return mainBadge + subBadge;
                        };

                        orderGroups.forEach((group, groupIdx) => {
                            const isMulti = group.items.length > 1;
                            const totalAmount = group.items.reduce((acc, it) => acc + (it.amount ? Number(it.amount) : 0), 0);

                            group.items.forEach((item, idx) => {
                                const isFirstInGroup = idx === 0;
                                const isLastInGroup = idx === group.items.length - 1;
                                const statusBadge = buildStatusBadge(item);
                                const systemBadge = buildSystemBadge(item);
                                const sysLower = (item.system || '').toLowerCase();
                                const sType = item.system_type || 'unknown';

                                // Прибираємо зайві дублікати префіксів типу "SUCCESS [ФОП 1]: "
                                const cleanLatestMsg = (item.latest_msg || '')
                                    .replace(/^(?:SUCCESS|ERROR|WARNING|INFO)\s*(?:\[ФОП\s*\d+\])?:?\s*/i, '');

                                // Generate detailed logs HTML
                                let detailsHtml = (item.messages || []).map(msg => {
                                    let badge = msg.status;
                                    if (msg.status === 'SUCCESS') badge = '<span class="badge bg-success" style="width: 60px; display: inline-block; text-align: center;">SUCCESS</span>';
                                    else if (msg.status === 'ERROR') badge = '<span class="badge bg-danger" style="width: 60px; display: inline-block; text-align: center;">ERROR</span>';
                                    else if (msg.status === 'WARNING') badge = '<span class="badge bg-warning text-dark" style="width: 60px; display: inline-block; text-align: center;">WARN</span>';
                                    else badge = '<span class="badge bg-info text-dark" style="width: 60px; display: inline-block; text-align: center;">INFO</span>';
                                    const msgCrmBadge = (msg.crm_status_name || msg.crm_status_id)
                                        ? ` <span class="badge bg-light text-dark border" style="font-size: 0.68rem;">${escapeHtml(msg.crm_status_name || '')}${msg.crm_status_id ? ` #${msg.crm_status_id}` : ''}</span>`
                                        : '';
                                    return `<div class="mb-1"><small class="text-muted" style="font-family: monospace;">[${msg.date}]</small> ${badge}${msgCrmBadge} <small class="text-break">${msg.text}</small></div>`;
                                }).join('');

                                const detailsId = 'details_' + (item.id ? item.id : (item.order_id + '_' + (item.refund_key || 'DEFAULT')).toString().replace(/[^a-zA-Z0-9_\-]/g, '_'));
                                const fopTag = (item.refund_key && /^ФОП\s*\d+$/i.test(item.refund_key))
                                    ? `<span class="badge bg-secondary bg-opacity-10 text-secondary border me-1" style="font-size: 0.72rem;">${item.refund_key}</span>`
                                    : '';

                                let orderCellHtml = '';
                                if (isFirstInGroup) {
                                    const linkHtml = item.order_id !== 'UNKNOWN' && item.order_id !== 'SYSTEM'
                                        ? `<a href="https://twice1.keycrm.app/app/orders/view/${item.order_id}" target="_blank" class="text-decoration-none fw-bold">#${item.order_id} <i class="fas fa-external-link-alt small"></i></a>`
                                        : `<strong>#${item.order_id}</strong>`;
                                    const totalSub = (isMulti && totalAmount > 0)
                                        ? `<div class="text-muted mt-1" style="font-size: 0.75rem;">Разом: <strong>${totalAmount.toLocaleString('uk-UA')} грн</strong></div>`
                                        : '';
                                    orderCellHtml = `${linkHtml}${totalSub}`;
                                }

                                const amountText = (item.amount !== null && item.amount !== undefined && item.amount > 0)
                                    ? `<span class="fw-semibold text-nowrap">${Number(item.amount).toLocaleString('uk-UA')} грн</span>`
                                    : '<span class="text-muted">—</span>';

                                const rowStyles = [];
                                if (isMulti) {
                                    rowStyles.push('border-left: 3px solid #0d6efd');
                                }
                                if (isFirstInGroup && groupIdx > 0) {
                                    rowStyles.push('border-top: 2px solid #dee2e6');
                                } else if (!isFirstInGroup) {
                                    rowStyles.push('border-top: 1px dashed #e9ecef');
                                }

                                const orderCellStyle = !isFirstInGroup ? 'style="border-top-color: transparent;"' : '';

                                tbody.innerHTML += `
                                    <tr style="${rowStyles.join('; ')}">
                                        <td class="text-nowrap small text-muted">${item.date}</td>
                                        <td ${orderCellStyle}>${orderCellHtml}</td>
                                        <td>${buildCrmStatusBadge(item)}</td>
                                        <td><div class="d-flex align-items-center flex-wrap gap-1">${fopTag}${systemBadge}</div></td>
                                        <td>${buildFopCell(item)}</td>
                                        <td>${amountText}</td>
                                        <td>${statusBadge}</td>
                                        <td class="text-break small">${cleanLatestMsg}</td>
                                        <td class="text-nowrap text-end">
                                            <button class="btn btn-sm btn-outline-secondary py-0 px-2" type="button" data-bs-toggle="collapse" data-bs-target="#${detailsId}" title="Показати всю історію" style="font-size: 0.8rem;">
                                                <i class="fas fa-list"></i> Деталі
                                            </button>
                                            ${(isFirstInGroup || item.status === 'ERROR') && item.order_id !== 'UNKNOWN' && item.order_id !== 'SYSTEM' ? `
                                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 ms-1" title="Запустити вручну" style="font-size: 0.8rem;" onclick='openManualRefundModal(${JSON.stringify(String(item.order_id))})'>
                                                    <i class="fas fa-redo"></i>
                                                </button>
                                            ` : ''}
                                            ${(sType === 'liqpay' || sysLower.includes('liqpay')) ? `
                                                <a href="liqpay_receipt.php?order_id=${item.order_id}" target="_blank" class="btn btn-sm btn-outline-success py-0 px-2 ms-1" style="font-size: 0.8rem;" title="Ручна відправка / перегляд квитанції LiqPay">
                                                    <i class="fas fa-receipt"></i>
                                                </a>
                                            ` : ''}
                                            ${(sType === 'privatbank' && item.order_id !== 'UNKNOWN' && item.order_id !== 'SYSTEM') ? `
                                                <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 ms-1" style="font-size: 0.8rem;" title="Перевірити статус у виписці ПриватБанку" onclick='checkPrivatRefundStatus(${JSON.stringify(item.order_id)}, ${JSON.stringify(item.system || "")}, ${JSON.stringify(item.refund_key || "DEFAULT")}, ${item.amount !== null && item.amount !== undefined ? Number(item.amount) : "null"}, this)'>
                                                    <i class="fas fa-search-dollar"></i>
                                                </button>
                                                <a href="privat_receipt.php?order_id=${encodeURIComponent(item.order_id)}&fop=${encodeURIComponent(item.system || '')}&refund_key=${encodeURIComponent(item.refund_key || 'DEFAULT')}&amount=${item.amount !== null && item.amount !== undefined ? Number(item.amount) : ''}" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-2 ms-1" style="font-size: 0.8rem;" title="Квитанція ПриватБанку (друк / PDF)">
                                                    <i class="fas fa-receipt"></i>
                                                </a>
                                            ` : ''}
                                        </td>
                                    </tr>
                                    <tr class="collapse" id="${detailsId}">
                                        <td colspan="9" class="bg-light p-3 border-bottom">
                                            <div class="mb-2"><strong>Усі логи по замовленню #${item.order_id}${item.refund_key && item.refund_key !== 'DEFAULT' ? ' (' + item.refund_key + ')' : ''} (${(item.messages || []).length} записів):</strong></div>
                                            ${detailsHtml || '<div class="text-muted small">Немає додаткових деталей</div>'}
                                        </td>
                                    </tr>
                                `;
                            });
                        });
                        // Асинхронно підвантажуємо поточний статус замовлень прямо з KeyCRM
                        const numericIds = [...new Set(
                            data.history
                                .map(it => String(it.order_id || ''))
                                .filter(id => /^\d+$/.test(id))
                        )];
                        if (numericIds.length > 0) {
                            loadCurrentCrmStatuses(numericIds, allowedRefundStatuses);
                        }
                    }
                    renderRefundPagination(data.pagination);
                } else {
                    showToast('Помилка: ' + (data.message || 'Не вдалося завантажити історію'), 'danger');
                }
            } catch (err) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Помилка завантаження даних</td></tr>';
                showToast('Помилка завантаження історії повернень', 'danger');
            }
        }

        async function loadCurrentCrmStatuses(orderIds, allowedRefundStatuses = []) {
            if (!Array.isArray(orderIds) || orderIds.length === 0) return;

            const escapeHtmlLocal = (str) => String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            try {
                const params = new URLSearchParams({
                    action: 'get_current_crm_statuses',
                    order_ids: orderIds.join(',')
                });
                const res = await fetch(`${API_URL}?${params.toString()}`);
                const data = await res.json();
                if (!data.success || !data.statuses) return;

                orderIds.forEach(oid => {
                    const st = data.statuses[String(oid)];
                    const cells = document.querySelectorAll(`[data-crm-current-status="${CSS.escape(String(oid))}"]`);
                    cells.forEach(cell => {
                        const recId = cell.getAttribute('data-recorded-id') || '';
                        const recEl = cell.parentElement?.querySelector('[data-recorded-status="1"]');

                        if (!st || (st.id === null && !st.name)) {
                            cell.innerHTML = '<span class="text-muted small">—</span>';
                            return;
                        }

                        const numId = st.id !== null && st.id !== undefined ? Number(st.id) : null;
                        const cleanName = (st.name || '').trim();
                        const label = cleanName
                            ? `${escapeHtmlLocal(cleanName)}${numId !== null ? ` <span class="text-muted">(#${numId})</span>` : ''}`
                            : `#${numId}`;
                        const isUnexpected = numId !== null && allowedRefundStatuses.length > 0 && !allowedRefundStatuses.includes(numId);

                        if (isUnexpected) {
                            cell.innerHTML = `<span class="badge bg-warning bg-opacity-25 text-dark border border-warning text-wrap text-start" style="font-size: 0.74rem; line-height: 1.25;" title="Поточний статус у KeyCRM не входить до списку дозволених для автоповернення"><i class="fas fa-exclamation-triangle text-warning me-1"></i>${label}</span>`;
                        } else {
                            cell.innerHTML = `<span class="badge bg-light text-dark border text-wrap text-start" style="font-size: 0.74rem; line-height: 1.25;" title="Поточний статус у KeyCRM">${label}</span>`;
                        }

                        // Якщо збережений статус на момент повернення збігається з поточним — не дублюємо його
                        if (recEl && recId !== '' && numId !== null && Number(recId) === numId) {
                            recEl.remove();
                        }
                    });
                });
            } catch (err) {
                orderIds.forEach(oid => {
                    document.querySelectorAll(`[data-crm-current-status="${CSS.escape(String(oid))}"]`).forEach(cell => {
                        cell.innerHTML = '<span class="text-muted small" title="Не вдалося отримати статус з KeyCRM">—</span>';
                    });
                });
            }
        }

        function renderRefundPagination(p) {
            const info = document.getElementById('refundPaginationInfo');
            const nav = document.getElementById('refundPaginationNav');
            if (!info || !nav || !p) return;

            const from = p.total_records > 0 ? (p.current_page - 1) * p.per_page + 1 : 0;
            const to = Math.min(p.current_page * p.per_page, p.total_records);
            info.innerHTML = `Показано <strong>${from}–${to}</strong> із <strong>${p.total_records}</strong> замовлень &bull; Сторінка ${p.current_page} із ${p.total_pages}`;

            nav.innerHTML = '';
            if (p.total_pages <= 1) return;

            // First & Previous
            nav.innerHTML += `
                <li class="page-item ${p.current_page === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="loadRefundHistory(1); return false;" title="Перша сторінка">«</a>
                </li>
                <li class="page-item ${p.current_page === 1 ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="loadRefundHistory(${p.current_page - 1}); return false;" title="Попередня">‹</a>
                </li>
            `;

            // Window of numeric page buttons
            const delta = 2;
            const start = Math.max(1, p.current_page - delta);
            const end = Math.min(p.total_pages, p.current_page + delta);

            if (start > 1) {
                nav.innerHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadRefundHistory(1); return false;">1</a></li>`;
                if (start > 2) nav.innerHTML += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
            }

            for (let i = start; i <= end; i++) {
                nav.innerHTML += `
                    <li class="page-item ${i === p.current_page ? 'active' : ''}">
                        <a class="page-link" href="#" onclick="loadRefundHistory(${i}); return false;">${i}</a>
                    </li>
                `;
            }

            if (end < p.total_pages) {
                if (end < p.total_pages - 1) nav.innerHTML += `<li class="page-item disabled"><span class="page-link">…</span></li>`;
                nav.innerHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadRefundHistory(${p.total_pages}); return false;">${p.total_pages}</a></li>`;
            }

            // Next & Last
            nav.innerHTML += `
                <li class="page-item ${p.current_page === p.total_pages ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="loadRefundHistory(${p.current_page + 1}); return false;" title="Наступна">›</a>
                </li>
                <li class="page-item ${p.current_page === p.total_pages ? 'disabled' : ''}">
                    <a class="page-link" href="#" onclick="loadRefundHistory(${p.total_pages}); return false;" title="Остання сторінка">»</a>
                </li>
            `;
        }

        async function openManualRefundModal(orderId) {
            const modalEl = document.getElementById('manualRefundModal');
            const titleEl = document.getElementById('manualRefundModalTitle');
            const bodyEl = document.getElementById('manualRefundModalBody');
            const tabLinkEl = document.getElementById('manualRefundOpenTabLink');

            if (titleEl) {
                titleEl.innerHTML = `Ручне повернення <a href="https://twice1.keycrm.app/app/orders/view/${encodeURIComponent(orderId)}" target="_blank" class="text-decoration-none">#${orderId}</a>`;
            }
            if (tabLinkEl) {
                tabLinkEl.href = `manual_refund.php?order_id=${encodeURIComponent(orderId)}`;
            }
            if (bodyEl) {
                bodyEl.innerHTML = `
                    <div class="text-center py-4 text-muted">
                        <div class="spinner-border text-primary mb-2" role="status"></div>
                        <div>Виконується повернення для замовлення #${orderId}...</div>
                    </div>
                `;
            }

            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            modal.show();

            try {
                const res = await fetch(`manual_refund.php?order_id=${encodeURIComponent(orderId)}&modal=1`);
                const html = await res.text();
                if (bodyEl) {
                    bodyEl.innerHTML = html;
                }
                if (typeof loadRefundHistory === 'function') {
                    loadRefundHistory(typeof refundCurrentPage !== 'undefined' ? refundCurrentPage : 1);
                }
            } catch (err) {
                if (bodyEl) {
                    bodyEl.innerHTML = `<div class="alert alert-danger mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Помилка запиту: ${err.message}</div>`;
                }
            }
        }

        async function checkPrivatRefundStatus(orderId, paymentSystem, refundKey, amount, btn) {
            const origHtml = btn ? btn.innerHTML : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }
            try {
                const params = new URLSearchParams({
                    action: 'check_privat_status',
                    order_id: orderId,
                    payment_system: paymentSystem,
                    refund_key: refundKey,
                    amount: amount ?? ''
                });
                const res = await fetch(`${API_URL}?${params.toString()}`);
                const data = await res.json();
                if (data.success && data.found) {
                    showToast(data.message, 'success');
                    const row = btn ? btn.closest('tr') : null;
                    if (row && row.children.length >= 8) {
                        row.children[5].innerHTML = '<span class="badge bg-success">Успішно</span><div class="mt-1"><span class="badge bg-success bg-opacity-10 text-success border border-success-subtle" style="font-size: 0.7rem;">✓ Проведено в банку</span></div>';
                        if (data.transaction) {
                            row.children[6].innerHTML = `Підтверджено у виписці ПриватБанку. Ref: ${data.transaction.ref}, сума: ${data.transaction.sum}, дата: ${data.transaction.date}`;
                        }
                    }
                } else if (data.success) {
                    showToast(data.message, 'warning');
                } else {
                    showToast('Помилка перевірки: ' + (data.message || 'Невідома помилка'), 'danger');
                }
            } catch (e) {
                showToast('Помилка мережі при перевірці виписки ПриватБанку', 'danger');
            } finally {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                }
            }
        }

        async function syncRefundHistory() {
            showToast('Синхронізація з refund.log...', 'info');
            try {
                const res = await fetch(`${API_URL}?action=sync_refund_history`);
                const data = await res.json();
                if (data.success) {
                    showToast(`Синхронізацію завершено! Додано нових записів: ${data.imported}`, 'success');
                    loadRefundHistory(1);
                } else {
                    showToast('Помилка синхронізації', 'danger');
                }
            } catch(e) {
                showToast('Помилка мережі при синхронізації', 'danger');
            }
        }

        // Event listeners for filters
        document.addEventListener('DOMContentLoaded', () => {
            const searchInput = document.getElementById('refundSearchInput');
            if (searchInput) {
                let searchTimeout = null;
                searchInput.addEventListener('input', () => {
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(() => loadRefundHistory(1), 400);
                });
                searchInput.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter') {
                        clearTimeout(searchTimeout);
                        loadRefundHistory(1);
                    }
                });
            }

            document.getElementById('refundStatusFilter')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundSystemFilter')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundAccountFilter')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundFopFilter')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundDateFrom')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundDateTo')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundErrorReasonFilter')?.addEventListener('change', () => loadRefundHistory(1));
            document.getElementById('refundPerPageSelect')?.addEventListener('change', () => loadRefundHistory(1));

            ['refundAmountMin', 'refundAmountMax'].forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    let t = null;
                    el.addEventListener('input', () => {
                        clearTimeout(t);
                        t = setTimeout(() => loadRefundHistory(1), 400);
                    });
                }
            });
        });

        function resetRefundFilters() {
            const defaults = {
                refundSearchInput: '',
                refundStatusFilter: '',
                refundSystemFilter: 'all',
                refundAccountFilter: 'all',
                refundFopFilter: 'all',
                refundDateFrom: '',
                refundDateTo: '',
                refundAmountMin: '',
                refundAmountMax: '',
                refundErrorReasonFilter: 'all'
            };
            Object.entries(defaults).forEach(([id, val]) => {
                const el = document.getElementById(id);
                if (el) el.value = val;
            });
            loadRefundHistory(1);
        }

        // Uploads Management
        let currentUploadDir = '';
        
        async function loadUploads(dir = null) {
            if (dir !== null) currentUploadDir = dir;
            
            const pathText = currentUploadDir ? '/' + currentUploadDir : 'Коренева папка';
            document.getElementById('currentUploadPathText').innerText = `Шлях: ${pathText}`;
            
            const tbody = document.getElementById('uploadsTableBody');
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></td></tr>';
            try {
                const res = await fetch(`${API_URL}?action=get_uploads&dir=${encodeURIComponent(currentUploadDir)}`);
                const data = await res.json();
                if (data.success) {
                    tbody.innerHTML = '';
                    if (data.items.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-3 text-muted">Папка порожня</td></tr>';
                    } else {
                        data.items.forEach(item => {
                            if (item.type === 'folder') {
                                let folderName = item.name;
                                if (folderName === '..') folderName = '⬆️ Вгору (Попередня папка)';
                                
                                tbody.innerHTML += `
                                    <tr class="cursor-pointer" onclick="loadUploads('${item.path}')">
                                        <td><i class="fas fa-folder text-warning me-2"></i> <strong>${folderName}</strong></td>
                                        <td class="text-muted small"></td>
                                        <td><span class="badge bg-light text-dark border">-</span></td>
                                        <td>${item.mtime}</td>
                                        <td class="text-end">
                                            <button class="btn btn-sm btn-outline-secondary" onclick="event.stopPropagation(); loadUploads('${item.path}')">Відкрити</button>
                                        </td>
                                    </tr>
                                `;
                            } else {
                                const ext = item.name.split('.').pop().toLowerCase();
                                let icon = 'fa-file';
                                if (ext === 'xlsx' || ext === 'csv') icon = 'fa-file-excel text-success';
                                if (ext === 'json') icon = 'fa-file-code text-warning';
                                
                                tbody.innerHTML += `
                                    <tr>
                                        <td><i class="fas ${icon} me-2"></i> ${item.name}</td>
                                        <td class="text-muted small">${item.path}</td>
                                        <td><span class="badge bg-light text-dark border">${item.size}</span></td>
                                        <td>${item.mtime}</td>
                                        <td class="text-end">
                                            <a href="${item.path}" download class="btn btn-sm btn-primary me-1"><i class="fas fa-download"></i></a>
                                            <button class="btn btn-sm btn-danger" onclick="deleteUpload('${item.path}')"><i class="fas fa-trash-alt"></i></button>
                                        </td>
                                    </tr>
                                `;
                            }
                        });
                    }
                }
            } catch (err) {
                showToast('Помилка завантаження файлів', 'danger');
            }
        }

        async function deleteUpload(path) {
            if (confirm(`Видалити файл ${path}? Це незворотня дія.`)) {
                try {
                    const res = await fetch(`${API_URL}?action=delete_upload&path=${encodeURIComponent(path)}`);
                    const data = await res.json();
                    if (data.success) {
                        showToast(`Файл успішно видалено`, 'success');
                        loadUploads(currentUploadDir);
                    } else {
                        showToast(data.message, 'danger');
                    }
                } catch (err) {
                    showToast('Помилка видалення файлу', 'danger');
                }
            }
        }

        // Scripts Management
        let progressInterval = null;
        let timerInterval = null;
        let currentAbortController = null;
        let globalScriptHistory = [];

        async function updateLastRunDates() {
            try {
                const res = await fetch(`${API_URL}?action=get_script_history`);
                const data = await res.json();
                if (data.success) {
                    globalScriptHistory = data.history;
                    
                    // Group by script to find the latest run
                    const latestRuns = {};
                    globalScriptHistory.forEach(log => {
                        if (!latestRuns[log.script]) {
                            latestRuns[log.script] = log;
                        }
                    });
                    
                    // Update DOM
                    document.querySelectorAll('.last-run-date').forEach(el => {
                        const scriptName = el.getAttribute('data-script');
                        if (latestRuns[scriptName]) {
                            const log = latestRuns[scriptName];
                            let statusIcon = '';
                            if (log.status === 'success') statusIcon = '<i class="fas fa-check-circle text-success"></i>';
                            else if (log.status === 'error') statusIcon = '<i class="fas fa-times-circle text-danger"></i>';
                            else if (log.status === 'aborted') statusIcon = '<i class="fas fa-ban text-warning"></i>';
                            
                            el.innerHTML = `Останній запуск: ${log.date} ${statusIcon}`;
                        } else {
                            el.innerHTML = 'Останній запуск: Ніколи';
                        }
                    });
                }
            } catch(e) {
                console.error("Помилка завантаження історії", e);
            }
        }
        
        // Initial load
        updateLastRunDates();

        function viewHistory(scriptName) {
            const modal = new bootstrap.Modal(document.getElementById('historyModal'));
            document.getElementById('historyModalTitle').innerText = `Історія запусків: ${scriptName}`;
            const tbody = document.getElementById('historyTableBody');
            
            const logs = globalScriptHistory.filter(l => l.script === scriptName);
            
            tbody.innerHTML = '';
            if (logs.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center py-3 text-muted">Історія порожня</td></tr>';
            } else {
                logs.forEach(log => {
                    let statusBadge = '';
                    if (log.status === 'success') statusBadge = '<span class="badge bg-success">Успішно</span>';
                    else if (log.status === 'error') statusBadge = '<span class="badge bg-danger">Помилка</span>';
                    else if (log.status === 'aborted') statusBadge = '<span class="badge bg-warning text-dark">Зупинено</span>';
                    
                    const m = Math.floor(log.duration / 60).toString().padStart(2, '0');
                    const s = (log.duration % 60).toString().padStart(2, '0');
                    const durStr = log.duration > 0 ? `${m}:${s}` : '-';
                    
                    tbody.innerHTML += `
                        <tr>
                            <td>${log.date}</td>
                            <td>${statusBadge}</td>
                            <td>${durStr}</td>
                        </tr>
                    `;
                });
            }
            modal.show();
        }

        async function stopScript() {
            if (!confirm('Ви впевнені, що хочете перервати виконання?')) return;
            
            if (currentAbortController) {
                currentAbortController.abort();
            }
            
            try {
                await fetch(`${API_URL}?action=set_stop_flag`);
                showToast('Надіслано команду на зупинку...', 'warning');
            } catch(e) {}
        }

        async function runScript(scriptName, btnElement) {
            if (confirm(`Ви впевнені, що хочете запустити скрипт ${scriptName}?`)) {
                
                await fetch(`${API_URL}?action=clear_stop_flag`);
                
                const originalHtml = btnElement.innerHTML;
                let seconds = 0;
                let currentProgressText = '';
                let currentBaseText = '';
                btnElement.disabled = true;
                
                const stopBtn = btnElement.parentElement.querySelector('.stop-script-btn');
                if (stopBtn) stopBtn.style.display = 'inline-block';
                
                document.querySelectorAll('.run-script-btn').forEach(b => {
                    if (b !== btnElement) b.disabled = true;
                });
                
                const outputCard = document.getElementById('scriptOutputCard');
                const outputEl = document.getElementById('scriptOutput');
                outputCard.style.display = 'block';
                
                outputEl.innerHTML = `
                    <div class="progress mb-3" style="height: 15px;">
                        <div id="scriptProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
                    </div>
                    <div id="scriptStages" class="mb-3" style="min-height: 50px; max-height: 250px; overflow-y: auto; font-family: monospace;">
                        <div class="text-info mb-2"><i class="fas fa-spinner fa-spin me-2"></i>Запуск ${scriptName}... Очікуйте...</div>
                    </div>
                    <div id="scriptFinalOutput" class="mt-3 text-muted" style="border-top: 1px dashed #555; padding-top: 10px; display: none;"></div>
                `;
                outputCard.scrollIntoView({ behavior: 'smooth' });

                const stagesDiv = document.getElementById('scriptStages');
                const progressBar = document.getElementById('scriptProgressBar');
                const finalOutput = document.getElementById('scriptFinalOutput');

                timerInterval = setInterval(() => {
                    seconds++;
                    const m = Math.floor(seconds / 60).toString().padStart(2, '0');
                    const s = (seconds % 60).toString().padStart(2, '0');
                    const timeStr = `${m}:${s}`;
                    
                    fetch('ajax_get_progress.php')
                        .then(res => res.json())
                        .then(data => {
                            let pctStr = '';
                            if (data.percent > 0) {
                                pctStr = ` ${data.percent}%`;
                                progressBar.style.width = data.percent + '%';
                                
                                if (data.text && data.text !== currentProgressText) {
                                    currentProgressText = data.text;
                                    const time = new Date().toLocaleTimeString('uk-UA');
                                    const baseText = data.text.replace(/[0-9]+/g, '');
                                    
                                    if (baseText === currentBaseText && stagesDiv.lastElementChild) {
                                        // Update the existing last element
                                        stagesDiv.lastElementChild.innerHTML = `<span class="text-secondary">[${time}]</span> <span class="text-light">${data.text}</span> <span class="badge bg-secondary ms-1">${data.percent}%</span>`;
                                    } else {
                                        // Append a new element
                                        currentBaseText = baseText;
                                        stagesDiv.innerHTML += `<div><span class="text-secondary">[${time}]</span> <span class="text-light">${data.text}</span> <span class="badge bg-secondary ms-1">${data.percent}%</span></div>`;
                                        stagesDiv.scrollTop = stagesDiv.scrollHeight;
                                    }
                                }
                            }
                            btnElement.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ${timeStr}${pctStr}`;
                        }).catch(e => {
                            btnElement.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ${timeStr}`;
                        });
                }, 1000);

                currentAbortController = new AbortController();
                const signal = currentAbortController.signal;

                try {
                    const res = await fetch(`${API_URL}?action=run_script&script=${encodeURIComponent(scriptName)}`, { signal });
                    const data = await res.json();
                    
                    clearInterval(timerInterval);
                    progressBar.classList.remove('progress-bar-animated');
                    progressBar.style.width = '100%';
                    progressBar.classList.add('bg-success');
                    
                    if (data.success) {
                        finalOutput.style.display = 'block';
                        finalOutput.innerHTML = `<strong class="text-success">Скрипт завершив роботу.</strong><br>${data.output || 'Виводу немає.'}`;
                        showToast(`Скрипт ${scriptName} завершив роботу`, 'success');
                    } else {
                        finalOutput.style.display = 'block';
                        finalOutput.innerHTML = `<strong class="text-danger">Помилка:</strong><br>${data.message}`;
                        showToast(data.message, 'danger');
                    }
                } catch (err) {
                    clearInterval(timerInterval);
                    progressBar.classList.remove('progress-bar-animated');
                    finalOutput.style.display = 'block';
                    if (err.name === 'AbortError') {
                        finalOutput.innerHTML = `<strong class="text-warning">Скрипт перервано користувачем.</strong>`;
                        progressBar.classList.add('bg-warning');
                        showToast('Виконання зупинено', 'warning');
                    } else {
                        finalOutput.innerHTML = `<span class="text-danger">Помилка мережі або таймаут виконання.</span>`;
                        progressBar.classList.add('bg-danger');
                        showToast('Сталася помилка при запиті', 'danger');
                    }
                } finally {
                    currentAbortController = null;
                    if (stopBtn) stopBtn.style.display = 'none';
                    document.querySelectorAll('.run-script-btn').forEach(b => b.disabled = false);
                    btnElement.innerHTML = originalHtml;
                    updateLastRunDates(); // Refresh history
                }
            }
        }
    </script>
</body>
</html>

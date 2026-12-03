<?php
//==================================================================================================
// IMS2 - SERVER API
// Action-based API for IMS database operations
// =================================================================================================

error_reporting(E_ALL ^ E_DEPRECATED);
ini_set('display_errors', 0);
ini_set("log_errors", 1);
// logs/ внутри веб-корня, но закрыт от HTTP через router.php (см. LOG_DIR
// в services/Logger.php) — раньше лежал прямо в document root БЕЗ router'а
// и отдавался по HTTP без авторизации всем подряд (username из AUTH SUCCESS).
ini_set("error_log", __DIR__ . "/logs/php-error.log");

date_default_timezone_set('UTC');

// Load database service (выделенный сервис для БД)
require_once 'services/DBConnection.php';

// Load database functions (SQL queries)
require_once 'database.php';

// Headers
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
// CORS-заголовков нет намеренно: приложение и API на одном origin. Раньше стояло «*» — любой сайт мог
// слать запросы от имени браузера пользователя (аудит A2-04).

// API принимает только POST: GET исполнял бы любое действие по ссылке, токен оседал бы в истории
// браузера и логах (аудит A2-08)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}

//==================================================================================================
// Database connection - Выделенный сервис DBConnection
//==================================================================================================

try {
    $db_service = DBConnection::getInstance();
    $conn = $db_service->connect();
} catch (Exception $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    tc_return(['success' => false, 'error' => 'Database connection failed']);
}

//==================================================================================================
// Helper functions
//==================================================================================================

/**
 * Return JSON response
 */
function tc_return($data) {
    log_action_end($data);
    echo json_encode($data);
    exit;
}

//==================================================================================================
// Журнал действий оператора (logs/action-N.log) + ошибок кода (logs/error-N.log)
//
// Фоновый, всегда включён (см. обсуждение — раньше был отдельный "режим записи",
// теперь пишем каждый вызов через единственную общую точку возврата tc_return()
// вместо правки ~180 отдельных case). Текстовые файлы (JSON-строка на запись), не
// таблицы БД — не зависит от состояния подключения к БД (сама ошибка иногда в нём)
// и читается обычным tail/grep без отдельного клиента.
// action-log — цепочка действий для разбора ошибок ЛОГИКИ ("сработало неправильно",
// но не упало). error-log — ошибки КОДА (PHP exceptions/fatals/warnings +
// необработанные JS-ошибки через log_client_error).
//
// Ротация — файл называется по числу месяца (1..31, см. services/Logger.php),
// старое содержимое затирается через месяц. Без отдельного cron/удаления —
// диск ограничен сам по себе (максимум 31 файл на каждый из логов).
//==================================================================================================

require_once __DIR__ . '/services/Logger.php'; // log_write() — общий и для отчётов в reports/

$GLOBALS['__req_start'] = microtime(true);

function log_action_end($data) {
    global $action, $input;
    if (empty($action)) return; // до парсинга action
    $duration = (int)round((microtime(true) - ($GLOBALS['__req_start'] ?? microtime(true))) * 1000);
    $params = $input;
    unset($params['password'], $params['token'], $params['action']);
    // Пароль/хеш, пришедший данными справочника (Tools → Users), в журнал не пишем
    if (isset($params['data']) && is_array($params['data']) && isset($params['data']['pr_p'])) {
        $params['data']['pr_p'] = '***';
    }
    log_write('action', [
        'user_id'     => $input['user_id'] ?? null,
        'action'      => substr((string)$action, 0, 64),
        'params'      => $params,
        'success'     => isset($data['success']) ? (bool)$data['success'] : null,
        'error'       => isset($data['success']) && !$data['success'] ? substr((string)($data['error'] ?? ''), 0, 2000) : null,
        'duration_ms' => $duration,
    ]);
}

function log_code_error($message, $trace = '', $source = 'php') {
    global $action, $input;
    log_write('error', [
        'user_id' => $input['user_id'] ?? null,
        'source'  => $source,
        'action'  => isset($action) ? substr((string)$action, 0, 64) : null,
        'message' => substr((string)$message, 0, 2000),
        'trace'   => substr((string)$trace, 0, 4000),
        'url'     => substr(log_safe_url($_SERVER['REQUEST_URI'] ?? ''), 0, 255),
    ]);
}

set_exception_handler(function($e) {
    log_code_error($e->getMessage(), $e->getTraceAsString());
    error_log("UNCAUGHT: " . $e->getMessage());
    http_response_code(500);
    tc_return(['success' => false, 'error' => 'Internal error']);
});

set_error_handler(function($errno, $errstr, $errfile, $errline) {
    // Подавленные уровни (@, error_reporting без E_DEPRECATED и т.п.) в журнал не пишем — раньше
    // обработчик вызывался без этой проверки и засорял Log Viewer (L-08)
    if (!(error_reporting() & $errno)) return false;
    // E_WARNING/E_NOTICE и т.п. — записать (это и есть "выход за рамки массива,
    // обращение к несуществующему элементу"), но не прерывать выполнение.
    log_code_error($errstr, "$errfile:$errline");
    return false; // пусть PHP тоже пишет в свой обычный error_log как раньше
});

register_shutdown_function(function() {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        log_code_error($err['message'], "{$err['file']}:{$err['line']}");
    }
});


// get_user_by_token() теперь в database/core.php (реальная проверка сессии,
// не просто длина строки) — см. authenticate_user_db() там же.

/**
 * Get all documents for user
 */
function get_all_documents($conn, $user_id, $lg = 1) {
    try {
        $documents = sql_alldoc($conn, $lg);

        if (empty($documents)) {
            return ['success' => true, 'data' => []];
        }

        // Map fields for frontend
        $mapped = array_map(function($doc) {
            return [
                'document_code' => $doc['kd_dk'],
                'document_id' => $doc['kd_dk'],
                'document_date' => $doc['dt_dk'],
                'description' => $doc['prch'],  // Operation name
                'partner_code' => $doc['kdps'],
                'warehouse' => $doc['nmsk'],
                'order_num' => $doc['nm_zak'] ?? '',  // Order number
                'bank_code' => $doc['nmka'] ?? '',    // Bank name
                'warehouse_out' => $doc['ousk'] ?? '', // Warehouse out
                'status' => $doc['st_dk'] ?? null,
                'text' => $doc['text'],
                'color' => $doc['color'],
                'nm_zp'  => $doc['nm_zp'],
                'kd_op'  => $doc['kd_op'],
                'pr_prd' => $doc['pr_prd'] ?? 0,
                'kd_ps'  => $doc['kd_ps'] ?? null,   // raw company code for filtering
                'nm_sk'  => $doc['nm_sk'] ?? null,   // raw warehouse code for filtering
                // Сырые поля, которые читают диалоги заказа поставщику (DokCh) и кассы (DokKas):
                // раньше их не было в ответе, и Work Order/Company/Shipping/Handling/счёт были
                // пустыми (аудит 2026-10-03, F-06/F-07)
                'nm_zak' => $doc['nm_zak'] ?? null,
                'nm_ka'  => $doc['nm_ka'] ?? null,
                'sm3'    => $doc['sm3'] ?? null,
                'sm4'    => $doc['sm4'] ?? null,
                'pr_ch'  => $doc['pr_ch'] ?? null,   // raw operation code for filtering
            ];
        }, $documents);

        $total = $conn->query("SELECT COUNT(*) FROM ms_dok WHERE st_dk = '1'")->fetchColumn();

        return ['success' => true, 'data' => $mapped, 'total' => (int)$total, 'shown' => count($mapped)];
    } catch (Exception $e) {
        error_log("get_all_documents error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Update document color (importance)
 */
function update_document_color($conn, $doc_id, $color) {
    try {
        if (empty($doc_id)) {
            return ['success' => false, 'error' => 'Document ID not specified'];
        }

        $result = sql_update_document_color($conn, $doc_id, $color);
        if ($result) {
            return ['success' => true, 'message' => 'Document color updated'];
        } else {
            return ['success' => false, 'error' => 'Document color update failed'];
        }
    } catch (Exception $e) {
        error_log("update_document_color error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Search in reference table
 */
function search_reference($conn, $table, $query) {
    try {
        // Define display fields for each table — also doubles as the
        // whitelist for $table (interpolated into SQL below, so only
        // tables listed here are reachable regardless of client input).
        $display_fields = [
            'sprps' => 'im_ps',     // Partners
            'sprim' => 'im_tb',     // Products
            'sprsk' => 'im_sk',     // Warehouses
            'sprzp' => 'im_zp',     // Employees
            'sprus' => 'im_p',      // Users
            'sprchk' => 'im_ch',    // Operations (EventLogDialog)
        ];

        if (empty($table) || !isset($display_fields[$table])) {
            return ['success' => false, 'error' => 'Table not specified or not allowed'];
        }

        // Пустой query — вернуть весь список (используется для начального
        // заполнения Combo, локальная фильтрация по вводу — на клиенте).
        $field = $display_fields[$table];
        $seek = '%' . $query . '%';

        $sql = "SELECT * FROM $table WHERE $field LIKE ? LIMIT 50";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$seek]);

        $rows = $stmt->fetchAll();
        // sprus: SELECT * тянет и пароль (pr_p) — для выпадающих списков он не нужен никому
        if ($table === 'sprus') {
            foreach ($rows as $i => $r) unset($rows[$i]['pr_p']);
        }
        return [
            'success' => true,
            'data' => $rows
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

//==================================================================================================
// Process request
//==================================================================================================

// Get input from JSON body or URL parameters
$input = json_decode(file_get_contents('php://input'), true);

// Не JSON — обычная форма (application/x-www-form-urlencoded); параметры из URL не принимаем
if (!isset($input) || !is_array($input)) {
    $input = $_POST;
}

if (!isset($input) || !isset($input['action'])) {
    tc_return(['success' => false, 'error' => 'Action not specified']);
}

$action = $input['action'];

// ── Единый гейт аутентификации ───────────────────────────────────────────
// Этап 2 аудита безопасности (2026-07-13, см. roadmap_widen_audience в
// памяти): раньше НИ ОДНО действие (кроме login) не проверяло токен вообще —
// весь API был открыт без входа. Теперь — один центральный барьер здесь,
// а не 177 отдельных проверок в каждом case. login/verify_token — публичные
// (иначе войти будет нечем). Остальное — требует валидного токена.
$PUBLIC_ACTIONS = ['login', 'verify_token', 'get_db_info', 'get_full_dictionary', 'log_client_error'];
if (in_array($action, $PUBLIC_ACTIONS, true)) {
    unset($input['user_id']);   // без входа user_id из запроса не доверяем — иначе запись в журнал можно приписать кому угодно (A2-05)
}
if (!in_array($action, $PUBLIC_ACTIONS, true)) {
    $token = $input['token'] ?? '';
    $authResult = get_user_by_token($conn, $token);
    if (empty($authResult['authenticated'])) {
        http_response_code(401);
        tc_return(['success' => false, 'error' => 'Not authenticated']);
    }

    // user_id из проверенного токена — ПОДМЕНЯЕТ то, что могло прийти в
    // теле запроса. Раньше add_opr_line/add_kas_line и т.п. полагались на
    // фронтенд, который user_id почти никогда не присылал (кроме
    // get_alldoc) — ms_opr.pr_us оставался NULL почти на всех строках
    // операций (см. память personnel_report/pr_us_audit). Централизованная
    // подмена здесь гарантирует, что все action-функции ниже видят
    // корректный $input['user_id'], не думая о фронтенде вообще.
    $input['user_id'] = (int)($authResult['user_id'] ?? 0);

    // ── Уровень доступа — минимальный серверный барьер ──────────────────
    // Аудит 2026-07-23: sprset/уровень (access.js, isAdmin()) проверялись
    // ТОЛЬКО в браузере — сервер их не видел вообще. Любой валидный токен,
    // даже уровня 1, мог вызвать save_user_access и назначить себя
    // админом. Полный перенос гибкой системы sprset на сервер — отдельная,
    // более крупная задача (нужно продублировать все правила из access.js);
    // здесь — узкий, наверняка обоснованный список действий, требующих
    // level>=9 (админ): выдача прав, системные настройки, массовые
    // операции сразу по многим документам, реестр отчётов. Обычные
    // документ-ориентированные действия (создать/удалить черновик,
    // откатить один документ) НЕ ограничены — это повседневная работа
    // любого уровня, не только админа.
    $ADMIN_ONLY_ACTIONS = [
        'save_user_access',   // назначение прав — сам вектор эскалации привилегий
        'update_sprarm',      // системные настройки: закрытый период, счётчик чеков и т.п.
        'mass_rollback',      // откат сразу многих документов, не одного своего
        'insert_report', 'update_report', 'delete_report', 'save_report_params', // реестр отчётов (sysprn) и их параметры
        'fix_document_header', // прямая правка шапки документа в обход процессинга
        'get_logs',            // журнал действий/ошибок — username, ID документов, параметры
        'import_stock', 'import_bom', // массовая запись остатков/состава мимо process_*, без проверки закрытого периода (A2-03)
    ];
    if (in_array($action, $ADMIN_ONLY_ACTIONS, true)) {
        $levelStmt = $conn->prepare("SELECT st_p FROM sprus WHERE kd_p = ?");
        $levelStmt->execute([$authResult['user_id']]);
        $userLevel = (int)($levelStmt->fetchColumn() ?: 0);
        if ($userLevel < 9) {
            http_response_code(403);
            tc_return(['success' => false, 'error' => 'Admin access required']);
        }
    }

    // Запрет типа документа из окна User Access (sprset: doc_types.<kd_op> = false) раньше проверял
    // только браузер — прямым запросом можно было провести или откатить запрещённый тип (аудит A2-01).
    $accessPath = action_access_path($action);
    if ($accessPath !== null) {
        [$accForm, $accElem] = explode('.', $accessPath, 2);
        if (access_denied($conn, $authResult['user_id'], $accForm, $accElem)) {
            http_response_code(403);
            tc_return(['success' => false, 'error' => 'Access denied']);
        }
    }
    $DOC_TYPE_ACTIONS = ['insert_dok', 'delete_dok', 'rollback_doc', 'process_dok', 'process_sto_dok',
        'process_correction_doc', 'process_ras_dok', 'process_kas_dok', 'process_ord_dok', 'process_dis_dok'];
    if (in_array($action, $DOC_TYPE_ACTIONS, true)) {
        $dtOp = trim((string)($input['kd_op'] ?? ''));
        // insert_dok не передаёт kd_op — тип задаёт операция (sprchk.tp_opr по pr_ch). Без этого запрет
        // типа при СОЗДАНИИ документа не проверялся вовсе. Берём тип из справочника, а не из tp_opr
        // запроса: его прислал клиент, и подставить «разрешённый» тип было бы тривиально.
        if ($action === 'insert_dok' && $dtOp === '') {
            $q = $conn->prepare("SELECT tp_opr FROM sprchk WHERE pr_ch = ?");
            $q->execute([(int)($input['pr_ch'] ?? 0)]);
            $dtOp = trim((string)$q->fetchColumn());
        }
        $dtDoc = (int)($input['nm_zpd'] ?? ($input['nm_zp'] ?? 0));
        if ($dtOp === '' && $dtDoc) {
            $q = $conn->prepare("SELECT kd_op FROM ms_dok WHERE nm_zp = ?");
            $q->execute([$dtDoc]);
            $dtOp = (string)$q->fetchColumn();
        }
        if ($dtOp !== '') {
            if (access_denied($conn, $authResult['user_id'], 'doc_types', $dtOp)) {
                http_response_code(403);
                tc_return(['success' => false, 'error' => 'Access to this document type is denied']);
            }
        }
    }
}

// Route actions
switch ($action) {

    /**
     * DB identity — доступно ДО логина (экран входа), чтобы было видно,
     * с какой базой реально работаешь (ims / ims_demo / SQLite-файл
     * десктоп-сборки) — не зависит от порта/памяти, реальное состояние
     * подключения.
     */
    case 'get_db_info':
        // Публичное действие (экран входа): отдаём только подпись базы — драйвер и путь к файлу наружу не нужны (A2-09)
        tc_return(['success' => true, 'data' => ['label' => DBConnection::getInstance()->getInfo()['label'] ?? '']]);
        break;

    /**
     * Login user
     */
    case 'login':
        $username = $input['username'] ?? '';
        $password = $input['password'] ?? '';
        $kd_lg    = isset($input['kd_lg']) ? (int)$input['kd_lg'] : null;
        tc_return(authenticate_user_db($conn, $username, $password, $kd_lg));
        break;

    // Словарь перевода интерфейса — публичное действие, нужен ДО входа
    // (см. database/dictionary.php).
    case 'get_full_dictionary':
        tc_return(get_full_dictionary($conn));
        break;

    /**
     * Выход: сессия удаляется на сервере (раньше «выход» только очищал состояние в браузере,
     * а токен оставался рабочим до истечения 12 часов).
     */
    // Одноразовая ссылка на отчёт: отчёты открываются в новой вкладке через URL, и основной токен сессии
    // в адресной строке/истории/логах — утечка. Вместо него выдаётся отдельная короткая сессия (A2-08).
    case 'get_report_ticket':
        tc_return(['success' => true, 'data' => ['ticket' => create_session($conn, (int)$input['user_id'], '+30 minutes')]]);
        break;

    case 'logout':
        $conn->prepare("DELETE FROM ms_sessions WHERE token = ?")->execute([hash('sha256', $input['token'] ?? '')]);
        tc_return(['success' => true]);
        break;

    /**
     * Verify token
     */
    case 'verify_token':
        $token = $input['token'] ?? '';
        tc_return(get_user_by_token($conn, $token));
        break;

    /**
     * Get all documents
     */
    case 'get_alldoc':
        $user_id = $input['user_id'] ?? 0;
        $lg = $input['lg'] ?? 1;
        tc_return(get_all_documents($conn, $user_id, $lg));
        break;

    // Реестр отчётов из sysprn. tp_prn=10 — документные отчёты.
    // nm_dok фильтрует по типу документа (kd_op), 0 = для всех типов.
    case 'get_reports':
        $nm_dok = (int)($input['nm_dok'] ?? 0);
        $tp_prn = (int)($input['tp_prn'] ?? 10);
        // pr_ch — опциональное уточнение внутри одного kd_op (например kd_op=7
        // делят Correction pr_ch=70 и Manufacture pr_ch=71 — разные наборы
        // отчётов). pr_ch=NULL в sysprn = отчёт общий для всех pr_ch этого nm_dok.
        $pr_ch = array_key_exists('pr_ch', $input) ? (int)$input['pr_ch'] : null;
        // excl_pr_ch — точечное исключение общего (nm_dok=0) отчёта для
        // конкретного pr_ch, когда он не подходит для этого под-типа (напр.
        // Service Operation не относится к Correction, pr_ch=70).
        // excl_nm_dok — исключение общего (nm_dok=0) отчёта для ВСЕГО kd_op
        // целиком, когда ни один под-тип не подходит (напр. Service Operation
        // не относится ни к Correction, ни к Manufacture — весь kd_op=7).
        $sql = "SELECT kd_prn, im_prn, im_prn2, php_path, ns_prn
                FROM sysprn
                WHERE (pr_dl IS NULL OR pr_dl != '1')
                  AND st_prn = 0
                  AND tp_prn = ?
                  AND php_path IS NOT NULL
                  AND (nm_dok = 0 OR nm_dok = ?)
                  AND (pr_ch IS NULL OR pr_ch = ?)
                  AND (excl_pr_ch IS NULL OR excl_pr_ch <> ?)
                  AND (excl_nm_dok IS NULL OR excl_nm_dok <> ?)
                ORDER BY kd_prn";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$tp_prn, $nm_dok, $pr_ch, $pr_ch, $nm_dok]);
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    case 'get_report_params':
        $kd_prn = (int)($input['kd_prn'] ?? 0);
        $stmt = $conn->prepare(
            "SELECT param_key, label, param_type, param_group, ref_table, ref_code, ref_name, options_json, default_val, required
             FROM sysprn_params WHERE kd_prn=? ORDER BY param_group, ord"
        );
        $stmt->execute([$kd_prn]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            if ($row['options_json']) $row['options'] = json_decode($row['options_json'], true);
            unset($row['options_json']);
        }
        tc_return(['success' => true, 'data' => $rows]);
        break;

    case 'get_control_hooks':
        tc_return(['success' => true, 'data' => get_all_control_hooks($conn)]);
        break;

    // ── Report Manager CRUD ────────────────────────────────────────────────

    case 'get_all_reports':
        $stmt = $conn->query("SELECT kd_prn, tp_prn, im_prn, im_prn2, st_prn, nm_dok, php_path, pr_dl
            FROM sysprn WHERE (pr_dl IS NULL OR pr_dl != '1') ORDER BY tp_prn, kd_prn");
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    case 'insert_report':
        $stmt = $conn->prepare("INSERT INTO sysprn (kd_prn, tp_prn, im_prn, im_prn2, st_prn, nm_dok, php_path)
            VALUES (?, ?, ?, ?, 0, ?, ?)");
        $stmt->execute([
            (int)($input['kd_prn'] ?? 0),
            (int)($input['tp_prn'] ?? 10),
            $input['im_prn'] ?? '',
            $input['im_prn2'] ?? '',
            (int)($input['nm_dok'] ?? 0),
            $input['php_path'] ?? '',
        ]);
        tc_return(['success' => true]);
        break;

    case 'update_report':
        $stmt = $conn->prepare("UPDATE sysprn SET tp_prn=?, im_prn=?, im_prn2=?, nm_dok=?, php_path=? WHERE kd_prn=?");
        $stmt->execute([
            (int)($input['tp_prn'] ?? 10),
            $input['im_prn'] ?? '',
            $input['im_prn2'] ?? '',
            (int)($input['nm_dok'] ?? 0),
            $input['php_path'] ?? '',
            (int)($input['kd_prn'] ?? 0),
        ]);
        tc_return(['success' => true]);
        break;

    case 'delete_report':
        $stmt = $conn->prepare("UPDATE sysprn SET pr_dl='1' WHERE kd_prn=?");
        $stmt->execute([(int)($input['kd_prn'] ?? 0)]);
        $conn->prepare("DELETE FROM sysprn_params WHERE kd_prn=?")->execute([(int)($input['kd_prn'] ?? 0)]);
        tc_return(['success' => true]);
        break;

    case 'save_report_params':
        $kd_prn = (int)($input['kd_prn'] ?? 0);
        $params = $input['params'] ?? [];
        $conn->prepare("DELETE FROM sysprn_params WHERE kd_prn=?")->execute([$kd_prn]);
        $stmt = $conn->prepare("INSERT INTO sysprn_params
            (kd_prn, param_key, label, param_type, param_group, ref_table, ref_code, ref_name, options_json, default_val, required, ord)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($params as $i => $p) {
            $stmt->execute([
                $kd_prn,
                $p['param_key'] ?? '',
                $p['label'] ?? '',
                $p['param_type'] ?? 'text',
                $p['param_group'] ?? 'options',
                $p['ref_table'] ?? null,
                $p['ref_code'] ?? null,
                $p['ref_name'] ?? null,
                isset($p['options']) ? json_encode($p['options']) : null,
                $p['default_val'] ?? null,
                !empty($p['required']) ? 1 : null,
                $i + 1,
            ]);
        }
        tc_return(['success' => true]);
        break;

    /**
     * Update document comment (text field)
     */
    case 'update_doc_text':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        $text  = trim($input['text'] ?? '');
        if (!$nm_zp) { tc_return(['success' => false, 'error' => 'nm_zp required']); break; }
        tc_return(['success' => sql_update_doc_text($conn, $nm_zp, $text)]);
        break;

    /**
     * Update document color (importance)
     */
    case 'update_doc_color':
        // Документ определяется nm_zp: kd_dk не уникален (ключ составной kd_dk+kd_op+dt_dk), и
        // прежний WHERE kd_dk=? перекрашивал все документы с этим номером — любого типа и даты (I-01)
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        $color = $input['color'] ?? '';
        if ($nm_zp <= 0) tc_return(['success' => false, 'error' => 'nm_zp required']);
        tc_return(update_document_color($conn, $nm_zp, $color));
        break;

    /**
     * Search reference
     */
    case 'search_ref':
        $table = $input['table'] ?? '';
        $query = $input['query'] ?? '';
        tc_return(search_reference($conn, $table, $query));
        break;

    //==================================================================================================
    // UNIVERSAL REFERENCE SYSTEM API
    //==================================================================================================

    /**
     * Get reference data (records)
     * Supports search
     */
    case 'get_reference_data':
        ref_guard_or_fail($conn, $input, false);
        $table = $input['table'] ?? '';
        $search = $input['search'] ?? '';
        $limit = $input['limit'] ?? 50;

        if (empty($table)) {
            tc_return(['success' => false, 'error' => 'Table name not specified']);
        }

        $data = get_reference_data($conn, $table, $search, $limit);
        tc_return(['success' => true, 'data' => ref_strip_secrets($conn, $table, $data, $input['user_id'] ?? 0)]);
        break;

    /**
     * Отчёт "как посчитан налог" — по требованию, шаг за шагом (не пишет в БД,
     * см. docblock calculate_document_taxes() в database/taxes.php).
     */
    case 'explain_document_taxes':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(calculate_document_taxes($conn, $nm_zpd, true));
        break;

    // Превью налога ВО ВРЕМЯ СБОРКИ документа (строки ещё не проведены) —
    // не путать с explain_document_taxes (уже проведённый документ).
    case 'preview_document_taxes':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(preview_document_taxes($conn, $nm_zpd));
        break;

    /**
     * Search documents (for "linked document" pickers)
     * Filters: kd_dk, company, dt_from, dt_to, pr_ch — see search_documents().
     */
    case 'search_documents':
        $filters = [
            'kd_dk'   => $input['kd_dk']   ?? '',
            'company' => $input['company'] ?? '',
            'dt_from' => $input['dt_from'] ?? '',
            'dt_to'   => $input['dt_to']   ?? '',
            'pr_ch'   => $input['pr_ch']   ?? '',
        ];
        $lg = $input['lg'] ?? 1;
        tc_return(search_documents($conn, $filters, $lg));
        break;

    /**
     * Company history (History [F7] — "did they pay us everything?")
     */
    case 'get_company_history':
        $kd_ps = (int)($input['kd_ps'] ?? 0);
        $lg = $input['lg'] ?? 1;
        tc_return(get_company_history($conn, $kd_ps, $lg));
        break;

    //==================================================================================================
    // NEW SYSTEM: Dynamic Configuration-based References (sysfl, syspl)
    //==================================================================================================

    /**
     * Get all references from sysfl
     */
    case 'get_references':
        $refs = get_all_references_sysfl($conn);
        tc_return(['success' => true, 'data' => $refs]);
        break;

    /**
     * Get reference structure from syspl
     */
    case 'get_reference_structure':
        $ref_code = $input['ref_code'] ?? '';
        if (empty($ref_code)) {
            tc_return(['success' => false, 'error' => 'Reference code not specified']);
        }
        $fields = get_reference_structure_syspl($conn, $ref_code);
        tc_return(['success' => true, 'data' => $fields]);
        break;

    /**
     * Get field-to-reference mapping from sys_field_ref
     * Returns map: { field_name -> { ref_table, ref_key, ref_display } }
     */
    case 'get_field_ref_map':
        tc_return(get_field_ref_map($conn));
        break;

    /**
     * Resolve multiple field codes to their display labels in one request
     * Input: [ { field_name, code_value }, ... ]
     * Output: { "field_name:code" -> "label", ... }
     */
    case 'resolve_ref_labels':
        // items may arrive as JSON string (GET) or decoded array (POST)
        $raw = $input['items'] ?? [];
        $items = is_string($raw) ? json_decode($raw, true) : $raw;
        tc_return(resolve_ref_labels($conn, $items ?? []));
        break;

    /**
     * Get reference data dynamically
     */
    case 'get_reference_data_dynamic':
        ref_guard_or_fail($conn, $input, false);
        $ref_code = $input['ref_code'] ?? '';
        $table = $input['table'] ?? '';
        $search = $input['search'] ?? '';
        $limit = intval($input['limit'] ?? 50);
        $offset = intval($input['offset'] ?? 0);
        $include_deleted = !empty($input['include_deleted']);

        if (empty($ref_code) || empty($table)) {
            tc_return(['success' => false, 'error' => 'Reference code or table name not specified']);
        }

        $res = get_reference_data_dynamic($conn, $ref_code, $table, $search, $limit, $offset, $include_deleted);
        if (isset($res['data'])) $res['data'] = ref_strip_secrets($conn, $table, $res['data'], $input['user_id'] ?? 0);
        tc_return($res);
        break;

    /**
     * Add reference record dynamically
     */
    case 'add_reference_record_dynamic':
        ref_guard_or_fail($conn, $input, true);
        $ref_code = $input['ref_code'] ?? '';
        $table = $input['table'] ?? '';
        $data = $input['data'] ?? [];

        if (empty($ref_code) || empty($table) || empty($data)) {
            tc_return(['success' => false, 'error' => 'Reference code, table or data not specified']);
        }

        tc_return(add_reference_record_dynamic($conn, $ref_code, $table, $data));
        break;

    /**
     * Update reference record dynamically
     */
    case 'update_reference_record_dynamic':
        ref_guard_or_fail($conn, $input, true);
        $ref_code = $input['ref_code'] ?? '';
        $table = $input['table'] ?? '';
        $key_field = $input['key_field'] ?? '';
        $key_value = $input['key_value'] ?? '';
        $data = $input['data'] ?? [];

        if (empty($ref_code) || empty($table) || empty($key_field) || empty($key_value) || empty($data)) {
            tc_return(['success' => false, 'error' => 'Required parameters not specified']);
        }

        tc_return(update_reference_record_dynamic($conn, $ref_code, $table, $key_field, $key_value, $data));
        break;

    /**
     * Delete reference record dynamically
     */
    case 'delete_reference_record_dynamic':
        ref_guard_or_fail($conn, $input, true);
        $table = $input['table'] ?? '';
        $key_field = $input['key_field'] ?? '';
        $key_value = $input['key_value'] ?? '';

        if (empty($table) || empty($key_field) || empty($key_value)) {
            tc_return(['success' => false, 'error' => 'Table, key field or key value not specified']);
        }

        tc_return(delete_reference_record_dynamic($conn, $table, $key_field, $key_value));
        break;

    /**
     * Список активных типов операций для формы New Document.
     * Возвращает pr_ch, im_ch, tp_opr и флаги pr_prd/pr_prz/pr_zpp/nm_dok.
     */
    case 'get_operations':
        $rows = $conn->query(
            "SELECT pr_ch, im_ch, tp_opr, pr_prd, pr_prz, pr_zpp, nm_dok
               FROM sprchk
              WHERE (pr_dl IS NULL OR pr_dl != '1')
              ORDER BY tp_opr, pr_ch"
        )->fetchAll(PDO::FETCH_ASSOC);
        tc_return(['success' => true, 'data' => $rows]);
        break;

    /**
     * Создание нового документа.
     * Повторяет логику Delphi FmINSDok.SAVE1Click:
     *   — проверка закрытой даты
     *   — проверка уникальности номера
     *   — валидация обязательных полей по типу операции
     *   — INSERT в ms_dok
     */
    case 'insert_dok':
        $d = $input;

        // Обязательные поля
        $pr_ch  = (int)($d['pr_ch']  ?? 0);
        $tp_opr = trim($d['tp_opr']  ?? '');
        $kd_dk  = trim($d['kd_dk']   ?? '');
        $dt_dk  = trim($d['dt_dk']   ?? '');

        if (!$pr_ch || !$tp_opr || $kd_dk === '' || $dt_dk === '') {
            tc_return(['success' => false, 'error' => 'Operation, number and date are required']);
        }

        // Проверка закрытой даты
        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && $arm['dt_zk'] && $dt_dk <= $arm['dt_zk']) {
            tc_return(['success' => false, 'error' => 'Date is closed for use (≤ ' . $arm['dt_zk'] . ')']);
        }

        // Проверка уникальности + вставка + счётчик — под блокировкой строки sprchk этой операции:
        // иначе два оператора с одним предложенным номером оба проходили проверку до вставки
        // (UNIQUE-индекса нет) и создавали два документа с одним номером; счётчик nm_dok
        // увеличивался отдельным запросом вне транзакции (аудит 2026-10-03, I-07).
        $conn->beginTransaction();
        $lockChk = $conn->prepare("SELECT tp_opr FROM sprchk WHERE pr_ch = ?" . sql_for_update($conn));
        $lockChk->execute([$pr_ch]);
        // Тип документа задаёт операция, а не присланный tp_opr: иначе можно создать документ одного
        // типа под операцией другого, мимо запрета типа (проверка прав выше берёт тип так же).
        $opType = $lockChk->fetchColumn();
        if ($opType === false) {
            $conn->rollBack();
            tc_return(['success' => false, 'error' => 'Operation not found']);
        }
        $tp_opr = trim((string)$opType);

        // Удалённые (pr_dl='1') тоже считаем: UNIQUE-индекс ms_dok_num_uq (миграция add_document_number_uniqueness)
        // их не различает, и повтор номера иначе дал бы «Database error» вместо понятного отказа
        $dup = $conn->prepare("SELECT 1 FROM ms_dok WHERE kd_dk=? AND kd_op=? AND dt_dk=? LIMIT 1");
        $dup->execute([$kd_dk, $tp_opr, $dt_dk]);
        if ($dup->fetch()) {
            $conn->rollBack();
            tc_return(['success' => false, 'error' => 'Document already exists']);
        }

        // Поля из тела запроса
        $nm_sk  = (int)($d['nm_sk']  ?? 0);
        $ou_sk  = (int)($d['ou_sk']  ?? 0);
        $kd_ps  = (int)($d['kd_ps']  ?? 0);
        $ou_ps  = (int)($d['ou_ps']  ?? 0);
        $kd_re  = (int)($d['kd_re']  ?? 0);
        $nm_ka  = (int)($d['nm_ka']  ?? 0);
        $kd_opl = (int)($d['kd_opl'] ?? 0);
        $kd_dg  = (int)($d['kd_dg']  ?? 0);
        $kd_kl  = (int)($d['kd_kl']  ?? 0);
        $kd_go  = (int)($d['kd_go']  ?? 0);
        $pr_prd = (int)($d['pr_prd'] ?? 0);
        $pr_prz = (int)($d['pr_prz'] ?? 0);
        $pr_zpp = (int)($d['pr_zpp'] ?? 0);
        $nm_zak = trim($d['nm_zak']  ?? '');
        $text   = trim($d['text']    ?? '');
        // Автор — вошедший пользователь из токена (гейт подменяет user_id), а не значение из
        // тела запроса (L-04)
        $pr_us  = (int)($d['user_id'] ?? 0);

        // Валидация по типу операции — точное соответствие FmINSDok.SAVE1Click
        $err = null;
        switch ($tp_opr) {
            case '1': // Приход
                if (!$nm_sk) $err = 'Enter warehouse (TO)';
                elseif (!$kd_ps) $err = 'Enter supplier (FROM)';
                break;
            case '2': // Расход / Перемещение
                if (!$nm_sk) $err = 'Enter source warehouse (FROM)';
                elseif (!$kd_ps && !$ou_sk) $err = 'Enter customer (TO) or destination warehouse';
                elseif ($nm_sk && $ou_sk && $nm_sk === $ou_sk) $err = 'Source and destination warehouses must differ';
                break;
            case '3': // Касса / Сервис
                if (!$nm_ka && !$kd_kl) $err = 'Enter bank account or person';
                elseif ($nm_ka && $kd_kl) $err = 'Enter bank account OR person, not both';
                break;
            case '4': // Заказ
                if (!$ou_ps) $err = 'Enter destination company (TO)';
                elseif (!$kd_ps) $err = 'Enter from company (FROM)';
                break;
            case '7': // Списание / Производство
                if (!$nm_sk) $err = 'Enter warehouse';
                break;
            case '9': // Скидка
                if (!$nm_sk) $err = 'Enter warehouse';
                break;
        }
        if ($err) {
            $conn->rollBack();
            tc_return(['success' => false, 'error' => $err]);
        }

        // pr_zp: признак что документ использует два склада (перемещение / списание)
        $pr_zp = ($ou_sk > 0 || $tp_opr === '7' || $tp_opr === '9') ? 1 : 0;

        $sql = "INSERT INTO ms_dok
                    (dt_dk, kd_op, kd_dk, st_dk, pr_ch, kd_go, nm_ka, nm_sk,
                     kd_ps, kd_re, ou_sk, ou_ps, kd_opl, kd_dg, kd_kl,
                     nm_zak, text, pr_us, pr_prd, pr_prz, pr_zp)
                VALUES
                    (:dt_dk, :kd_op, :kd_dk, '1', :pr_ch, :kd_go, :nm_ka, :nm_sk,
                     :kd_ps, :kd_re, :ou_sk, :ou_ps, :kd_opl, :kd_dg, :kd_kl,
                     :nm_zak, :text, :pr_us, :pr_prd, :pr_prz, :pr_zp)";

        try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':dt_dk'  => $dt_dk,
            ':kd_op'  => $tp_opr,
            ':kd_dk'  => $kd_dk,
            ':pr_ch'  => $pr_ch,
            ':kd_go'  => $kd_go  ?: null,
            ':nm_ka'  => $nm_ka  ?: null,
            ':nm_sk'  => $nm_sk  ?: null,
            ':kd_ps'  => $kd_ps  ?: null,
            ':kd_re'  => $kd_re  ?: null,
            ':ou_sk'  => $ou_sk  ?: null,
            ':ou_ps'  => $ou_ps  ?: null,
            ':kd_opl' => $kd_opl ?: null,
            ':kd_dg'  => $kd_dg  ?: null,
            ':kd_kl'  => $kd_kl  ?: null,
            ':nm_zak' => $nm_zak ?: null,
            ':text'   => $text   ?: null,
            ':pr_us'  => $pr_us  ?: null,
            ':pr_prd' => $pr_prd,
            ':pr_prz' => $pr_prz,
            ':pr_zp'  => $pr_zp,
        ]);

        $nm_zp = (int)$conn->lastInsertId();

        // Увеличить счётчик документов в sprchk (nm_dok) если он задан
        if ($nm_zp > 0) {
            $conn->prepare(
                "UPDATE sprchk SET nm_dok = COALESCE(nm_dok,0) + 1 WHERE pr_ch = ? AND nm_dok IS NOT NULL AND nm_dok > 0"
            )->execute([$pr_ch]);
        }

        $conn->commit();
        } catch (Exception $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            throw $e;
        }

        tc_return(['success' => $nm_zp > 0, 'nm_zp' => $nm_zp]);
        break;

    /**
     * Удаление документа.
     * Повторяет логику Delphi FmOper.DELETE1Click:
     *   — блокировка при наличии активных непроведённых строк (кроме заказов tp_opr='4')
     *   — каскад: ms_cth → ms_sum(pr_sum=2) → ms_rab → ms_obp → ms_res → ms_opr → ms_dok
     */
    case 'delete_dok':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        $kd_dk = trim($input['kd_dk'] ?? '');
        $kd_op = trim($input['kd_op'] ?? '');
        $dt_dk = trim($input['dt_dk'] ?? '');

        if (!$nm_zp || $kd_dk === '' || $kd_op === '' || $dt_dk === '') {
            tc_return(['success' => false, 'error' => 'Missing required fields']);
        }

        // Весь каскад — одной транзакцией. Раньше выполнялось без транзакции:
        // при срабатывании финальной проверки (ниже) каскадные DELETE (ms_cth/
        // ms_sum/ms_rab/ms_obp/ms_res/часть ms_opr) уже были закоммичены,
        // хотя запрос в итоге вернул ошибку — документ оставался в БД
        // наполовину удалённым. Обнаружено при отладке отката документа
        // перемещения (см. память reports_transfer_receiving_shipping).
        $conn->beginTransaction();
        try {
            // Тройка (номер, тип, дата) берётся из САМОЙ шапки по nm_zp, а не из запроса:
            // каскад ниже ищет по тройке, а шапка удаляется по nm_zp — при несогласованном
            // запросе удалялись строки одного документа и шапка другого (аудит 2026-10-03, I-06).
            $hdrStmt = $conn->prepare("SELECT kd_dk, kd_op, dt_dk FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
            $hdrStmt->execute([$nm_zp]);
            $hdr = $hdrStmt->fetch(PDO::FETCH_ASSOC);
            if (!$hdr) {
                $conn->rollBack();
                tc_return(['success' => false, 'error' => 'Document not found']);
            }
            [$kd_dk, $kd_op, $dt_dk] = [(string)$hdr['kd_dk'], (string)$hdr['kd_op'], (string)$hdr['dt_dk']];

            // Проверка активных строк — только для не-заказов
            if ($kd_op !== '4') {
                $blocking = $conn->prepare(
                    "SELECT COUNT(*) FROM ms_opr
                     WHERE kd_dk=? AND kd_op=? AND dt_dk=?
                       AND (pr_dl IS NULL OR pr_dl != '1')
                       AND st_dk='0'
                       AND (kd_st IS NULL OR (kd_st != 'Delete' AND kd_st != 'Not found'))"
                );
                $blocking->execute([$kd_dk, $kd_op, $dt_dk]);
                if ((int)$blocking->fetchColumn() > 0) {
                    $conn->rollBack();
                    tc_return(['success' => false, 'error' => 'THERE ARE ACTIVE LINES. REMOVAL IS IMPOSSIBLE']);
                }
            }

            // Каскадное удаление связанных записей
            $conn->prepare("DELETE FROM ms_cth WHERE kd_dk=? AND kd_op=? AND dt_dk=?")
                 ->execute([$kd_dk, $kd_op, $dt_dk]);

            $conn->prepare("DELETE FROM ms_sum WHERE kd_dk=? AND kd_op=? AND dt_dk=? AND pr_sum=2")
                 ->execute([$kd_dk, $kd_op, $dt_dk]);

            $conn->prepare("DELETE FROM ms_rab WHERE kd_dk=? AND kd_op=? AND dt_dk=?")
                 ->execute([$kd_dk, $kd_op, $dt_dk]);

            $conn->prepare("DELETE FROM ms_obp WHERE kd_dk=? AND kd_op=? AND dt_dk=?")
                 ->execute([$kd_dk, $kd_op, $dt_dk]);

            // Резервации, привязанные к заголовку документа
            $conn->prepare("DELETE FROM ms_res WHERE nm_zpd=?")
                 ->execute([$nm_zp]);

            // Строки ms_opr: удалять только проведённые или помеченные (для заказов — все)
            $eligibleLines = $conn->prepare(
                "SELECT nm_zp AS line_id, kd_im FROM ms_opr
                 WHERE kd_dk=? AND kd_op=? AND dt_dk=?
                   AND (pr_dl IS NULL OR pr_dl != '1')
                   AND (st_dk='1' OR kd_st='Delete' OR kd_st='Not found' OR ? = '4')"
            );
            $eligibleLines->execute([$kd_dk, $kd_op, $dt_dk, $kd_op]);
            $lineIds = array_column($eligibleLines->fetchAll(PDO::FETCH_ASSOC), 'line_id');
            if ($lineIds) {
                // Одним DELETE на все строки сразу (WHERE ... IN (...)), не по
                // одному на строку — редкая операция (удаление документа), но
                // документ может содержать сотни строк.
                $ph = implode(',', array_fill(0, count($lineIds), '?'));
                $conn->prepare("DELETE FROM ms_res WHERE nm_zpd IN ($ph)")->execute($lineIds);
                $conn->prepare("DELETE FROM ms_opr WHERE nm_zp IN ($ph)")->execute($lineIds);
            }

            // Финальная проверка — не осталось необработанных строк
            $remaining = $conn->prepare(
                "SELECT COUNT(*) FROM ms_opr
                 WHERE kd_dk=? AND kd_op=? AND dt_dk=?
                   AND (pr_dl IS NULL OR pr_dl != '1')"
            );
            $remaining->execute([$kd_dk, $kd_op, $dt_dk]);
            if ((int)$remaining->fetchColumn() > 0) {
                $conn->rollBack();
                tc_return(['success' => false, 'error' => 'THERE ARE ACTIVE LINES. REMOVAL IS IMPOSSIBLE']);
            }

            // Удалить заголовок документа
            $conn->prepare("DELETE FROM ms_dok WHERE nm_zp=?")->execute([$nm_zp]);

            $conn->commit();
            tc_return(['success' => true]);
        } catch (Exception $e) {
            $conn->rollBack();
            error_log("delete_dok error: " . $e->getMessage());
            tc_return(['success' => false, 'error' => 'Internal error']);
        }
        break;

    /**
     * Get document lines (ms_opr rows) for a document
     */
    case 'get_doc_lines':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        if (!$nm_zp) {
            tc_return(['success' => false, 'error' => 'nm_zp required']);
            break;
        }
        $lg = (int)($input['lg'] ?? 1);
        tc_return(get_doc_lines($conn, $nm_zp, $lg));
        break;

    /**
     * Get warehouse stock (ms_skl) for a given warehouse
     */
    case 'get_warehouse_stock':
        $nm_sk      = (int)($input['nm_sk']      ?? 0);
        $lg         = (int)($input['lg']         ?? 1);
        $search     = trim($input['search']      ?? '');
        $historical = (bool)($input['historical'] ?? false);
        $dt_dk      = trim($input['dt_dk']       ?? '');
        $nm_zpd     = (int)($input['nm_zpd']     ?? 0);
        tc_return(get_warehouse_stock($conn, $nm_sk, $lg, $search, $historical, $dt_dk, $nm_zpd));
        break;

    /**
     * Расширенный запрос склада для массовой уценки/наценки (Discount/kd_op=9)
     */
    case 'find_stock_for_revaluation':
        tc_return(find_stock_for_revaluation($conn, $input));
        break;

    /**
     * Авто-разбор количества по нескольким партиям одного товара (FIFO) —
     * см. docblock auto_consume_stock() в database/core.php.
     */
    case 'auto_consume_stock':
        tc_return(auto_consume_stock($conn, $input));
        break;

    /**
     * Add line to document (ms_opr)
     */
    case 'add_opr_line':
        tc_return(add_opr_line($conn, $input));
        break;

    /**
     * Update line in document (qty, price, etc.)
     */
    case 'update_opr_line':
        tc_return(update_opr_line($conn, $input));
        break;

    /**
     * Delete line from document (ms_opr)
     */
    case 'delete_opr_line':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        if (!$nm_zp) { tc_return(['success' => false, 'error' => 'nm_zp required']); break; }
        tc_return(delete_opr_line($conn, $nm_zp));
        break;

    // Clear — удалить все непроведённые строки документа разом
    case 'clear_doc_lines':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(clear_doc_lines($conn, $nm_zpd));
        break;

    case 'get_order_lines':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        if (!$nm_zp) { tc_return(['success' => false, 'error' => 'nm_zp required']); break; }
        tc_return(get_order_lines($conn, $nm_zp, (int)($input['lg'] ?? 1)));
        break;

    case 'get_components':
        tc_return(get_components($conn, $input['nm_zak'] ?? '', (int)($input['lg'] ?? 1)));
        break;
    case 'create_components':
        tc_return(create_components($conn, $input));
        break;
    case 'update_components':
        tc_return(update_components($conn, $input['nm_zak'] ?? ''));
        break;
    case 'delete_component':
        tc_return(delete_component($conn, (int)($input['nm_zp'] ?? 0)));
        break;
    case 'add_component':
        tc_return(add_component($conn, $input));
        break;
    case 'create_purchase_order_from_shortage':
        tc_return(create_purchase_order_from_shortage($conn, $input));
        break;

    case 'get_linked_docs':
        $nm_zak     = trim($input['nm_zak']     ?? '');
        $exclude_zp = (int)($input['exclude_nm_zp'] ?? 0);
        if (!$nm_zak) { tc_return(['success' => false, 'error' => 'nm_zak required']); break; }
        tc_return(get_linked_docs($conn, $nm_zak, $exclude_zp, (int)($input['lg'] ?? 1)));
        break;

    case 'add_order_line':
        tc_return(add_order_line($conn, $input));
        break;

    case 'update_order_line':
        tc_return(update_order_line($conn, $input));
        break;

    // ── Orders (F3) — «нам заказали»: ms_zak/ms_opz, справочная подсистема ──
    case 'get_orders':          tc_return(get_orders($conn, $input));          break;
    case 'add_order':           tc_return(add_order($conn, $input));           break;
    case 'update_order':        tc_return(update_order($conn, $input));        break;
    case 'close_order':         tc_return(close_order($conn, $input));         break;
    case 'reopen_order':        tc_return(reopen_order($conn, $input));        break;
    case 'delete_order':        tc_return(delete_order($conn, $input));        break;
    case 'get_zak_lines':       tc_return(get_zak_lines($conn, $input));       break;
    case 'add_zak_line':        tc_return(add_zak_line($conn, $input));        break;
    case 'update_zak_line':     tc_return(update_zak_line($conn, $input));     break;
    case 'delete_zak_line':     tc_return(delete_zak_line($conn, $input));     break;
    case 'get_open_order_lines': tc_return(get_open_order_lines($conn, $input)); break;

    // ── Projects (F4) — «мы заказываем/производим»: ms_prj/ms_prjp ──
    case 'get_projects':          tc_return(get_projects($conn, $input));          break;
    case 'add_project':           tc_return(add_project($conn, $input));           break;
    case 'update_project':        tc_return(update_project($conn, $input));        break;
    case 'close_project':         tc_return(close_project($conn, $input));         break;
    case 'reopen_project':        tc_return(reopen_project($conn, $input));        break;
    case 'delete_project':        tc_return(delete_project($conn, $input));        break;
    case 'get_prj_lines':         tc_return(get_prj_lines($conn, $input));         break;
    case 'add_prj_line':          tc_return(add_prj_line($conn, $input));          break;
    case 'update_prj_line':       tc_return(update_prj_line($conn, $input));       break;
    case 'delete_prj_line':       tc_return(delete_prj_line($conn, $input));       break;
    case 'get_open_project_lines': tc_return(get_open_project_lines($conn, $input)); break;
    case 'get_project_components': tc_return(get_project_components($conn, $input)); break;

    case 'get_kas_lines':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        if (!$nm_zp) { tc_return(['success' => false, 'error' => 'nm_zp required']); break; }
        tc_return(get_kas_lines($conn, $nm_zp, (int)($input['lg'] ?? 1)));
        break;

    case 'get_accounts':
        tc_return(get_accounts($conn, (int)($input['lg'] ?? 1)));
        break;

    case 'add_kas_line':
        tc_return(add_kas_line($conn, $input));
        break;

    case 'update_kas_line':
        tc_return(update_kas_line($conn, $input));
        break;

    case 'get_rollback_docs':
        $dt1 = $input['dt1'] ?? date('Y-m-01');
        $dt2 = $input['dt2'] ?? date('Y-m-d');
        $lg  = (int)($input['lg'] ?? 1);
        tc_return(['success'=>true, 'data'=>get_rollback_docs($conn, $dt1, $dt2, $lg)]);
        break;

    case 'get_rollback_lines':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        $lg     = (int)($input['lg'] ?? 1);
        if (!$nm_zpd) { tc_return(['success'=>false,'error'=>'nm_zpd required']); break; }
        tc_return(['success'=>true, 'data'=>get_rollback_lines($conn, $nm_zpd, $lg)]);
        break;

    case 'rollback_doc':
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success'=>false,'error'=>'nm_zpd required']); break; }
        tc_return(rollback_document($conn, $nm_zpd, $user_id));
        break;

    case 'rollback_line':
        $nm_zp   = (int)($input['nm_zp']   ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zp) { tc_return(['success'=>false,'error'=>'nm_zp required']); break; }
        tc_return(rollback_single_line($conn, $nm_zp, $user_id));
        break;

    // Tools → Special Operations — прямая правка номера/даты шапки документа
    // в обход процессинга (см. database/special_ops.php). kd_op сознательно
    // не редактируется этим action.
    case 'fix_document_header':
        $nm_zp   = (int)($input['nm_zp'] ?? 0);
        $kd_dk   = $input['kd_dk'] ?? null;
        $dt_dk   = $input['dt_dk'] ?? null;
        if (!$nm_zp) { tc_return(['success'=>false,'error'=>'nm_zp required']); break; }
        tc_return(fix_document_header($conn, $nm_zp, $kd_dk, $dt_dk));
        break;

    case 'process_dok':
        // OBRPRID — Receiving / Приход (kd_op=1)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_receiving_doc($conn, $nm_zpd, $user_id));
        break;

    case 'process_sto_dok':
        // OBRSTRD — Workshop / Production (kd_op=7)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_workshop_doc($conn, $nm_zpd, $user_id));
        break;

    // Себестоимость изделия из компонентов + Charges (кнопка Calculate в Manufacture)
    case 'calculate_workshop_cost':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(calculate_workshop_cost($conn, $nm_zpd));
        break;

    // Correction (kd_op=7, pr_ch=70) — свободная правка остатка, отдельно от
    // Manufacture (pr_ch=71). См. database/correction.php.
    case 'add_correction_line':
        tc_return(add_correction_line($conn, $input));
        break;

    case 'update_correction_line':
        tc_return(update_correction_line($conn, $input));
        break;

    case 'process_correction_doc':
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_correction_doc($conn, $nm_zpd, $user_id));
        break;

    case 'process_ras_dok':
        // OBRRASD — Expenditure / Sale (kd_op=2 or 5)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_expenditure_doc($conn, $nm_zpd, $user_id));
        break;

    case 'process_kas_dok':
        // OBRKASD — Cash document (kd_op=3)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_cash_doc($conn, $nm_zpd, $user_id));
        break;

    case 'process_ord_dok':
        // OBRORD — Order (kd_op=4)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_order_doc($conn, $nm_zpd, $user_id));
        break;

    case 'process_dis_dok':
        // OBRYCND — Discount/Revaluation (kd_op=9)
        $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
        $user_id = (int)($input['user_id'] ?? 1);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        tc_return(process_discount_doc($conn, $nm_zpd, $user_id));
        break;

    // ── Serial numbers (SPRSER / MS_SER) ─────────────────────────────────────
    // nm_zpo = nm_zp строки ms_opr (строка документа)
    // nm_zpr = nm_zp документа ms_dok
    // SPRSER — мастер-реестр S/N товара; MS_SER — привязка S/N к строке документа

    case 'get_serial_numbers':
        $nm_zpo = (int)($input['nm_zpo'] ?? 0);
        $stmt = $conn->prepare("SELECT nm_zp, nm_ser, nm_srp, st_dk FROM sprser WHERE nm_zpo = ? ORDER BY nm_ser");
        $stmt->execute([$nm_zpo]);
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    case 'add_serial_number':
        $nm_zpo = (int)($input['nm_zpo'] ?? 0);
        $nm_zpr = (int)($input['nm_zpr'] ?? 0);
        $kd_im  = (int)($input['kd_im']  ?? 0);
        $nm_ser = trim($input['nm_ser'] ?? '');
        if (!$nm_zpo || !$nm_ser) { tc_return(['success' => false, 'error' => 'nm_zpo and nm_ser required']); break; }
        // Проверить дубликат
        $dup = $conn->prepare("SELECT nm_zp FROM sprser WHERE nm_zpo = ? AND nm_ser = ? LIMIT 1");
        $dup->execute([$nm_zpo, $nm_ser]);
        if ($dup->fetch()) { tc_return(['success' => false, 'error' => 'Serial number already exists: ' . $nm_ser]); break; }
        // Один и тот же серийный номер товара нельзя оприходовать второй раз в другой строке,
        // пока первый ещё на складе (проверка раньше была только в пределах одной строки; L-09)
        if ($kd_im) {
            $dupItem = $conn->prepare("SELECT 1 FROM ms_ser WHERE kd_im = ? AND nm_ser = ? LIMIT 1");
            $dupItem->execute([$kd_im, $nm_ser]);
            if ($dupItem->fetch()) { tc_return(['success' => false, 'error' => 'Serial number already in stock: ' . $nm_ser]); break; }
        }
        // Добавить в SPRSER (st_dk='0' = занят) и MS_SER — одной транзакцией: раньше при ошибке
        // второго INSERT оставалась запись только в sprser
        $conn->beginTransaction();
        try {
            $conn->prepare("INSERT INTO sprser (nm_zpo, nm_zpr, kd_im, nm_ser, st_dk) VALUES (?,?,?,?,'0')")->execute([$nm_zpo, $nm_zpr, $kd_im, $nm_ser]);
            $conn->prepare("INSERT INTO ms_ser  (nm_zpo, nm_zpr, kd_im, nm_ser, st_dk) VALUES (?,?,?,?,'1')")->execute([$nm_zpo, $nm_zpr, $kd_im, $nm_ser]);
            $conn->commit();
        } catch (Exception $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            throw $e;
        }
        tc_return(['success' => true]);
        break;

    case 'delete_serial_number':
        $nm_ser = trim($input['nm_ser'] ?? '');
        $nm_zpo = (int)($input['nm_zpo'] ?? 0);
        if (!$nm_ser || !$nm_zpo) { tc_return(['success' => false, 'error' => 'nm_ser and nm_zpo required']); break; }
        $conn->prepare("DELETE FROM ms_ser  WHERE nm_ser = ? AND nm_zpo = ?")->execute([$nm_ser, $nm_zpo]);
        $conn->prepare("UPDATE sprser SET st_dk='1' WHERE nm_ser = ? AND nm_zpo = ?")->execute([$nm_ser, $nm_zpo]);
        tc_return(['success' => true]);
        break;

    // Расход/продажа товара с pr_aa>0: выбор существующих S/N из остатка склада
    // (не свободный ввод, как при приходе) — см. get_available_serials/consume_serial_numbers.
    case 'get_available_serials':
        $kd_im = (int)($input['kd_im'] ?? 0);
        $nm_sk = (int)($input['nm_sk'] ?? 0);
        if (!$kd_im || !$nm_sk) { tc_return(['success' => false, 'error' => 'kd_im and nm_sk required']); break; }
        tc_return(get_available_serials($conn, $kd_im, $nm_sk));
        break;

    case 'consume_serial_numbers':
        $nm_zpo = (int)($input['nm_zpo'] ?? 0);
        $nm_zpr = (int)($input['nm_zpr'] ?? 0);
        $kd_im  = (int)($input['kd_im']  ?? 0);
        $nm_sk  = (int)($input['nm_sk']  ?? 0);
        $serials = $input['serials'] ?? [];
        if (!$nm_zpo || !$nm_zpr || !$kd_im || !is_array($serials) || !$serials) {
            tc_return(['success' => false, 'error' => 'nm_zpo, nm_zpr, kd_im and serials required']);
            break;
        }
        tc_return(consume_serial_numbers($conn, $nm_zpo, $nm_zpr, $kd_im, $nm_sk, $serials));
        break;

    case 'get_report_data':
        // Данные для печати документа прихода (и других типов)
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }

        // Шапка документа
        $stmt = $conn->prepare("
            SELECT d.nm_zp, d.kd_dk, d.dt_dk, d.kd_op, d.nm_sk, d.kd_ps, d.kd_kl,
                   d.nm_zak, d.text, d.st_dk, d.pr_ch,
                   p.im_ps AS supplier_name,
                   s.im_sk AS warehouse_name,
                   k.im_kl AS customer_name,
                   u.im_p  AS user_name
            FROM ms_dok d
            LEFT JOIN sprps p ON p.kd_ps = d.kd_ps
            LEFT JOIN sprsk s ON s.nm_sk  = d.nm_sk
            LEFT JOIN sprkl k ON k.kd_kl  = d.kd_kl
            LEFT JOIN sprus u ON u.kd_p   = d.pr_us
            WHERE d.nm_zp = ?
        ");
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { tc_return(['success' => false, 'error' => 'Document not found']); break; }

        // Строки документа
        $stmt = $conn->prepare("
            SELECT o.nm_zp, o.kd_im, o.kd_st, o.ed_iz,
                   o.kol_op, o.sm_op, o.bs_iz,
                   o.kol_op * o.sm_op AS total_price,
                   o.kol_op * o.bs_iz AS total_cost,
                   i.im_tb  AS item_name,
                   i.im_tb2 AS item_name2
            FROM ms_opr o
            LEFT JOIN sprim i ON i.kd_im = o.kd_im
            WHERE o.nm_zpd = ?
            ORDER BY o.nm_zp
        ");
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Серийные номера (опционально) — одним запросом на все строки сразу
        // (WHERE nm_zpo IN (...)), не по одному SELECT на строку.
        $serials = [];
        if ($lines) {
            $lineIds = array_column($lines, 'nm_zp');
            $ph = implode(',', array_fill(0, count($lineIds), '?'));
            $s = $conn->prepare("SELECT nm_zpo, nm_ser, nm_srp FROM sprser WHERE nm_zpo IN ($ph) AND st_dk='0'");
            $s->execute($lineIds);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $serials[(int)$row['nm_zpo']][] = ['nm_ser' => $row['nm_ser'], 'nm_srp' => $row['nm_srp']];
            }
        }

        tc_return(['success' => true, 'doc' => $doc, 'lines' => $lines, 'serials' => $serials]);
        break;

    case 'get_reservation_lines':
        tc_return(get_reservation_lines($conn, $input));
        break;

    case 'get_reservations':
        tc_return(get_reservations($conn, $input));
        break;

    case 'get_batch_reservations':
        $nm_zpo = (int)($input['nm_zpo'] ?? 0);
        if (!$nm_zpo) { tc_return(['success' => false, 'error' => 'nm_zpo required']); break; }
        tc_return(get_batch_reservations($conn, $nm_zpo));
        break;

    case 'add_reservation':
        tc_return(add_reservation($conn, $input));
        break;

    case 'delete_reservation':
        tc_return(delete_reservation($conn, $input));
        break;

    case 'get_sums':
        tc_return(get_sums($conn, $input));
        break;

    case 'get_sprsm':
        tc_return(get_sprsm($conn));
        break;

    case 'add_sum':
        tc_return(add_sum($conn, $input));
        break;

    case 'update_sum':
        tc_return(update_sum($conn, $input));
        break;

    case 'delete_sum':
        tc_return(delete_sum($conn, $input));
        break;

    // ── Personal / Executors (ms_rab) ──────────────────────────────────
    case 'get_rab':
        tc_return(get_rab($conn, $input));
        break;
    case 'get_sprkl':
        tc_return(get_sprkl($conn));
        break;
    case 'get_sprpd':
        tc_return(get_sprpd($conn));
        break;
    case 'add_rab':
        tc_return(add_rab($conn, $input));
        break;
    case 'update_rab':
        tc_return(update_rab($conn, $input));
        break;
    case 'delete_rab':
        tc_return(delete_rab($conn, $input));
        break;

    // ── POS ──────────────────────────────────────────────────────────────
    case 'pos_lookup':
        $query  = trim($input['query'] ?? '');
        $nm_sk  = (int)($input['nm_sk'] ?? 0);
        $lg     = (int)($input['lg']    ?? 1);
        if ($query === '') { tc_return(['success' => false, 'error' => 'query required']); break; }
        tc_return(pos_lookup_item($conn, $query, $nm_sk, $lg));
        break;

    case 'pos_sell':
        $items   = $input['items']   ?? [];
        $user_id = (int)($input['user_id'] ?? 1);
        $dt_dk   = $input['dt_dk']   ?? date('Y-m-d');
        $nm_ka   = (int)($input['nm_ka'] ?? 0);
        if (empty($items)) { tc_return(['success' => false, 'error' => 'items required']); break; }
        tc_return(pos_sell_items($conn, $items, $user_id, $dt_dk, $nm_ka));
        break;

    // Превью налога по корзине ДО продажи — Total в POS должен показывать
    // налог сразу, не дожидаясь F1 Sell (см. pos_preview_cart_tax).
    case 'pos_preview_tax':
        $items = $input['items'] ?? [];
        $dt_dk = $input['dt_dk'] ?? date('Y-m-d');
        tc_return(pos_preview_cart_tax($conn, $items, $dt_dk));
        break;

    case 'pos_daily_total':
        $dt_dk = $input['dt_dk'] ?? date('Y-m-d');
        tc_return(pos_daily_total($conn, $dt_dk));
        break;

    case 'pos_get_pricelists':
        $stmt = $conn->prepare("SELECT kd_ds, im_ds FROM sprds WHERE pr_dl IS NULL OR pr_dl != '1' ORDER BY im_ds");
        $stmt->execute();
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    // ── Discount (sprds) — имя + период + процент, накладывается сверх базовой цены ──
    case 'discount_get_all':
        tc_return(discount_get_all($conn));
        break;

    case 'discount_create':
        tc_return(discount_create($conn, $input['im_ds'] ?? '', $input['dt_from'] ?? null, $input['dt_to'] ?? null, $input['pr_skd'] ?? 0));
        break;

    case 'discount_update':
        tc_return(discount_update($conn, $input['kd_ds'] ?? 0, $input['im_ds'] ?? '', $input['dt_from'] ?? null, $input['dt_to'] ?? null, $input['pr_skd'] ?? 0));
        break;

    case 'discount_delete':
        tc_return(discount_delete($conn, $input['kd_ds'] ?? 0));
        break;

    case 'pos_get_discount_price':
        $kd_ds = (int)($input['kd_ds'] ?? 0);
        $dt_dk = $input['dt_dk'] ?? date('Y-m-d');
        tc_return(discount_resolve_percent($conn, $kd_ds, $dt_dk));
        break;

    case 'pos_daily_report':
        $dt_dk = $input['dt_dk'] ?? date('Y-m-d');
        $lg    = (int)($input['lg'] ?? 0);
        tc_return(pos_daily_report($conn, $dt_dk, $lg));
        break;

    // Реестр продаж за период (F5 REPORT), с налогом по каждому чеку —
    // short/full режимы разворачиваются на фронте из одного и того же ответа.
    case 'pos_period_register':
        $dt_from = $input['dt_from'] ?? date('Y-m-d');
        $dt_to   = $input['dt_to']   ?? date('Y-m-d');
        $lg      = (int)($input['lg'] ?? 0);
        tc_return(pos_period_register($conn, $dt_from, $dt_to, $lg));
        break;

    // ── Calculate (FmOpSum) ──
    case 'calc_sync':         tc_return(calc_sync($conn, $input));         break;
    case 'calc_from_dollar':  tc_return(calc_from_dollar($conn, $input));  break;
    case 'calc_to_dollar':    tc_return(calc_to_dollar($conn, $input));    break;
    case 'calc_add_expenses': tc_return(calc_add_expenses($conn, $input)); break;
    case 'calc_margin':       tc_return(calc_margin($conn, $input));       break;
    case 'calc_round':        tc_return(calc_round($conn, $input));        break;
    case 'calc_clear':        tc_return(calc_clear($conn, $input));        break;

    // ── User Access (Level 2) ──
    case 'get_user_access':
        // $input['user_id'] — ВСЕГДА вошедший пользователь (подменяется токеном в
        // гейте выше). Права ДРУГОГО пользователя (окно User Access) приходят в
        // target_user_id — иначе окно показывало права самого админа, а не выбранного.
        $user_id = (int)($input['user_id'] ?? 0);
        $target_id = (int)($input['target_user_id'] ?? 0);
        if ($target_id && $target_id !== $user_id) {
            $meStmt = $conn->prepare("SELECT st_p FROM sprus WHERE kd_p = ?");
            $meStmt->execute([$user_id]);
            if ((int)($meStmt->fetchColumn() ?: 0) < 9) {
                http_response_code(403);
                tc_return(['success' => false, 'error' => 'Admin access required']);
                break;
            }
            $user_id = $target_id;
        }
        $access = [];
        $level = 1;   // неизвестный пользователь — минимальный уровень, не админ (L-03)
        if ($user_id) {
            // Уровень пользователя из sprus
            $uStmt = $conn->prepare("SELECT st_p FROM sprus WHERE kd_p = ?");
            $uStmt->execute([$user_id]);
            $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            $level = (int)($uRow['st_p'] ?? 1);
            if ($level === 0) $level = 1;

            // Правила из sprset — все правила для этого пользователя,
            // отсортированные по st_s ASC (высший уровень побеждает)
            $stmt = $conn->prepare("
                SELECT st_fr, st_rl, st_tp, st_ft, st_s
                FROM sprset WHERE kd_p = ?
                ORDER BY st_s ASC
            ");
            $stmt->execute([$user_id]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $form = $row['st_fr'];
                $elem = $row['st_rl'];
                $val  = strtolower($row['st_ft'] ?? 'true') !== 'false';
                // Первое правило (с наименьшим st_s) побеждает
                if (!isset($access[$form][$elem])) {
                    if (!isset($access[$form])) $access[$form] = [];
                    $access[$form][$elem] = $val;
                }
            }
        }
        tc_return(['success' => true, 'access' => $access, 'level' => $level]);
        break;

    case 'save_user_access':
        // Кому назначаем — target_user_id; кто назначает — вошедший админ из токена
        // ($input['user_id'] подменён гейтом). Раньше целевой id приходил в user_id и
        // затирался токеном: правила записывались самому админу, а admin_id брался из
        // тела запроса и мог быть любым.
        $user_id   = (int)($input['target_user_id'] ?? 0);
        $admin_id  = (int)($input['user_id'] ?? 0);
        $rules     = $input['rules'] ?? [];
        if (!$user_id) { tc_return(['success' => false, 'error' => 'target_user_id required']); break; }

        // Уровень админа, который назначает правила. Действие admin-only (гейт выше), но уровень не
        // додумываем: неизвестный автор — отказ, а не «уровень 9 по умолчанию» (аудит A2-12)
        $aStmt = $conn->prepare("SELECT st_p FROM sprus WHERE kd_p = ?");
        $aStmt->execute([$admin_id]);
        $admin_level = (int)($aStmt->fetchColumn() ?: 0);
        if ($admin_level < 9) {
            http_response_code(403);
            tc_return(['success' => false, 'error' => 'Admin access required']);
            break;
        }

        // Уровень целевого пользователя (admin-only действие: админ может назначать правила любому)
        $tStmt = $conn->prepare("SELECT st_p FROM sprus WHERE kd_p = ?");
        $tStmt->execute([$user_id]);
        $target_level = (int)($tStmt->fetchColumn() ?: 1);

        // Удалить только правила которые создал этот уровень или ниже
        // (не трогать правила от более высокого уровня)
        $conn->prepare("DELETE FROM sprset WHERE kd_p = ? AND st_s >= ?")->execute([$user_id, $admin_level]);

        $ins = $conn->prepare("INSERT INTO sprset (kd_p, st_s, st_p, kd_pf, st_fr, st_rl, st_tp, st_ft) VALUES (?,?,?,?,?,?,?,?)");
        foreach ($rules as $r) {
            $ins->execute([
                $user_id, $admin_level, $target_level, $admin_id,
                $r['form'] ?? '', $r['element'] ?? '',
                $r['type'] ?? 'VISIBLE', $r['value'] ?? 'FALSE',
            ]);
        }
        tc_return(['success' => true, 'rules_saved' => count($rules)]);
        break;

    // ── User Queries (sprzp) ──
    case 'get_queries':
        $stmt = $conn->query("SELECT kd_zp, im_zp, op_zp FROM sprzp WHERE pr_dl IS NULL OR pr_dl != '1' ORDER BY im_zp");
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    // tx_zp хранит СТРУКТУРУ (JSON: {field: [codes...]}), не SQL-текст —
    // см. reports/report_query_helper.php docblock (QUERY_FILTER_FIELDS —
    // тот же белый список полей, держать в синхроне). Раньше QueryBuilderDialog.js
    // собирал готовый SQL на клиенте и он вклеивался в запросы без
    // параметризации — SQL-инъекция и здесь, и в отчётах (аудит 2026-07-23).
    case 'save_query':
        $tx_zp_raw = $input['tx_zp'] ?? '';
        if (!is_string($tx_zp_raw)) { tc_return(['success' => false, 'error' => 'tx_zp must be a JSON string']); break; }
        json_decode($tx_zp_raw); // валидируем, что это действительно JSON, не сырой SQL/мусор
        if ($tx_zp_raw !== '' && json_last_error() !== JSON_ERROR_NONE) {
            tc_return(['success' => false, 'error' => 'tx_zp must be JSON (field -> [codes])']);
            break;
        }
        $conn->prepare("INSERT INTO sprzp (im_zp, tx_zp, op_zp) VALUES (?,?,?)")
             ->execute([$input['im_zp'] ?? '', $tx_zp_raw, $input['op_zp'] ?? '']);
        tc_return(['success' => true, 'kd_zp' => $conn->lastInsertId()]);
        break;

    case 'count_query_results':
        // Белый список — см. reports/report_query_helper.php::QUERY_FILTER_FIELDS.
        $QUERY_FILTER_FIELDS = ['kd_ps' => 'kd_ps', 'nm_sk' => 'nm_sk', 'kd_im' => 'kd_im', 'pr_ch' => 'pr_ch', 'kd_tg' => 'kd_tg'];
        $filters = $input['filters'] ?? [];
        if (!is_array($filters)) $filters = [];
        try {
            $parts = [];
            $params = [];
            foreach ($filters as $field => $values) {
                if (!isset($QUERY_FILTER_FIELDS[$field]) || !is_array($values) || empty($values)) continue;
                $col = $QUERY_FILTER_FIELDS[$field];
                $placeholders = implode(',', array_fill(0, count($values), '?'));
                $parts[] = "(o.{$col} IN ($placeholders))";
                foreach ($values as $v) $params[] = (int)$v;
            }
            if (!$parts) { tc_return(['success' => true, 'count' => 0]); break; }
            $sqlFragment = ' AND (' . implode(' AND ', $parts) . ')';
            $stmt = $conn->prepare("SELECT COUNT(DISTINCT o.nm_zpd) AS cnt FROM ms_opr o WHERE o.st_dk = '0' AND (o.pr_dl IS NULL OR o.pr_dl != '1') $sqlFragment");
            $stmt->execute($params);
            $count = (int)$stmt->fetchColumn();
            tc_return(['success' => true, 'count' => $count]);
        } catch (Exception $e) {
            tc_return(['success' => false, 'count' => 0, 'error' => client_error($e)]);
        }
        break;

    case 'delete_query':
        $conn->prepare("DELETE FROM sprzp WHERE kd_zp = ?")->execute([(int)($input['kd_zp'] ?? 0)]);
        tc_return(['success' => true]);
        break;

    // ── Import ── (logic in database/import.php — text-in, code-out resolver)
    case 'import_reference_row':
        ref_guard_or_fail($conn, $input, true);
        tc_return(import_reference_row($conn, $input['table'] ?? '', $input));
        break;

    case 'import_stock':
        tc_return(import_stock($conn, $input));
        break;

    case 'import_bom':
        tc_return(import_bom($conn, $input));
        break;

    // ── Price Lists (sprprs + ms_prs) ──
    case 'pricelist_get_all':
        tc_return(pricelist_get_all($conn));
        break;

    case 'pricelist_create':
        tc_return(pricelist_create($conn, $input['im_prs'] ?? '', (int)($input['kd_ps'] ?? 0)));
        break;

    case 'pricelist_delete':
        tc_return(pricelist_delete($conn, $input['kd_prs'] ?? 0));
        break;

    case 'pricelist_get_item_price':
        tc_return(pricelist_get_item_price($conn, $input['kd_prs'] ?? 0, $input['kd_im'] ?? 0));
        break;

    case 'pricelist_get_lines':
        tc_return(pricelist_get_lines($conn, $input['kd_prs'] ?? 0));
        break;

    case 'pricelist_copy_from_warehouse':
        tc_return(pricelist_copy_from_warehouse($conn, $input['kd_prs'] ?? 0, $input['nm_sk'] ?? 0, $input['search'] ?? ''));
        break;

    case 'pricelist_copy_from_pricelist':
        tc_return(pricelist_copy_from_pricelist($conn, $input['kd_prs'] ?? 0, $input['src_kd_prs'] ?? 0, $input['search'] ?? ''));
        break;

    case 'pricelist_add_line':
        tc_return(pricelist_add_line($conn, $input['kd_prs'] ?? 0, $input['kd_im'] ?? 0, $input['sm_sp'] ?? 0));
        break;

    case 'pricelist_delete_line':
        tc_return(pricelist_delete_line($conn, $input['nm_zp'] ?? 0));
        break;

    case 'pricelist_update_line_price':
        tc_return(pricelist_update_line_price($conn, $input['nm_zp'] ?? 0, $input['sm_sp'] ?? 0));
        break;

    case 'pricelist_adjust_prices':
        tc_return(pricelist_adjust_prices(
            $conn, $input['kd_prs'] ?? 0,
            isset($input['percent']) && $input['percent'] !== '' ? (float)$input['percent'] : null,
            isset($input['amount']) && $input['amount'] !== '' ? (float)$input['amount'] : null,
            $input['lines'] ?? null
        ));
        break;

    // ── System Settings (sprarm) ──
    case 'get_sprarm':
        $stmt = $conn->query("SELECT * FROM sprarm LIMIT 1");
        tc_return(['success' => true, 'data' => $stmt->fetch(PDO::FETCH_ASSOC) ?: []]);
        break;

    case 'update_sprarm':
        // Значения проверяются по типу поля. Раньше шло как есть (мусорная дата закрытого периода
        // или нечисловой курс), а «LIMIT 1» в UPDATE не переносим на SQLite (L-02). sprarm — одна
        // строка системных настроек, LIMIT не нужен.
        $sets = []; $params = [];
        foreach (['kr_dol','dt_zk','kd_ps','kd_pos'] as $f) {
            if (!isset($input[$f])) continue;
            $v = $input[$f];
            if ($f === 'kr_dol') {
                if (!is_numeric($v) || (float)$v <= 0) tc_return(['success' => false, 'error' => 'kr_dol must be a positive number']);
                $v = (float)$v;
            } elseif ($f === 'dt_zk') {
                $iso = ($v === '' || $v === null) ? '' : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) && strtotime((string)$v) !== false ? (string)$v : null);
                if ($iso === null) tc_return(['success' => false, 'error' => 'dt_zk must be YYYY-MM-DD']);
                $v = ($iso === '') ? null : $iso;
            } else {
                $v = (int)$v;
            }
            $sets[] = "$f = ?"; $params[] = $v;
        }
        if ($sets) {
            $conn->prepare("UPDATE sprarm SET " . implode(', ', $sets))->execute($params);
        }
        tc_return(['success' => true]);
        break;

    // ── Order Variants ──
    case 'save_order_variant':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        $name   = $input['ver_name'] ?? '';
        if (!$nm_zpd) { tc_return(['success' => false, 'error' => 'nm_zpd required']); break; }
        // Текущий максимальный номер
        $maxV = $conn->prepare("SELECT COALESCE(MAX(ver_num),0) FROM ms_opr_ver WHERE nm_zpd = ?");
        $maxV->execute([$nm_zpd]);
        $ver = (int)$maxV->fetchColumn() + 1;
        if (!$name) $name = "Variant $ver";
        // Снимок текущих строк
        $lines = $conn->prepare("
            SELECT o.kd_im, o.kd_st, o.kol_op, o.sm_op, o.sm_op1, o.ed_iz, o.pr_op,
                   COALESCE(i.im_tb,'') AS nm_im
            FROM ms_opr o LEFT JOIN sprim i ON i.kd_im = o.kd_im
            WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
            ORDER BY o.nm_zp
        ");
        $lines->execute([$nm_zpd]);
        $data = $lines->fetchAll(PDO::FETCH_ASSOC);
        $total = array_sum(array_map(fn($r) => (float)$r['kol_op'] * (float)$r['sm_op'], $data));
        $conn->prepare("
            INSERT INTO ms_opr_ver (nm_zpd, ver_num, ver_name, ver_data, ver_total)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([$nm_zpd, $ver, $name, json_encode($data, JSON_UNESCAPED_UNICODE), round($total, 2)]);
        tc_return(['success' => true, 'ver_num' => $ver, 'ver_name' => $name]);
        break;

    case 'get_order_variants':
        $nm_zpd = (int)($input['nm_zpd'] ?? 0);
        $stmt = $conn->prepare("SELECT nm_zp, ver_num, ver_name, ver_date, ver_total FROM ms_opr_ver WHERE nm_zpd = ? ORDER BY ver_num");
        $stmt->execute([$nm_zpd]);
        tc_return(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
        break;

    case 'load_order_variant':
        $nm_zp_ver = (int)($input['nm_zp'] ?? 0);
        if (!$nm_zp_ver) { tc_return(['success' => false, 'error' => 'nm_zp required']); break; }
        $ver = $conn->prepare("SELECT * FROM ms_opr_ver WHERE nm_zp = ?");
        $ver->execute([$nm_zp_ver]);
        $verRow = $ver->fetch(PDO::FETCH_ASSOC);
        if (!$verRow) { tc_return(['success' => false, 'error' => 'Variant not found']); break; }
        $nm_zpd = (int)$verRow['nm_zpd'];
        $lines = json_decode($verRow['ver_data'], true);
        // Проверки ДО удаления: битый снимок раньше приводил к DELETE всех строк и последующему
        // падению цикла — строки терялись (I-02). И только для непроведённого заказа (kd_op=4).
        if (!is_array($lines)) { tc_return(['success' => false, 'error' => 'Variant data is corrupted']); break; }
        $dok = $conn->prepare("SELECT kd_dk, kd_op, dt_dk, nm_sk, st_dk FROM ms_dok WHERE nm_zp = ?");
        $dok->execute([$nm_zpd]);
        $d = $dok->fetch(PDO::FETCH_ASSOC);
        if (!$d) { tc_return(['success' => false, 'error' => 'Document not found']); break; }
        if ((string)$d['kd_op'] !== '4' || $d['st_dk'] !== '1') {
            tc_return(['success' => false, 'error' => 'Variant can be loaded only into an unprocessed order']); break;
        }
        try {
            $conn->beginTransaction();
            // Удалить текущие НЕпроведённые строки и восстановить из снимка — одной транзакцией
            $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1'")->execute([$nm_zpd]);
            $ins = $conn->prepare("
                INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_op1, ed_iz, pr_op, st_dk)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'1')
            ");
            foreach ($lines as $ln) {
                $ins->execute([
                    $nm_zpd, $d['kd_dk'], $d['kd_op'], $d['dt_dk'], $d['nm_sk'],
                    (int)$ln['kd_im'], $ln['kd_st'] ?? '', (float)$ln['kol_op'],
                    (float)$ln['sm_op'], (float)($ln['sm_op1'] ?? 0),
                    $ln['ed_iz'] ?? '', $ln['pr_op'] ?? '+',
                ]);
            }
            $conn->commit();
        } catch (Exception $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            tc_return(['success' => false, 'error' => 'Could not load variant']); break;
        }
        tc_return(['success' => true, 'lines' => count($lines), 'ver_name' => $verRow['ver_name']]);
        break;

    case 'delete_order_variant':
        $nm_zp = (int)($input['nm_zp'] ?? 0);
        $conn->prepare("DELETE FROM ms_opr_ver WHERE nm_zp = ?")->execute([$nm_zp]);
        tc_return(['success' => true]);
        break;

    // ── Event System ──
    case 'get_event_rules':  tc_return(get_event_rules($conn, $input));  break;
    case 'add_event_rule':   tc_return(add_event_rule($conn, $input));   break;
    case 'delete_event_rule':tc_return(delete_event_rule($conn, $input));break;
    case 'close_event_rule': tc_return(close_event_rule($conn, $input));  break;
    case 'obr_event':        tc_return(obr_event($conn, $input));        break;
    case 'get_event_log':    tc_return(get_event_log($conn, $input));    break;

    // ── Warehouse Stock ──
    case 'get_warehouse_stock_all': tc_return(get_warehouse_stock_all($conn, $input)); break;

    // ── RASSUMD / RASSUMREL ──
    case 'rassumd':    tc_return(rassumd($conn, $input));    break;
    case 'rassumrel':  tc_return(rassumrel($conn, $input));  break;
    case 'rasprod':            tc_return(rasprod($conn, $input));            break;
    case 'process_serv_dok':   tc_return(process_service_doc($conn, (int)($input['nm_zpd'] ?? 0), (int)($input['user_id'] ?? 1))); break;

    // ── Mass Rollback ──
    case 'mass_rollback': tc_return(mass_rollback($conn, $input)); break;

    // ── BOM / Assemblies (FmSPRIZ) ──
    case 'get_assemblies':            tc_return(get_assemblies($conn, $input));            break;
    case 'add_assembly':              tc_return(add_assembly($conn, $input));              break;
    case 'update_assembly_batch':     tc_return(update_assembly_batch($conn, $input['nm_zp'] ?? 0, $input['kl_bl'] ?? 1)); break;
    case 'delete_assembly':           tc_return(delete_assembly($conn, $input));           break;
    case 'get_assembly_components':   tc_return(get_assembly_components($conn, $input));   break;
    case 'add_assembly_component':    tc_return(add_assembly_component($conn, $input));    break;
    case 'update_assembly_component': tc_return(update_assembly_component($conn, $input)); break;
    case 'delete_assembly_component': tc_return(delete_assembly_component($conn, $input)); break;
    case 'calculate_assembly_cost':   tc_return(calculate_assembly_cost($conn, $input));   break;
    case 'expand_bom':                tc_return(expand_bom($conn, $input));                break;
    case 'delete_product_line':       tc_return(delete_product_line($conn, (int)($input['nm_zp'] ?? 0))); break;
    case 'get_doc_products':          tc_return(get_doc_products($conn, $input));          break;
    case 'add_doc_product':           tc_return(add_doc_product($conn, $input));           break;
    case 'remove_doc_product':        tc_return(remove_doc_product($conn, $input));        break;
    case 'expand_doc_products':       tc_return(expand_doc_products($conn, $input));       break;

    // ── History (FPRICE) ──
    case 'get_item_operations':   tc_return(get_item_operations($conn, $input));   break;
    case 'get_item_stock':        tc_return(get_item_stock($conn, $input));        break;
    case 'get_item_reservations': tc_return(get_item_reservations($conn, $input)); break;

    // ── Location (FmLocation) ──
    case 'get_locations':    tc_return(get_locations($conn, $input));    break;
    case 'place_location':   tc_return(place_location($conn, $input));   break;
    case 'clear_location':   tc_return(clear_location($conn, $input));   break;

    // ── Location — Tools (управление сеткой ячеек, не привязано к документу) ──
    case 'create_location_cell':
        tc_return(create_location_cell($conn, $input['kd_lc'] ?? '', $input['nm_sk'] ?? 0));
        break;
    case 'delete_location_cell':
        tc_return(delete_location_cell($conn, $input['nm_zp'] ?? 0));
        break;
    case 'set_location_item':
        tc_return(set_location_item($conn, $input['nm_zp'] ?? 0, $input['kd_im'] ?? 0, $input['kd_st'] ?? ''));
        break;

    /**
     * Необработанная ошибка в браузере (window.onerror / unhandledrejection,
     * см. app.js) — публичное действие (ошибки бывают и до логина), но если
     * пришёл валидный token — резолвим user_id вручную, т.к. публичные
     * action'ы не проходят через центральный auth-гейт выше.
     */
    case 'log_client_error':
        $clientUserId = null;
        if (!empty($input['token'])) {
            $auth = get_user_by_token($conn, $input['token']);
            if (!empty($auth['authenticated'])) $clientUserId = (int)($auth['user_id'] ?? 0);
        }
        log_write('error', [
            'user_id' => $clientUserId,
            'source'  => 'js',
            'action'  => substr((string)($input['context'] ?? ''), 0, 64),
            'message' => substr((string)($input['message'] ?? ''), 0, 2000),
            'trace'   => substr((string)($input['stack'] ?? ''), 0, 4000),
            'url'     => substr((string)log_safe_url($input['url'] ?? ''), 0, 255),
        ], $clientUserId ? 20971520 : 1048576);   // без входа — не больше 1 МБ в день (A2-05)
        tc_return(['success' => true]);
        break;

    /**
     * Tools → Log Viewer (admin-only). type: 'action'|'error'. day: 1..31
     * (число месяца — совпадает с именем файла, см. services/Logger.php).
     */
    case 'get_logs':
        $type = ($input['type'] ?? 'action') === 'error' ? 'error' : 'action';
        $day  = (int)($input['day'] ?? date('j'));
        $search = (string)($input['search'] ?? '');
        tc_return(['success' => true, 'data' => log_read($type, $day, $search)]);
        break;

    /**
     * Unknown action
     */
    default:
        tc_return(['success' => false, 'error' => 'Unknown action']);
        break;
}

?>

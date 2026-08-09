<?php
//==================================================================================================
// IMS2 — EXTERNAL API (сайт заказчика)
// Отдельный вход, отдельная авторизация (X-API-Key), узкий whitelist действий.
// НЕ переиспользует токен-гейт server.php — сайт заказчика не имеет сессии оператора.
//==================================================================================================

error_reporting(E_ALL ^ E_DEPRECATED);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'php-error.log');

date_default_timezone_set('UTC');

require_once __DIR__ . '/services/DBConnection.php';
require_once __DIR__ . '/database.php';

header('Content-Type: application/json');

function tc_return($data) {
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    tc_return(['success' => false, 'error' => 'POST required']);
}

try {
    $conn = DBConnection::getInstance()->connect();
} catch (Exception $e) {
    http_response_code(500);
    tc_return(['success' => false, 'error' => 'Database connection failed']);
}

// ── Auth: X-API-Key → api_clients ────────────────────────────────────────

$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($apiKey === '') {
    http_response_code(401);
    tc_return(['success' => false, 'error' => 'X-API-Key header required']);
}

$stmt = $conn->prepare("SELECT * FROM api_clients WHERE api_key_hash = ? AND active = 1");
$stmt->execute([hash('sha256', $apiKey)]);
$client = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$client) {
    http_response_code(401);
    tc_return(['success' => false, 'error' => 'Invalid or inactive API key']);
}

// Системный пользователь, от чьего имени регистрируются pr_us/dt_us полей
// (см. sprus.kd_p=3 "api_website", создан в миграции api_clients).
$API_USER_ID = 3;

// ── Whitelist действий ────────────────────────────────────────────────────

$ALLOWED_ACTIONS = [
    'create_order', 'cancel_order',
    'record_sale', 'cancel_sale',
    'add_customer', 'get_customer_info',
    'get_order_info', 'get_sale_info',
];

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

$action = trim($input['action'] ?? '');
if ($action === '' || !in_array($action, $ALLOWED_ACTIONS, true)) {
    http_response_code(400);
    tc_return(['success' => false, 'error' => 'Unknown or missing action']);
}

// allowed_actions на клиенте — задел на будущее (разные ключи с разными правами).
if (!empty($client['allowed_actions'])) {
    $clientAllowed = json_decode($client['allowed_actions'], true) ?: [];
    if (!in_array($action, $clientAllowed, true)) {
        http_response_code(403);
        tc_return(['success' => false, 'error' => 'Action not permitted for this API key']);
    }
}

// ── Роутинг ──────────────────────────────────────────────────────────────

switch ($action) {
    case 'create_order':
        tc_return(api_create_order($conn, $input));

    case 'cancel_order':
        tc_return(api_cancel_order($conn, $input));

    case 'record_sale':
        tc_return(api_record_sale($conn, $input, $API_USER_ID));

    case 'cancel_sale':
        tc_return(api_cancel_sale($conn, $input, $API_USER_ID));

    case 'add_customer':
        tc_return(api_add_customer($conn, $input));

    case 'get_customer_info':
        tc_return(api_get_customer_info($conn, $input['kd_ps'] ?? 0));

    case 'get_order_info':
        tc_return(api_get_order_info($conn, $input['nm_zp'] ?? 0));

    case 'get_sale_info':
        tc_return(api_get_sale_info($conn, $input['nm_zp'] ?? 0));
}

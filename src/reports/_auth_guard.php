<?php
/**
 * _auth_guard.php — обязательная проверка токена для ВСЕХ отчётов.
 *
 * Отчёты — отдельные PHP-файлы, открываемые напрямую через window.open()
 * (не через server.php?action=), поэтому общий auth-gate из server.php их
 * не защищал вообще: любой человек с URL, без логина, читал полные данные
 * о продажах/остатках/ценах/компаниях/долгах (см. аудит 2026-07-23).
 *
 * Подключать ПЕРВОЙ строкой после require DBConnection.php, до любого
 * вывода/запроса к БД. Токен приходит как ?token=... (window.open с query-
 * строкой — см. openReport() в api.js, который его туда добавляет).
 */
declare(strict_types=1);

require_once __DIR__ . '/../database/core.php';
require_once __DIR__ . '/../services/Logger.php';

$conn = DBConnection::getInstance()->connect();
$token = $_REQUEST['token'] ?? '';
$auth = get_user_by_token($conn, $token);

if (empty($auth['authenticated'])) {
    log_write('error', [
        'user_id' => null,
        'source'  => 'report',
        'action'  => basename($_SERVER['SCRIPT_NAME'] ?? '', '.php'),
        'message' => 'Not authenticated',
        'trace'   => '',
        'url'     => substr(log_safe_url($_SERVER['REQUEST_URI'] ?? ''), 0, 255),
    ]);
    http_response_code(401);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not authenticated';
    exit;
}

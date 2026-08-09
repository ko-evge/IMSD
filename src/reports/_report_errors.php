<?php
/**
 * Единый выход для ошибок отчёта (missing param / not found) — раньше каждый
 * report.php писал die('...') без статуса (200 OK с текстом ошибки) или
 * http_response_code(...) по-разному в разных файлах; любой внешний
 * мониторинг/вызывающий код, читающий HTTP-статус, тихо считал такие ответы
 * успешными. report_fail() — общая точка, дальше статус не расходится.
 */
declare(strict_types=1);

require_once __DIR__ . '/../services/Logger.php';

function report_fail(int $status, string $message): never {
    // В общий журнал ошибок — отчёты открываются напрямую (window.open),
    // минуя server.php/tc_return() целиком, поэтому раньше такие сбои
    // (например, не заполнен обязательный параметр отчёта) вообще не
    // попадали ни в один лог — см. обсуждение Price List 2026-08-02.
    $params = $_REQUEST;
    unset($params['token']);
    log_write('error', [
        'user_id' => $GLOBALS['auth']['user_id'] ?? null,
        'source'  => 'report',
        'action'  => basename($_SERVER['SCRIPT_NAME'] ?? '', '.php'),
        'message' => $message,
        'trace'   => json_encode($params, JSON_UNESCAPED_UNICODE),
        'url'     => substr(log_safe_url($_SERVER['REQUEST_URI'] ?? ''), 0, 255),
    ]);
    http_response_code($status);
    echo $message;
    exit;
}

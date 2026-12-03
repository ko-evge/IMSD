<?php
/**
 * Общий журнал действий/ошибок (см. server.php — там же были изначально,
 * вынесено сюда, чтобы им могли пользоваться и action-роутер, и отдельные
 * PHP-файлы отчётов в reports/, которые открываются напрямую через
 * window.open(), минуя server.php целиком — см. reports/_report_errors.php,
 * reports/_auth_guard.php).
 *
 * Ротация — слот = число месяца (1..31), т.е. today.log всегда называется
 * по сегодняшней дате — не нужно ничего вычислять, чтобы понять, какой файл
 * текущий. Когда в занятый слот приходит НОВЫЙ месяц — старое содержимое
 * (месячной давности) затирается перед первой записью того же числа.
 *
 * Внутри веб-корня (`ims2/logs/`) — специально, гарантированно доступно на
 * запись тому же процессу, что и код (в отличие от "на уровень выше" — там
 * права зависят от деплоя). HTTP-доступ закрыт НЕ через "вне корня", а через
 * router.php (см. этот файл в корне проекта, подключается флагом `php -S`) —
 * он отдаёт 404 на /logs/* до раздачи файла как статики. Без router'а (или
 * при прямом Apache/nginx без эквивалентного правила) папка снова открыта —
 * см. router.php для деталей и что нужно на других серверах.
 */
declare(strict_types=1);

if (!defined('LOG_DIR')) {
    define('LOG_DIR', dirname(__DIR__) . '/logs');
}

// token в query string даёт полный доступ к сессии (12ч, см. authenticate_user_db) —
// вырезать перед записью в лог, как password/token уже исключены из params в server.php.
function log_safe_url($uri) {
    return preg_replace('/([?&]token=)[^&]+/', '$1***', (string)$uri);
}

function log_write($file, array $row, int $maxBytes = 20971520) {
    if (!is_dir(LOG_DIR)) @mkdir(LOG_DIR, 0700, true); // только владелец процесса
    $row['dt_tm'] = date('Y-m-d H:i:s');
    $slot = (int)date('j'); // число месяца, 1..31 — файл называется по сегодняшней дате
    $path = LOG_DIR . "/{$file}-{$slot}.log";
    if (file_exists($path) && date('Y-m-d', filemtime($path)) !== date('Y-m-d')) {
        @file_put_contents($path, ''); // это число месяца уже встречалось (прошлый месяц) — затираем
    }
    // Потолок размера файла за день: поток запросов (в т.ч. без входа) не должен заполнить диск (A2-05)
    if (is_file($path) && filesize($path) > $maxBytes) return;
    $json = json_encode($row, JSON_UNESCAPED_UNICODE);
    if (strlen($json) > 16384) {   // огромные параметры (импорт) режем, а не пишем целиком
        $row['params'] = '[truncated ' . strlen($json) . ' bytes]';
        $json = json_encode($row, JSON_UNESCAPED_UNICODE);
    }
    @file_put_contents($path, $json . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Читалка для Tools → Log Viewer (admin-only, см. server.php action get_logs).
 * $type: 'action' | 'error'. $day: 1..31 (число месяца — имя файла), по
 * умолчанию сегодня. $search: подстрока, ищется в сырой JSON-строке (проще
 * и быстрее, чем матчить по декодированным полям, а пользователю всё равно
 * — искать можно по любому значению, не только по конкретному полю).
 * Новые записи первыми. Ограничение 1000 строк — файл максимум за месяц,
 * больше не должно накапливаться, но не читать бесконечно на всякий случай.
 */
function log_read($type, $day, $search = '') {
    $day = max(1, min(31, (int)$day));
    $path = LOG_DIR . "/{$type}-{$day}.log";
    if (!is_file($path)) return [];

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    if ($search !== '') {
        $needle = mb_strtolower($search);
        $lines = array_filter($lines, fn($l) => mb_strpos(mb_strtolower($l), $needle) !== false);
    }
    $lines = array_slice(array_reverse($lines), 0, 1000);

    $rows = [];
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (is_array($row)) $rows[] = $row;
    }
    return $rows;
}

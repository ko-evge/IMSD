<?php
/**
 * report_query_helper.php — подстановка пользовательских запросов (sprzp) в отчёты.
 *
 * Использование в отчёте:
 *   require_once __DIR__ . '/../report_query_helper.php';
 *   $qf = get_query_filter($conn);
 *   $where  = "... {$qf['sql']}";
 *   $params = [...своиПараметры, ...$qf['params']];   // ВАЖНО: добавить params!
 *
 * Формат хранения tx_zp — ИЗМЕНЁН 2026-07-23 (аудит безопасности): раньше
 * QueryBuilderDialog.js собирал готовый SQL-текст на клиенте и сохранял его
 * в tx_zp сырым, а report_query_helper.php вклеивал этот текст прямо в SQL
 * без параметризации — SQL-инъекция и через 'sql_fragment' в
 * count_query_results, и через сохранённый запрос → отчёт (server.php,
 * QueryBuilderDialog.js). Теперь tx_zp хранит СТРУКТУРУ (JSON, не SQL):
 *   {"kd_ps": ["83","84"], "nm_sk": ["1"]}
 * — поле → список кодов (OR внутри поля, AND между полями), ТОЛЬКО поля из
 * белого списка ниже. SQL с плейсхолдерами строит эта функция, значения
 * идут отдельным массивом $qf['params'], не текстом.
 *
 * Старые записи sprzp.tx_zp, сохранённые ДО этой правки (сырой SQL-текст,
 * не JSON) — json_decode вернёт null, функция вернёт пустой фильтр вместо
 * исполнения сырого SQL. Нужно пересохранить такие запросы через UI заново.
 */

// Белый список полей — те же 5, что в QueryBuilderDialog.js (FIELDS).
// Ключ JSON → реальное имя колонки (алиас подставляется вызывающим отчётом).
const QUERY_FILTER_FIELDS = [
    'kd_ps' => 'kd_ps',
    'nm_sk' => 'nm_sk',
    'kd_im' => 'kd_im',
    'pr_ch' => 'pr_ch',
    'kd_tg' => 'kd_tg',
];

function get_query_filter($conn, $alias = 'o') {
    $kd_zp = (int)($_REQUEST['kd_zp'] ?? 0);
    $empty = ['sql' => '', 'params' => [], 'name' => '', 'desc' => ''];
    if (!$kd_zp) return $empty;

    $stmt = $conn->prepare("SELECT im_zp, tx_zp, op_zp FROM sprzp WHERE kd_zp = ?");
    $stmt->execute([$kd_zp]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || empty($row['tx_zp'])) return $empty;

    $filters = json_decode(rtrim($row['tx_zp'], "\0"), true);
    if (!is_array($filters)) {
        // Старый формат (сырой SQL-текст) или битый JSON — не исполняем,
        // безопаснее вернуть "нет фильтра", чем рисковать.
        error_log("get_query_filter: tx_zp for kd_zp=$kd_zp is not valid JSON, ignoring (legacy format?)");
        return $empty;
    }

    $parts = [];
    $params = [];
    foreach ($filters as $field => $values) {
        if (!isset(QUERY_FILTER_FIELDS[$field]) || !is_array($values) || empty($values)) continue;
        $col = QUERY_FILTER_FIELDS[$field];
        $placeholders = implode(',', array_fill(0, count($values), '?'));
        $parts[] = "({$alias}.{$col} IN ($placeholders))";
        foreach ($values as $v) $params[] = (int)$v;
    }

    if (!$parts) return $empty;

    return [
        'sql'    => ' AND (' . implode(' AND ', $parts) . ')',
        'params' => $params,
        'name'   => $row['im_zp'] ?? '',
        'desc'   => rtrim($row['op_zp'] ?? '', "\0"),
    ];
}

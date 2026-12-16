<?php
/**
 * Единая точка подключения PForm2 ReportEngine — вместо хардкода
 * '/home/evge/Desktop/PForm2/...' в каждом из ~60 отчётов. Путь ищется
 * по цепочке, ничего не привязано к конкретной машине разработчика.
 */
declare(strict_types=1);


/**
 * ?format=xlsx — тот же отчёт, но на выходе файл Excel вместо HTML;
 * ?format=gridcheck — список блоков, не ложащихся на общую сетку колонок (для разработчика шаблонов).
 * Отчёт работает как обычно и пишет HTML в буфер; в конце запроса буфер
 * превращается в XLSX (HtmlToXlsx). Сами отчёты не меняются — хук один, здесь.
 * Движок при этом помечает числа и даты (data-v), чтобы они попали в Excel
 * числами, а не текстом.
 */
function report_xlsx_hook(): void
{
    static $done = false;
    $format = $_REQUEST['format'] ?? '';
    if ($done || !in_array($format, ['xlsx', 'gridcheck'], true)) {
        return;
    }
    $done = true;
    // Конвертеру нужны расширения PHP dom и zip (пакеты php-xml и php-zip). Без них отвечаем понятным
    // сообщением, а не пустым файлом или HTML вместо Excel.
    if (!class_exists('DOMDocument') || !class_exists('ZipArchive')) {
        http_response_code(501);
        header('Content-Type: text/plain; charset=UTF-8');
        echo "Excel export needs the PHP extensions dom and zip (packages php-xml and php-zip).\n";
        exit;
    }
    ReportEngine::$typedCells = true;
    // Имя файла: отчёт + параметры + время — иначе в «Загрузках» копятся одинаковые report.xlsx.
    $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', basename($_SERVER['SCRIPT_NAME'] ?? 'report', '.php')) ?: 'report';
    $parts = [];
    foreach ($_REQUEST as $k => $v) {
        if (in_array($k, ['token', 'format'], true) || !is_scalar($v) || $v === '' || $v === '0') {
            continue;
        }
        $parts[] = preg_replace('/[^\p{L}\p{N}-]+/u', '_', (string)$v);
    }
    $params = trim(implode('_', $parts), '_');
    if (mb_strlen($params) > 60) {
        $params = mb_substr($params, 0, 60);
    }
    $name .= ($params !== '' ? '_' . $params : '') . '_' . date('Y-m-d_Hi');
    $acc = '';
    // Отчёт может сбрасывать буфер по ходу работы (ob_flush) — обработчик тогда
    // вызывается несколько раз кусками. Копим всё и конвертируем один раз, в конце.
    ob_start(function (string $chunk, int $phase) use ($name, $format, &$acc): string {
        $acc .= $chunk;
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL)) {
            return '';
        }
        $html = $acc;
        // Ошибка отчёта (401, 500 и т.п.) или нет блоков — отдаём как есть, не пустой XLSX.
        if (http_response_code() >= 400 || !str_contains($html, 'pf2-blk')) {
            return $html;
        }
        if ($format === 'gridcheck') {
            // Проверка раскладки: какие блоки не ложатся на общую сетку колонок (см. scripts/check_report_grids.sh).
            header('Content-Type: text/plain; charset=UTF-8');
            $lines = [];
            foreach (HtmlToXlsx::diagnose($html) as $blk => $d) {
                $lines[] = $blk . ': ' . $d['cells'] . ' cols, ' . $d['width'] . 'px, off-grid edges ' . implode(',', $d['off']);
            }
            return $lines ? implode("\n", $lines) . "\n" : "OK\n";
        }
        try {
            $xlsx = HtmlToXlsx::convert($html);
        } catch (Throwable $e) {
            return $html;
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $name . '.xlsx"; filename*=UTF-8\'\'' . rawurlencode($name) . '.xlsx');
        header('Content-Length: ' . strlen($xlsx));
        return $xlsx;
    });
}

$candidates = [];

if ($env = getenv('PFORM2_PATH')) {
    $candidates[] = rtrim($env, '/') . '/ReportEngine/src/ReportEngine.php';
}

// Обычная раскладка при разработке — PForm2 лежит рядом с проектом
// (~/Desktop/ims2 и ~/Desktop/PForm2).
$candidates[] = dirname(__DIR__, 2) . '/PForm2/ReportEngine/src/ReportEngine.php';

// Десктоп-поставка (IMSD и т.п.) — PForm2 упакован внутрь проекта.
$candidates[] = __DIR__ . '/../PForm2/ReportEngine/src/ReportEngine.php';

foreach ($candidates as $path) {
    if (is_file($path)) {
        require_once $path;
        // Excel-вывод — необязательное дополнение: если рядом лежит старый движок без HtmlToXlsx.php
        // (на сервере PForm2 обновляется отдельно от IMS), обычные отчёты должны работать, как раньше.
        if (is_file(dirname($path) . '/HtmlToXlsx.php')) {
            require_once dirname($path) . '/HtmlToXlsx.php';
            report_xlsx_hook();
        }
        return;
    }
}

throw new RuntimeException(
    'PForm2 ReportEngine not found. Set PFORM2_PATH env var, or place PForm2/ ' .
    'next to the project, or bundle it as ' . __DIR__ . '/../PForm2/.'
);

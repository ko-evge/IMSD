<?php
/**
 * report_progress_helper.php — индикатор "отчёт генерируется" для долгих отчётов.
 *
 * НЕ зависит от PForm2 (сам движок шаблонов остаётся независимым ни от чего —
 * см. CLAUDE.md/README PForm2) и НЕ зависит от UIKit (отчёты открываются
 * отдельной вкладкой через window.open(), не внутри основного приложения —
 * у них нет доступа к UIKit.js). Чистый PHP + инлайн HTML/CSS/JS, без внешних
 * файлов и подключений.
 *
 * Как работает: печатает крутящийся спиннер + счётчик "Generating… N rows" в
 * самом начале документа, ДО того как начинается сборка таблиц отчёта, затем
 * report_progress_tick() периодически обновляет счётчик через маленький
 * <script>document.getElementById(...).textContent=...</script> и делает
 * flush() — браузер получает и рендерит это сразу, не дожидаясь конца ответа
 * (стандартный html не ждёт полного документа, чтобы показать уже полученное).
 * report_progress_done() прячет индикатор (тот же приём — inline <script>).
 *
 * Использование в отчёте (после echo '<!DOCTYPE...' и до первого $gen->print()):
 *   require_once __DIR__ . '/../report_progress_helper.php';
 *   report_progress_start();
 *   foreach ($rows as $i => $row) {
 *       $gen->print('data', [...]);
 *       if ($i % 20 === 0) report_progress_tick($i + 1, count($rows));
 *   }
 *   report_progress_done();
 *
 * Не показывает реальный процент там, где общее количество строк заранее
 * неизвестно (report_progress_tick($n) без $total) — просто растущий счётчик,
 * см. обсуждение с пользователем: "что-то должно двигаться/меняться", не
 * обязательно точный прогресс-бар.
 */

function report_progress_start(): void {
    // В режиме Excel (format=xlsx) индикатор не нужен, а ob_flush/flush отправили бы
    // заголовки раньше времени — файл XLSX уже нельзя было бы отдать с нужным типом.
    if (in_array($_REQUEST['format'] ?? '', ['xlsx', 'gridcheck'], true)) return;
    echo <<<'HTML'
<div id="rprog" style="position:fixed;top:12px;right:12px;z-index:9999;background:#fff;border:1px solid #d9d9d9;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,.15);padding:8px 14px;display:flex;align-items:center;gap:8px;font:12px sans-serif;color:#555">
  <span style="display:inline-block;width:14px;height:14px;border:2px solid rgba(0,0,0,.15);border-top-color:#1677ff;border-radius:50%;animation:rprog-spin .8s linear infinite"></span>
  <span id="rprog-text">Generating…</span>
</div>
<style>@keyframes rprog-spin{to{transform:rotate(360deg)}}</style>
HTML;
    // Явный flush — иначе PHP/веб-сервер может буферизовать весь ответ и
    // браузер всё равно ничего не увидит, пока скрипт не закончит работу.
    if (ob_get_level() > 0) @ob_flush();
    @flush();
}

/**
 * @param int      $n     обработано строк на этот момент
 * @param int|null $total если известно общее количество — покажет "N / M rows"
 */
function report_progress_tick(int $n, ?int $total = null): void {
    // В режиме Excel (format=xlsx) индикатор не нужен, а ob_flush/flush отправили бы
    // заголовки раньше времени — файл XLSX уже нельзя было бы отдать с нужным типом.
    if (in_array($_REQUEST['format'] ?? '', ['xlsx', 'gridcheck'], true)) return;
    $label = $total ? "Generating… {$n} / {$total} rows" : "Generating… {$n} rows";
    $safe  = json_encode($label);
    echo "<script>(function(){var e=document.getElementById('rprog-text');if(e)e.textContent={$safe};})();</script>\n";
    if (ob_get_level() > 0) @ob_flush();
    @flush();
}

function report_progress_done(): void {
    // В режиме Excel (format=xlsx) индикатор не нужен, а ob_flush/flush отправили бы
    // заголовки раньше времени — файл XLSX уже нельзя было бы отдать с нужным типом.
    if (in_array($_REQUEST['format'] ?? '', ['xlsx', 'gridcheck'], true)) return;
    echo "<script>(function(){var e=document.getElementById('rprog');if(e)e.style.display='none';})();</script>\n";
    if (ob_get_level() > 0) @ob_flush();
    @flush();
}

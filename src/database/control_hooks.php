<?php
/**
 * control_hooks.php — точки контроля документа (Tools → Control).
 *
 * Идея: перед обработкой документа вызывается набор зарегистрированных
 * проверок (`sprctl`), каждая возвращает true (пропустить) или текст ошибки
 * (запретить обработку). Правила регистрируются в БД (kd_op → имя PHP-функции),
 * а не пишутся условиями внутри process_*_doc — так под конкретного клиента
 * можно включать/выключать/добавлять проверки без правки общего кода.
 *
 * Это НЕ противоречит принципу "система ничего не запрещает, только
 * регистрирует" (core_principle_no_blocking) — контроль тут явно настраиваемое
 * исключение, а не встроенное поведение по умолчанию.
 */

function get_control_hooks($conn, $kd_op) {
    $stmt = $conn->prepare("SELECT * FROM sprctl WHERE kd_op = ? AND pr_akt = 1 ORDER BY kd_ctl");
    $stmt->execute([$kd_op]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_all_control_hooks($conn) {
    $stmt = $conn->query("SELECT * FROM sprctl ORDER BY kd_op, kd_ctl");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Прогоняет зарегистрированные для $kd_op хуки. Хук — обычная PHP-функция
 * с сигнатурой ($conn, $doc, $lines): true | string (текст ошибки).
 * Имя функции берётся из БД, но вызывается только если существует в коде
 * (никакого eval/динамического require чужого файла) — регистрация в БД
 * лишь ВКЛЮЧАЕТ/ВЫКЛЮЧАЕТ уже написанные проверки, не позволяет исполнять
 * произвольный код через данные.
 */
function run_control_hooks($conn, $kd_op, $doc, $lines) {
    foreach (get_control_hooks($conn, $kd_op) as $hook) {
        $fn = $hook['fn_name'];
        // Только функции-хуки с префиксом ctl_: function_exists() сам по себе принимал и встроенные
        // функции PHP, а sprctl доступна на запись (аудит 2026-10-03, L-01)
        if (strncmp((string)$fn, 'ctl_', 4) !== 0 || !function_exists($fn)) continue;
        $result = $fn($conn, $doc, $lines);
        if ($result !== true) {
            return ['ok' => false, 'error' => is_string($result) ? $result : ($hook['im_ctl'] . ': blocked')];
        }
    }
    return ['ok' => true];
}

/**
 * Встроенный демонстрационный хук: запрет продажи/отгрузки ниже себестоимости.
 * sm_op — цена продажи строки, sm_op1 — себестоимость склада на момент выбора
 * партии (уже посчитана и записана в ms_opr при выборе товара — не нужно
 * пересчитывать среднюю по партиям заново).
 */
function ctl_no_sale_below_cost($conn, $doc, $lines) {
    foreach ($lines as $ln) {
        $price = (float)($ln['sm_op']  ?? 0);
        $cost  = (float)($ln['sm_op1'] ?? 0);
        if ($cost > 0 && $price < $cost) {
            $kd_im = $ln['kd_im'] ?? '?';
            return "Control 'No sale below cost': item $kd_im — sale price " .
                   number_format($price, 2) . " is below cost " . number_format($cost, 2) . ".";
        }
    }
    return true;
}

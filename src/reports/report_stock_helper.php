<?php
/**
 * report_stock_helper.php — универсальный механизм получения исторического состояния склада.
 *
 * Создаёт TEMPORARY TABLE tmp_skl (копия ms_skl), откатывает все обработанные
 * операции после $date_to в обратном хронологическом порядке.
 * После вызова tmp_skl содержит состояние склада на конец дня $date_to.
 *
 * Использование:
 *   create_historical_stock($conn, '2026-06-15');
 *   // ... SELECT * FROM tmp_skl ...
 *   // tmp_skl удаляется автоматически при закрытии соединения
 *
 * Для остатка на НАЧАЛО периода: create_historical_stock($conn, date('Y-m-d', strtotime($date_from . ' -1 day')));
 */

/**
 * Переписано 2026-08-01 по образцу старой Delphi-реализации (MS/FmOprP.pas,
 * Procedure InvSk — "расчёт состояния склада на дату"): там всё делалось за
 * ДВА обращения к базе — один запрос читает позиции склада, другой все
 * операции после даты среза (оба отсортированы по позиции), дальше —
 * чистый линейный проход по уже полученным выборкам, без единого SQL-запроса
 * внутри цикла (в Delphi/BDE это был ручной merge двух курсоров; в PHP то
 * же самое проще — fetchAll() обеих выборок и агрегация дельт в PHP-массиве).
 *
 * Старая версия (до этой правки) делала 2-4 SQL-запроса НА КАЖДУЮ операцию
 * (UPDATE/SELECT-проверка/DELETE/иногда INSERT) — на реальных объёмах
 * (тысячи операций за период) это сотни тысяч round-trip'ов на один отчёт.
 * Теперь — фиксированное число запросов (копия таблицы, один SELECT
 * операций, один SELECT существующих позиций, один bulk UPDATE, редкие
 * INSERT только для "воскрешения" физически удалённых партий, один DELETE
 * очистки) независимо от объёма истории.
 */
function create_historical_stock($conn, $date_to, $nm_sk = 0) {
    // 1. Копия ms_skl → tmp_skl
    // DROP TABLE (без TEMPORARY) — портируемо: MySQL разрешает дропать временную
    // таблицу обычным DROP TABLE (сессионная temp-таблица маскирует постоянную
    // с тем же именем), а SQLite вообще не знает синтаксиса DROP TEMPORARY TABLE.
    // Повторный вызов в одном запросе (отчёт «остаток на начало» и «на конец») раньше делал DROP TABLE:
    // в SQLite он падает «database table is locked», пока на соединении есть недочитанная выборка
    // (аудит A4-07). Если таблица уже есть — просто перезаполняем её; DROP остаётся только для первого
    // раза и для случая, когда в сессии осталась таблица со старой структурой.
    $exists = true;
    try { $conn->query("SELECT 1 FROM tmp_skl LIMIT 0")->closeCursor(); } catch (Exception $e) { $exists = false; }
    if ($exists) {
        $conn->exec("DELETE FROM tmp_skl");
        $conn->exec("INSERT INTO tmp_skl SELECT * FROM ms_skl");
    } else {
        $conn->exec("CREATE TEMPORARY TABLE tmp_skl AS SELECT * FROM ms_skl");
    }

    // 2. Все обработанные операции ПОСЛЕ date_to — ОДНИМ запросом (было: без
    // ограничения по nm_zps>0, из-за чего в цикл попадали и нерелевантные
    // строки — сразу отсекаем).
    $where = "o.st_dk = '0' AND o.dt_dk > ? AND o.nm_zps > 0 AND (o.pr_dl IS NULL OR o.pr_dl != '1')";
    $params = [$date_to];
    if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }

    $stmt = $conn->prepare("
        SELECT o.nm_zp, o.pr_op, o.kol_op, o.nm_zps,
               o.nm_sk, o.kd_im, o.kd_st, o.sm_op, o.kd_ps
        FROM ms_opr o
        WHERE $where
        ORDER BY o.nm_zps
    ");
    $stmt->execute($params);
    $ops = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$ops) return;

    // 3. Линейный проход по уже полученной выборке — дельта по каждой
    // позиции (nm_zps) плюс метаданные последней встреченной строки на
    // случай "воскрешения" (позиция была физически удалена из ms_skl при
    // откате до нуля — см. rollback.php: DELETE FROM ms_skl). Ничего не
    // обращается к БД внутри этого цикла.
    $delta = [];
    $meta  = [];
    foreach ($ops as $op) {
        $nm_zps = (int)$op['nm_zps'];
        $kol = round((float)$op['kol_op'], 4);
        if ($op['pr_op'] === '+') {
            $delta[$nm_zps] = ($delta[$nm_zps] ?? 0) - $kol; // приход → откат = уменьшить
        } elseif ($op['pr_op'] === '-') {
            $delta[$nm_zps] = ($delta[$nm_zps] ?? 0) + $kol; // расход → откат = вернуть
        } else {
            continue;
        }
        if (!isset($meta[$nm_zps])) $meta[$nm_zps] = $op;
    }
    if (!$delta) return;

    // 4. Какие из затронутых позиций реально существуют в tmp_skl сейчас —
    // один SELECT, не по одной на позицию.
    $ids = array_keys($delta);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $existStmt = $conn->prepare("SELECT nm_zp FROM tmp_skl WHERE nm_zp IN ($placeholders)");
    $existStmt->execute($ids);
    $existing = array_flip(array_map('intval', $existStmt->fetchAll(PDO::FETCH_COLUMN)));

    // 5. Один bulk UPDATE с CASE WHEN на все существующие позиции разом —
    // вместо отдельного UPDATE на каждую.
    $existingIds = array_values(array_intersect($ids, array_keys($existing)));
    if ($existingIds) {
        $cases = [];
        $caseParams = [];
        foreach ($existingIds as $id) {
            $cases[] = "WHEN ? THEN kol_tk + ?";
            $caseParams[] = $id;
            $caseParams[] = $delta[$id];
        }
        $inPh = implode(',', array_fill(0, count($existingIds), '?'));
        $sql = "UPDATE tmp_skl SET kol_tk = CASE nm_zp " . implode(' ', $cases)
             . " ELSE kol_tk END WHERE nm_zp IN ($inPh)";
        $conn->prepare($sql)->execute(array_merge($caseParams, $existingIds));
    }

    // 6. Позиции, которых уже нет в ms_skl (физически удалены откатом), но
    // были затронуты операциями за период — "воскрешаем" по метаданным из
    // ms_opr. Редкий случай, обычно единицы записей, не тысячи — цикл здесь
    // не переусложняем батчингом.
    $missingIds = array_diff($ids, array_keys($existing));
    foreach ($missingIds as $id) {
        $m = $meta[$id];
        $conn->prepare("
            INSERT INTO tmp_skl (nm_zp, nm_sk, kd_im, kd_st, kol_tk, sm_tk, kd_ps)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ")->execute([$id, $m['nm_sk'], $m['kd_im'], $m['kd_st'], $delta[$id], $m['sm_op'], $m['kd_ps']]);
    }

    // 7. Почистить нулевые и отрицательные — один DELETE, как и раньше.
    $conn->exec("DELETE FROM tmp_skl WHERE kol_tk <= 0");
}

/**
 * Получить обороты за период (приход/расход) из ms_opr.
 * Возвращает массив: kd_im → [in_qty, in_sum, out_qty, out_sum]
 */
function get_turnover($conn, $date_from, $date_to, $nm_sk = 0) {
    $where = "o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')";
    $params = [$date_from, $date_to];
    if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }

    $stmt = $conn->prepare("
        SELECT o.kd_im,
               SUM(CASE WHEN o.pr_op='+' THEN o.kol_op ELSE 0 END) AS in_qty,
               SUM(CASE WHEN o.pr_op='+' THEN o.kol_op * o.sm_op ELSE 0 END) AS in_sum,
               SUM(CASE WHEN o.pr_op='-' THEN o.kol_op ELSE 0 END) AS out_qty,
               SUM(CASE WHEN o.pr_op='-' THEN o.kol_op * o.sm_op ELSE 0 END) AS out_sum
        FROM ms_opr o
        WHERE $where
        GROUP BY o.kd_im
    ");
    $stmt->execute($params);
    $result = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $result[(int)$r['kd_im']] = $r;
    }
    return $result;
}

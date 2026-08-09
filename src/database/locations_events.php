<?php
//==================================================================================================
// Locations, event rules/log, rassumd/rassumrel/rasprod, service doc
// Split from database.php for size (see database.php for the loader)
//==================================================================================================
//
// Location — размещение товара в ячейках склада (FmLocation.pas)
//==================================================================================================

/**
 * Получить все ячейки склада с информацией о товаре.
 */
function get_locations($conn, $input) {
    $nm_sk = (int)($input['nm_sk'] ?? 0);

    try {
        $where = "1=1";
        $params = [];
        if ($nm_sk) {
            $where = "l.nm_sk = ?";
            $params[] = $nm_sk;
        }

        $sql = "
            SELECT l.nm_zp, l.kd_lc, l.nm_sk, l.kd_im, l.kd_st, l.br_kod,
                   l.kol_lc, l.kol_bx, l.kol_ed, l.nm_zpo,
                   COALESCE(i.im_tb, '') AS nm_im
            FROM ms_loc l
            LEFT JOIN sprim i ON i.kd_im = l.kd_im
            WHERE $where AND l.kd_lc IS NOT NULL AND l.kd_lc != ''
                AND (l.pr_dl IS NULL OR l.pr_dl != '1')
            ORDER BY l.kd_lc
        ";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Разместить товар в ячейке.
 * Если ячейка свободна (kd_im=0) или содержит тот же товар — добавляем кол-во.
 * Если занята другим товаром — ошибка (проверка на фронте, но и тут).
 */
function place_location($conn, $input) {
    $nm_zp_loc = (int)($input['nm_zp_loc'] ?? 0);
    $kd_im     = (int)($input['kd_im'] ?? 0);
    $kd_st     = $input['kd_st'] ?? '';
    $kol_lc    = (float)($input['kol_lc'] ?? 0);
    $nm_zpo    = (int)($input['nm_zpo'] ?? 0);

    if (!$nm_zp_loc || !$kd_im || $kol_lc <= 0)
        return ['success' => false, 'error' => 'Missing parameters'];

    try {
        $stmt = $conn->prepare("SELECT kd_im, kol_lc FROM ms_loc WHERE nm_zp = ?");
        $stmt->execute([$nm_zp_loc]);
        $cell = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cell) return ['success' => false, 'error' => 'Cell not found'];

        $existing = (int)$cell['kd_im'];
        if ($existing > 0 && $existing !== $kd_im)
            return ['success' => false, 'error' => 'Cell is occupied by another item'];

        $new_qty = (float)$cell['kol_lc'] + $kol_lc;

        $conn->prepare("
            UPDATE ms_loc SET kd_im = ?, kd_st = ?, kol_lc = ?, nm_zpo = ?
            WHERE nm_zp = ?
        ")->execute([$kd_im, $kd_st, $new_qty, $nm_zpo, $nm_zp_loc]);

        return ['success' => true, 'message' => 'Item placed'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Очистить ячейку — убрать товар.
 */
function clear_location($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    try {
        $conn->prepare("
            UPDATE ms_loc SET kd_im = 0, kd_st = '', br_kod = '', kol_lc = 0, nm_zpo = 0
            WHERE nm_zp = ?
        ")->execute([$nm_zp]);

        return ['success' => true, 'message' => 'Cell cleared'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// Tools → Location — управление сеткой ячеек (Tools, не привязано к
// документу/строке). Позиции хранения на практике меняются редко, но
// добавлять/удалять их и корректировать что где лежит — нужно. Количество
// в ячейке здесь не ведём — это дело склада (ms_skl), а не карты размещения;
// в отличие от LocationDialog.js (per-line, вызывается со строки прихода,
// там количество и нужно для физической упаковки), set_location_item ниже
// просто ЗАМЕНЯЕТ товар в ячейке, а не складывает количество.
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Новая ячейка склада. kd_lc уникален в рамках склада — дубли не имеют
 * смысла (два физических места с одним кодом на одном складе).
 */
function create_location_cell($conn, $kd_lc, $nm_sk) {
    $kd_lc = trim((string)$kd_lc);
    $nm_sk = (int)$nm_sk;
    if ($kd_lc === '' || !$nm_sk) {
        return ['success' => false, 'error' => 'Cell code and warehouse are required'];
    }

    try {
        $stmt = $conn->prepare("
            SELECT nm_zp FROM ms_loc
            WHERE kd_lc = ? AND nm_sk = ? AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $stmt->execute([$kd_lc, $nm_sk]);
        if ($stmt->fetch()) {
            return ['success' => false, 'error' => "Cell $kd_lc already exists on this warehouse"];
        }

        $conn->prepare("INSERT INTO ms_loc (kd_lc, nm_sk, kd_im) VALUES (?, ?, 0)")
             ->execute([$kd_lc, $nm_sk]);

        return ['success' => true, 'message' => 'Cell created'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Удалить ячейку (мягко, pr_dl=1 — как и все справочники в системе).
 * Занятую ячейку удалить нельзя — сначала освободить (clear_location),
 * иначе теряется факт, что там что-то лежало, без явного подтверждения.
 */
function delete_location_cell($conn, $nm_zp) {
    $nm_zp = (int)$nm_zp;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    try {
        $stmt = $conn->prepare("SELECT kd_im FROM ms_loc WHERE nm_zp = ?");
        $stmt->execute([$nm_zp]);
        $cell = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cell) return ['success' => false, 'error' => 'Cell not found'];
        if ((int)$cell['kd_im'] > 0) {
            return ['success' => false, 'error' => 'Cell is occupied — clear it first'];
        }

        $conn->prepare("UPDATE ms_loc SET pr_dl = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true, 'message' => 'Cell deleted'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Что лежит в ячейке — прямая замена (не сложение количества, как в
 * place_location). Количество не трогаем — не ведём его здесь.
 */
function set_location_item($conn, $nm_zp, $kd_im, $kd_st) {
    $nm_zp = (int)$nm_zp;
    $kd_im = (int)$kd_im;
    if (!$nm_zp || !$kd_im) return ['success' => false, 'error' => 'nm_zp and kd_im required'];

    try {
        $conn->prepare("UPDATE ms_loc SET kd_im = ?, kd_st = ? WHERE nm_zp = ?")
             ->execute([$kd_im, $kd_st ?? '', $nm_zp]);
        return ['success' => true, 'message' => 'Item assigned'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// History — история операций по товару (HISTORY() → FPRICE)
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Все операции (ms_opr) по товару kd_im — в каких документах участвовал.
 */
function get_item_operations($conn, $input) {
    $kd_im = (int)($input['kd_im'] ?? 0);
    if (!$kd_im) return ['success' => false, 'error' => 'kd_im required'];

    try {
        $stmt = $conn->prepare("
            SELECT o.nm_zp, o.dt_dk, o.kd_dk, o.kd_op, o.pr_op, o.st_dk,
                   o.kol_op, o.sm_op, o.sm_op1, o.kd_st, o.ed_iz,
                   COALESCE(ps.im_ps, '') AS ps_name,
                   COALESCE(sk.im_sk, '') AS sk_name,
                   COALESCE(ch.im_ch, '') AS op_name
            FROM ms_opr o
            LEFT JOIN sprps ps  ON ps.kd_ps = o.kd_ps
            LEFT JOIN sprsk sk  ON sk.nm_sk = o.nm_sk
            LEFT JOIN sprchk ch ON ch.pr_ch = o.pr_ch
            WHERE o.kd_im = ?
              AND (o.pr_dl IS NULL OR o.pr_dl != '1')
            ORDER BY o.dt_dk DESC, o.nm_zp DESC
        ");
        $stmt->execute([$kd_im]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Складские остатки (ms_skl) по товару kd_im — где и сколько лежит.
 */
function get_item_stock($conn, $input) {
    $kd_im = (int)($input['kd_im'] ?? 0);
    if (!$kd_im) return ['success' => false, 'error' => 'kd_im required'];

    try {
        $stmt = $conn->prepare("
            SELECT s.nm_zp, s.kd_st, s.kol_tk, s.sm_tk, s.kd_lc,
                   COALESCE(ps.im_ps, '') AS ps_name,
                   COALESCE(sk.im_sk, '') AS sk_name
            FROM ms_skl s
            LEFT JOIN sprps ps ON ps.kd_ps = s.kd_ps
            LEFT JOIN sprsk sk ON sk.nm_sk = s.nm_sk
            WHERE s.kd_im = ? AND s.kol_tk > 0
              AND (s.pr_dl IS NULL OR s.pr_dl != '1')
            ORDER BY sk.im_sk, s.kd_st
        ");
        $stmt->execute([$kd_im]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Резервации (ms_res) по товару kd_im.
 */
function get_item_reservations($conn, $input) {
    $kd_im = (int)($input['kd_im'] ?? 0);
    if (!$kd_im) return ['success' => false, 'error' => 'kd_im required'];

    try {
        $stmt = $conn->prepare("
            SELECT r.nm_zp, r.kl_rs, r.kl_is, r.dt_rs, r.nm_zak, r.st_rs,
                   COALESCE(d.kd_dk, '') AS doc_code,
                   COALESCE(sk.im_sk, '') AS sk_name
            FROM ms_res r
            LEFT JOIN ms_dok d  ON d.nm_zp = r.nm_zpd
            LEFT JOIN sprsk sk  ON sk.nm_sk = r.nm_sk
            WHERE r.kd_im = ?
            ORDER BY r.dt_rs DESC
        ");
        $stmt->execute([$kd_im]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// Event System — планировщик + журнал событий (ObrEvent / FmEventLog)
//
// sprev  — правила отслеживания: что проверять, как часто (pe_ev: W;2;6 = weekly Mon+Fri, M;1;15 = monthly 1st+15th)
// ms_eve — журнал: результат проверки (st_ev=1 событие произошло, st_ev=0 ожидается)
//
// ObrEvent: для каждого активного правила (sprev, st_ev=1) проверяет наличие операций
// в ms_opr за период dt_el..dt_ev. Результат пишется в ms_eve.
// Периодические правила: пересчитывает следующую дату (DateEvent).
// Разовые: деактивирует после истечения dt_en.
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Список правил (sprev).
 */
function get_event_rules($conn, $input) {
    try {
        $stmt = $conn->prepare("
            SELECT r.nm_zp, r.st_ev, r.pe_ev, r.dt_st, r.dt_en, r.dt_ev, r.dt_el,
                   r.kd_ps, r.nm_zak, r.pr_ch, r.kd_im, r.nm_sk, r.kl_op, r.sm_op, r.pr_ev,
                   COALESCE(ps.im_ps, '') AS ps_name,
                   COALESCE(i.im_tb, '') AS nm_im,
                   COALESCE(ch.im_ch, '') AS op_name,
                   COALESCE(sk.im_sk, '') AS sk_name
            FROM sprev r
            LEFT JOIN sprps ps ON ps.kd_ps = r.kd_ps
            LEFT JOIN sprim i  ON i.kd_im = r.kd_im
            LEFT JOIN sprchk ch ON ch.pr_ch = r.pr_ch
            LEFT JOIN sprsk sk ON sk.nm_sk = r.nm_sk
            WHERE (r.pr_dl IS NULL OR r.pr_dl != '1')
            ORDER BY r.st_ev DESC, r.dt_ev
        ");
        $stmt->execute();
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Добавить правило.
 */
function add_event_rule($conn, $input) {
    try {
        $conn->prepare("
            INSERT INTO sprev (kd_ps, nm_zak, pr_ch, kd_im, nm_sk, pe_ev, dt_st, dt_en, kl_op, sm_op, pr_ev, st_ev)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ")->execute([
            (int)($input['kd_ps'] ?? 0), $input['nm_zak'] ?? '', (int)($input['pr_ch'] ?? 0),
            (int)($input['kd_im'] ?? 0), (int)($input['nm_sk'] ?? 0) ?: null, $input['pe_ev'] ?? '',
            $input['dt_st'] ?? date('Y-m-d'), $input['dt_en'] ?? '2099-12-31',
            (float)($input['kl_op'] ?? 0), (float)($input['sm_op'] ?? 0),
            (int)($input['pr_ev'] ?? 0),
        ]);
        return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Удалить правило.
 */
/**
 * Закрыть правило вручную (только так пользователь может закрыть открытые
 * сообщения по нему — крестика на самой панели алертов больше нет, закрывать
 * может только более компетентный пользователь через справочник правил).
 * Деактивирует правило (st_ev=0) и закрывает все его открытые сообщения в ms_eve.
 */
function close_event_rule($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    try {
        $conn->beginTransaction();
        $conn->prepare("UPDATE sprev SET st_ev = 0 WHERE nm_zp = ?")->execute([$nm_zp]);
        $conn->prepare("UPDATE ms_eve SET st_ev = 1, dt_ob = ? WHERE nm_zpe = ? AND st_ev = 0")
             ->execute([date('Y-m-d'), $nm_zp]);
        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function delete_event_rule($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    try {
        $conn->prepare("DELETE FROM sprev WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Расчёт следующей даты по формату pe_ev.
 * W;2;6 = weekly, дни недели (1=Sun..7=Sat). M;1;15 = monthly, числа месяца.
 */
function date_event($pe_ev, $from_date) {
    if (!$pe_ev || !$from_date) return $from_date;
    $parts = explode(';', $pe_ev);
    $type = strtoupper($parts[0] ?? '');
    $days = array_slice($parts, 1);
    sort($days);

    $dt = new DateTime($from_date);

    if ($type === 'W') {
        $dow = (int)$dt->format('w') + 1; // PHP 0=Sun → +1 for Delphi compat (1=Sun)
        foreach ($days as $d) {
            $d = (int)$d;
            if ($d > $dow) { $dt->modify('+' . ($d - $dow) . ' days'); return $dt->format('Y-m-d'); }
        }
        // Next week
        $dt->modify('+' . (8 - $dow) . ' days');
        $dow = (int)$dt->format('w') + 1;
        foreach ($days as $d) {
            $d = (int)$d;
            if ($d >= $dow) { $dt->modify('+' . ($d - $dow) . ' days'); return $dt->format('Y-m-d'); }
        }
    } elseif ($type === 'M') {
        $dom = (int)$dt->format('j');
        foreach ($days as $d) {
            $d = (int)$d;
            if ($d > $dom) { $dt->modify('+' . ($d - $dom) . ' days'); return $dt->format('Y-m-d'); }
        }
        // Next month
        $dt->modify('first day of next month');
        $dom = 1;
        foreach ($days as $d) {
            $d = (int)$d;
            if ($d >= $dom) { $dt->modify('+' . ($d - $dom) . ' days'); return $dt->format('Y-m-d'); }
        }
    }
    return $dt->format('Y-m-d');
}

/**
 * ObrEvent — проверка всех активных правил.
 * Вызывается при логине или вручную. Для каждого правила:
 * 1. Ищет операции ms_opr за период dt_el..dt_ev
 * 2. Пишет результат в ms_eve (st_ev=1 найдено, 0 нет)
 * 3. Пересчитывает следующую дату или деактивирует правило
 */
function obr_event($conn, $input) {
    $today = $input['date'] ?? date('Y-m-d');

    try {
        // Активные правила, дата проверки <= сегодня
        $stmt = $conn->prepare("
            SELECT * FROM sprev
            WHERE st_ev = 1 AND (pr_dl IS NULL OR pr_dl != '1')
              AND (dt_ev IS NULL OR dt_ev <= ?)
            ORDER BY nm_zp
        ");
        $stmt->execute([$today]);
        $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rules)) return ['success' => true, 'checked' => 0, 'message' => 'No events to check'];

        $insEve = $conn->prepare("
            INSERT INTO ms_eve (nm_zpe, nm_zpd, st_ev, dt_ev, dt_ob, kd_ps, nm_zak, pr_ch, kd_opk, kd_im, kl_op, sm_op, kl_ev, sm_ev)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $updRule = $conn->prepare("UPDATE sprev SET dt_el = ?, dt_ev = ? WHERE nm_zp = ?");
        $deactRule = $conn->prepare("UPDATE sprev SET st_ev = 0 WHERE nm_zp = ?");

        $findOpenEve = $conn->prepare("SELECT nm_zp FROM ms_eve WHERE nm_zpe = ? AND st_ev = 0 AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
        $updOpenEve  = $conn->prepare("UPDATE ms_eve SET kl_ev = ?, dt_ob = ? WHERE nm_zp = ?");
        $closeEve    = $conn->prepare("UPDATE ms_eve SET st_ev = 1, dt_ob = ? WHERE nm_zp = ?");

        $checked = 0;
        $triggered = 0;

        foreach ($rules as $rule) {
            $nm_zp = (int)$rule['nm_zp'];
            $dt_el = $rule['dt_el'] ?: $rule['dt_st'] ?: '2000-01-01';
            $dt_ev = $rule['dt_ev'] ?: $today;

            // Построить WHERE для ms_opr
            $where = "o.dt_dk BETWEEN ? AND ? AND o.st_dk = '0'";
            $params = [$dt_el, $dt_ev];

            if (!empty($rule['kd_ps']))  { $where .= " AND o.kd_ps = ?";  $params[] = (int)$rule['kd_ps']; }
            if (!empty($rule['nm_zak'])) { $where .= " AND d.nm_zak = ?"; $params[] = $rule['nm_zak']; }
            if (!empty($rule['pr_ch']))  { $where .= " AND o.pr_ch = ?";  $params[] = (int)$rule['pr_ch']; }
            if (!empty($rule['kd_im']))  { $where .= " AND o.kd_im = ?";  $params[] = (int)$rule['kd_im']; }

            // Проверка остатков: если kd_im задан и kl_op > 0 — это порог
            $kd_im  = (int)($rule['kd_im'] ?? 0);
            $kl_threshold = (float)($rule['kl_op'] ?? 0);

            if ($kd_im > 0 && $kl_threshold > 0) {
                // Остаток товара — по конкретному складу, если он указан в правиле
                // (nm_sk), иначе сумма по всем складам (см. обсуждение: партия
                // значения не имеет — важно общее количество товара, а склад важен,
                // только если расход идёт с конкретного склада, а не откуда угодно).
                $sklWhere = "kd_im = ? AND kol_tk > 0 AND (pr_dl IS NULL OR pr_dl != '1')";
                $sklParams = [$kd_im];
                if (!empty($rule['nm_sk'])) { $sklWhere .= " AND nm_sk = ?"; $sklParams[] = (int)$rule['nm_sk']; }
                $sklStmt = $conn->prepare("SELECT COALESCE(SUM(kol_tk), 0) AS total FROM ms_skl WHERE $sklWhere");
                $sklStmt->execute($sklParams);
                $stock = (float)$sklStmt->fetchColumn();

                $isShortage = $stock < $kl_threshold;
                if ($isShortage) $triggered++;

                // Идемпотентно: не плодим дубль, пока предыдущее сообщение по этому
                // правилу ещё открыто — либо обновляем его текущий остаток, либо
                // (если запас восстановился) закрываем автоматически. Новое
                // сообщение создаём только если открытого ещё нет.
                $findOpenEve->execute([$nm_zp]);
                $openId = $findOpenEve->fetchColumn();

                if ($isShortage) {
                    if ($openId) {
                        $updOpenEve->execute([$stock, $today, $openId]);
                    } else {
                        $insEve->execute([
                            $nm_zp, 0, 0, $dt_ev, $today,
                            (int)($rule['kd_ps'] ?? 0), $rule['nm_zak'] ?? '', (int)($rule['pr_ch'] ?? 0),
                            (int)($rule['kd_opk'] ?? 0), $kd_im, $kl_threshold, (float)($rule['sm_op'] ?? 0),
                            $stock, 0,
                        ]);
                    }
                } elseif ($openId) {
                    // Запас восстановился выше порога — закрываем само, без участия пользователя.
                    $closeEve->execute([$today, $openId]);
                }

                // Порог-правило постоянное — не деактивируем по dt_en/периоду,
                // это перманентный мониторинг, а не разовая/периодическая проверка.
                $checked++;
                continue;
            }

            // Стандартная проверка: есть ли операции за период
            $chk = $conn->prepare("
                SELECT o.nm_zpd, o.kol_op, o.sm_op FROM ms_opr o
                LEFT JOIN ms_dok d ON d.nm_zp = o.nm_zpd
                WHERE $where LIMIT 1
            ");
            $chk->execute($params);
            $found = $chk->fetch(PDO::FETCH_ASSOC);

            $st = $found ? 1 : 0;
            if ($found) $triggered++;

            // Записать в ms_eve
            $insEve->execute([
                $nm_zp, $found ? (int)$found['nm_zpd'] : 0, $st,
                $dt_ev, $today,
                (int)($rule['kd_ps'] ?? 0), $rule['nm_zak'] ?? '', (int)($rule['pr_ch'] ?? 0),
                (int)($rule['kd_opk'] ?? 0), (int)($rule['kd_im'] ?? 0),
                (float)($rule['kl_op'] ?? 0), (float)($rule['sm_op'] ?? 0),
                $found ? (float)$found['kol_op'] : 0, $found ? (float)$found['sm_op'] : 0,
            ]);

            // Обновить правило
            $pr_ev = (int)($rule['pr_ev'] ?? 0);
            $dt_en = $rule['dt_en'] ?: '2099-12-31';

            if ($pr_ev === 0 && !empty($rule['pe_ev'])) {
                // Периодическое — пересчитать следующую дату
                $next = date_event($rule['pe_ev'], $today);
                $updRule->execute([$today, $next, $nm_zp]);
            } elseif ($today >= $dt_en) {
                // Разовое или истёк срок — деактивировать
                $deactRule->execute([$nm_zp]);
            }

            $checked++;
        }

        return ['success' => true, 'checked' => $checked, 'triggered' => $triggered,
                'message' => "Checked $checked rules, $triggered triggered"];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// Event Log — журнал событий (FmEventLog.pas, таблица ms_eve)
// ═══════════════════════════════════════════════════════════════════════════

/** Журнал результатов проверки правил (ms_eve) с фильтрами по поставщику/операции/товару/заказу/статусу. */
function get_event_log($conn, $input) {
    try {
        $where = "(e.pr_dl IS NULL OR e.pr_dl != '1')";
        $params = [];

        if (!empty($input['kd_ps']))  { $where .= " AND e.kd_ps = ?";  $params[] = (int)$input['kd_ps']; }
        if (!empty($input['pr_ch']))  { $where .= " AND e.pr_ch = ?";  $params[] = (int)$input['pr_ch']; }
        if (!empty($input['kd_im']))  { $where .= " AND e.kd_im = ?";  $params[] = (int)$input['kd_im']; }
        if (!empty($input['nm_zak'])) { $where .= " AND e.nm_zak = ?"; $params[] = $input['nm_zak']; }
        if (isset($input['st_ev']))   { $where .= " AND e.st_ev = ?";  $params[] = (int)$input['st_ev']; }

        $stmt = $conn->prepare("
            SELECT e.nm_zp, e.dt_ev, e.st_ev, e.nm_zak,
                   e.kl_op, e.sm_op, e.kl_ev, e.sm_ev, e.pr_ev, e.dt_ob,
                   COALESCE(i.im_tb, '') AS nm_im,
                   COALESCE(ps.im_ps, '') AS ps_name,
                   COALESCE(ch.im_ch, '') AS op_name
            FROM ms_eve e
            LEFT JOIN sprim i  ON i.kd_im = e.kd_im
            LEFT JOIN sprps ps ON ps.kd_ps = e.kd_ps
            LEFT JOIN sprchk ch ON ch.pr_ch = e.pr_ch
            WHERE $where
            ORDER BY e.dt_ev DESC, e.nm_zp DESC
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// Warehouse Stock — просмотр остатков (FmSKLAD.pas)
// ═══════════════════════════════════════════════════════════════════════════

/** Все складские остатки (все склады) с поиском по наименованию/коду — обзорный отчёт по FmSKLAD.pas. */
function get_warehouse_stock_all($conn, $input) {
    $nm_sk  = (int)($input['nm_sk'] ?? 0);
    $search = trim($input['search'] ?? '');

    try {
        $where = "s.kol_tk > 0 AND (s.pr_dl IS NULL OR s.pr_dl != '1')";
        $params = [];

        if ($nm_sk) { $where .= " AND s.nm_sk = ?"; $params[] = $nm_sk; }
        if ($search) { $where .= " AND (i.im_tb LIKE ? OR s.kd_st LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

        $stmt = $conn->prepare("
            SELECT s.nm_zp, s.kd_im, s.kd_st, s.kol_tk, s.sm_tk, s.kd_lc,
                   ROUND(s.kol_tk * s.sm_tk, 2) AS value,
                   COALESCE(i.im_tb, '') AS nm_im,
                   COALESCE(sk.im_sk, '') AS sk_name,
                   COALESCE(ps.im_ps, '') AS ps_name
            FROM ms_skl s
            LEFT JOIN sprim i  ON i.kd_im = s.kd_im
            LEFT JOIN sprsk sk ON sk.nm_sk = s.nm_sk
            LEFT JOIN sprps ps ON ps.kd_ps = s.kd_ps
            WHERE $where
            ORDER BY i.im_tb, s.kd_st
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// RASSUMD — расчёт итоговых сумм документа (FmOpr.pas)
//
// Агрегация по строкам ms_opr: закупочная (smzk), складская (smou),
// инвойсная (smin), базовая (bes) — в локальной и долларовой валюте,
// отдельно для прихода (p, pr_op='+') и расхода (r, pr_op='-').
// ms_ops.sm_pr — исходная/сохранённая цена (до распределения расходов).
// ═══════════════════════════════════════════════════════════════════════════

function rassumd($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    $nm_sk  = (int)($input['nm_sk']  ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        $where = "o.nm_zpd = ? AND o.st_dk = '0'";
        $params = [$nm_zpd];
        if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }

        // IF() — MySQL-only, CASE WHEN — портируемый эквивалент (работает и на SQLite).
        $plus  = "CASE WHEN o.pr_op='+' THEN 1 ELSE 0 END";
        $minus = "CASE WHEN o.pr_op='-' THEN 1 ELSE 0 END";
        $sql = "
            SELECT
                SUM(o.kol_op * $plus)                                     AS kolp,
                SUM(o.kol_op * $minus)                                     AS kolr,
                SUM(o.bs_iz * o.kol_op * $plus)                           AS besp,
                SUM(o.bs_iz * o.kol_op * $minus)                           AS besr,
                SUM(o.kol_op * $plus * (CASE WHEN p.sm_prdl>0 THEN 0 ELSE COALESCE(p.sm_pr,0) END))   AS smzkp,
                SUM(o.kol_op * $minus * (CASE WHEN p.sm_prdl>0 THEN 0 ELSE COALESCE(p.sm_pr,0) END))   AS smzkr,
                SUM(o.kol_op * $plus * (CASE WHEN p.sm_prdl>0 THEN COALESCE(p.sm_prdl,0) ELSE 0 END)) AS smzkdp,
                SUM(o.kol_op * $minus * (CASE WHEN p.sm_prdl>0 THEN COALESCE(p.sm_prdl,0) ELSE 0 END)) AS smzkdr,
                SUM(o.kol_op * $plus * (CASE WHEN o.sm_opdl>0 THEN 0 ELSE o.sm_op END))         AS smoup,
                SUM(o.kol_op * $minus * (CASE WHEN o.sm_opdl>0 THEN 0 ELSE o.sm_op END))         AS smour,
                SUM(o.kol_op * $plus * (CASE WHEN o.sm_opdl>0 THEN o.sm_opdl ELSE 0 END))       AS smoudp,
                SUM(o.kol_op * $minus * (CASE WHEN o.sm_opdl>0 THEN o.sm_opdl ELSE 0 END))       AS smoudr,
                SUM(o.kol_op * $plus * (CASE WHEN o.sm_op1dl>0 THEN 0 ELSE o.sm_op1 END))       AS sminp,
                SUM(o.kol_op * $minus * (CASE WHEN o.sm_op1dl>0 THEN 0 ELSE o.sm_op1 END))       AS sminr,
                SUM(o.kol_op * $plus * (CASE WHEN o.sm_op1dl>0 THEN o.sm_op1dl ELSE 0 END))     AS smindp,
                SUM(o.kol_op * $minus * (CASE WHEN o.sm_op1dl>0 THEN o.sm_op1dl ELSE 0 END))     AS smindr
            FROM ms_opr o
            LEFT JOIN ms_ops p ON p.nm_zp = o.nm_zpo
            WHERE $where
            GROUP BY o.nm_zpd
        ";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $row = array_fill_keys([
                'kolp','kolr','besp','besr',
                'smzkp','smzkr','smzkdp','smzkdr',
                'smoup','smour','smoudp','smoudr',
                'sminp','sminr','smindp','smindr',
            ], 0);
        }

        // Преобразовать в float
        foreach ($row as $k => &$v) $v = round((float)$v, 4);

        return ['success' => true, 'data' => $row];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// RASSUMREL — распределение стоимости изделий по строкам расхода (FmOpr.pas)
//
// Берёт сумму изделий из ms_obp (st_izs × kl_iz), считает разницу между
// стоимостью изделий и стоимостью строк (sm_op1 × kol_op), распределяет
// разницу пропорционально в sm_op каждой строки.
// Остаток округления → самая дорогая позиция (как в RASZATD).
// ═══════════════════════════════════════════════════════════════════════════

function rassumrel($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        // Сумма изделий (ms_obp)
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(st_izs * kl_iz), 0) AS sum_iz,
                   COALESCE(SUM(st_izd * kl_iz), 0) AS sum_izd
            FROM ms_obp WHERE nm_zpd = ? AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $stmt->execute([$nm_zpd]);
        $obp = $stmt->fetch(PDO::FETCH_ASSOC);
        $sum_iz  = (float)$obp['sum_iz'];
        $sum_izd = (float)$obp['sum_izd'];

        if ($sum_iz == 0 && $sum_izd == 0) {
            return ['success' => false, 'error' => 'No product values defined (ms_obp)'];
        }

        // Строки документа
        $stmt = $conn->prepare("
            SELECT nm_zp, kol_op, sm_op, sm_opdl, sm_op1, sm_op1dl, kd_st
            FROM ms_opr WHERE nm_zpd = ? AND (kd_st IS NULL OR kd_st NOT IN ('Delete','Not found'))
            ORDER BY nm_zp
        ");
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lines)) return ['success' => false, 'error' => 'No lines'];

        // Сумма строк
        $sumzk = 0;
        foreach ($lines as $ln) {
            $sumzk += (float)$ln['sm_op1'] * (float)$ln['kol_op'];
        }
        if ($sumzk == 0) return ['success' => false, 'error' => 'Total line value is zero'];

        // Разница = стоимость изделий - стоимость строк
        $sumzt = $sum_iz - $sumzk;
        if (abs($sumzt) < 0.001) return ['success' => true, 'message' => 'No difference to distribute'];

        // Коэффициент
        $zat = round($sumzt / $sumzk, 3);
        $sumpr = 0;
        $maxPrice = 0;
        $maxNmZp = 0;
        $upd = $conn->prepare("UPDATE ms_opr SET sm_op = ? WHERE nm_zp = ?");

        foreach ($lines as $ln) {
            $kolp = round((float)$ln['kol_op'], 4);
            $smnc = (float)$ln['sm_op1'] * $zat;
            $smpr = round((float)$ln['sm_op1'] + $smnc, 2);
            $sumpr += $smpr * $kolp;

            if ($smpr > $maxPrice) {
                $maxPrice = $smpr;
                $maxNmZp  = $ln['nm_zp'];
            }
            $upd->execute([$smpr, $ln['nm_zp']]);
        }

        // Остаток округления → самая дорогая
        $remainder = ($sum_iz) - $sumpr;
        if (abs($remainder) > 0.001 && $maxNmZp) {
            $maxLine = null;
            foreach ($lines as $l) { if ($l['nm_zp'] == $maxNmZp) { $maxLine = $l; break; } }
            if ($maxLine) {
                $kolp = round((float)$maxLine['kol_op'], 4);
                if ($kolp > 0) {
                    $adj = $remainder / $kolp;
                    $stmt = $conn->prepare("SELECT sm_op FROM ms_opr WHERE nm_zp = ?");
                    $stmt->execute([$maxNmZp]);
                    $cur = (float)$stmt->fetchColumn();
                    $upd->execute([round($cur + $adj, 2), $maxNmZp]);
                }
            }
        }

        return ['success' => true, 'message' => 'Product values distributed into line prices'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// RASPROD — расчёт компонентов по изделиям из ms_obp (FmOpr.pas)
//
// 1. Удаляет текущие строки ms_opr документа
// 2. Для каждого изделия (ms_obp) разворачивает компоненты (ms_izd)
// 3. Для каждого компонента ищет на складе (ms_skl) и создаёт строки "-"
//    с реальными ценами из складских записей (FIFO)
// 4. Если компонента нет на складе — строка с kd_st='Not found', st_dk='0'
// 5. Для Workshop (kd_op=7) добавляет строки "+" для самих изделий
// ═══════════════════════════════════════════════════════════════════════════

function rasprod($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];
    // user_id подставляется сервером из проверенного токена (см. server.php,
    // единый auth-гейт) — доступен в $input для любого действия.
    $pr_us = (int)($input['user_id'] ?? 0) ?: null;
    $dt_us = date('Y-m-d H:i:s');

    try {
        $conn->beginTransaction();

        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
        $doc->execute([$nm_zpd]);
        $dok = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$dok) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }

        $kd_op = (string)$dok['kd_op'];
        $nm_sk = (int)$dok['nm_sk'];

        // Проверить что нет обработанных строк
        $chk = $conn->prepare("SELECT COUNT(*) FROM ms_opr WHERE nm_zpd = ? AND st_dk = '0' AND kd_st NOT IN ('Delete','Not found')");
        $chk->execute([$nm_zpd]);
        if ((int)$chk->fetchColumn() > 0) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'RECORDS IS NOT ACTIVE. EDIT IS IMPOSSIBLE'];
        }

        // Удалить текущие строки
        $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ?")->execute([$nm_zpd]);

        // Получить привязанные изделия
        $stmt = $conn->prepare("SELECT * FROM ms_obp WHERE nm_zpd = ? AND (pr_dl IS NULL OR pr_dl != '1')");
        $stmt->execute([$nm_zpd]);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($products)) { $conn->commit(); return ['success' => true, 'lines' => 0, 'message' => 'No products — lines cleared']; }

        // Агрегировать компоненты из всех изделий
        $components = []; // kd_im+kd_st → total qty
        foreach ($products as $prod) {
            $nm_zpi = (int)$prod['nm_izm'];
            $kl_prod = (float)($prod['kl_iz'] ?: 1);

            $comps = $conn->prepare("SELECT kd_im, kd_st, kl_iz FROM ms_izd WHERE nm_zpi = ? AND (pr_dl IS NULL OR pr_dl != '1')");
            $comps->execute([$nm_zpi]);
            foreach ($comps->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $key = $c['kd_im'] . '|' . ($c['kd_st'] ?? '');
                if (!isset($components[$key])) {
                    $components[$key] = ['kd_im' => $c['kd_im'], 'kd_st' => $c['kd_st'] ?? '', 'kol' => 0];
                }
                $components[$key]['kol'] += round((float)$c['kl_iz'] * $kl_prod, 4);
            }
        }

        $ins = $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_opdl, sm_op1, sm_op1dl, pr_op, st_dk, ed_iz, nm_zps, nm_zpo, nm_zpr, kd_kl, kd_tg, kd_ig, kd_ds, bs_iz, pr_aa, sk_pd, pr_us, dt_us)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ");
        $totalLines = 0;

        // Для каждого компонента — найти на складе (FIFO)
        foreach ($components as $comp) {
            $needed = $comp['kol'];
            $kd_im = $comp['kd_im'];
            $kd_st = $comp['kd_st'];

            $skl = $conn->prepare("SELECT * FROM ms_skl WHERE kd_im = ? AND nm_sk = ? AND kol_tk > 0 AND (pr_dl IS NULL OR pr_dl != '1') ORDER BY nm_zp");
            $skl->execute([$kd_im, $nm_sk]);
            $stocks = $skl->fetchAll(PDO::FETCH_ASSOC);

            foreach ($stocks as $s) {
                if ($needed <= 0) break;
                $avail = round((float)$s['kol_tk'], 4);
                $take = min($avail, $needed);
                $needed -= $take;

                $ins->execute([
                    $nm_zpd, $dok['kd_dk'], $kd_op, $dok['dt_dk'], $nm_sk,
                    $kd_im, $s['kd_st'] ?? $kd_st, round($take, 4),
                    (float)$s['sm_tk'], (float)($s['sm_tkdl'] ?? 0),
                    (float)$s['sm_tk'], (float)($s['sm_tkdl'] ?? 0),
                    '-', '1',
                    $s['ed_iz'] ?? '', (int)$s['nm_zp'], (int)($s['nm_zpo'] ?? 0), (int)($s['nm_zpr'] ?? 0),
                    (int)($s['kd_kl'] ?? 0), (int)($s['kd_tg'] ?? 0), (int)($s['kd_ig'] ?? 0), (int)($s['kd_ds'] ?? 0),
                    (float)($s['bs_iz'] ?? 0), (int)($s['pr_aa'] ?? 0), (int)($s['kd_pd'] ?? 0),
                    $pr_us, $dt_us,
                ]);
                $totalLines++;
            }

            // Не хватило на складе
            if ($needed > 0) {
                $ins->execute([
                    $nm_zpd, $dok['kd_dk'], $kd_op, $dok['dt_dk'], $nm_sk,
                    $kd_im, 'Not found', round($needed, 4),
                    0, 0, 0, 0,
                    '-', '0', '', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0,
                    $pr_us, $dt_us,
                ]);
                $totalLines++;
            }
        }

        // Workshop (kd_op=7): добавить строки "+" для изделий
        if ($kd_op === '7') {
            foreach ($products as $prod) {
                $im = $conn->prepare("SELECT kd_ig, kd_tg, kd_ds FROM sprim WHERE kd_im = ?");
                $im->execute([$prod['kd_im']]);
                $imRow = $im->fetch(PDO::FETCH_ASSOC) ?: [];

                $conn->prepare("
                    INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_opdl, sm_op1, sm_op1dl, pr_op, st_dk, kd_ig, kd_tg, kd_ds, pr_us, dt_us)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'+','1',?,?,?,?,?)
                ")->execute([
                    $nm_zpd, $dok['kd_dk'], $kd_op, $dok['dt_dk'], $nm_sk,
                    $prod['kd_im'], $prod['kd_st'] ?? '',
                    (float)($prod['kl_iz'] ?: 1),
                    (float)($prod['st_izs'] ?? 0), (float)($prod['st_izd'] ?? 0),
                    (float)($prod['st_izs'] ?? 0), (float)($prod['st_izd'] ?? 0),
                    (int)($imRow['kd_ig'] ?? 0), (int)($imRow['kd_tg'] ?? 0), (int)($imRow['kd_ds'] ?? 0),
                    $pr_us, $dt_us,
                ]);
                $totalLines++;
            }
        }

        $conn->commit();
        return ['success' => true, 'lines' => $totalLines, 'message' => "Created $totalLines lines from products"];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// OBRSERV — обработка сервисных операций (FmOpr.pas)
//
// Суммирует ms_sum (pr_sum=2, Total) → создаёт одну строку ms_opr.
// Если поставщик = наша компания (sprarm.kd_ps) → pr_op='+' (приход).
// Иначе → pr_op='-' (расход).
// ═══════════════════════════════════════════════════════════════════════════

function process_service_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
        $doc->execute([$nm_zpd]);
        $dok = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$dok) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$dok['kd_op'] !== '3') { $conn->rollBack(); return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=3 (service)']; }

        $arm = $conn->query("SELECT dt_zk, kd_ps FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && $dok['dt_dk'] <= $arm['dt_zk']) { $conn->rollBack(); return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB']; }

        // Сумма из ms_sum (pr_sum=2 = Total)
        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(sm_op), 0) AS smop, COALESCE(SUM(sm_opdl), 0) AS smopd
            FROM ms_sum WHERE nm_zpd = ? AND pr_sum = 2
        ");
        $stmt->execute([$nm_zpd]);
        $sums = $stmt->fetch(PDO::FETCH_ASSOC);
        $smop  = (float)$sums['smop'];
        $smopd = (float)$sums['smopd'];

        if ($smop == 0 && $smopd == 0) { $conn->rollBack(); return ['success' => true, 'message' => 'No totals — nothing to process']; }

        // Удалить текущие строки
        $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ?")->execute([$nm_zpd]);

        // Направление: наша компания = приход, чужая = расход
        $our_ps = (int)($arm['kd_ps'] ?? 0);
        $doc_ps = (int)($dok['kd_ps'] ?? 0);
        $is_our = ($doc_ps > 0 && $doc_ps === $our_ps);

        $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, kd_ps, nm_ka, pr_op, st_dk,
                                sm_op, sm_opdl, sm_op1, sm_op1dl, pr_us, ps_pd, kd_opk, kd_dkk, dt_dkk, dt_us)
            VALUES (?, ?, ?, ?, ?, ?, ?, '0',
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $nm_zpd, $dok['kd_dk'], $dok['kd_op'], $dok['dt_dk'],
            $dok['kd_ps'], $dok['nm_ka'] ?? 0,
            $is_our ? '+' : '-',
            $is_our ? $smop  : 0,
            $is_our ? $smopd : 0,
            $is_our ? 0 : $smop,
            $is_our ? 0 : $smopd,
            $user_id, $dok['ps_pd'] ?? 0,
            0, $dok['kd_dk'], $dok['dt_dk'], date('Y-m-d H:i:s'),
        ]);

        // Пометить шапку
        $conn->prepare("UPDATE ms_dok SET st_dk = '0', dt_ob = ?, pr_us = ?, dt_us = ? WHERE nm_zp = ?")
             ->execute([date('Y-m-d'), $user_id, date('Y-m-d H:i:s'), $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'message' => 'Service document processed'];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}


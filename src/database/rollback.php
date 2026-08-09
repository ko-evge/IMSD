<?php
//==================================================================================================
// Rollback: document/line rollback
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

/**
 * Вернуть серийные номера, списанные строкой $nm_zpo_line (см.
 * consume_serial_numbers в database/core.php), к их владельцу ДО списания.
 *
 * sprser хранит только ТЕКУЩЕГО владельца (nm_zpo/nm_zpr перезаписываются
 * при каждом движении) — но ms_ser это лог, растущий список: одна запись на
 * каждое движение серийника. Предыдущая запись в ms_ser для того же nm_ser
 * ДО текущей — это и есть владелец, которому надо вернуть серийник.
 */
function restore_consumed_serials($conn, $nm_zpo_line) {
    $stmt = $conn->prepare("SELECT nm_zp, nm_ser, kd_im FROM ms_ser WHERE nm_zpo = ? ORDER BY nm_zp");
    $stmt->execute([$nm_zpo_line]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return;

    foreach ($rows as $row) {
        $prev = $conn->prepare("
            SELECT nm_zpo, nm_zpr FROM ms_ser
            WHERE nm_ser = ? AND kd_im = ? AND nm_zp < ?
            ORDER BY nm_zp DESC LIMIT 1
        ");
        $prev->execute([$row['nm_ser'], $row['kd_im'], $row['nm_zp']]);
        $prevRow = $prev->fetch(PDO::FETCH_ASSOC);
        if ($prevRow) {
            $conn->prepare("UPDATE sprser SET nm_zpo = ?, nm_zpr = ?, st_dk = '0' WHERE nm_ser = ? AND kd_im = ?")
                 ->execute([$prevRow['nm_zpo'], $prevRow['nm_zpr'], $row['nm_ser'], $row['kd_im']]);
        }
        // Лог-запись этого (отменяемого) движения больше не актуальна.
        $conn->prepare("DELETE FROM ms_ser WHERE nm_zp = ?")->execute([$row['nm_zp']]);
    }
}

/** Get documents for rollback dialog — ALL documents in date range (including st_dk='0'). */
function get_rollback_docs($conn, $dt1, $dt2, $lg = 1) {
    $suf = ($lg == 2) ? '_2' : '';
    $sql = "
        SELECT m.nm_zp, m.kd_dk, m.dt_dk, m.kd_op, m.st_dk,
               COALESCE(ch.im_ch$suf, '') AS op_name,
               COALESCE(ps.im_ps$suf, '') AS partner,
               COALESCE(sk.im_sk$suf, '') AS warehouse,
               m.sm_zd, m.dt_ob
        FROM ms_dok m
        LEFT JOIN sprchk ch ON m.pr_ch = ch.pr_ch
        LEFT JOIN sprps  ps ON m.kd_ps = ps.kd_ps
        LEFT JOIN sprsk  sk ON m.nm_sk = sk.nm_sk
        WHERE m.dt_dk BETWEEN ? AND ?
          AND (m.pr_dl IS NULL OR m.pr_dl != '1')
        ORDER BY m.dt_dk DESC, m.kd_op DESC
    ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$dt1, $dt2]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("get_rollback_docs: " . $e->getMessage());
        return [];
    }
}

/**
 * Get lines for rollback dialog — ALL lines of a document (including st_dk='0').
 */
function get_rollback_lines($conn, $nm_zpd, $lg = 1) {
    $suf = ($lg == 2) ? '_2' : '';
    $sql = "
        SELECT o.nm_zp, o.nm_zpd, o.st_dk, o.kd_op, o.pr_op,
               o.kd_im, o.kd_st, o.kol_op, o.sm_op, o.sm_op1,
               o.nm_zps, o.nm_zpp, o.nm_zpo, o.nm_zpa,
               COALESCE(im.im_im$suf, '') AS item_name
        FROM ms_opr o
        LEFT JOIN sprim im ON o.kd_im = im.kd_im
        WHERE o.nm_zpd = ?
          AND (o.pr_dl IS NULL OR o.pr_dl != '1')
          -- Зеркальная приходная строка перемещения (kd_op=2/5, pr_op='+',
          -- см. process_expenditure_doc) исключается из выбора для отката —
          -- у неё нет самостоятельного смысла: откат расходной '-' строки
          -- сам разворачивает обе стороны (склад-источник и склад-приёмник)
          -- по её собственным nm_zps/nm_zpp, а сама зеркальная строка при
          -- этом удаляется как побочный эффект (см. rollback_line). Откатить
          -- её отдельно от пары значило бы стереть учётную запись прихода,
          -- не тронув физический остаток на складе-приёмнике.
          AND NOT (o.kd_op IN ('2', '5') AND o.pr_op = '+')
        ORDER BY o.nm_zp
    ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zpd]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("get_rollback_lines: " . $e->getMessage());
        return [];
    }
}

/**
 * Rollback single operation line — dispatcher по kd_op документа.
 * strict=true: проверяем все условия (откат одного документа/строки).
 * strict=false: пропускаем часть проверок (пакетный откат).
 *
 * Returns ['ok'=>true] or ['ok'=>false, 'error'=>'...'].
 */
function rollback_line($conn, $opr, $doc, $arm_dt_zk, $strict = true) {
    $kd_op  = (string)$doc['kd_op'];
    $nm_zp  = (int)$opr['nm_zp'];
    $st_dk  = (string)$opr['st_dk'];
    $kol_op = round((float)$opr['kol_op'], 4);

    // Уже открыта — пропускаем
    if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED (st_dk=1)'];

    // Период — <=, как везде в проекте (граничная дата dt_zk сама тоже закрыта)
    if ($strict && $doc['dt_dk'] <= $arm_dt_zk)
        return ['ok' => false, 'error' => 'PERIOD IS CLOSED FOR JOB'];

    // ── kd_op=1: OTKATPRI ────────────────────────────────────────────────────
    if ($kd_op === '1') {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];
        $nm_zps = (int)$opr['nm_zps'];
        $nm_zpo = (int)$opr['nm_zpo'];

        if ($nm_zps > 0) {
            $skl = $conn->prepare("SELECT nm_zp, kol_tk, pr_zp FROM ms_skl WHERE nm_zp = ?");
            $skl->execute([$nm_zps]);
            $sklRow = $skl->fetch(PDO::FETCH_ASSOC);

            if ($strict) {
                if (!$sklRow) return ['ok' => false, 'error' => "STOCK RECORD NOT FOUND ($nm_zps)"];
                if (round((float)$sklRow['kol_tk'], 4) < $kol_op)
                    return ['ok' => false, 'error' => 'NOT ENOUGH STOCK TO ROLLBACK'];
            }

            if ($sklRow) {
                $rest = round((float)$sklRow['kol_tk'] - $kol_op, 4);
                if ($rest > 0) {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp='1' WHERE nm_zp=?")
                         ->execute([$rest, $nm_zps]);
                } else {
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zps]);
                }
            }
        }

        // Строку обратно в st_dk='1'
        $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zps=0 WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=2,5: OTKATRAS ──────────────────────────────────────────────────
    if ($kd_op === '2' || $kd_op === '5') {
        // Служебные строки пропускаем
        if (in_array($opr['kd_st'], ['Delete', 'Not found'])) return ['ok' => true];
        // '+' строка (зеркальная приходная часть перемещения, создаётся в
        // process_expenditure_doc) — сама она НЕ содержит ничего для отката
        // (движение по обеим партиям обратит расходная '-' строка через свои
        // nm_zps/nm_zpp), но как ЗАПИСЬ должна исчезнуть вместе с откатом, а
        // не остаться в БД с st_dk='0' — иначе это осиротевшая "проведённая"
        // строка, ссылающаяся на партию склада-приёмника, которую откат
        // расходной строки только что удалил/уменьшил. При повторном
        // проведении документа process_expenditure_doc создаст новую
        // зеркальную строку заново — старую хранить незачем.
        if ($opr['pr_op'] === '+') {
            $conn->prepare("DELETE FROM ms_opr WHERE nm_zp=?")->execute([$nm_zp]);
            return ['ok' => true];
        }
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        $nm_zpp = (int)$opr['nm_zpp']; // принимающий склад (куда ушёл товар при расходе)
        $nm_zps = (int)$opr['nm_zps']; // отдающий склад (откуда ушёл)

        // Принимающий: убрать количество обратно
        if ($nm_zpp > 0) {
            $sklP = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?");
            $sklP->execute([$nm_zpp]);
            $rowP = $sklP->fetch(PDO::FETCH_ASSOC);
            if ($strict && !$rowP) return ['ok' => false, 'error' => "DEST STOCK NOT FOUND ($nm_zpp)"];
            if ($rowP) {
                $rest = round((float)$rowP['kol_tk'] - $kol_op, 4);
                if ($rest > 0) {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp='1' WHERE nm_zp=?")->execute([$rest, $nm_zpp]);
                } else {
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zpp]);
                }
            }
        }

        // Исходный: вернуть количество
        if ($nm_zps > 0) {
            $sklS = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?");
            $sklS->execute([$nm_zps]);
            $rowS = $sklS->fetch(PDO::FETCH_ASSOC);
            if ($rowS) {
                $rest = round((float)$rowS['kol_tk'] + $kol_op, 4);
                // IF() — MySQL-only; считаем pr_zp в PHP вместо SQL-условия (портируемо).
                $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp=? WHERE nm_zp=?")
                     ->execute([$rest, $rest != 0 ? '1' : '0', $nm_zps]);
            }
        }

        // Orders (F3): если строка отгружала часть заказа — откатить kl_sk обратно
        $nm_zpg = (int)($opr['nm_zpg'] ?? 0);
        if ($nm_zpg > 0) {
            unfulfill_order_line($conn, $nm_zpg, $kol_op);
        }

        // Серийные номера, списанные этой строкой (см. consume_serial_numbers) —
        // вернуть прежнему владельцу по логу ms_ser.
        restore_consumed_serials($conn, $nm_zp);

        // Строку обратно в st_dk='1'
        $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zpp=0 WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=3: OTKATKAS ────────────────────────────────────────────────────
    if ($kd_op === '3') {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];
        $conn->prepare("UPDATE ms_opr SET st_dk='1' WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=4: OTKATCTH (Order) ────────────────────────────────────────────
    if ($kd_op === '4') {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];
        $conn->prepare("UPDATE ms_opr SET st_dk='1' WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=7, pr_ch=70: OTKATKOR (Correction) ─────────────────────────────
    // Не дельта-откат: строка хранит снимок "до" (kol_op/sm_op) — просто
    // возвращаем склад к этому снимку, а не reverse движения количества.
    if ($kd_op === '7' && (int)($doc['pr_ch'] ?? 0) === 70) {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        $nm_zps = (int)$opr['nm_zps'];
        if ($nm_zps > 0) {
            $skl = $conn->prepare("SELECT nm_zp FROM ms_skl WHERE nm_zp=?");
            $skl->execute([$nm_zps]);
            if ($skl->fetch()) {
                $kol_before = round((float)$opr['kol_op'], 4);
                $sm_before  = (float)$opr['sm_op'];
                if ($kol_before < 0.0001) {
                    // До корректировки позиции не было вообще — убираем запись склада.
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zps]);
                } else {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, sm_tk=?, pr_zp='1' WHERE nm_zp=?")
                         ->execute([$kol_before, $sm_before, $nm_zps]);
                }
            }
        }

        $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zps=0 WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=7: OTKATSTR (Workshop/Storno) ──────────────────────────────────
    if ($kd_op === '7') {
        if (in_array($opr['kd_st'], ['Delete', 'Not found'])) return ['ok' => true];
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        $nm_zps = (int)$opr['nm_zps'];
        $nm_zpo = (int)$opr['nm_zpo'];
        $pr_op  = $opr['pr_op'];

        if ($nm_zps > 0) {
            $skl = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?");
            $skl->execute([$nm_zps]);
            $row = $skl->fetch(PDO::FETCH_ASSOC);

            if ($strict && $pr_op === '+') {
                if (!$row) return ['ok' => false, 'error' => "STOCK NOT FOUND ($nm_zps)"];
                if (round((float)$row['kol_tk'], 4) < $kol_op)
                    return ['ok' => false, 'error' => 'NOT ENOUGH STOCK TO ROLLBACK'];
            }

            if ($row) {
                if ($pr_op === '-') {
                    // Расходная строка: возвращаем товар на склад
                    $rest = round((float)$row['kol_tk'] + $kol_op, 4);
                    // IF() — MySQL-only; считаем pr_zp в PHP вместо SQL-условия (портируемо).
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp=? WHERE nm_zp=?")
                         ->execute([$rest, $rest != 0 ? '1' : '0', $nm_zps]);
                } else {
                    // Приходная строка: убираем с приходного склада
                    $rest = round((float)$row['kol_tk'] - $kol_op, 4);
                    if ($rest > 0) {
                        $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp='1' WHERE nm_zp=?")->execute([$rest, $nm_zps]);
                    } else {
                        $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zps]);
                    }
                }
            }
        }

        // Projects (F4) — если строка производила часть плана — откатить kl_sk обратно
        if ($pr_op === '+') {
            $nm_st = (int)($opr['nm_st'] ?? 0);
            if ($nm_st > 0) {
                unfulfill_project_line($conn, $nm_st, $kol_op);
            }
        } else {
            // Расходная строка (списанный компонент) — вернуть серийники,
            // если списывали с S/N (см. consume_serial_numbers).
            restore_consumed_serials($conn, $nm_zp);
        }

        $conn->prepare("UPDATE ms_opr SET st_dk='1' WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=9: OTKATYCN (Discount/Price adj) ───────────────────────────────
    if ($kd_op === '9') {
        if ($opr['pr_op'] === '+') return ['ok' => true];
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        $nm_zps = (int)$opr['nm_zps']; // откуда взяли
        $nm_zpp = (int)$opr['nm_zpp']; // куда отдали (новая цена)

        // Исходный склад: вернуть количество
        if ($nm_zps > 0) {
            $s = $conn->prepare("SELECT kol_tk FROM ms_skl WHERE nm_zp=?");
            $s->execute([$nm_zps]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                $rest = round((float)$r['kol_tk'] + $kol_op, 4);
                // IF() — MySQL-only; считаем pr_zp в PHP вместо SQL-условия (портируемо).
                $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp=? WHERE nm_zp=?")
                     ->execute([$rest, $rest != 0 ? '1' : '0', $nm_zps]);
            }
        }

        // Новая запись: убрать количество
        if ($nm_zpp > 0) {
            $s = $conn->prepare("SELECT kol_tk FROM ms_skl WHERE nm_zp=?");
            $s->execute([$nm_zpp]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                $rest = round((float)$r['kol_tk'] - $kol_op, 4);
                if ($rest > 0) {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp='1' WHERE nm_zp=?")->execute([$rest, $nm_zpp]);
                } else {
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zpp]);
                }
            }
        }

        $conn->prepare("UPDATE ms_opr SET st_dk='1' WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    return ['ok' => false, 'error' => "ROLLBACK NOT IMPLEMENTED FOR kd_op=$kd_op"];
}

/**
 * Откатить все проведённые строки документа.
 * После отката всех строк — открыть шапку документа (st_dk='1').
 */
function rollback_document($conn, $nm_zpd, $user_id, $strict = true) {
    try {
        $conn->beginTransaction();

        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp=?");
        $doc->execute([$nm_zpd]);
        $docRow = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Document not found']; }

        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $arm_dt_zk = $arm['dt_zk'] ?? '1900-01-01';

        // Проверяем период для всего документа — <=, как везде в проекте
        if ($strict && $docRow['dt_dk'] <= $arm_dt_zk) {
            $conn->rollBack();
            return ['success'=>false,'error'=>'PERIOD IS CLOSED FOR JOB'];
        }

        $lines = $conn->prepare(
            "SELECT * FROM ms_opr WHERE nm_zpd=? AND st_dk='0' ORDER BY nm_zp"
        );
        $lines->execute([$nm_zpd]);
        $lineRows = $lines->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lineRows)) {
            $conn->rollBack();
            return ['success'=>false,'error'=>'No processed lines found'];
        }

        $errors = [];
        foreach ($lineRows as $ln) {
            $r = rollback_line($conn, $ln, $docRow, $arm_dt_zk, $strict);
            if (!$r['ok']) $errors[] = "Line {$ln['nm_zp']}: {$r['error']}";
        }

        if (!empty($errors) && $strict) {
            $conn->rollBack();
            return ['success'=>false,'error'=>implode('; ', $errors)];
        }

        // Если кассовая операция была привязана — удалить её. Двойник создаётся
        // auto_create_cash_operation() с ДЕТЕРМИНИРОВАННЫМ кодом
        // gen_document_code($origKdDk.'|'.$dt_dk) — своим kd_dk, отличным от
        // исходного документа (см. core.php), а связь со строками — через
        // nm_zpd = id самого кассового документа, не исходного. Раньше здесь
        // искали по kd_dk/dt_dk исходного документа: двойник с этим условием
        // не находился вообще (деньги оставались проведёнными после "отката"),
        // а при совпадении номера+даты с ЧУЖИМ кассовым документом — удаляли
        // его вместо своего.
        if (!empty($docRow['nm_ka'])) {
            $companionKdDk = gen_document_code($docRow['kd_dk'] . '|' . $docRow['dt_dk']);
            $companion = $conn->prepare(
                "SELECT nm_zp FROM ms_dok WHERE kd_dk=? AND dt_dk=? AND kd_op='3'"
            );
            $companion->execute([$companionKdDk, $docRow['dt_dk']]);
            $companionId = (int)$companion->fetchColumn();
            if ($companionId) {
                $conn->prepare(
                    "DELETE FROM ms_opr WHERE nm_zpd=? AND kd_op='3'"
                )->execute([$companionId]);
                $conn->prepare(
                    "DELETE FROM ms_dok WHERE nm_zp=?"
                )->execute([$companionId]);
            }
        }

        // Итоги поставщика: откатить сумму
        if (!empty($docRow['kd_ps']) && empty($docRow['nm_ka'])) {
            $conn->prepare(
                "UPDATE sprps SET sm_os = COALESCE(sm_os,0) - ? WHERE kd_ps=?"
            )->execute([$docRow['sm_zd'], $docRow['kd_ps']]);
        }

        // Авто-налог (ms_sum, pr_sum=1) — считается заново при каждом проведении
        // (calculate_document_taxes, database/taxes.php), но откат никогда его не
        // чистил: строки от предыдущего проведения оставались висеть рядом с новыми
        // после повторного проведения, задваивая налог на печати/в отчётах. Чистим
        // только для типов, где налог автоматический (kd_op=2,5,9, см. taxes_ru.md) —
        // на приходе (kd_op=1) налог вводится вручную, эти строки — не авто-расчёт,
        // их удалять нельзя.
        if (in_array((string)$docRow['kd_op'], ['2', '5', '9'], true)) {
            $conn->prepare("DELETE FROM ms_sum WHERE nm_zpd=? AND pr_sum=1")
                 ->execute([$nm_zpd]);
        }

        // Открыть шапку документа
        $conn->prepare("UPDATE ms_dok SET st_dk='1', dt_ob=NULL, sm_zd=0, sm_zddl=0 WHERE nm_zp=?")
             ->execute([$nm_zpd]);

        $conn->commit();
        return ['success'=>true];

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("rollback_document: " . $e->getMessage());
        return ['success'=>false,'error'=>$e->getMessage()];
    }
}

/**
 * Откатить одну строку документа.
 */
function rollback_single_line($conn, $opr_nm_zp, $user_id) {
    try {
        $conn->beginTransaction();

        $opr = $conn->prepare("SELECT * FROM ms_opr WHERE nm_zp=?");
        $opr->execute([$opr_nm_zp]);
        $oprRow = $opr->fetch(PDO::FETCH_ASSOC);
        if (!$oprRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Line not found']; }

        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp=?");
        $doc->execute([$oprRow['nm_zpd']]);
        $docRow = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Document not found']; }

        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $arm_dt_zk = $arm['dt_zk'] ?? '1900-01-01';

        $r = rollback_line($conn, $oprRow, $docRow, $arm_dt_zk, true);
        if (!$r['ok']) { $conn->rollBack(); return ['success'=>false,'error'=>$r['error']]; }

        // Если ВСЕ строки документа теперь st_dk='1' — открыть шапку
        $processed = $conn->prepare(
            "SELECT COUNT(*) FROM ms_opr WHERE nm_zpd=? AND st_dk='0'"
        );
        $processed->execute([$oprRow['nm_zpd']]);
        if ((int)$processed->fetchColumn() === 0) {
            $conn->prepare("UPDATE ms_dok SET st_dk='1', dt_ob=NULL WHERE nm_zp=?")
                 ->execute([$oprRow['nm_zpd']]);
        }

        $conn->commit();
        return ['success'=>true];

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("rollback_single_line: " . $e->getMessage());
        return ['success'=>false,'error'=>$e->getMessage()];
    }
}


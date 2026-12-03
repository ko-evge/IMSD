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
            $skl = $conn->prepare("SELECT nm_zp, kol_tk, pr_zp, kol_rzm FROM ms_skl WHERE nm_zp = ?" . sql_for_update($conn));
            $skl->execute([$nm_zps]);
            $sklRow = $skl->fetch(PDO::FETCH_ASSOC);

            if ($strict) {
                if (!$sklRow) return ['ok' => false, 'error' => "STOCK RECORD NOT FOUND ($nm_zps)"];
                if (round((float)$sklRow['kol_tk'], 4) < $kol_op)
                    return ['ok' => false, 'error' => 'NOT ENOUGH STOCK TO ROLLBACK'];
                // Остаток после отката не должен стать меньше зарезервированного на партии (A1-18)
                if (round((float)$sklRow['kol_tk'] - $kol_op, 4) < round((float)($sklRow['kol_rzm'] ?? 0), 4))
                    return ['ok' => false, 'error' => 'STOCK IS RESERVED: release reservations first'];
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

        // Последняя закупочная цена (ms_ops.sm_pr, каталог ms_prs) откатом НЕ возвращается — прежнее
        // значение нигде не хранится (это «последняя известная цена», а не журнал); следующий приход
        // выставит её заново (аудит A1-18: сознательное решение).
        // ms_ops.kl_pr — накопленное количество прихода по товару: проведение прибавляло его
        // (process_receiving_doc 4d), откат не вычитал (D-13). Не опускаем ниже нуля.
        if ($nm_zpo > 0) {
            $conn->prepare("UPDATE ms_ops SET kl_pr = CASE WHEN COALESCE(kl_pr, 0) - ? > 0 THEN COALESCE(kl_pr, 0) - ? ELSE 0 END WHERE nm_zp = ?")
                 ->execute([$kol_op, $kol_op, $nm_zpo]);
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
            $sklP = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $sklP->execute([$nm_zpp]);
            $rowP = $sklP->fetch(PDO::FETCH_ASSOC);
            if ($strict && !$rowP) return ['ok' => false, 'error' => "DEST STOCK NOT FOUND ($nm_zpp)"];
            // Как в OTKATPRI: если с принимающей партии уже расходовали, вычесть нечего.
            // Без проверки партия удалялась, а исходная получала количество обратно ЦЕЛИКОМ —
            // разница появлялась на складе из воздуха, а расходная строка ссылалась на
            // удалённую партию (аудит 2026-10-03, D-04).
            if ($strict && $rowP && round((float)$rowP['kol_tk'], 4) < $kol_op)
                return ['ok' => false, 'error' => 'NOT ENOUGH STOCK AT DESTINATION TO ROLLBACK'];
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
            $sklS = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $sklS->execute([$nm_zps]);
            $rowS = $sklS->fetch(PDO::FETCH_ASSOC);
            if ($rowS) {
                $rest = round((float)$rowS['kol_tk'] + $kol_op, 4);
                // IF() — MySQL-only; считаем pr_zp в PHP вместо SQL-условия (портируемо).
                $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp=? WHERE nm_zp=?")
                     ->execute([$rest, $rest != 0 ? '1' : '0', $nm_zps]);
            } elseif ($strict) {
                // Партии-источника нет: молча «откатить» значило потерять количество (A1-15)
                return ['ok' => false, 'error' => "STOCK RECORD NOT FOUND ($nm_zps)"];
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

        // Резервы, погашенные этой строкой при проведении (шаг 4e process_expenditure_doc):
        // возвращаем из журнала ms_rsl, иначе после отката отгрузки заказ открыт, а товар
        // под него уже не зарезервирован (аудит 2026-10-03, D-13). И резерв на самой партии
        // (kol_rzm) — проведение уменьшало его для строк с pr_rzm.
        rsl_restore_line($conn, $nm_zp);
        if ((int)($opr['pr_rzm'] ?? 0) > 0 && $nm_zps > 0) {
            // Проведение сняло резерв «с отсечкой на нуле» (снято могло быть меньше kol_op), а сколько
            // именно — не записано. Поэтому возвращаем не больше, чем лежит на партии (A1-05).
            $conn->prepare("UPDATE ms_skl SET kol_rzm = CASE WHEN COALESCE(kol_rzm, 0) + ? > kol_tk THEN kol_tk ELSE COALESCE(kol_rzm, 0) + ? END WHERE nm_zp = ?")
                 ->execute([$kol_op, $kol_op, $nm_zps]);
        }

        // Зеркальная приходная '+' строка перемещения (её nm_zp лежит в nm_zpa расходной,
        // см. process_expenditure_doc 4g) исчезает вместе с парой. Откат документа целиком
        // удаляет её сам при обходе строк, но откат ОДНОЙ строки (rollback_single_line,
        // '+' строки в диалоге скрыты) оставлял её висеть проведённой: шапка не открывалась,
        // а строку нельзя было провести повторно (D-08). Ссылку nm_zpa тоже обнуляем —
        // иначе она указывает на удалённую запись.
        $mirrorId = (int)($opr['nm_zpa'] ?? 0);
        if ($mirrorId > 0) {
            $conn->prepare("DELETE FROM ms_opr WHERE nm_zp=? AND pr_op='+' AND nm_zpd=?")
                 ->execute([$mirrorId, $opr['nm_zpd']]);
        }

        // Строку обратно в st_dk='1'
        $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zpp=0, nm_zpa=0 WHERE nm_zp=?")->execute([$nm_zp]);
        return ['ok' => true];
    }

    // ── kd_op=3: OTKATKAS ────────────────────────────────────────────────────
    if ($kd_op === '3') {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        // Зеркало шага «Обновляем баланс контрагента» в process_cash_doc
        // (pos_cash.php): там sm_os += (sm_op - sm_op1) для строк с kd_ps.
        // Без этого повторное проведение откатанной кассы удваивало движение долга.
        $kdPsLine = (int)($opr['kd_ps'] ?? 0);
        if ($kdPsLine > 0 && $st_dk === '0') {
            $saldo = (float)($opr['sm_op'] ?? 0) - (float)($opr['sm_op1'] ?? 0);
            $conn->prepare(
                "UPDATE sprps SET sm_os = COALESCE(sm_os, 0) - ? WHERE kd_ps = ?"
            )->execute([$saldo, $kdPsLine]);
        }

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
    // Строка корректировки хранит снимок «до» (kol_op/sm_op) и целевое «после»
    // (kol_op1/sm_op1). Откат отменяет ДЕЛЬТУ корректировки, а не задаёт партии снимок «до»
    // как абсолютное число: если после корректировки с партии уже что-то продали, абсолютный
    // откат «воскрешал» проданное (остаток снова = «до», хотя продано N штук; аудит
    // 2026-10-03, D-18). Дельта: новый остаток = текущий − (после − до). Без последующих
    // движений результат тот же, что давал снимок.
    if ($kd_op === '7' && (int)($doc['pr_ch'] ?? 0) === 70) {
        if ($strict && $st_dk === '1') return ['ok' => false, 'error' => 'LINE IS NOT PROCESSED'];

        $nm_zps = (int)$opr['nm_zps'];
        $createdByLine = false;
        if ($nm_zps > 0) {
            $skl = $conn->prepare("SELECT nm_zp, kol_tk, nm_zps FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $skl->execute([$nm_zps]);
            $cur = $skl->fetch(PDO::FETCH_ASSOC);
            // Партию создала САМА эта строка (новая позиция, nm_zps=0 при проведении) — тогда
            // у партии ms_skl.nm_zps == id строки, см. process_correction_doc.
            $createdByLine = $cur && (int)$cur['nm_zps'] === $nm_zp;
            if ($cur) {
                $kol_before = round((float)$opr['kol_op'], 4);
                $kol_after  = round((float)$opr['kol_op1'], 4);
                $sm_before  = (float)$opr['sm_op'];
                $new_kol    = round((float)$cur['kol_tk'] - ($kol_after - $kol_before), 4);

                if ($new_kol < -0.0001) {
                    // С партии после корректировки продано/списано больше, чем было бы без неё.
                    if ($strict) return ['ok' => false, 'error' => 'NOT ENOUGH STOCK TO ROLLBACK (stock was issued after the correction)'];
                    $new_kol = 0.0;
                }
                if ($createdByLine && $new_kol < 0.0001) {
                    // До корректировки позиции не было вообще — убираем созданную ею запись склада.
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zps]);
                } else {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, sm_tk=?, pr_zp=? WHERE nm_zp=?")
                         ->execute([$new_kol, $sm_before, $new_kol < 0.0001 ? '0' : '1', $nm_zps]);
                }
            }
        }

        // Связь строки с партией сбрасываем только для партии, которую строка САМА создала.
        // Раньше nm_zps обнулялся всегда: откатанная корректировка уже существующей партии
        // теряла выбранную партию, и повторное проведение создавало новую позицию рядом со
        // старой вместо правки партии.
        if ($createdByLine) {
            $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zps=0 WHERE nm_zp=?")->execute([$nm_zp]);
        } else {
            $conn->prepare("UPDATE ms_opr SET st_dk='1' WHERE nm_zp=?")->execute([$nm_zp]);
        }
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
            $skl = $conn->prepare("SELECT nm_zp, kol_tk FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $skl->execute([$nm_zps]);
            $row = $skl->fetch(PDO::FETCH_ASSOC);

            if ($strict && !$row) return ['ok' => false, 'error' => "STOCK NOT FOUND ($nm_zps)"];   // и для «−» строки (A1-15)
            if ($strict && $pr_op === '+') {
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
                    // Резерв партии, снятый проведением (documents.php, ветка pr_rzm), — как в откате расхода
                    if ((int)($opr['pr_rzm'] ?? 0) > 0) {
                        $conn->prepare("UPDATE ms_skl SET kol_rzm = CASE WHEN COALESCE(kol_rzm, 0) + ? > kol_tk THEN kol_tk ELSE COALESCE(kol_rzm, 0) + ? END WHERE nm_zp = ?")
                             ->execute([$kol_op, $kol_op, $nm_zps]);
                    }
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
            // если списывали с S/N (см. consume_serial_numbers) и резервы, погашенные
            // проведением (журнал ms_rsl, D-13).
            restore_consumed_serials($conn, $nm_zp);
            rsl_restore_line($conn, $nm_zp);
        }

        // ms_ops.kl_pr — накопленное количество прихода: проведение «+» строки производства
        // прибавляло его, откат не вычитал (D-13). Не опускаем ниже нуля.
        if ($pr_op === '+' && $nm_zpo > 0) {
            $conn->prepare("UPDATE ms_ops SET kl_pr = CASE WHEN COALESCE(kl_pr, 0) - ? > 0 THEN COALESCE(kl_pr, 0) - ? ELSE 0 END WHERE nm_zp = ?")
                 ->execute([$kol_op, $kol_op, $nm_zpo]);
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

        // Новая запись: убрать количество
        if ($nm_zpp > 0) {
            $s = $conn->prepare("SELECT kol_tk FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $s->execute([$nm_zpp]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if ($strict && $r && round((float)$r['kol_tk'], 4) < $kol_op)
                return ['ok' => false, 'error' => 'NOT ENOUGH STOCK AT DESTINATION TO ROLLBACK'];
            if ($r) {
                $rest = round((float)$r['kol_tk'] - $kol_op, 4);
                if ($rest > 0) {
                    $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp='1' WHERE nm_zp=?")->execute([$rest, $nm_zpp]);
                } else {
                    $conn->prepare("DELETE FROM ms_skl WHERE nm_zp=?")->execute([$nm_zpp]);
                }
            }
        }

        // Исходный склад: вернуть количество
        if ($nm_zps > 0) {
            $s = $conn->prepare("SELECT kol_tk FROM ms_skl WHERE nm_zp=?" . sql_for_update($conn));
            $s->execute([$nm_zps]);
            $r = $s->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                $rest = round((float)$r['kol_tk'] + $kol_op, 4);
                // IF() — MySQL-only; считаем pr_zp в PHP вместо SQL-условия (портируемо).
                $conn->prepare("UPDATE ms_skl SET kol_tk=?, pr_zp=? WHERE nm_zp=?")
                     ->execute([$rest, $rest != 0 ? '1' : '0', $nm_zps]);
            } elseif ($strict) {
                return ['ok' => false, 'error' => "STOCK RECORD NOT FOUND ($nm_zps)"];   // A1-15
            }
        }

        // nm_zpp обнуляем: партия-приёмник уценки удалена (или уменьшена) выше. Если ссылку
        // оставить, повторное проведение (process_discount_doc) считает партию уже
        // существующей, делает UPDATE несуществующей строки (0 rows), а исходная партия
        // уже обнулена — товар пропадает со склада без ошибки (аудит 2026-10-03, D-03).
        $conn->prepare("UPDATE ms_opr SET st_dk='1', nm_zpp=0 WHERE nm_zp=?")->execute([$nm_zp]);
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

        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp=?" . sql_for_update($conn));
        $doc->execute([$nm_zpd]);
        $docRow = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Document not found']; }

        // Автоматический кассовый двойник (kd_op=3, код «G-…») создан проведением продажи/прихода и не
        // двигал баланс контрагента: откат отдельно вычел бы его из sprps.sm_os. Он исчезает вместе с
        // исходным документом (см. ниже) — откатывать его самостоятельно нельзя (A1-12).
        if ((string)$docRow['kd_op'] === '3' && strncmp((string)$docRow['kd_dk'], 'G-', 2) === 0) {
            $conn->rollBack();
            return ['success'=>false,'error'=>'Automatic cash document: roll back the source document'];
        }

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

        // Все партии документа — сразу и по возрастанию nm_zp (общий порядок блокировок, A1-13)
        lock_batches($conn, array_merge(array_column($lineRows, 'nm_zps'), array_column($lineRows, 'nm_zpp')));

        $errors = [];
        foreach ($lineRows as $ln) {
            $r = rollback_line($conn, $ln, $docRow, $arm_dt_zk, $strict);
            if (!$r['ok']) $errors[] = "Line {$ln['nm_zp']}: {$r['error']}";
        }

        // Любая ошибка строки отменяет откат ВСЕГО документа, и в пакетном режиме тоже.
        // Раньше при strict=false ошибки игнорировались, шапка открывалась, кассовый двойник
        // и налоги удалялись — документ оказывался наполовину откатанным (часть строк
        // проведена, шапка открыта), повторное проведение дублировало эффект (D-05).
        // Пакетный откат (mass_rollback) просто пишет ошибку по документу и идёт дальше.
        if (!empty($errors)) {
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
        // Без условия по nm_ka шапки: дневной POS-документ создаётся первым чеком, и если тот был без
        // счёта, а следующий со счётом, nm_ka шапки пуст при существующем двойнике (A1-08)
        {
            $companionId = cash_companion_id($conn, $docRow);
            if ($companionId) {
                $conn->prepare(
                    "DELETE FROM ms_opr WHERE nm_zpd=? AND kd_op='3'"
                )->execute([$companionId]);
                $conn->prepare(
                    "DELETE FROM ms_dok WHERE nm_zp=?"
                )->execute([$companionId]);
            }
        }

        // Баланс контрагента (sprps.sm_os): откат обязан быть зеркальным проведению.
        // Приход (kd_op=1, process_receiving_doc шаг 5) делает sm_os += sm_zd, поэтому
        // откат вычитает; расход/продажа (kd_op=2/5, process_expenditure_doc шаг 5)
        // делает sm_os -= sm_zd, поэтому откат ПРИБАВЛЯЕТ. Раньше блок вычитал для
        // любого kd_op — откат продажи в долг на 100 давал долг -200 вместо 0, а откат
        // производства/уценки двигал баланс, который их проведение не трогало.
        // Кассовые документы (kd_op=3) двигают sm_os построчно — см. rollback_line.
        if (!empty($docRow['kd_ps']) && empty($docRow['nm_ka'])) {
            $kdOpDoc = (string)$docRow['kd_op'];
            $balanceDelta = null;
            if ($kdOpDoc === '1') {
                $balanceDelta = -(float)$docRow['sm_zd'];
            } elseif ($kdOpDoc === '2' || $kdOpDoc === '5') {
                $balanceDelta = (float)$docRow['sm_zd'];
            }
            if ($balanceDelta !== null) {
                $conn->prepare(
                    "UPDATE sprps SET sm_os = COALESCE(sm_os,0) + ? WHERE kd_ps=?"
                )->execute([$balanceDelta, $docRow['kd_ps']]);
            }
        }

        // Дневной POS-документ (kd_op=5 без контрагента в шапке): долг по строкам «в долг» (kd_ps > 0,
        // счёта нет). Шапка с sm_zd > 0 — признак документа нового формата (см. pos_sell_items);
        // у старых POS-документов поле пустое, и там баланс не трогаем, как раньше.
        if (empty($docRow['kd_ps']) && (string)$docRow['kd_op'] === '5' && (float)($docRow['sm_zd'] ?? 0) > 0) {
            $debt = $conn->prepare("SELECT kd_ps, SUM(kol_op * sm_op) AS amt FROM ms_opr
                                    WHERE nm_zpd = ? AND kd_ps > 0 AND (nm_ka IS NULL OR nm_ka = 0) GROUP BY kd_ps");
            $debt->execute([$nm_zpd]);
            foreach ($debt->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $conn->prepare("UPDATE sprps SET sm_os = COALESCE(sm_os,0) + ? WHERE kd_ps=?")
                     ->execute([round((float)$d['amt'], 4), $d['kd_ps']]);
            }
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
        return ['success'=>false,'error'=>client_error($e)];
    }
}

/**
 * Откатить одну строку документа.
 */
function rollback_single_line($conn, $opr_nm_zp, $user_id) {
    try {
        $conn->beginTransaction();

        $opr = $conn->prepare("SELECT nm_zpd FROM ms_opr WHERE nm_zp=?");
        $opr->execute([$opr_nm_zp]);
        $nm_zpd = $opr->fetchColumn();
        if ($nm_zpd === false) { $conn->rollBack(); return ['success'=>false,'error'=>'Line not found']; }

        // Порядок как в rollback_document: сначала шапка, потом строка. Строку перечитываем
        // уже под блокировкой шапки — иначе два параллельных отката одной строки оба видят st_dk='0'.
        $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp=?" . sql_for_update($conn));
        $doc->execute([$nm_zpd]);
        $docRow = $doc->fetch(PDO::FETCH_ASSOC);
        if (!$docRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Document not found']; }

        $opr = $conn->prepare("SELECT * FROM ms_opr WHERE nm_zp=?" . sql_for_update($conn));
        $opr->execute([$opr_nm_zp]);
        $oprRow = $opr->fetch(PDO::FETCH_ASSOC);
        if (!$oprRow) { $conn->rollBack(); return ['success'=>false,'error'=>'Line not found']; }
        if ((string)$oprRow['st_dk'] !== '0') { $conn->rollBack(); return ['success'=>false,'error'=>'Line is not processed']; }

        // Последняя проведённая строка = откат документа целиком: баланс контрагента, кассовый
        // двойник, налоги и sm_zd откатывает только rollback_document.
        // Зеркальные приходные строки перемещения (kd_op 2/5, pr_op='+') не считаем: они уходят
        // вместе со своей строкой и в списке строк не видны — иначе у перемещения с одной реальной
        // строкой её можно было откатить отдельно и оставить проведённую шапку без строк.
        $left = $conn->prepare("SELECT COUNT(*) FROM ms_opr WHERE nm_zpd=? AND st_dk='0'
                                AND NOT (kd_op IN ('2', '5') AND COALESCE(pr_op, '') = '+')");
        $left->execute([$nm_zpd]);
        if ((int)$left->fetchColumn() <= 1) {
            $conn->rollBack();
            return ['success'=>false,'error'=>'Last processed line: roll back the whole document'];
        }

        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $arm_dt_zk = $arm['dt_zk'] ?? '1900-01-01';

        $r = rollback_line($conn, $oprRow, $docRow, $arm_dt_zk, true);
        if (!$r['ok']) { $conn->rollBack(); return ['success'=>false,'error'=>$r['error']]; }

        $conn->commit();
        return ['success'=>true];

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("rollback_single_line: " . $e->getMessage());
        return ['success'=>false,'error'=>client_error($e)];
    }
}


<?php
//==================================================================================================
// Document processing: contdok, receiving, workshop, expenditure
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

// ─────────────────────────────────────────────────────────────────────────────
// Document processing — CONTDOK + OBR* functions
// ─────────────────────────────────────────────────────────────────────────────

/**
 * CONTDOK — validate document before processing (all kd_op types).
 * Returns ['ok'=>true] or ['ok'=>false, 'error'=>'...'].
 *
 * kd_op=1 (Receiving):   period, warehouse, pr_ch, kd_ps, nm_sk; lines: kd_im, sm_op, sm_op1, kol_op
 * kd_op=2,5 (Expenditure/Selling): period, warehouse, nm_sk; lines: kd_im, kol_op
 * kd_op=3 (Cash):        period; lines: kd_opk, sm_op or sm_op1
 * kd_op=4 (Order):       period; lines: no strict checks
 * kd_op=7 (Workshop):    period, warehouse, nm_sk; lines: kd_im, kol_op, sm_op(+lines); weight balance
 * kd_op=9 (Discount):    period, warehouse, nm_sk; lines: kd_im, kol_op, sm_op≠sm_op1
 */
/**
 * Закрыт ли склад документа на его дату (sprsk.dt_zk). Возвращает текст ошибки или null.
 * Общая проверка для проведений, которые не идут через contdok (корректировка, уценка; A1-14).
 */
function warehouse_closed_error($conn, $doc) {
    if (empty($doc['nm_sk'])) return null;
    $wh = $conn->prepare("SELECT dt_zk, im_sk FROM sprsk WHERE nm_sk = ?");
    $wh->execute([$doc['nm_sk']]);
    $whRow = $wh->fetch(PDO::FETCH_ASSOC);
    if ($whRow && !empty($whRow['dt_zk']) && $doc['dt_dk'] <= $whRow['dt_zk']) {
        return 'WAREHOUSE IS CLOSED FOR JOB: ' . $whRow['im_sk'];
    }
    return null;
}

function contdok($conn, $doc, $lines) {
    $kd_op = (string)$doc['kd_op'];

    // ── Period check (all types) ────────────────────────────────────────────
    // sprarm.dt_zk is the global "closed for edits" cutoff date
    $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($doc['dt_dk'] <= ($arm['dt_zk'] ?? '1900-01-01')) {
        return ['ok' => false, 'error' => 'PERIOD IS CLOSED FOR JOB'];
    }

    // ── Common header check ─────────────────────────────────────────────────
    if (empty($doc['pr_ch'])) return ['ok' => false, 'error' => 'OPERATION TYPE IS NOT DETERMINED'];

    // ── Warehouse period check (types that need a warehouse) ────────────────
    $needsWarehouse = in_array($kd_op, ['1','2','5','7','9']);
    if ($needsWarehouse) {
        if (empty($doc['nm_sk'])) return ['ok' => false, 'error' => 'WAREHOUSE IS NOT DETERMINED'];
        $wh = $conn->prepare("SELECT dt_zk, im_sk FROM sprsk WHERE nm_sk = ?");
        $wh->execute([$doc['nm_sk']]);
        $whRow = $wh->fetch(PDO::FETCH_ASSOC);
        if ($whRow && $doc['dt_dk'] <= $whRow['dt_zk']) {
            return ['ok' => false, 'error' => 'WAREHOUSE IS CLOSED FOR JOB: ' . $whRow['im_sk']];
        }
        // Out-warehouse (kd_op=7 Workshop uses both)
        if (!empty($doc['ou_sk'])) {
            $wh2 = $conn->prepare("SELECT dt_zk, im_sk FROM sprsk WHERE nm_sk = ?");
            $wh2->execute([$doc['ou_sk']]);
            $wh2Row = $wh2->fetch(PDO::FETCH_ASSOC);
            if ($wh2Row && $doc['dt_dk'] <= $wh2Row['dt_zk']) {
                return ['ok' => false, 'error' => 'WAREHOUSE (OUT) IS CLOSED FOR JOB: ' . $wh2Row['im_sk']];
            }
        }
    }

    // ── kd_op=1: Receiving ──────────────────────────────────────────────────
    if ($kd_op === '1') {
        if (empty($doc['kd_ps'])) return ['ok' => false, 'error' => 'COMPANY IS NOT DETERMINED'];
        foreach ($lines as $i => $ln) {
            $n = $i + 1;
            if (empty($ln['kd_im']))  return ['ok' => false, 'error' => "Line $n: ITEM NAME IS NOT DETERMINED"];
            if (empty($ln['sm_op']))  return ['ok' => false, 'error' => "Line $n: PURCHASE PRICE IS NOT DETERMINED"];
            if (empty($ln['sm_op1'])) return ['ok' => false, 'error' => "Line $n: SALE PRICE IS NOT DETERMINED"];
            if (empty($ln['kol_op']) || (float)$ln['kol_op'] < 0) return ['ok' => false, 'error' => "Line $n: QUANTITY IS NOT DETERMINED"];
        }
    }

    // ── kd_op=2,5: Expenditure / Selling ───────────────────────────────────
    if ($kd_op === '2' || $kd_op === '5') {
        foreach ($lines as $i => $ln) {
            $n = $i + 1;
            if (empty($ln['kd_im']))  return ['ok' => false, 'error' => "Line $n: ITEM NAME IS NOT DETERMINED"];
            if (empty($ln['kol_op']) || (float)$ln['kol_op'] < 0) return ['ok' => false, 'error' => "Line $n: QUANTITY IS NOT DETERMINED"];
        }
    }

    // ── kd_op=3: Cash ──────────────────────────────────────────────────────
    if ($kd_op === '3') {
        foreach ($lines as $i => $ln) {
            $n = $i + 1;
            if (empty($ln['kd_opk'])) return ['ok' => false, 'error' => "Line $n: OPERATION IS NOT DETERMINED"];
            if (empty($ln['sm_op']) && empty($ln['sm_op1']))
                return ['ok' => false, 'error' => "Line $n: SUM OF OPERATION IS NOT DETERMINED"];
        }
    }

    // ── kd_op=4: Order — no strict line checks ──────────────────────────────

    // ── kd_op=7: Workshop / Storno ─────────────────────────────────────────
    if ($kd_op === '7') {
        $kolPr = 0; $bsPr = 0;
        $kolRs = 0; $bsRs = 0;
        $total = 0;
        foreach ($lines as $i => $ln) {
            $n = $i + 1;
            if (empty($ln['kd_im']))  return ['ok' => false, 'error' => "Line $n: ITEM NAME IS NOT DETERMINED"];
            if (empty($ln['kol_op']) || (float)$ln['kol_op'] < 0) return ['ok' => false, 'error' => "Line $n: QUANTITY IS NOT DETERMINED"];
            if ($ln['pr_op'] === '+') {
                if (empty($ln['sm_op'])) return ['ok' => false, 'error' => "Line $n: PRICE IS NOT DETERMINED"];
                $kolPr += (float)$ln['kol_op'];
                $bsPr  += (float)$ln['kol_op'] * (float)$ln['bs_iz'];
            } else {
                $kolRs += (float)$ln['kol_op'];
                $bsRs  += (float)$ln['kol_op'] * (float)$ln['bs_iz'];
            }
            $total++;
        }
        // Weight balance check (when more than 2 lines)
        if ($total > 2 && $bsRs > 0 && $bsPr > 0 && abs(round($bsRs - $bsPr, 3)) > 0.001) {
            return ['ok' => false, 'error' => 'INCORRECT BALANCE (BY WEIGHT)'];
        }
    }

    // ── kd_op=9: Discount / Price adjustment ───────────────────────────────
    if ($kd_op === '9') {
        foreach ($lines as $i => $ln) {
            $n = $i + 1;
            if (empty($ln['kd_im']))  return ['ok' => false, 'error' => "Line $n: ITEM NAME IS NOT DETERMINED"];
            if (empty($ln['kol_op']) || (float)$ln['kol_op'] < 0) return ['ok' => false, 'error' => "Line $n: QUANTITY IS NOT DETERMINED"];
            if ((float)$ln['sm_op'] === (float)$ln['sm_op1'])
                return ['ok' => false, 'error' => "Line $n: NO CHANGE OF PRICE"];
        }
    }

    return ['ok' => true];
}

/**
 * OBRPRID — process Receiving document (kd_op=1).
 *
 * For each open line (st_dk='1') in ms_opr:
 *   1. Ensure ms_ops (item description record) exists — create if missing
 *   2. Create/find ms_skl (warehouse stock record)
 *   3. Fill ms_skl with all fields from the opr line
 *   4. Update ms_ops with document reference and quantity
 *   5. Update ms_opr: link to ms_skl, mark st_dk='0' (processed)
 *   6. Update ms_prs (supplier price catalog) with latest price
 * After loop:
 *   7. Update supplier totals (sprps) if applicable
 *   8. Mark ms_dok as processed (st_dk='0')
 */
function process_receiving_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        // ── 1. Load document header ─────────────────────────────────────────
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document not found'];
        }
        if ($doc['kd_op'] !== '1') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=1'];
        }
        if ($doc['st_dk'] !== '1') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document is already processed (st_dk=0)'];
        }

        // ── 2. Load open lines ──────────────────────────────────────────────
        $stmt = $conn->prepare(
            "SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' AND kd_op = '1' ORDER BY nm_zp"
        );
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lines)) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'No open lines to process'];
        }

        // ── 3. Validate (CONTDOK) ───────────────────────────────────────────
        $chk = contdok($conn, $doc, $lines);
        if (!$chk['ok']) {
            $conn->rollBack();
            return ['success' => false, 'error' => $chk['error']];
        }

        $totalSum   = 0;
        $totalSumDl = 0;
        $kr_dol = 1; // exchange rate, load from sprarm if needed
        $arm = $conn->query("SELECT kr_dol FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm) $kr_dol = (float)$arm['kr_dol'] ?: 1;

        // ── 4. Process each line ────────────────────────────────────────────
        foreach ($lines as $ln) {
            $opr_nm_zp  = (int)$ln['nm_zp'];
            $nm_zpo     = (int)$ln['nm_zpo']; // link to ms_ops description
            $kd_im      = $ln['kd_im'];
            $kol_op     = (float)$ln['kol_op'];
            $sm_op      = (float)$ln['sm_op'];
            $sm_op1     = (float)$ln['sm_op1'];
            $sm_opdl    = (float)$ln['sm_opdl'];
            $sm_op1dl   = (float)$ln['sm_op1dl'];

            // ── 4a. Ensure ms_ops record exists (item description) ──────────
            if ($nm_zpo == 0) {
                $conn->prepare("INSERT INTO ms_ops (kd_im) VALUES (?)")->execute([$kd_im]);
                $nm_zpo = (int)$conn->lastInsertId();
                $conn->prepare("UPDATE ms_opr SET nm_zpo = ? WHERE nm_zp = ?")
                     ->execute([$nm_zpo, $opr_nm_zp]);
            }

            // ── 4b. Create ms_skl record (warehouse stock entry) ────────────
            // Insert placeholder row so we get an auto-increment PK
            $conn->prepare(
                "INSERT INTO ms_skl (nm_zpo, nm_zps, pr_zp) VALUES (?, ?, '0')"
            )->execute([$nm_zpo, $opr_nm_zp]);
            $skl_nm_zp = (int)$conn->lastInsertId();

            // ── 4c. Fill ms_skl with all data from opr line ─────────────────
            // sm_tk: use dollar amount converted if available, else sm_op
            $sm_tk = ($sm_opdl > 0)
                ? round($sm_opdl * $kr_dol, 5)
                : $sm_op;

            $conn->prepare("
                UPDATE ms_skl SET
                    pr_zp   = '1',
                    nm_sk   = ?,
                    kd_ps   = ?,
                    kd_pd   = ?,
                    ps_pd   = ?,
                    nm_zpo  = ?,
                    nm_zps  = 0,
                    nm_zpr  = ?,
                    dt_prs  = ?,
                    nm_par  = ?,
                    kd_kl   = ?,
                    ed_iz   = ?,
                    kd_tg   = ?,
                    kd_ig   = ?,
                    kd_st   = ?,
                    kd_md   = ?,
                    kd_im   = ?,
                    bs_iz   = ?,
                    sm_tk   = ?,
                    sm_tkdl = ?,
                    kol_tk  = ?,
                    kd_ds   = ?,
                    pr_aa   = ?,
                    nm_zak  = ?,
                    dt_god  = ?,
                    dt_us   = ?,
                    pr_us   = ?
                WHERE nm_zp = ?
            ")->execute([
                $doc['nm_sk'],
                $doc['kd_ps'],
                $ln['sk_pd']  ?? null,
                $ln['ps_pd']  ?? null,
                $nm_zpo,
                $opr_nm_zp,
                $doc['dt_dk'],
                $ln['nm_par'] ?? null,
                $ln['kd_kl']  ?? null,
                $ln['ed_iz']  ?? null,
                $ln['kd_tg']  ?? null,
                $ln['kd_ig']  ?? null,
                $ln['kd_st']  ?? null,
                $ln['kd_md']  ?? null,
                $kd_im,
                $ln['bs_iz']  ?? null,
                $sm_tk,
                $sm_opdl > 0 ? $sm_opdl : null,
                round($kol_op, 4),
                $ln['kd_ds']  ?? null,
                $ln['pr_aa']  ?? null,
                $ln['nm_zak'] ?? null,
                $ln['dt_god'] ?? null,
                $doc['dt_dk'],
                $user_id,
                $skl_nm_zp,
            ]);

            // ── 4d. Update ms_ops (cumulative item stats) ───────────────────
            $conn->prepare("
                UPDATE ms_ops SET
                    kd_dk  = ?,
                    dt_dk  = ?,
                    kd_op  = '1',
                    kd_im  = ?,
                    kd_ps  = ?,
                    pr_dl  = '0',
                    kl_pr  = COALESCE(kl_pr, 0) + ?,
                    sm_pr  = ?,
                    sm_prdl= ?
                WHERE nm_zp = ?
            ")->execute([
                $doc['kd_dk'],
                $doc['dt_dk'],
                $kd_im,
                $doc['kd_ps'],
                round($kol_op, 4),
                $sm_op1,
                $sm_op1dl,
                $nm_zpo,
            ]);

            // ── 4e. Update ms_opr: link stock, mark processed ───────────────
            // Recalculate local-currency amounts from dollar amounts if present
            $sm_op_final   = ($sm_opdl  > 0) ? round($sm_opdl  * $kr_dol, 5) : $sm_op;
            $sm_op1_final  = ($sm_op1dl > 0) ? round($sm_op1dl * $kr_dol, 5) : $sm_op1;

            $conn->prepare("
                UPDATE ms_opr SET
                    nm_zps  = ?,
                    st_dk   = '0',
                    pr_zp   = 0,
                    pr_ch   = ?,
                    nm_ka   = ?,
                    nm_zak  = ?,
                    sm_op   = ?,
                    sm_op1  = ?
                WHERE nm_zp = ?
            ")->execute([
                $skl_nm_zp,
                $doc['pr_ch'],
                $doc['nm_ka'] ?? null,
                $doc['nm_zak'] ?? null,
                $sm_op_final,
                $sm_op1_final,
                $opr_nm_zp,
            ]);

            // ── 4f. Update ms_prs (supplier price catalog) ──────────────────
            $prs = $conn->prepare(
                "SELECT nm_zp, dt_prs FROM ms_prs WHERE kd_im = ? AND kd_ps = ? LIMIT 1"
            );
            $prs->execute([$kd_im, $doc['kd_ps']]);
            $prsRow = $prs->fetch(PDO::FETCH_ASSOC);

            if (!$prsRow) {
                $conn->prepare("
                    INSERT INTO ms_prs (kd_ps, kd_im, kd_st, sm_sp, sm_spdl, dt_prs)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([
                    $doc['kd_ps'],
                    $kd_im,
                    $ln['kd_st'] ?? null,
                    $sm_op1_final,
                    $sm_op1dl,
                    $doc['dt_dk'],
                ]);
            } elseif ($prsRow['dt_prs'] < $doc['dt_dk']) {
                $conn->prepare("
                    UPDATE ms_prs SET kd_st=?, sm_sp=?, sm_spdl=?, dt_prs=? WHERE nm_zp=?
                ")->execute([
                    $ln['kd_st'] ?? null,
                    $sm_op1_final,
                    $sm_op1dl,
                    $doc['dt_dk'],
                    $prsRow['nm_zp'],
                ]);
            }

            // Accumulate document total
            $sign = ($ln['pr_op'] === '+') ? 1 : -1;
            $totalSum   += $sign * $kol_op * $sm_op1_final;
            $totalSumDl += $sign * $kol_op * $sm_op1dl;
        }

        // ── 4g. Fold extra sums (ms_sum, pr_sum=2 "Total") into document total ──
        // Портировано из OBRPRID: после разбора строк товара старая система
        // добавляла ВСЕ суммы категории pr_sum=2 ("Total" — итоговые доп.
        // расходы вроде доставки/растаможки) в итог документа. Раньше здесь
        // этого шага не было — sm_zd/долг перед поставщиком считался только
        // по товару, доп. суммы конкретно на приходе игнорировались (хотя та
        // же логика для Workshop уже была — см. rasprod() в
        // locations_events.php:779, тот же паттерн, просто не был перенесён сюда).
        $sumsStmt = $conn->prepare(
            "SELECT COALESCE(SUM(sm_op),0) AS s, COALESCE(SUM(sm_opdl),0) AS sdl
             FROM ms_sum WHERE nm_zpd = ? AND pr_sum = 2 AND (pr_dl IS NULL OR pr_dl != '1')"
        );
        $sumsStmt->execute([$nm_zpd]);
        $extraSums = $sumsStmt->fetch(PDO::FETCH_ASSOC);
        $totalSum   += (float)$extraSums['s'];
        $totalSumDl += (float)$extraSums['sdl'];

        // ── 5. Update supplier totals (sprps) ───────────────────────────────
        // Only when supplier set and no cash register linked (classic credit purchase)
        if (!empty($doc['kd_ps']) && empty($doc['nm_ka'])) {
            $conn->prepare("
                UPDATE sprps
                SET
                    sm_os = COALESCE(sm_os, 0) + ?,
                    dt_os = CASE WHEN dt_os < ? THEN ? ELSE dt_os END
                WHERE kd_ps = ?
            ")->execute([round($totalSum, 4), $doc['dt_dk'], $doc['dt_dk'], $doc['kd_ps']]);   // как sm_zd ниже: откат вычитает округлённое (A1-17)
        }

        // ── 5b. Auto-create companion Cash operation (kd_op=3) when nm_ka is set ──
        // Портировано из OBRPRID ("если указана касса то проводим оплату").
        // Приход с указанным счётом означает "оплатили сразу" — деньги ушли
        // поставщику (sm_op, DEBIT), баланс контрагента не трогается (шаг 5
        // это уже учитывает). Общая логика — auto_create_cash_operation() в
        // database/core.php (та же используется в process_expenditure_doc и
        // pos_sell_items, раньше была скопирована трижды).
        auto_create_cash_operation(
            $conn, $doc, round(abs($totalSum), 4), round(abs($totalSumDl), 4),
            true, $user_id
        );

        // ── 6. Mark document as processed ───────────────────────────────────
        // CURDATE() — MySQL-only, портируем как bind-параметр (см. core.php authenticate_user_db).
        $conn->prepare("
            UPDATE ms_dok SET
                st_dk   = '0',
                dt_ob   = ?,
                pr_us   = ?,
                sm_zd   = ?,
                sm_zddl = ?
            WHERE nm_zp = ?
        ")->execute([date('Y-m-d'), $user_id, round($totalSum, 4), round($totalSumDl, 4), $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'total' => round($totalSum, 4)];

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("process_receiving_doc error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// OBRSTRD — process Workshop / Production document (kd_op=7).
//
// Two line types in one document:
//   pr_op='-'  CONSUME: item taken from warehouse (like OBRRASD)
//   pr_op='+'  PRODUCE: new item added to warehouse (like OBRPRID)
//
// Special skip lines: pr_op='-' with kd_st='Delete'|'Not found' → mark st_dk='0' only.
//
// Phase 1 — determine owner (kdps) of produced items:
//   Scan all '-' lines (not Delete/Not found): if all have same kd_ps → use it,
//   else fallback to sprarm.kd_ps (main firm).
//
// Phase 2 — process each open line in order:
//   '+': ensure ms_ops exists, create/fill new ms_skl batch, update ms_opr
//   '-': validate source batch, reduce kol_tk, clear reservations, update ms_opr
//   skip: just set st_dk='0'
//
// Phase 3 — mark ms_dok as processed.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Себестоимость произведённых изделий документа (kd_op=7, pr_ch=71).
 *
 * Считается ОТДЕЛЬНО для каждого изделия ("+" строки), не усреднённо по
 * документу: собственные компоненты изделия (kd_iz = nm_zp этой "+"-строки,
 * см. expand_bom) идут напрямую в его цену — иначе при нескольких разных
 * изделиях (разные BOM, разное число компонентов) все получали бы одну
 * усреднённую цену, что неверно: изделие с 4 компонентами не может стоить
 * как изделие с 32 (это была реальная жалоба пользователя, 2026-07).
 *
 * Компоненты без привязки к изделию (kd_iz=0 — добавлены вручную через
 * Consume, не через Add Product/BOM) и Charges (ms_sum, pr_sum=0) — общий
 * пул документа, делится между ВСЕМИ изделиями пропорционально количеству
 * произведённого (kol_op), а не поровну.
 *
 * Возвращает unit_cost (среднее по документу, для сводки в алерте Calculate)
 * и обновляет sm_op/sm_op1 у каждой "+"-строки её СОБСТВЕННЫМ расчётным значением.
 */
function calculate_workshop_cost($conn, $nm_zpd) {
    try {
        // Документ в ручном режиме цен (ms_dok.pr_pcm=1, см. expand_bom) —
        // Calculate не пересчитывает вообще, все цены введены пользователем
        // и это табу (см. комментарий в expand_bom про pr_pcm).
        $docStmt = $conn->prepare("SELECT pr_pcm FROM ms_dok WHERE nm_zp = ?");
        $docStmt->execute([$nm_zpd]);
        if ((int)$docStmt->fetchColumn() === 1) {
            return ['success' => false, 'error' => 'This document uses manual pricing — Calculate is disabled.'];
        }

        $stmt = $conn->prepare("
            SELECT nm_zp, kol_op FROM ms_opr
            WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
              AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $stmt->execute([$nm_zpd]);
        $producedLines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($producedLines)) {
            return ['success' => false, 'error' => 'No produced (+) lines to price'];
        }

        $compStmt = $conn->prepare("
            SELECT kol_op, sm_op1, kd_iz FROM ms_opr
            WHERE nm_zpd = ? AND pr_op = '-' AND st_dk = '1'
              AND (pr_dl IS NULL OR pr_dl != '1')
              AND kd_st NOT IN ('Delete', 'Not found')
        ");
        $compStmt->execute([$nm_zpd]);
        $components = $compStmt->fetchAll(PDO::FETCH_ASSOC);

        $ownCost      = []; // nm_zp продукта => стоимость его собственных компонентов
        $unownedCost  = 0.0; // компоненты без привязки к изделию (ручной Consume)
        $componentCost = 0.0;
        foreach ($components as $c) {
            $cost = (float)$c['kol_op'] * (float)$c['sm_op1'];
            $componentCost += $cost;
            $kdIz = (int)($c['kd_iz'] ?? 0);
            if ($kdIz > 0) {
                $ownCost[$kdIz] = ($ownCost[$kdIz] ?? 0) + $cost;
            } else {
                $unownedCost += $cost;
            }
        }

        $producedQty = 0.0;
        foreach ($producedLines as $p) $producedQty += (float)$p['kol_op'];
        if ($producedQty <= 0) {
            return ['success' => false, 'error' => 'Produced quantity is zero'];
        }

        $chargesStmt = $conn->prepare("
            SELECT COALESCE(SUM(sm_op), 0) FROM ms_sum
            WHERE nm_zpd = ? AND pr_sum = 0 AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $chargesStmt->execute([$nm_zpd]);
        $charges = (float)$chargesStmt->fetchColumn();

        // Общий пул (неприкреплённые компоненты + Charges) делится между
        // изделиями пропорционально их количеству — так же, как раньше
        // делился весь componentCost, но теперь только для той части,
        // которая не принадлежит конкретному изделию.
        $sharedPool = $unownedCost + $charges;

        $upd = $conn->prepare("UPDATE ms_opr SET sm_op = ?, sm_op1 = ? WHERE nm_zp = ?");
        foreach ($producedLines as $p) {
            $nm_zp = (int)$p['nm_zp'];
            $kol   = (float)$p['kol_op'];
            $own   = $ownCost[$nm_zp] ?? 0.0;
            $sharedShare = $sharedPool * ($kol / $producedQty);
            $unitCost = $kol > 0 ? round(($own + $sharedShare) / $kol, 4) : 0;
            $upd->execute([$unitCost, $unitCost, $nm_zp]);
        }

        $totalCost = $componentCost + $charges;
        return [
            'success' => true,
            'unit_cost' => round($totalCost / $producedQty, 4), // средняя по документу — для сводки
            'component_cost' => round($componentCost, 4),
            'charges' => round($charges, 4),
            'produced_qty' => $producedQty,
            'lines_updated' => count($producedLines),
        ];
    } catch (Exception $e) {
        error_log("calculate_workshop_cost: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

function process_workshop_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        // 1. Load document header
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$doc['kd_op'] !== '7') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=7'];
        }
        // Корректировка (pr_ch=70) проводится только process_correction_doc: у неё иная трактовка
        // kol_op/kol_op1 и свой откат (A1-11)
        if ((int)$doc['pr_ch'] === 70) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Correction document must be processed as correction'];
        }
        if ($doc['st_dk'] !== '1') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document is already processed (st_dk=0)'];
        }

        // 2. Load all open lines
        $stmt = $conn->prepare(
            "SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' ORDER BY nm_zp"
        );
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($lines)) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'No open lines to process'];
        }

        // 2b. Если у произведённых ("+") строк не задана цена — считаем её
        // автоматически из себестоимости компонентов (+ Charges), с
        // предупреждением пользователю, вместо блокировки "PRICE IS NOT DETERMINED".
        $autoCalcWarning = null;
        $missingPrice = array_filter($lines, fn($ln) => $ln['pr_op'] === '+' && (float)$ln['sm_op'] <= 0);
        if (!empty($missingPrice)) {
            $calc = calculate_workshop_cost($conn, $nm_zpd);
            if ($calc['success']) {
                $autoCalcWarning = "Price was not set for produced item(s) — calculated automatically from component cost"
                    . (($calc['charges'] ?? 0) > 0 ? ' + charges' : '') . ": " . $calc['unit_cost'] . " per unit.";
                $stmt->execute([$nm_zpd]);
                $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        // 3. CONTDOK validation
        $chk = contdok($conn, $doc, $lines);
        if (!$chk['ok']) { $conn->rollBack(); return ['success' => false, 'error' => $chk['error']]; }

        // 4. Sprarm: get main firm kd_ps and exchange rate
        $arm = $conn->query("SELECT kd_ps, kr_dol FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $main_kdps = (int)($arm['kd_ps'] ?? 0);
        $kr_dol    = (float)($arm['kr_dol'] ?? 1) ?: 1;
        $dt_dk     = $doc['dt_dk'];

        // 5. Phase 1: determine owner (kdps) of produced items from '-' consume lines.
        // Один SELECT * на все затронутые партии (WHERE nm_zp IN (...)) вместо
        // отдельного запроса на каждую строку списания — чистое чтение, порядок
        // обхода (для сравнения kdps между строками) сохранён как в исходном цикле.
        // SELECT * (не только 4 поля для владельца) — та же карта переиспользуется
        // ниже в Phase 2 (6c, CONSUME line) вместо ещё одного SELECT там.
        $srcIds = [];
        foreach ($lines as $ln) {
            if ($ln['pr_op'] !== '-') continue;
            if (in_array((string)$ln['kd_st'], ['Delete', 'Not found'])) continue;
            $nm_zps_src = (int)$ln['nm_zps'];
            if ($nm_zps_src > 0) $srcIds[$nm_zps_src] = true;
        }
        $sklByNmZp = [];
        if ($srcIds) {
            $ids = array_keys($srcIds);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $s = $conn->prepare("SELECT * FROM ms_skl WHERE nm_zp IN ($ph) ORDER BY nm_zp" . sql_for_update($conn));
            $s->execute($ids);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sklByNmZp[(int)$row['nm_zp']] = $row;
            }
        }

        $kdps  = 0;
        $pspd  = 0;
        $nmzpr = 0;
        foreach ($lines as $ln) {
            if ($ln['pr_op'] !== '-') continue;
            if (in_array((string)$ln['kd_st'], ['Delete', 'Not found'])) continue;

            $nm_zps_src = (int)$ln['nm_zps'];
            if ($nm_zps_src <= 0) continue;
            $skl_src = $sklByNmZp[$nm_zps_src] ?? null;
            if (!$skl_src) continue;

            if ($kdps === 0) {
                $kdps  = (int)$skl_src['kd_ps'];
                $pspd  = (int)$skl_src['ps_pd'];
                $nmzpr = (int)$skl_src['nm_zpr'];
            } elseif ($kdps !== (int)$skl_src['kd_ps']) {
                // items from different suppliers → belongs to main firm
                $kdps  = $main_kdps;
                $nmzpr = 0;
                break;
            }
        }
        if ($kdps === 0) $kdps = $main_kdps;

        $totalSum   = 0.0;
        $totalSumDl = 0.0;

        // 6. Phase 2: process each line
        foreach ($lines as $ln) {
            $opr_nm_zp = (int)$ln['nm_zp'];
            $pr_op     = (string)($ln['pr_op'] ?? '');
            $kd_st_ln  = (string)($ln['kd_st'] ?? '');
            $kol_op    = (float)$ln['kol_op'];
            $sm_op     = (float)$ln['sm_op'];
            $sm_op1    = (float)$ln['sm_op1'];
            $sm_opdl   = (float)($ln['sm_opdl']  ?? 0);
            $sm_op1dl  = (float)($ln['sm_op1dl'] ?? 0);
            $kd_im     = $ln['kd_im'];
            $nm_zpo    = (int)($ln['nm_zpo'] ?? 0);
            $nm_zps    = (int)($ln['nm_zps'] ?? 0);

            // ── 6a. SKIP lines (Delete / Not found) ──────────────────────────
            if ($pr_op === '-' && in_array($kd_st_ln, ['Delete', 'Not found'])) {
                $conn->prepare("UPDATE ms_opr SET nm_zpd=?, st_dk='0' WHERE nm_zp=?")
                     ->execute([$nm_zpd, $opr_nm_zp]);
                continue;
            }

            // ── 6b. PRODUCE line (pr_op='+') ─────────────────────────────────
            if ($pr_op === '+') {
                // Ensure ms_ops record exists for this item
                if ($nm_zpo === 0) {
                    $conn->prepare("
                        INSERT INTO ms_ops (kd_ps, kd_im, kd_st, kd_dk, dt_dk, kd_op, pr_dl, kl_pr, sm_pr, sm_prdl)
                        VALUES (?, ?, ?, ?, ?, '7', '0', ?, ?, ?)
                    ")->execute([
                        $kdps, $kd_im, $ln['kd_st'] ?? null,
                        $doc['kd_dk'], $dt_dk,
                        round($kol_op, 4), $sm_op1, $sm_op1dl ?: null,
                    ]);
                    $nm_zpo = (int)$conn->lastInsertId();
                    $conn->prepare("UPDATE ms_opr SET nm_zpo=? WHERE nm_zp=?")
                         ->execute([$nm_zpo, $opr_nm_zp]);
                } else {
                    // Update existing ms_ops: accumulate qty, refresh price
                    $conn->prepare("
                        UPDATE ms_ops SET
                            kl_pr   = COALESCE(kl_pr, 0) + ?,
                            sm_pr   = ?,
                            sm_prdl = ?,
                            kd_dk   = ?, dt_dk = ?, kd_op = '7', pr_dl = '0'
                        WHERE nm_zp = ?
                    ")->execute([
                        round($kol_op, 4), $sm_op1, $sm_op1dl ?: null,
                        $doc['kd_dk'], $dt_dk, $nm_zpo,
                    ]);
                }

                // Find or create ms_skl record for the produced item
                // Key: ms_skl.nm_zps = this '+' opr line PK (links batch back to its creating op)
                $s2 = $conn->prepare("SELECT nm_zp FROM ms_skl WHERE nm_zps = ? AND nm_zpo = ?");
                $s2->execute([$opr_nm_zp, $nm_zpo]);
                $sklRow = $s2->fetch(PDO::FETCH_ASSOC);
                if ($sklRow) {
                    $new_skl_nm_zp = (int)$sklRow['nm_zp'];
                } else {
                    $conn->prepare("INSERT INTO ms_skl (nm_zps, nm_zpo, pr_zp) VALUES (?, ?, '0')")
                         ->execute([$opr_nm_zp, $nm_zpo]);
                    $new_skl_nm_zp = (int)$conn->lastInsertId();
                }

                // sm_tk: use dollar amount if available, else sm_op
                $sm_tk = ($sm_opdl > 0) ? round($sm_opdl * $kr_dol, 5) : $sm_op;
                // nm_zpr: inherit from '-' lines, or use this '+' line PK if no '-' lines
                $skl_nm_zpr = ($nmzpr > 0) ? $nmzpr : $opr_nm_zp;

                $conn->prepare("
                    UPDATE ms_skl SET
                        pr_zp   = '1',
                        nm_sk   = ?,
                        kd_ps   = ?,
                        ps_pd   = ?,
                        kd_pd   = ?,
                        nm_zpo  = ?,
                        nm_zps  = 0,
                        nm_zpr  = ?,
                        dt_prs  = ?,
                        nm_par  = ?,
                        kd_kl   = ?,
                        ed_iz   = ?,
                        kd_tg   = ?,
                        kd_ig   = ?,
                        kd_st   = ?,
                        kd_md   = ?,
                        kd_im   = ?,
                        bs_iz   = ?,
                        sm_tk   = ?,
                        sm_tkdl = ?,
                        kol_tk  = ?,
                        kd_ds   = ?,
                        pr_aa   = ?,
                        nm_zak  = ?,
                        dt_god  = ?,
                        dt_us   = ?,
                        pr_us   = ?
                    WHERE nm_zp = ?
                ")->execute([
                    $doc['nm_sk'],
                    $kdps,
                    $pspd ?: null,
                    $ln['sk_pd']  ?? null,
                    $nm_zpo,
                    $skl_nm_zpr,
                    $dt_dk,
                    $ln['nm_par'] ?? null,
                    $ln['kd_kl']  ?? null,
                    $ln['ed_iz']  ?? null,
                    $ln['kd_tg']  ?? null,
                    $ln['kd_ig']  ?? null,
                    $ln['kd_st']  ?? null,
                    $ln['kd_md']  ?? null,
                    $kd_im,
                    $ln['bs_iz']  ?? null,
                    $sm_tk,
                    $sm_opdl ?: null,
                    round($kol_op, 4),
                    $ln['kd_ds']  ?? null,
                    $ln['pr_aa']  ?? null,
                    $ln['nm_zak'] ?? null,
                    // Готовое изделие: срок годности не наследуется автоматически
                    // от компонентов (какой брать при разных сроках — открытый
                    // вопрос, см. память [[market_price...]]-соседние заметки) —
                    // вводится на '+' строке производства, если задан.
                    $ln['dt_god'] ?? null,
                    $dt_dk,
                    $user_id,
                    $new_skl_nm_zp,
                ]);

                // Update ms_opr '+' line: link to new batch, mark processed
                $sm_op_final = ($sm_opdl > 0) ? round($sm_opdl * $kr_dol, 5) : $sm_op;
                $conn->prepare("
                    UPDATE ms_opr SET
                        nm_zpd  = ?,
                        nm_zps  = ?,
                        st_dk   = '0',
                        pr_zp   = 1,
                        nm_ka   = ?,
                        nm_zak  = ?,
                        pr_ch   = ?,
                        sm_op   = ?
                    WHERE nm_zp = ?
                ")->execute([
                    $nm_zpd, $new_skl_nm_zp,
                    $doc['nm_ka']  ?? null,
                    $doc['nm_zak'] ?? null,
                    $doc['pr_ch'],
                    $sm_op_final,
                    $opr_nm_zp,
                ]);

                // Projects (F4) — если строка производит часть плана проекта,
                // накопить kl_sk в ms_prjp и, при полном закрытии, поставить событие.
                $nm_st = (int)($ln['nm_st'] ?? 0);
                if ($nm_st > 0) {
                    fulfill_project_line($conn, $nm_st, $kol_op, $dt_dk);
                }

                $totalSum   += $kol_op * $sm_op_final;
                $totalSumDl += $kol_op * $sm_opdl;
                continue;
            }

            // ── 6c. CONSUME line (pr_op='-') ─────────────────────────────────
            if ($nm_zps <= 0) {
                $conn->rollBack();
                return ['success' => false, 'error' => "Line $opr_nm_zp: source batch not set (nm_zps=0)"];
            }
            // Партия уже загружена батчем в $sklByNmZp (см. префетч перед Phase 1
            // выше) — не отдельным SELECT на каждую строку.
            $skl = $sklByNmZp[$nm_zps] ?? null;
            if (!$skl) {
                $conn->rollBack();
                return ['success' => false, 'error' => "PROCESSING STOPPED. Batch $nm_zps not found."];
            }

            // Validate batch matches line
            if ((int)$skl['kd_im'] !== (int)$kd_im) {
                $conn->rollBack();
                return ['success' => false, 'error' => 'PROCESSING STOPPED. INVALID DATA. (item mismatch)'];
            }
            if ((string)($skl['kd_st'] ?? '') !== $kd_st_ln) {
                $conn->rollBack();
                return ['success' => false, 'error' => 'PROCESSING STOPPED. INVALID DATA. (status mismatch)'];
            }
            if (abs((float)$skl['sm_tk'] - $sm_op1) > 0.001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "PROCESSING STOPPED. INVALID DATA. (cost price mismatch: warehouse={$skl['sm_tk']} line=$sm_op1)"];
            }
            $kol_tk = (float)$skl['kol_tk'];
            if (($kol_tk - $kol_op) < -0.0001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "NOT ENOUGH QUANTITY for item $kd_im (has=$kol_tk need=$kol_op)"];
            }
            if ((string)$skl['pr_zp'] !== '1') {
                $conn->rollBack();
                return ['success' => false, 'error' => "BATCH IS INACTIVE (pr_zp≠1) for item $kd_im"];
            }

            // Reduce source ms_skl
            $new_kol   = max(0.0, round($kol_tk - $kol_op, 4));
            $new_pr_zp = ($new_kol < 0.0001) ? '0' : '1';
            $pr_rzm    = (int)($ln['pr_rzm'] ?? 0);

            if ($pr_rzm > 0) {
                $conn->prepare("
                    UPDATE ms_skl SET
                        kol_tk  = ?,
                        pr_zp   = ?,
                        dt_us   = CASE WHEN dt_us < ? THEN ? ELSE dt_us END,
                        kol_rzm = CASE WHEN COALESCE(kol_rzm, 0) - ? > 0 THEN COALESCE(kol_rzm, 0) - ? ELSE 0 END
                    WHERE nm_zp = ?
                ")->execute([$new_kol, $new_pr_zp, $dt_dk, $dt_dk, $kol_op, $kol_op, $nm_zps]);
            } else {
                $conn->prepare("
                    UPDATE ms_skl SET
                        kol_tk = ?,
                        pr_zp  = ?,
                        dt_us  = CASE WHEN dt_us < ? THEN ? ELSE dt_us END
                    WHERE nm_zp = ?
                ")->execute([$new_kol, $new_pr_zp, $dt_dk, $dt_dk, $nm_zps]);
            }
            // Отражаем списание в PHP-карте — та же партия в следующей строке
            // документа увидит актуальный остаток (см. аналогичный приём в
            // process_expenditure_doc выше).
            $sklByNmZp[$nm_zps]['kol_tk'] = $new_kol;
            $sklByNmZp[$nm_zps]['pr_zp']  = $new_pr_zp;

            // Reservation clearance (ms_res)
            if ($nm_zpo > 0) {
                $s4 = $conn->prepare("SELECT * FROM ms_res WHERE nm_zpo = ? ORDER BY nm_zp");
                $s4->execute([$nm_zpo]);
                $resRows = $s4->fetchAll(PDO::FETCH_ASSOC);
                $klrs = $kol_op;
                foreach ($resRows as $res) {
                    $matchByOrder = (!empty($ln['nm_zak']) && $res['nm_zak'] === $ln['nm_zak']);
                    $matchByDoc   = (!empty($nm_zpd) && (int)$res['nm_zpd'] === $nm_zpd);
                    if (!$matchByOrder && !$matchByDoc) continue;
                    $res_kl = (float)$res['kl_rs'];
                    if ($klrs >= $res_kl) {
                        rsl_log_release($conn, $opr_nm_zp, $res, $res_kl);   // журнал погашения — для отката строки (D-13)
                        $conn->prepare("DELETE FROM ms_res WHERE nm_zp = ?")->execute([$res['nm_zp']]);
                        $klrs -= $res_kl;
                        if ($klrs <= 0) break;
                    } else {
                        rsl_log_release($conn, $opr_nm_zp, $res, $klrs);     // погашена только часть
                        $conn->prepare("UPDATE ms_res SET kl_rs = ? WHERE nm_zp = ?")
                             ->execute([round($res_kl - $klrs, 4), $res['nm_zp']]);
                        break;
                    }
                }
            }

            // Update ms_opr '-' line
            $conn->prepare("
                UPDATE ms_opr SET
                    nm_zpd  = ?,
                    nm_zps  = ?,
                    kol_op1 = ?,
                    st_dk   = '0',
                    pr_zp   = 1,
                    nm_ka   = ?,
                    nm_zak  = ?,
                    pr_ch   = ?
                WHERE nm_zp = ?
            ")->execute([
                $nm_zpd, $nm_zps, $new_kol,
                $doc['nm_ka']  ?? null,
                $doc['nm_zak'] ?? null,
                $doc['pr_ch'],
                $opr_nm_zp,
            ]);

            $totalSum   -= $kol_op * $sm_op;
            $totalSumDl -= $kol_op * $sm_opdl;
        }

        // 7. Mark document as processed (CURDATE() — MySQL-only, портируем как bind-параметр)
        $conn->prepare("
            UPDATE ms_dok SET
                st_dk   = '0',
                dt_ob   = ?,
                pr_us   = ?,
                sm_zd   = ?
            WHERE nm_zp = ?
        ")->execute([date('Y-m-d'), $user_id, round(abs($totalSum), 4), $nm_zpd]);

        $conn->commit();
        $result = ['success' => true, 'total' => round(abs($totalSum), 4)];
        if ($autoCalcWarning) $result['warning'] = $autoCalcWarning;
        return $result;

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("process_workshop_doc error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// OBRRASD — process Expenditure / Sale document (kd_op=2 or 5).
//
// For each open line (st_dk='1'):
//   1. Load source ms_skl batch by nm_zps — validate item/price/qty/active
//   2. If transfer (ou_sk>0): find or create destination ms_skl batch
//   3. Reduce source kol_tk, update pr_zp, dt_us; decrement kol_rzm if reserved
//   4. Clear ms_res reservations matching the line
//   5. If transfer: fill dest ms_skl + insert mirror ms_opr line (pr_op='+')
//   6. Update ms_opr: nm_zps/nm_zpp/nm_zpa/kol_op1/st_dk='0'
// After loop:
//   7. Update sprps supplier balance (only credit sale, no cash)
//   8. Auto-create companion Cash operation (kd_op=3) when nm_ka is set —
//      портировано из FMOPR.PAS OBRRASD ("если указана касса то проводим
//      оплату"): раньше этот шаг отсутствовал — если счёт был указан на
//      документе, баланс контрагента корректно не трогался (шаг 7), но
//      никакой кассовой записи не создавалось — деньги "терялись" из учёта.
//   9. Mark ms_dok: st_dk='0', dt_ob=today
// ─────────────────────────────────────────────────────────────────────────────

function process_expenditure_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        // 1. Load document header
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document not found'];
        }
        $kd_op = (string)$doc['kd_op'];
        if (!in_array($kd_op, ['2', '5'])) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=2 or 5'];
        }
        if ($doc['st_dk'] !== '1') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document is already processed (st_dk=0)'];
        }

        // 2. Load open lines
        $stmt = $conn->prepare(
            "SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' ORDER BY nm_zp"
        );
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lines)) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'No open lines to process'];
        }

        // 3. CONTDOK validation (period, warehouse, per-line checks)
        $chk = contdok($conn, $doc, $lines);
        if (!$chk['ok']) {
            $conn->rollBack();
            return ['success' => false, 'error' => $chk['error']];
        }

        // 3b. Control hooks (Tools → Control) — настраиваемые проверки поверх
        // contdok, регистрируются в sprctl, а не зашиты условиями здесь.
        $ctl = run_control_hooks($conn, $kd_op, $doc, $lines);
        if (!$ctl['ok']) {
            $conn->rollBack();
            return ['success' => false, 'error' => $ctl['error']];
        }

        $totalSum   = 0.0;
        $totalSumDl = 0.0;
        $dt_dk      = $doc['dt_dk'];

        // Партии склада для ВСЕХ строк одним запросом (WHERE nm_zp IN (...))
        // вместо отдельного SELECT на каждую строку в цикле ниже. Само чтение
        // безопасно батчить (без побочных эффектов); UPDATE ms_skl внутри цикла
        // остаётся построчным как был — это реальная построчная мутация, не
        // сводится к одному batched-запросу. Если одна и та же партия (nm_zps)
        // встречается в нескольких строках документа — после обработки строки
        // ниже (4d) отражаем списание в этом же PHP-массиве (см. конец блока
        // 4d), чтобы следующая строка на ту же партию видела актуальный
        // остаток, как раньше это давал свежий SELECT на каждой итерации.
        $sklByNmZp = [];
        $srcNmZps = array_values(array_unique(array_filter(array_map(fn($ln) => (int)$ln['nm_zps'], $lines))));
        if ($srcNmZps) {
            $ph = implode(',', array_fill(0, count($srcNmZps), '?'));
            $s = $conn->prepare("SELECT * FROM ms_skl WHERE nm_zp IN ($ph) ORDER BY nm_zp" . sql_for_update($conn));
            $s->execute($srcNmZps);
            foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sklByNmZp[(int)$row['nm_zp']] = $row;
            }
        }

        // 4. Process each line
        foreach ($lines as $ln) {
            $opr_nm_zp = (int)$ln['nm_zp'];
            $nm_zps    = (int)$ln['nm_zps'];   // source batch PK in ms_skl
            $kol_op    = (float)$ln['kol_op'];
            $sm_op     = (float)$ln['sm_op'];   // sale price
            $sm_op1    = (float)$ln['sm_op1'];  // warehouse cost price (must match skl.sm_tk)
            $sm_opdl   = (float)($ln['sm_opdl']  ?? 0);
            $sm_op1dl  = (float)($ln['sm_op1dl'] ?? 0);
            $kd_im     = $ln['kd_im'];
            $nm_zpo    = (int)($ln['nm_zpo'] ?? 0);
            $pr_rzm    = (int)($ln['pr_rzm'] ?? 0);

            // 4a. Load source warehouse batch (QSKLP)
            if ($nm_zps <= 0) {
                $conn->rollBack();
                return ['success' => false, 'error' => "Line $opr_nm_zp: source batch not set (nm_zps=0). Select item from warehouse."];
            }
            $skl = $sklByNmZp[$nm_zps] ?? null;
            if (!$skl) {
                $conn->rollBack();
                return ['success' => false, 'error' => "PROCESSING STOPPED. INVALID DATA. Batch $nm_zps not found in ms_skl."];
            }

            // 4b. Validate batch matches line
            if ((int)$skl['kd_im'] !== (int)$kd_im) {
                $conn->rollBack();
                return ['success' => false, 'error' => 'PROCESSING STOPPED. INVALID DATA. (item code mismatch)'];
            }
            if ((string)($skl['kd_st'] ?? '') !== (string)($ln['kd_st'] ?? '')) {
                $conn->rollBack();
                return ['success' => false, 'error' => 'PROCESSING STOPPED. INVALID DATA. (status code mismatch)'];
            }
            if (abs((float)$skl['sm_tk'] - $sm_op1) > 0.001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "PROCESSING STOPPED. INVALID DATA. (cost price mismatch: warehouse=" . $skl['sm_tk'] . " line=$sm_op1)"];
            }
            $kol_tk = (float)$skl['kol_tk'];
            if (($kol_tk - $kol_op) < -0.0001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "NOT ENOUGH QUANTITY in warehouse for item $kd_im (has=$kol_tk need=$kol_op)"];
            }
            if ((string)$skl['pr_zp'] !== '1') {
                $conn->rollBack();
                return ['success' => false, 'error' => "BATCH IS INACTIVE (pr_zp≠1) for item $kd_im"];
            }

            // 4c. Transfer: find or create destination ms_skl (QSKLP1)
            $dest_nm_zp = 0;
            if (!empty($doc['ou_sk'])) {
                $dest_nm_zp_existing = (int)($ln['nm_zpp'] ?? 0);
                if ($dest_nm_zp_existing > 0) {
                    $r = $conn->prepare("SELECT nm_zp FROM ms_skl WHERE nm_zp = ?" . sql_for_update($conn));
                    $r->execute([$dest_nm_zp_existing]);
                    if ($r->fetch()) $dest_nm_zp = $dest_nm_zp_existing;
                }
                if (!$dest_nm_zp) {
                    // Placeholder — filled below after we know the PK
                    $conn->prepare("INSERT INTO ms_skl (nm_zpo, nm_zps, pr_zp) VALUES (?, -1, '0')")
                         ->execute([$nm_zpo]);
                    $dest_nm_zp = (int)$conn->lastInsertId();
                }
            }

            // 4d. Update source ms_skl (QSKLP): reduce qty, update pr_zp, dt_us, optional kol_rzm
            $new_kol   = max(0.0, round($kol_tk - $kol_op, 4));
            $new_pr_zp = ($new_kol < 0.0001) ? '0' : '1';

            if ($pr_rzm > 0) {
                $conn->prepare("
                    UPDATE ms_skl SET
                        kol_tk  = ?,
                        pr_zp   = ?,
                        dt_us   = CASE WHEN dt_us < ? THEN ? ELSE dt_us END,
                        kol_rzm = CASE WHEN COALESCE(kol_rzm, 0) - ? > 0 THEN COALESCE(kol_rzm, 0) - ? ELSE 0 END
                    WHERE nm_zp = ?
                ")->execute([$new_kol, $new_pr_zp, $dt_dk, $dt_dk, $kol_op, $kol_op, $nm_zps]);
            } else {
                $conn->prepare("
                    UPDATE ms_skl SET
                        kol_tk = ?,
                        pr_zp  = ?,
                        dt_us  = CASE WHEN dt_us < ? THEN ? ELSE dt_us END
                    WHERE nm_zp = ?
                ")->execute([$new_kol, $new_pr_zp, $dt_dk, $dt_dk, $nm_zps]);
            }
            // Отражаем списание в PHP-карте — если эта же партия встретится
            // в следующей строке документа, она увидит актуальный остаток.
            $sklByNmZp[$nm_zps]['kol_tk'] = $new_kol;
            $sklByNmZp[$nm_zps]['pr_zp']  = $new_pr_zp;

            // 4e. Reservation clearance (ms_res):
            // for kd_op='5' always; for kd_op='2' only when supplier (credit sale)
            $do_res = ($kd_op === '5') || ($kd_op === '2' && !empty($doc['kd_ps']));
            if ($do_res && $nm_zpo > 0) {
                $stmt = $conn->prepare(
                    "SELECT * FROM ms_res WHERE nm_zpo = ? ORDER BY nm_zp"
                );
                $stmt->execute([$nm_zpo]);
                $resRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $klrs = $kol_op;
                foreach ($resRows as $res) {
                    $matchByOrder = (!empty($ln['nm_zak']) && $res['nm_zak'] === $ln['nm_zak']);
                    $matchByDoc   = (!empty($nm_zpd) && (int)$res['nm_zpd'] === $nm_zpd);
                    if (!$matchByOrder && !$matchByDoc) continue;

                    $res_kl = (float)$res['kl_rs'];
                    if ($klrs >= $res_kl) {
                        rsl_log_release($conn, $opr_nm_zp, $res, $res_kl);   // журнал погашения — для отката строки (D-13)
                        $conn->prepare("DELETE FROM ms_res WHERE nm_zp = ?")->execute([$res['nm_zp']]);
                        $klrs -= $res_kl;
                        if ($klrs <= 0) break;
                    } else {
                        rsl_log_release($conn, $opr_nm_zp, $res, $klrs);     // погашена только часть
                        $conn->prepare("UPDATE ms_res SET kl_rs = ? WHERE nm_zp = ?")
                             ->execute([round($res_kl - $klrs, 4), $res['nm_zp']]);
                        break;
                    }
                }
            }

            // 4f. Transfer: fill destination ms_skl + create mirror ms_opr line
            $mirror_nm_zp = 0;
            if ($dest_nm_zp > 0) {
                // Fill destination ms_skl — sale price becomes cost at receiving warehouse
                $conn->prepare("
                    UPDATE ms_skl SET
                        pr_zp   = '1',
                        nm_sk   = ?,
                        kd_pd   = ?,
                        kd_ps   = ?,
                        ps_pd   = ?,
                        nm_zpo  = ?,
                        nm_zps  = ?,
                        nm_zpr  = ?,
                        dt_prs  = ?,
                        nm_par  = ?,
                        kd_kl   = ?,
                        ed_iz   = ?,
                        kd_tg   = ?,
                        kd_ig   = ?,
                        kd_st   = ?,
                        kd_md   = ?,
                        kd_im   = ?,
                        bs_iz   = ?,
                        sm_tk   = ?,
                        sm_tkdl = ?,
                        kol_tk  = ?,
                        kd_ds   = ?,
                        pr_aa   = ?,
                        nm_zak  = ?,
                        dt_us   = ?
                    WHERE nm_zp = ?
                ")->execute([
                    $doc['ou_sk'],
                    $ln['ou_pd']  ?? null,
                    $skl['kd_ps'] ?? null,
                    $skl['ps_pd'] ?? null,
                    $nm_zpo,
                    $nm_zps,              // destination's nm_zps = source batch PK
                    $ln['nm_zpr'] ?? null,
                    $dt_dk,
                    $ln['nm_par'] ?? null,
                    $ln['kd_kl']  ?? null,
                    $ln['ed_iz']  ?? null,
                    $ln['kd_tg']  ?? null,
                    $ln['kd_ig']  ?? null,
                    $ln['kd_st']  ?? null,
                    $ln['kd_md']  ?? null,
                    $kd_im,
                    $ln['bs_iz']  ?? null,
                    $sm_op,               // sm_tk = sale price (new cost at destination)
                    $sm_opdl ?: null,
                    round($kol_op, 4),
                    $ln['kd_ds']  ?? null,
                    $ln['pr_aa']  ?? null,
                    $ln['nm_zak'] ?? null,
                    $dt_dk,
                    $dest_nm_zp,
                ]);

                // Create mirror ms_opr (incoming side: pr_op='+', already processed st_dk='0').
                // pr_dl НЕ передаётся (остаётся NULL = "не удалено") — раньше здесь по ошибке
                // стоял литерал '1' в позиции pr_dl (спутан с соседним pr_zp=1 чуть ниже),
                // из-за чего каждая зеркальная строка перемещения создавалась уже помеченной
                // как удалённая: невидима для (pr_dl IS NULL OR pr_dl != '1') — стандартного
                // фильтра живых строк, используемого почти во всех отчётах и в delete_dok.
                // См. память reports_transfer_receiving_shipping / аудит 2026-08-09.
                $conn->prepare("
                    INSERT INTO ms_opr (
                        kd_dk, dt_dk, kd_op, pr_ch, pr_op, st_dk,
                        nm_sk, ou_sk, sk_pd, ou_pd,
                        kd_im, kd_tg, kd_ig, kd_st, kd_md, kd_ds, kd_kl,
                        ed_iz, bs_iz, pr_aa,
                        kol_op, sm_op, sm_opdl, sm_op1, sm_op1dl,
                        nm_zpo, nm_zps, nm_zpp, nm_zpa, nm_zpd, nm_zpr,
                        nm_zak, pr_zp
                    ) VALUES (
                        ?, ?, ?, ?, '+', '0',
                        ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?,
                        ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?,
                        ?, 1
                    )
                ")->execute([
                    $doc['kd_dk'], $dt_dk, $kd_op, $doc['pr_ch'],
                    // nm_sk = destination, ou_sk = source
                    $doc['ou_sk'],        $doc['nm_sk'],
                    $ln['ou_pd'] ?? null, $ln['sk_pd'] ?? null,
                    // item
                    $kd_im,
                    $ln['kd_tg'] ?? null, $ln['kd_ig'] ?? null,
                    $ln['kd_st'] ?? null, $ln['kd_md'] ?? null,
                    $ln['kd_ds'] ?? null, $ln['kd_kl'] ?? null,
                    $ln['ed_iz'] ?? null, $ln['bs_iz'] ?? null, $ln['pr_aa'] ?? null,
                    // amounts: sm_op1 = sm_op (sale price is cost at destination)
                    $kol_op, $sm_op, $sm_opdl ?: null, $sm_op, $sm_opdl ?: null,
                    // links
                    $nm_zpo, $dest_nm_zp, $nm_zps, $opr_nm_zp,
                    $nm_zpd, $ln['nm_zpr'] ?? null,
                    $ln['nm_zak'] ?? null,
                ]);
                $mirror_nm_zp = (int)$conn->lastInsertId();
            }

            // 4g. Update original ms_opr line: link batches, store remaining qty, mark processed
            $conn->prepare("
                UPDATE ms_opr SET
                    nm_zpd  = ?,
                    nm_zps  = ?,
                    nm_zpp  = ?,
                    nm_zpa  = ?,
                    kol_op1 = ?,
                    st_dk   = '0',
                    nm_ka   = ?,
                    nm_zak  = ?,
                    pr_ch   = ?,
                    pr_zp   = ?
                WHERE nm_zp = ?
            ")->execute([
                $nm_zpd,
                $nm_zps,
                $dest_nm_zp ?: null,
                $mirror_nm_zp ?: null,
                $new_kol,
                $doc['nm_ka']  ?? null,
                $doc['nm_zak'] ?? null,
                $doc['pr_ch'],
                $dest_nm_zp > 0 ? 1 : 0,
                $opr_nm_zp,
            ]);

            // 4h. Order fulfillment (Orders/F3) — если строка отгружает часть заказа,
            // накопить kl_sk в ms_opz и, при полном закрытии, поставить событие в ms_eve.
            $nm_zpg = (int)($ln['nm_zpg'] ?? 0);
            if ($nm_zpg > 0) {
                fulfill_order_line($conn, $nm_zpg, $kol_op, $dt_dk);
            }

            // Accumulate document total (sale amounts)
            $sign = ($ln['pr_op'] === '+') ? 1 : -1;
            $totalSum   += $sign * $kol_op * $sm_op;
            $totalSumDl += $sign * $kol_op * $sm_opdl;
        }

        // 5. Supplier balance (sprps): subtract for credit sales (kd_ps set, no cash register)
        if (!empty($doc['kd_ps']) && empty($doc['nm_ka'])) {
            $conn->prepare("
                UPDATE sprps SET
                    sm_os = COALESCE(sm_os, 0) - ?,
                    dt_os = CASE WHEN dt_os < ? THEN ? ELSE dt_os END
                WHERE kd_ps = ?
            ")->execute([round(abs($totalSum), 4), $dt_dk, $dt_dk, $doc['kd_ps']]);
        }

        // 6. Auto-create companion Cash operation (kd_op=3) when nm_ka is set —
        // портировано из FMOPR.PAS OBRRASD ("если указана касса то проводим
        // оплату"): продажа/расход с указанным счётом сразу проводится как
        // оплата, а не остаётся висеть непроведённой (см. шаг 5 выше — баланс
        // контрагента в этом случае НЕ трогается, деньги пришли сразу).
        // Продажа = деньги ПРИШЛИ → sm_op1 (credit), см. auto_create_cash_operation()
        // в database/core.php (общая логика, используется и в process_receiving_doc
        // и в pos_sell_items, раньше была скопирована трижды).
        auto_create_cash_operation(
            $conn, $doc, round(abs($totalSum), 4), round(abs($totalSumDl), 4),
            false, $user_id
        );

        // 6b. Налоги — расход считается автоматически (в отличие от прихода,
        // где налог вводится вручную), см. docblock calculate_document_taxes()
        // в database/taxes.php.
        calculate_document_taxes($conn, $nm_zpd, false);

        // 7. Mark document as processed (CURDATE() — MySQL-only, портируем как bind-параметр)
        $conn->prepare("
            UPDATE ms_dok SET
                st_dk   = '0',
                dt_ob   = ?,
                pr_us   = ?,
                sm_zd   = ?,
                sm_zddl = ?
            WHERE nm_zp = ?
        ")->execute([date('Y-m-d'), $user_id, round(abs($totalSum), 4), round(abs($totalSumDl), 4), $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'total' => round(abs($totalSum), 4)];

    } catch (Exception $e) {
        $conn->rollBack();
        error_log("process_expenditure_doc error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}


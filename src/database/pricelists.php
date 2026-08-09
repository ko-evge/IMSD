<?php
//==================================================================================================
// Price Lists (sprprs + ms_prs) — прайс-лист редко набирается с нуля: обычно это копия
// склада или другого прайс-листа (целиком или по фильтру), затем ручная правка/удаление строк
// и массовая корректировка цены (+N% / -N% / +/- сумма).
//==================================================================================================

function pricelist_get_all($conn) {
    $stmt = $conn->query("
        SELECT p.kd_prs, p.im_prs, p.dt_prs, p.kd_ps, COALESCE(ps.im_ps, '') AS ps_name,
               (SELECT COUNT(*) FROM ms_prs WHERE kd_prs = p.kd_prs AND (pr_dl IS NULL OR pr_dl != '1')) AS `lines`
        FROM sprprs p
        LEFT JOIN sprps ps ON ps.kd_ps = p.kd_ps
        WHERE p.pr_dl IS NULL OR p.pr_dl != '1'
        ORDER BY p.im_prs
    ");
    return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

function pricelist_create($conn, $im_prs, $kd_ps = 0) {
    $im_prs = trim($im_prs);
    if ($im_prs === '') return ['success' => false, 'error' => 'Name required'];
    // CURDATE() — MySQL-only, портируем как bind-параметр
    $conn->prepare("INSERT INTO sprprs (im_prs, kd_ps, dt_prs) VALUES (?, ?, ?)")
         ->execute([$im_prs, $kd_ps ?: null, date('Y-m-d')]);
    return ['success' => true, 'kd_prs' => (int)$conn->lastInsertId()];
}

function pricelist_delete($conn, $kd_prs) {
    $kd_prs = (int)$kd_prs;
    if (!$kd_prs) return ['success' => false, 'error' => 'kd_prs required'];
    $conn->prepare("UPDATE sprprs SET pr_dl = '1' WHERE kd_prs = ?")->execute([$kd_prs]);
    return ['success' => true];
}

// POS: базовая цена товара из конкретного прайс-листа (не найдено — null,
// тогда POS сам падает на складскую цену — см. PosDialog._resolvePrice).
function pricelist_get_item_price($conn, $kd_prs, $kd_im) {
    $kd_prs = (int)$kd_prs;
    $kd_im = (int)$kd_im;
    if (!$kd_prs || !$kd_im) return ['success' => true, 'found' => false];
    $stmt = $conn->prepare("SELECT sm_sp FROM ms_prs WHERE kd_prs = ? AND kd_im = ? AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
    $stmt->execute([$kd_prs, $kd_im]);
    $price = $stmt->fetchColumn();
    return $price !== false ? ['success' => true, 'found' => true, 'price' => (float)$price] : ['success' => true, 'found' => false];
}

function pricelist_get_lines($conn, $kd_prs) {
    $kd_prs = (int)$kd_prs;
    $stmt = $conn->prepare("
        SELECT r.nm_zp, r.kd_im, r.kd_st, r.sm_sp,
               COALESCE(i.im_tb, '') AS im_tb
        FROM ms_prs r
        LEFT JOIN sprim i ON i.kd_im = r.kd_im
        WHERE r.kd_prs = ? AND (r.pr_dl IS NULL OR r.pr_dl != '1')
        ORDER BY i.im_tb
    ");
    $stmt->execute([$kd_prs]);
    return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

// Заготовка из остатков склада — цена по умолчанию берётся из текущей учётной
// стоимости (ms_skl.sm_tk), дальше правится вручную/наценкой.
function pricelist_copy_from_warehouse($conn, $kd_prs, $nm_sk, $search = '') {
    $kd_prs = (int)$kd_prs;
    if (!$kd_prs) return ['success' => false, 'error' => 'kd_prs required'];

    $where = "s.kol_tk > 0 AND (s.pr_dl IS NULL OR s.pr_dl != '1')";
    $params = [];
    if ($nm_sk) { $where .= " AND s.nm_sk = ?"; $params[] = (int)$nm_sk; }
    if ($search !== '') { $where .= " AND (i.im_tb LIKE ? OR s.kd_st LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

    $stmt = $conn->prepare("
        SELECT s.kd_im, s.kd_st, s.sm_tk
        FROM ms_skl s
        LEFT JOIN sprim i ON i.kd_im = s.kd_im
        WHERE $where
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return pricelist_insert_lines($conn, $kd_prs, $rows, 'sm_tk');
}

function pricelist_copy_from_pricelist($conn, $kd_prs, $src_kd_prs, $search = '') {
    $kd_prs = (int)$kd_prs;
    $src_kd_prs = (int)$src_kd_prs;
    if (!$kd_prs || !$src_kd_prs) return ['success' => false, 'error' => 'kd_prs and src_kd_prs required'];

    $where = "r.kd_prs = ? AND (r.pr_dl IS NULL OR r.pr_dl != '1')";
    $params = [$src_kd_prs];
    if ($search !== '') { $where .= " AND (i.im_tb LIKE ? OR r.kd_st LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }

    $stmt = $conn->prepare("
        SELECT r.kd_im, r.kd_st, r.sm_sp
        FROM ms_prs r
        LEFT JOIN sprim i ON i.kd_im = r.kd_im
        WHERE $where
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return pricelist_insert_lines($conn, $kd_prs, $rows, 'sm_sp');
}

/** Общая вставка строк с пропуском уже существующих в целевом прайс-листе (по kd_im). */
function pricelist_insert_lines($conn, $kd_prs, $rows, $priceField) {
    $chk = $conn->prepare("SELECT kd_im FROM ms_prs WHERE kd_prs = ? AND kd_im = ? AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
    $ins = $conn->prepare("INSERT INTO ms_prs (kd_prs, kd_im, kd_st, sm_sp) VALUES (?, ?, ?, ?)");
    $added = 0; $skipped = 0;
    foreach ($rows as $r) {
        if (!$r['kd_im']) continue;
        $chk->execute([$kd_prs, $r['kd_im']]);
        if ($chk->fetchColumn()) { $skipped++; continue; }
        $ins->execute([$kd_prs, $r['kd_im'], $r['kd_st'], (float)($r[$priceField] ?? 0)]);
        $added++;
    }
    return ['success' => true, 'added' => $added, 'skipped' => $skipped];
}

// Ручное добавление одной позиции (по товару, не по остаткам склада) — например,
// у поставщика/клиента появился новый товар, которого ещё нет ни на складе, ни в
// другом прайс-листе для копирования.
function pricelist_add_line($conn, $kd_prs, $kd_im, $sm_sp) {
    $kd_prs = (int)$kd_prs;
    $kd_im = (int)$kd_im;
    if (!$kd_prs || !$kd_im) return ['success' => false, 'error' => 'kd_prs and kd_im required'];

    $chk = $conn->prepare("SELECT nm_zp FROM ms_prs WHERE kd_prs = ? AND kd_im = ? AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
    $chk->execute([$kd_prs, $kd_im]);
    if ($chk->fetchColumn()) return ['success' => false, 'error' => 'Item already in this price list'];

    $st = $conn->prepare("SELECT kd_st FROM sprim WHERE kd_im = ?");
    $st->execute([$kd_im]);
    $kd_st = $st->fetchColumn() ?: '';

    $conn->prepare("INSERT INTO ms_prs (kd_prs, kd_im, kd_st, sm_sp) VALUES (?, ?, ?, ?)")
         ->execute([$kd_prs, $kd_im, $kd_st, (float)$sm_sp]);
    return ['success' => true, 'nm_zp' => (int)$conn->lastInsertId()];
}

function pricelist_delete_line($conn, $nm_zp) {
    $nm_zp = (int)$nm_zp;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    $conn->prepare("UPDATE ms_prs SET pr_dl = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
    return ['success' => true];
}

function pricelist_update_line_price($conn, $nm_zp, $sm_sp) {
    $nm_zp = (int)$nm_zp;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    $conn->prepare("UPDATE ms_prs SET sm_sp = ? WHERE nm_zp = ?")->execute([(float)$sm_sp, $nm_zp]);
    return ['success' => true];
}

// Массовая корректировка: percent (например 10 или -15) и/или amount (фиксированная
// прибавка/вычитание), применяется к переданному набору строк (или ко всему списку,
// если lines не передан).
function pricelist_adjust_prices($conn, $kd_prs, $percent = null, $amount = null, $lines = null) {
    $kd_prs = (int)$kd_prs;
    if (!$kd_prs) return ['success' => false, 'error' => 'kd_prs required'];
    if ($percent === null && $amount === null) return ['success' => false, 'error' => 'percent or amount required'];

    $where = "kd_prs = ? AND (pr_dl IS NULL OR pr_dl != '1')";
    $params = [$kd_prs];
    if (is_array($lines) && count($lines)) {
        $ph = implode(',', array_fill(0, count($lines), '?'));
        $where .= " AND nm_zp IN ($ph)";
        foreach ($lines as $l) $params[] = (int)$l;
    }

    $stmt = $conn->prepare("SELECT nm_zp, sm_sp FROM ms_prs WHERE $where");
    $stmt->execute($params);
    $upd = $conn->prepare("UPDATE ms_prs SET sm_sp = ? WHERE nm_zp = ?");
    $count = 0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $price = (float)$row['sm_sp'];
        if ($percent !== null) $price += $price * ((float)$percent / 100);
        if ($amount !== null) $price += (float)$amount;
        $upd->execute([round(max($price, 0), 4), $row['nm_zp']]);
        $count++;
    }
    return ['success' => true, 'updated' => $count];
}

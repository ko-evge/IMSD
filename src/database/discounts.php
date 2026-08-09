<?php
//==================================================================================================
// Discount (sprds) — временная акция: имя, период действия, процент. Накладывается СВЕРХ
// базовой цены (Price List/склад) в POS, не хранит собственных цен по товару (в отличие от
// Price List, см. database/pricelists.php). ms_dis (старая per-item реализация) не используется —
// таблица была пустой (0 строк), см. память discount_cards_deferred.
//==================================================================================================

function discount_get_all($conn) {
    $stmt = $conn->query("
        SELECT kd_ds, im_ds, dt_from, dt_to, pr_skd
        FROM sprds
        WHERE pr_dl IS NULL OR pr_dl != '1'
        ORDER BY im_ds
    ");
    return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

function discount_create($conn, $im_ds, $dt_from, $dt_to, $pr_skd) {
    $im_ds = trim($im_ds);
    if ($im_ds === '') return ['success' => false, 'error' => 'Name required'];
    if ($dt_from && $dt_to && $dt_to < $dt_from) return ['success' => false, 'error' => '"To" date cannot be before "From" date'];
    $conn->prepare("INSERT INTO sprds (im_ds, dt_from, dt_to, pr_skd) VALUES (?, ?, ?, ?)")
         ->execute([$im_ds, $dt_from ?: null, $dt_to ?: null, (float)$pr_skd]);
    return ['success' => true, 'kd_ds' => (int)$conn->lastInsertId()];
}

function discount_update($conn, $kd_ds, $im_ds, $dt_from, $dt_to, $pr_skd) {
    $kd_ds = (int)$kd_ds;
    if (!$kd_ds) return ['success' => false, 'error' => 'kd_ds required'];
    if ($dt_from && $dt_to && $dt_to < $dt_from) return ['success' => false, 'error' => '"To" date cannot be before "From" date'];
    $conn->prepare("UPDATE sprds SET im_ds = ?, dt_from = ?, dt_to = ?, pr_skd = ? WHERE kd_ds = ?")
         ->execute([trim($im_ds), $dt_from ?: null, $dt_to ?: null, (float)$pr_skd, $kd_ds]);
    return ['success' => true];
}

function discount_delete($conn, $kd_ds) {
    $kd_ds = (int)$kd_ds;
    if (!$kd_ds) return ['success' => false, 'error' => 'kd_ds required'];
    $conn->prepare("UPDATE sprds SET pr_dl = '1' WHERE kd_ds = ?")->execute([$kd_ds]);
    return ['success' => true];
}

// POS: процент скидки, если акция активна на дату продажи (период не задан = бессрочно).
function discount_resolve_percent($conn, $kd_ds, $dt_dk) {
    $kd_ds = (int)$kd_ds;
    if (!$kd_ds) return ['success' => true, 'found' => false];
    $stmt = $conn->prepare("
        SELECT pr_skd FROM sprds
        WHERE kd_ds = ? AND (pr_dl IS NULL OR pr_dl != '1')
          AND (dt_from IS NULL OR dt_from <= ?)
          AND (dt_to IS NULL OR dt_to >= ?)
        LIMIT 1
    ");
    $stmt->execute([$kd_ds, $dt_dk, $dt_dk]);
    $pct = $stmt->fetchColumn();
    return $pct !== false ? ['success' => true, 'found' => true, 'percent' => (float)$pct] : ['success' => true, 'found' => false];
}

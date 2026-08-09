<?php
//==================================================================================================
// External API (api_external.php router): бизнес-функции для сайта заказчика.
// Тонкая оркестрация поверх существующих функций (orders.php, documents.php,
// rollback.php, references.php, core.php) — бизнес-логика не дублируется,
// только whitelisted вход/выход для внешнего вызывающего.
//==================================================================================================

// ── Orders (F3, ms_zak/ms_opz) — заказ клиента, склад не двигается ──────────

/** Создать заказ: шапка (add_order) + позиции (add_zak_line). */
function api_create_order($conn, $data) {
    $order = add_order($conn, $data);
    if (!$order['success']) return $order;

    $lines = [];
    foreach ($data['items'] ?? [] as $item) {
        $item['nm_zak'] = $order['nm_zak'];
        $r = add_zak_line($conn, $item);
        if (!$r['success']) {
            // Позиции уже частично созданы — заказ остаётся видимым (не блокируем,
            // только регистрируем факт, см. core_principle_no_blocking), вызывающий
            // может дозаполнить позиции повторным вызовом или отменить заказ.
            return ['success' => false, 'error' => $r['error'], 'nm_zp' => $order['nm_zp'], 'nm_zak' => $order['nm_zak'], 'lines_created' => $lines];
        }
        $lines[] = $r['nm_zp'];
    }

    return ['success' => true, 'nm_zp' => $order['nm_zp'], 'nm_zak' => $order['nm_zak'], 'lines' => $lines];
}

/** Отменить заказ — мягкий откат (delete_order), блокируется если уже отгружено. */
function api_cancel_order($conn, $data) {
    return delete_order($conn, $data);
}

// ── Sales (kd_op=5, ms_dok/ms_opr) — уже свершившаяся продажа, списывает склад ──

/**
 * Зафиксировать продажу: создать заголовок ms_dok (kd_op=5), авто-разобрать
 * позиции по партиям (auto_consume_stock, FIFO), провести документ
 * (process_expenditure_doc). Каждый шаг сам управляет своей транзакцией —
 * вложенных транзакций здесь нет.
 *
 * items[].price — необязательная цена продажи; если задана, перекрывает
 * себестоимость (sm_op), которую по умолчанию проставляет auto_consume_stock.
 */
function api_record_sale($conn, $data, $user_id) {
    $kd_dk = trim($data['kd_dk'] ?? '');
    $dt_dk = trim($data['dt_dk'] ?? '');
    $pr_ch = (int)($data['pr_ch'] ?? 0);
    $nm_sk = (int)($data['nm_sk'] ?? 0);
    $kd_ps = (int)($data['kd_ps'] ?? 0);
    $items = $data['items'] ?? [];

    if (!$kd_dk || !$dt_dk || !$pr_ch) return ['success' => false, 'error' => 'kd_dk, dt_dk and pr_ch are required'];
    if (!$nm_sk) return ['success' => false, 'error' => 'nm_sk (warehouse) is required'];
    if (!$kd_ps) return ['success' => false, 'error' => 'kd_ps (customer) is required'];
    if (!$items) return ['success' => false, 'error' => 'items are required'];

    try {
        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && $arm['dt_zk'] && $dt_dk <= $arm['dt_zk']) {
            return ['success' => false, 'error' => 'Date is closed for use (≤ ' . $arm['dt_zk'] . ')'];
        }

        $dup = $conn->prepare("SELECT 1 FROM ms_dok WHERE kd_dk=? AND kd_op='5' AND dt_dk=? AND (pr_dl IS NULL OR pr_dl!='1') LIMIT 1");
        $dup->execute([$kd_dk, $dt_dk]);
        if ($dup->fetch()) return ['success' => false, 'error' => 'Document already exists'];

        $nm_zpd = create_document_header($conn, [
            'dt_dk' => $dt_dk, 'kd_op' => '5', 'kd_dk' => $kd_dk, 'st_dk' => '1',
            'pr_ch' => $pr_ch, 'nm_sk' => $nm_sk, 'kd_ps' => $kd_ps,
            'text' => trim($data['text'] ?? '') ?: null, 'pr_us' => $user_id,
        ]);
        if (!$nm_zpd) return ['success' => false, 'error' => 'Failed to create document header'];

        foreach ($items as $item) {
            $r = auto_consume_stock($conn, [
                'nm_zpd' => $nm_zpd,
                'nm_sk' => $nm_sk,
                'kd_im' => (int)($item['kd_im'] ?? 0),
                'kd_st' => trim($item['kd_st'] ?? ''),
                'kol_needed' => (float)($item['qty'] ?? 0),
            ]);
            if (!$r['success']) {
                return ['success' => false, 'error' => $r['error'], 'nm_zp' => $nm_zpd];
            }
            if ($r['shortfall'] > 0) {
                return ['success' => false, 'error' => "Insufficient stock for item {$item['kd_im']}: shortfall {$r['shortfall']}", 'nm_zp' => $nm_zpd];
            }
            if (isset($item['price'])) {
                $conn->prepare("UPDATE ms_opr SET sm_op=? WHERE nm_zpd=? AND kd_im=? AND st_dk='1'")
                     ->execute([(float)$item['price'], $nm_zpd, (int)$item['kd_im']]);
            }
        }

        $result = process_expenditure_doc($conn, $nm_zpd, $user_id);
        if (!$result['success']) {
            return ['success' => false, 'error' => $result['error'], 'nm_zp' => $nm_zpd];
        }

        return ['success' => true, 'nm_zp' => $nm_zpd];
    } catch (Exception $e) {
        error_log("api_record_sale error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/** Отменить продажу — настоящий откат склада через rollback_document. */
function api_cancel_sale($conn, $data, $user_id) {
    $nm_zpd = (int)($data['nm_zp'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zp is required'];
    return rollback_document($conn, $nm_zpd, $user_id);
}

// ── Customers (sprps) ────────────────────────────────────────────────────

/** Добавить покупателя — whitelisted подмножество полей sprps. */
function api_add_customer($conn, $data) {
    $allowed = ['im_ps', 'im_ps2', 'ad_ps', 'ad_ps2', 'tl_ps', 'tl_fx', 'eml_ps', 'inn_ps', 'kd_opl', 'con_ps'];
    $insert = array_intersect_key($data, array_flip($allowed));
    if (empty($insert['im_ps'])) return ['success' => false, 'error' => 'im_ps (name) is required'];
    return add_reference_record($conn, 'sprps', $insert);
}

/** Справка по покупателю — whitelisted поля. */
function api_get_customer_info($conn, $kd_ps) {
    $kd_ps = (int)$kd_ps;
    if (!$kd_ps) return ['success' => false, 'error' => 'kd_ps is required'];
    $stmt = $conn->prepare("
        SELECT kd_ps, im_ps, im_ps2, ad_ps, ad_ps2, tl_ps, tl_fx, eml_ps, inn_ps
        FROM sprps WHERE kd_ps=? AND (pr_dl IS NULL OR pr_dl != '1')
    ");
    $stmt->execute([$kd_ps]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['success' => false, 'error' => 'Customer not found'];
    return ['success' => true, 'data' => $row];
}

// ── Справки по документам ────────────────────────────────────────────────

/** Справка по заказу (F3) — шапка + позиции, whitelisted поля. */
function api_get_order_info($conn, $nm_zp) {
    $nm_zp = (int)$nm_zp;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    $stmt = $conn->prepare("
        SELECT z.nm_zp, z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, z.text,
               z.kd_ps, COALESCE(ps.im_ps, '') AS customer
        FROM ms_zak z
        LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
        WHERE z.nm_zp = ? AND (z.pr_dl IS NULL OR z.pr_dl != '1')
    ");
    $stmt->execute([$nm_zp]);
    $header = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$header) return ['success' => false, 'error' => 'Order not found'];

    $lines = get_zak_lines($conn, ['nm_zak' => $header['nm_zak']]);

    return ['success' => true, 'data' => $header, 'items' => $lines['data'] ?? []];
}

/** Справка по продаже (kd_op=5) — шапка + позиции, whitelisted поля. */
function api_get_sale_info($conn, $nm_zp) {
    $nm_zp = (int)$nm_zp;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    $stmt = $conn->prepare("
        SELECT d.nm_zp, d.dt_dk, d.kd_dk, d.st_dk, d.nm_sk, d.kd_ps,
               COALESCE(ps.im_ps, '') AS customer, d.text
        FROM ms_dok d
        LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
        WHERE d.nm_zp = ? AND d.kd_op = '5' AND (d.pr_dl IS NULL OR d.pr_dl != '1')
    ");
    $stmt->execute([$nm_zp]);
    $header = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$header) return ['success' => false, 'error' => 'Sale not found'];

    $items = $conn->prepare("
        SELECT o.kd_im, COALESCE(i.im_tb, '') AS item_name, o.kol_op AS qty, o.sm_op AS price
        FROM ms_opr o
        LEFT JOIN sprim i ON i.kd_im = o.kd_im
        WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
        ORDER BY o.nm_zp
    ");
    $items->execute([$nm_zp]);

    return ['success' => true, 'data' => $header, 'items' => $items->fetchAll(PDO::FETCH_ASSOC)];
}

<?php
//==================================================================================================
// Orders (F3): ms_zak/ms_opz
// Split from database.php for size (see database.php for the loader)
//==================================================================================================
//
// Orders (F3) — «нам заказали». Справочная подсистема, НЕ документ прямого
// действия: сама по себе не двигает склад/деньги. ms_zak = шапка заказа
// (клиент, период дат), ms_opz = строки (товар, запрошено kl_zk, отгружено
// kl_sk). Кнопка "Order" в расходном документе (DokRasDialog) создаёт строку
// ms_opr со ссылкой nm_zpg → ms_opz.nm_zp; при обработке документа
// (process_expenditure_doc, шаг 4h → fulfill_order_line) накапливается kl_sk
// и, при полном закрытии позиции/заказа, пишется событие в ms_eve — видно в
// панели событий главного экрана (eventMonitor.js), снимается только вручную.
//==================================================================================================

/**
 * Список заказов (Orders/F3) с агрегатом запрошено/отгружено по всем строкам.
 * По умолчанию — только открытые (st_zak='1'); show_closed=true показывает все.
 */
function get_orders($conn, $input) {
    $search = trim($input['search'] ?? '');
    $showClosed = !empty($input['show_closed']);
    $where = "(z.pr_dl IS NULL OR z.pr_dl != '1')";
    $params = [];
    if (!$showClosed) {
        $where .= " AND z.st_zak = '1'";
    }
    if ($search !== '') {
        $where .= " AND (z.nm_zak LIKE ? OR ps.im_ps LIKE ?)";
        $params[] = "%$search%"; $params[] = "%$search%";
    }
    try {
        $stmt = $conn->prepare("
            SELECT z.nm_zp, z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, z.text,
                   z.kd_ps, COALESCE(ps.im_ps, '') AS customer,
                   COALESCE(SUM(o.kl_zk), 0) AS total_req,
                   COALESCE(SUM(o.kl_sk), 0) AS total_shp
            FROM ms_zak z
            LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
            LEFT JOIN ms_opz o ON o.nm_zak = z.nm_zak AND (o.pr_dl IS NULL OR o.pr_dl != '1')
            WHERE $where
            GROUP BY z.nm_zp, z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, z.text, z.kd_ps, ps.im_ps
            ORDER BY z.nm_zp DESC
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_orders error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Создать заказ (шапка). nm_zak — номер/код заказа, вводится пользователем
 * (не авто-генерируется из PK) и должен быть уникален среди неудалённых заказов.
 */
function add_order($conn, $input) {
    $nm_zak = trim($input['nm_zak'] ?? '');
    $kd_ps  = (int)($input['kd_ps'] ?? 0);
    $dt_dks = trim($input['dt_dks'] ?? '');
    $dt_dke = trim($input['dt_dke'] ?? '') ?: null;
    $text   = trim($input['text']   ?? '');
    $pr_us  = (int)($input['pr_us'] ?? 0);

    if (!$nm_zak) return ['success' => false, 'error' => 'Order # is required'];
    if (!$kd_ps)  return ['success' => false, 'error' => 'Customer is required'];
    if (!$dt_dks) return ['success' => false, 'error' => 'Start date is required'];

    try {
        $chk = $conn->prepare("SELECT 1 FROM ms_zak WHERE nm_zak = ? AND (pr_dl IS NULL OR pr_dl != '1')");
        $chk->execute([$nm_zak]);
        if ($chk->fetch()) return ['success' => false, 'error' => "Order # \"$nm_zak\" already exists"];

        // CURDATE() — MySQL-only, портируем как bind-параметр
        $stmt = $conn->prepare("
            INSERT INTO ms_zak (nm_zak, kd_ps, dt_dks, dt_dke, st_zak, text, pr_us, dt_us)
            VALUES (?, ?, ?, ?, '1', ?, ?, ?)
        ");
        $stmt->execute([$nm_zak, $kd_ps, $dt_dks, $dt_dke, $text ?: null, $pr_us ?: null, date('Y-m-d')]);
        $nm_zp = (int)$conn->lastInsertId();
        return ['success' => true, 'nm_zp' => $nm_zp, 'nm_zak' => $nm_zak];
    } catch (Exception $e) {
        error_log("add_order error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Изменить заказ (шапка) */
function update_order($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    $fields = []; $params = [];
    foreach (['kd_ps', 'dt_dks', 'dt_dke', 'text'] as $f) {
        if (array_key_exists($f, $input)) {
            $fields[] = "$f = ?";
            $params[] = $input[$f] !== '' ? $input[$f] : null;
        }
    }
    if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];
    $params[] = $nm_zp;

    try {
        $conn->prepare("UPDATE ms_zak SET " . implode(', ', $fields) . " WHERE nm_zp = ?")->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_order error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Закрыть заказ вручную (в обход авто-закрытия по полной отгрузке в
 * fulfill_order_line). Используется когда заказ решили считать выполненным
 * не дожидаясь полной отгрузки всех позиций — например, остаток отменили.
 */
function close_order($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $conn->prepare("UPDATE ms_zak SET st_zak = '0' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("close_order error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Открыть закрытый заказ обратно (отмена ручного/авто закрытия).
 */
function reopen_order($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $conn->prepare("UPDATE ms_zak SET st_zak = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("reopen_order error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Удалить заказ (мягко) — запрещено если хоть одна строка уже частично отгружена */
function delete_order($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT nm_zak FROM ms_zak WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $zak = $row->fetch(PDO::FETCH_ASSOC);
        if (!$zak) return ['success' => false, 'error' => 'Order not found'];

        $chk = $conn->prepare("SELECT COALESCE(SUM(kl_sk),0) AS shipped FROM ms_opz WHERE nm_zak = ?");
        $chk->execute([$zak['nm_zak']]);
        if ((float)$chk->fetch(PDO::FETCH_ASSOC)['shipped'] > 0) {
            return ['success' => false, 'error' => 'Cannot delete: order has shipped positions'];
        }

        $conn->prepare("UPDATE ms_zak SET pr_dl = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("delete_order error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Строки заказа (позиции) — запрошено/отгружено/остаток по каждой */
function get_zak_lines($conn, $input) {
    $nm_zak = trim($input['nm_zak'] ?? '');
    if ($nm_zak === '') return ['success' => false, 'error' => 'nm_zak is required'];

    try {
        $stmt = $conn->prepare("
            SELECT o.nm_zp, o.kd_im, COALESCE(i.im_tb, '') AS nm_im, o.kd_st,
                   o.kl_zk, o.kl_sk, ROUND(o.kl_zk - o.kl_sk, 4) AS remaining,
                   o.st_iz, o.text
            FROM ms_opz o
            LEFT JOIN sprim i ON i.kd_im = o.kd_im
            WHERE o.nm_zak = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
            ORDER BY o.nm_zp
        ");
        $stmt->execute([$nm_zak]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_zak_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Добавить строку заказа (kl_sk всегда стартует с 0 — ничего ещё не отгружено) */
function add_zak_line($conn, $input) {
    $nm_zak = trim($input['nm_zak'] ?? '');
    $kd_im  = (int)($input['kd_im'] ?? 0);
    $kd_st  = trim($input['kd_st'] ?? '');
    $kl_zk  = (float)($input['kl_zk'] ?? 0);
    $text   = trim($input['text'] ?? '');

    if ($nm_zak === '') return ['success' => false, 'error' => 'nm_zak is required'];
    if (!$kd_im)         return ['success' => false, 'error' => 'Item is required'];
    if ($kl_zk <= 0)     return ['success' => false, 'error' => 'Quantity must be > 0'];

    try {
        // CURDATE() — MySQL-only, портируем как bind-параметр
        $conn->prepare("
            INSERT INTO ms_opz (nm_zak, kd_im, kd_st, kl_zk, kl_sk, st_iz, text, dt_zak)
            VALUES (?, ?, ?, ?, 0, '1', ?, ?)
        ")->execute([$nm_zak, $kd_im, $kd_st ?: null, $kl_zk, $text ?: null, date('Y-m-d')]);
        return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_zak_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Изменить строку заказа — нельзя уменьшить запрошенное кол-во ниже уже отгруженного */
function update_zak_line($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT kl_sk FROM ms_opz WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $cur = $row->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['success' => false, 'error' => 'Line not found'];

        $fields = []; $params = [];
        if (array_key_exists('kl_zk', $input)) {
            $kl_zk = (float)$input['kl_zk'];
            if ($kl_zk < (float)$cur['kl_sk']) {
                return ['success' => false, 'error' => 'Cannot set requested qty below already shipped (' . $cur['kl_sk'] . ')'];
            }
            $fields[] = 'kl_zk = ?'; $params[] = $kl_zk;
        }
        if (array_key_exists('text', $input)) { $fields[] = 'text = ?'; $params[] = $input['text'] ?: null; }
        if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];
        $params[] = $nm_zp;

        $conn->prepare("UPDATE ms_opz SET " . implode(', ', $fields) . " WHERE nm_zp = ?")->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_zak_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Удалить строку заказа — нельзя если уже что-то отгружено */
function delete_zak_line($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT kl_sk FROM ms_opz WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $cur = $row->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['success' => false, 'error' => 'Line not found'];
        if ((float)$cur['kl_sk'] > 0) {
            return ['success' => false, 'error' => 'Cannot delete: position already shipped'];
        }
        $conn->prepare("DELETE FROM ms_opz WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("delete_zak_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Открытые строки заказов — для кнопки "Order" в расходном документе.
 * Показывает что можно отгрузить в счёт заказа (остаток = kl_zk - kl_sk > 0).
 */
function get_open_order_lines($conn, $input) {
    $kd_im  = (int)($input['kd_im'] ?? 0);
    $kd_ps  = (int)($input['kd_ps'] ?? 0);
    $nm_zak = trim($input['nm_zak'] ?? '');

    $where = "o.st_iz = '1' AND (o.kl_zk - o.kl_sk) > 0.0001 AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND (z.pr_dl IS NULL OR z.pr_dl != '1')";
    $params = [];
    if ($kd_im) { $where .= " AND o.kd_im = ?"; $params[] = $kd_im; }
    if ($kd_ps) { $where .= " AND z.kd_ps = ?"; $params[] = $kd_ps; }
    // Документ уже привязан к конкретному заказу (ms_dok.nm_zak) — строки
    // ограничиваем только им. Без этого поля документ не привязан ни к
    // какому заказу, и строки могут относиться к разным заказам клиента.
    if ($nm_zak !== '') { $where .= " AND o.nm_zak = ?"; $params[] = $nm_zak; }

    try {
        $stmt = $conn->prepare("
            SELECT o.nm_zp, o.nm_zak, o.kd_im, COALESCE(i.im_tb, '') AS nm_im, o.kd_st,
                   o.kl_zk, o.kl_sk, ROUND(o.kl_zk - o.kl_sk, 4) AS remaining,
                   z.kd_ps, COALESCE(ps.im_ps, '') AS customer, z.dt_dks, z.dt_dke
            FROM ms_opz o
            JOIN ms_zak z ON z.nm_zak = o.nm_zak
            LEFT JOIN sprim i ON i.kd_im = o.kd_im
            LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
            WHERE $where
            ORDER BY z.dt_dks, o.nm_zp
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_open_order_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Накопить отгруженное количество по строке заказа и, при полном закрытии,
 * поставить событие в ms_eve (панель событий главного экрана, dismiss только
 * вручную). Вызывается из process_expenditure_doc (шаг 4h) внутри уже
 * открытой транзакции — своей транзакции не открывает.
 *
 * ms_eve.pr_ev — тип события (поле не используется больше нигде, см.
 * docs/db_fields.md/unused_db_fields): 2 = строка заказа закрыта,
 * 3 = заказ закрыт целиком (все строки).
 * ms_eve.nm_zpe — оставлено NULL: это поле по конвенции obr_event означает
 * FK на правило sprev, у событий заказа правила нет.
 */
function fulfill_order_line($conn, $nm_zpg, $shipped_qty, $dt_dk) {
    $row = $conn->prepare("SELECT * FROM ms_opz WHERE nm_zp = ?");
    $row->execute([$nm_zpg]);
    $line = $row->fetch(PDO::FETCH_ASSOC);
    if (!$line) return; // строка заказа удалена/не найдена — не блокируем отгрузку

    $new_kl_sk  = round((float)$line['kl_sk'] + $shipped_qty, 4);
    $closed_now = ($new_kl_sk >= (float)$line['kl_zk'] - 0.0001) && $line['st_iz'] !== '0';

    $conn->prepare(
        "UPDATE ms_opz SET kl_sk = ?" . ($closed_now ? ", st_iz = '0'" : "") . " WHERE nm_zp = ?"
    )->execute([$new_kl_sk, $nm_zpg]);

    if (!$closed_now) return;

    // Событие: закрыта позиция заказа
    $conn->prepare("
        INSERT INTO ms_eve (nm_zak, kd_im, kl_op, kl_ev, pr_ev, dt_ev, st_ev, dt_ob)
        VALUES (?, ?, ?, ?, 2, ?, 0, ?)
    ")->execute([$line['nm_zak'], $line['kd_im'], $line['kl_zk'], $new_kl_sk, $dt_dk, $dt_dk]);

    // Если ВСЕ строки заказа теперь закрыты — закрыть сам заказ + отдельное событие
    $chk = $conn->prepare("
        SELECT COUNT(*) AS open_cnt FROM ms_opz
        WHERE nm_zak = ? AND st_iz = '1' AND (pr_dl IS NULL OR pr_dl != '1')
    ");
    $chk->execute([$line['nm_zak']]);
    if ((int)$chk->fetch(PDO::FETCH_ASSOC)['open_cnt'] === 0) {
        $conn->prepare("UPDATE ms_zak SET st_zak = '0' WHERE nm_zak = ?")->execute([$line['nm_zak']]);
        $conn->prepare("
            INSERT INTO ms_eve (nm_zak, pr_ev, dt_ev, st_ev, dt_ob)
            VALUES (?, 3, ?, 0, ?)
        ")->execute([$line['nm_zak'], $dt_dk, $dt_dk]);
    }
}

/**
 * Обратная операция к fulfill_order_line — откат отгрузки (rollback_line,
 * kd_op=2/5). Уменьшает kl_sk на отменённое количество; если позиция/заказ
 * были закрыты — открывает их обратно (не удаляет уже поставленные события
 * ms_eve — это исторический факт, что закрытие происходило).
 */
function unfulfill_order_line($conn, $nm_zpg, $qty) {
    $row = $conn->prepare("SELECT * FROM ms_opz WHERE nm_zp = ?");
    $row->execute([$nm_zpg]);
    $line = $row->fetch(PDO::FETCH_ASSOC);
    if (!$line) return;

    $new_kl_sk = max(0.0, round((float)$line['kl_sk'] - $qty, 4));
    $reopened  = $new_kl_sk < (float)$line['kl_zk'] - 0.0001;

    $conn->prepare(
        "UPDATE ms_opz SET kl_sk = ?" . ($reopened ? ", st_iz = '1'" : "") . " WHERE nm_zp = ?"
    )->execute([$new_kl_sk, $nm_zpg]);

    if ($reopened) {
        $conn->prepare("UPDATE ms_zak SET st_zak = '1' WHERE nm_zak = ?")->execute([$line['nm_zak']]);
    }
}

<?php
//==================================================================================================
// Reservations, ms_sum extra sums, ms_rab personnel
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

// ============================================================================
// RESERVATION (ms_res)
// ============================================================================

/**
 * Строки документа с остатком склада и суммой резерваций (аналог OpenRes в FmReservation.pas).
 *
 * Формула "доступно к резервированию":
 *   qty_available = kol_tk (склад) + qty_doc (кол-во в строке, ещё не обработано) - SUM(kl_rs) (уже зарезервировано)
 *
 * Почему прибавляем qty_doc: документ-приход ещё не обработан (st_dk != '0'),
 * поэтому товар физически не на складе, но мы уже можем резервировать его заранее —
 * как только приход будет обработан, резерв "встанет" на реальный остаток.
 *
 * nm_zpo — ссылка на конкретную партию в ms_skl; резервирование идёт именно по партии,
 * а не просто по товару (kd_im), чтобы FIFO/LIFO работал корректно при расходе.
 */
function get_reservation_lines($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        $sql = "
            SELECT
                o.nm_zp,
                o.nm_zpo,
                o.kd_im,
                o.kd_st,
                o.ed_iz,
                o.sm_op1  AS qty_doc,
                COALESCE(i.im_tb, '') AS nm_im,
                COALESCE(SUM(s.kol_tk), 0) AS qty_stock,
                COALESCE(
                    (SELECT SUM(r.kl_rs) FROM ms_res r
                     WHERE r.kd_im = o.kd_im AND r.nm_zpo = o.nm_zpo),
                0) AS qty_reserved
            FROM ms_opr o
            LEFT JOIN sprim i  ON i.kd_im = o.kd_im
            LEFT JOIN ms_skl s ON s.kd_im = o.kd_im AND s.nm_zpo = o.nm_zpo
            WHERE o.nm_zpd = ?
            GROUP BY o.nm_zp, o.nm_zpo, o.kd_im, o.kd_st, o.ed_iz, o.sm_op1, i.im_tb
            ORDER BY o.nm_zp
        ";
        $rows = $conn->prepare($sql);
        $rows->execute([$nm_zpd]);
        $data = $rows->fetchAll(PDO::FETCH_ASSOC);

        // Вычисляем доступно к резервированию; nm_zak пустой — пользователь вводит под какой заказ
        foreach ($data as &$r) {
            $avail = (float)$r['qty_stock'] + (float)$r['qty_doc'] - (float)$r['qty_reserved'];
            $r['qty_available'] = max(0, $avail);
            $r['qty_to_reserve'] = $r['qty_available'];
            $r['nm_zak'] = '';
        }

        return ['success' => true, 'data' => $data];
    } catch (Exception $e) {
        error_log("get_reservation_lines: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Активные (неисчерпанные) резервации по конкретной складской партии
 * (nm_zpo — та же ссылка, что и в ms_skl.nm_zpo, см. get_reservation_lines).
 * Используется при выборе позиции со склада в расходе/продаже — чтобы
 * предупредить, если партия зарезервирована за другим клиентом/заказом.
 *
 * Получателя резерва достаём двумя путями (первый приоритетнее):
 *   1. nm_zak → ms_zak.kd_ps → sprps.im_ps — резерв привязан к заказу
 *   2. nm_zpd (документ, где резерв создан) → ms_dok.kd_ps → sprps.im_ps
 */
function get_batch_reservations($conn, $nm_zpo) {
    try {
        $stmt = $conn->prepare("
            SELECT r.kl_rs, r.kl_is, r.nm_zak,
                   COALESCE(ps1.im_ps, ps2.im_ps, '') AS customer_name
            FROM ms_res r
            LEFT JOIN ms_zak z   ON z.nm_zak = r.nm_zak
            LEFT JOIN sprps ps1  ON ps1.kd_ps = z.kd_ps
            LEFT JOIN ms_dok d   ON d.nm_zp = r.nm_zpd
            LEFT JOIN sprps ps2  ON ps2.kd_ps = d.kd_ps
            WHERE r.nm_zpo = ? AND (r.kl_rs - COALESCE(r.kl_is, 0)) > 0.0001
        ");
        $stmt->execute([$nm_zpo]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_batch_reservations: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Существующие резервации по документу-приходу.
 * kl_is (отгружено) заполняется при обработке расхода (OBRRASD) — показывает
 * сколько из зарезервированного уже фактически ушло к покупателю.
 */
function get_reservations($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        $where = "r.nm_zpd = ?";
        $params = [$nm_zpd];

        $kd_im = (int)($input['kd_im'] ?? 0);
        if ($kd_im) {
            $where .= " AND r.kd_im = ?";
            $params[] = $kd_im;
        }

        $sql = "
            SELECT r.nm_zp, r.nm_zpo, r.kd_im, r.kd_st, r.kl_rs, r.kl_is,
                   r.dt_rs, r.st_rs, r.nm_zak,
                   COALESCE(i.im_tb, '') AS nm_im
            FROM ms_res r
            LEFT JOIN sprim i ON i.kd_im = r.kd_im
            WHERE $where
            ORDER BY r.nm_zp
        ";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Создать резервацию.
 * tp_rs=1, st_rs=0 — активная резервация (в Pascal всегда 1/0).
 * Вопрос мягкого (предупреждение) vs жёсткого (блокировка) резервирования
 * через tp_rs отложен до реализации расхода (OBRRASD).
 */
function add_reservation($conn, $input) {
    $nm_zpd       = (int)($input['nm_zpd']       ?? 0);
    $nm_zpo       = (int)($input['nm_zpo']       ?? 0);
    $kd_im        = (int)($input['kd_im']        ?? 0);
    $kd_st        =       $input['kd_st']        ?? '';
    $kl_rs        = (float)($input['kl_rs']      ?? 0);
    $nm_zak       =       $input['nm_zak']       ?? '';
    $kd_p         = (int)($input['kd_p']         ?? 1);

    if (!$nm_zpd || !$kd_im || $kl_rs <= 0)
        return ['success' => false, 'error' => 'nm_zpd, kd_im, kl_rs required'];

    try {
        // CURDATE() — MySQL-only, портируем как bind-параметр
        $sql = "INSERT INTO ms_res (nm_zpd, nm_zpo, kd_im, kd_st, kl_rs, tp_rs, st_rs, dt_rs, kd_p, nm_zak)
                VALUES (?, ?, ?, ?, ?, 1, 0, ?, ?, ?)";
        $conn->prepare($sql)->execute([$nm_zpd, $nm_zpo, $kd_im, $kd_st, $kl_rs, date('Y-m-d'), $kd_p, $nm_zak]);
        return ['success' => true, 'nm_zp' => (int)$conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_reservation: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Удалить резервацию.
 */
function delete_reservation($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    try {
        $conn->prepare("DELETE FROM ms_res WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

// ============================================================================
// ДОПОЛНИТЕЛЬНЫЕ СУММЫ К ДОКУМЕНТУ (ms_sum / sprsm)
// ============================================================================

/**
 * Список доп. сумм по документу с фильтром по типу (pr_sum).
 *
 * pr_sum = 0 → Services (наши затраты: транспорт, сборка, упаковка)
 * pr_sum = 1 → Taxes    (затраты поставщика: GST, PST и т.п.)
 * pr_sum = 2 → Total    (итоговые суммы — используются в отчётах)
 *
 * Оба набора хранятся в одной таблице ms_sum, разделяются pr_sum.
 * Фильтр по pr_sum передаётся явно, чтобы форма показывала только свой тип.
 */
function get_sums($conn, $input) {
    $nm_zpd  = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    // pr_sum=-1 (or absent) → return all charges; otherwise filter by type
    $all = !isset($input['pr_sum']) || (int)$input['pr_sum'] === -1;

    try {
        if ($all) {
            $sql = "
                SELECT s.nm_zp, s.kd_sm, s.pr_sum,
                       s.sm_op, s.sm_opdl, s.kl_op, s.st_op, s.st_opdl,
                       s.kd_n1, s.kd_n2, s.text,
                       COALESCE(r.im_sm, '') AS im_sm
                FROM ms_sum s
                LEFT JOIN sprsm r ON r.kd_sm = s.kd_sm
                WHERE s.nm_zpd = ?
                  AND (s.pr_dl IS NULL OR s.pr_dl != '1')
                ORDER BY s.pr_sum, s.nm_zp
            ";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$nm_zpd]);
        } else {
            $pr_sum = (int)$input['pr_sum'];
            $sql = "
                SELECT s.nm_zp, s.kd_sm, s.pr_sum,
                       s.sm_op, s.sm_opdl, s.kl_op, s.st_op, s.st_opdl,
                       s.kd_n1, s.kd_n2, s.text,
                       COALESCE(r.im_sm, '') AS im_sm
                FROM ms_sum s
                LEFT JOIN sprsm r ON r.kd_sm = s.kd_sm
                WHERE s.nm_zpd = ? AND s.pr_sum = ?
                  AND (s.pr_dl IS NULL OR s.pr_dl != '1')
                ORDER BY s.nm_zp
            ";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$nm_zpd, $pr_sum]);
        }
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Справочник видов сумм (sprsm) — для выбора kd_sm при добавлении строки.
 */
function get_sprsm($conn) {
    try {
        $sql = "SELECT kd_sm, im_sm, pr_sm FROM sprsm
                WHERE pr_dl IS NULL OR pr_dl != '1'
                ORDER BY im_sm";
        return ['success' => true, 'data' => $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Добавить строку доп. суммы.
 * kd_sm обязателен — это ссылка на вид суммы из справочника sprsm.
 */
function add_sum($conn, $input) {
    $nm_zpd  = (int)($input['nm_zpd']  ?? 0);
    $pr_sum  = (int)($input['pr_sum']  ?? 0);
    $kd_sm   = (int)($input['kd_sm']   ?? 0);
    $sm_op   = (float)($input['sm_op']  ?? 0);
    $sm_opdl = (float)($input['sm_opdl'] ?? 0);
    $kl_op   = (float)($input['kl_op']  ?? 0);
    $st_op   = (float)($input['st_op']  ?? 0);
    $kd_n1   = (int)($input['kd_n1']   ?? 0);
    $kd_n2   = (int)($input['kd_n2']   ?? 0);
    $text    =        $input['text']    ?? '';

    if (!$nm_zpd || !$kd_sm)
        return ['success' => false, 'error' => 'nm_zpd and kd_sm required'];

    // Налог (pr_sum=1) на расходе/продаже/скидке (kd_op=2,5,9) считается только
    // автоматически (calculate_document_taxes, database/taxes.php) — документация
    // (docs/business-logic/taxes_ru.md) прямо говорит "оператор ничего не вводит".
    // Ручная строка с тем же кодом либо задваивала бы налог, либо молча стиралась
    // следующим авто-пересчётом (совпадение по kd_n1). Доп. суммы за услуги
    // (pr_sum=0) по-прежнему вводятся вручную без ограничений.
    if ($pr_sum === 1) {
        $doc = $conn->prepare("SELECT kd_op FROM ms_dok WHERE nm_zp = ?");
        $doc->execute([$nm_zpd]);
        $kd_op = (string)$doc->fetchColumn();
        if (in_array($kd_op, ['2', '5', '9'], true)) {
            return ['success' => false, 'error' => 'Tax is calculated automatically for this document type — manual tax entry is not allowed'];
        }
    }

    try {
        $sql = "INSERT INTO ms_sum (nm_zpd, pr_sum, kd_sm, sm_op, sm_opdl, kl_op, st_op, st_opdl, kd_n1, kd_n2, text)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $conn->prepare($sql)->execute([
            $nm_zpd, $pr_sum, $kd_sm, $sm_op, $sm_opdl, $kl_op, $st_op, $sm_opdl, $kd_n1, $kd_n2, $text
        ]);
        return ['success' => true, 'nm_zp' => (int)$conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_sum: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Обновить строку доп. суммы (inline-редактирование в гриде).
 */
function update_sum($conn, $input) {
    $nm_zp   = (int)($input['nm_zp']   ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $kd_sm   = (int)($input['kd_sm']   ?? 0);
    $sm_op   = (float)($input['sm_op']  ?? 0);
    $sm_opdl = (float)($input['sm_opdl'] ?? 0);
    $kl_op   = (float)($input['kl_op']  ?? 0);
    $st_op   = (float)($input['st_op']  ?? 0);
    $kd_n1   = (int)($input['kd_n1']   ?? 0);
    $kd_n2   = (int)($input['kd_n2']   ?? 0);
    $text    =        $input['text']    ?? '';

    try {
        $sql = "UPDATE ms_sum SET kd_sm=?, sm_op=?, sm_opdl=?, kl_op=?, st_op=?, kd_n1=?, kd_n2=?, text=?
                WHERE nm_zp=?";
        $conn->prepare($sql)->execute([$kd_sm, $sm_op, $sm_opdl, $kl_op, $st_op, $kd_n1, $kd_n2, $text, $nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Удалить строку доп. суммы.
 */
function delete_sum($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    try {
        $conn->prepare("DELETE FROM ms_sum WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}


// ── Personal / Executors (ms_rab) ─────────────────────────────────────────────

/** Список исполнителей (ms_rab) по документу — кто и что делал (для учёта зарплаты/работ). */
function get_rab($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];
    try {
        $sql = "SELECT rb.nm_zp, rb.nm_zpd, rb.kd_kl, rb.kd_pd, rb.kl_op, rb.text,
                       COALESCE(kl.im_kl, '') AS im_kl,
                       COALESCE(pd.im_pd, '') AS im_pd
                FROM ms_rab rb
                LEFT JOIN sprkl kl ON rb.kd_kl = kl.kd_kl
                LEFT JOIN sprpd pd ON rb.kd_pd = pd.kd_pd
                WHERE rb.nm_zpd = ?
                ORDER BY rb.nm_zp";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zpd]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Справочник клиентов (sprkl) — для выбора kd_kl при добавлении исполнителя. */
function get_sprkl($conn) {
    try {
        $sql = "SELECT kd_kl, im_kl FROM sprkl
                WHERE pr_dl IS NULL OR pr_dl != '1'
                ORDER BY im_kl";
        return ['success' => true, 'data' => $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Справочник должностей/видов работ (sprpd) — для выбора kd_pd. */
function get_sprpd($conn) {
    try {
        $sql = "SELECT kd_pd, im_pd FROM sprpd
                WHERE pr_dl IS NULL OR pr_dl != '1'
                ORDER BY im_pd";
        return ['success' => true, 'data' => $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Добавить строку исполнителя к документу. */
function add_rab($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    $kd_kl  = (int)($input['kd_kl']  ?? 0);
    $kd_pd  = (int)($input['kd_pd']  ?? 0);
    $kl_op  = (float)($input['kl_op'] ?? 0);
    $text   =        $input['text']   ?? '';
    $kd_dk  =        $input['kd_dk']  ?? '';
    $kd_op  =        $input['kd_op']  ?? '';
    $dt_dk  =        $input['dt_dk']  ?? '';

    if (!$nm_zpd || !$kd_kl)
        return ['success' => false, 'error' => 'nm_zpd and kd_kl required'];

    try {
        $sql = "INSERT INTO ms_rab (nm_zpd, kd_kl, kd_pd, kl_op, text, kd_dk, kd_op, dt_dk)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
        $conn->prepare($sql)->execute([$nm_zpd, $kd_kl, $kd_pd, $kl_op, $text, $kd_dk, $kd_op, $dt_dk]);
        return ['success' => true, 'nm_zp' => (int)$conn->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Обновить строку исполнителя (inline-редактирование в гриде). */
function update_rab($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $kd_kl = (int)($input['kd_kl']  ?? 0);
    $kd_pd = (int)($input['kd_pd']  ?? 0);
    $kl_op = (float)($input['kl_op'] ?? 0);
    $text  =        $input['text']   ?? '';

    try {
        $sql = "UPDATE ms_rab SET kd_kl=?, kd_pd=?, kl_op=?, text=? WHERE nm_zp=?";
        $conn->prepare($sql)->execute([$kd_kl, $kd_pd, $kl_op, $text, $nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Удалить строку исполнителя. */
function delete_rab($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    try {
        $conn->prepare("DELETE FROM ms_rab WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

//==================================================================================================
// ЖУРНАЛ СНЯТЫХ РЕЗЕРВОВ (ms_rsl) — чтобы откат возвращал резерв, а не терял его
//==================================================================================================
// Проведение расхода/продажи по строке заказа ПОГАШАЕТ резерв: удаляет строку ms_res или
// уменьшает kl_rs (process_expenditure_doc, шаг 4e). Следа не оставалось, поэтому откат
// отгрузки возвращал товар на склад и заказ в «не отгружено», а резерв под этот заказ
// пропадал — товар оказывался свободным, хотя заказ открыт (аудит 2026-10-03, D-13).
// Теперь каждое погашение пишется в ms_rsl (какая строка ms_opr погасила какую часть какого
// резерва), а откат строки возвращает ровно это. Если таблицы ms_rsl ещё нет (миграция
// scripts/migrations/add_reservation_release_log.php не запущена, или SQLite-сборка) —
// всё работает как раньше, без журнала и без восстановления.

/** Есть ли таблица журнала (проверяется один раз за запрос). */
function rsl_enabled($conn) {
    static $has = null;
    if ($has !== null) return $has;
    if ($conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $q = $conn->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='ms_rsl'");
    } else {
        $q = $conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'ms_rsl'");
    }
    return $has = ((int)$q->fetchColumn() > 0);
}

/** Записать, что строка ms_opr $nm_zpl погасила $consumed из резерва $res (строка ms_res ДО погашения). */
function rsl_log_release($conn, $nm_zpl, array $res, $consumed) {
    if (!rsl_enabled($conn) || $consumed <= 0) return;
    $conn->prepare("
        INSERT INTO ms_rsl (nm_zpl, nm_zpr, nm_zpd, nm_zak, kd_ps, nm_sk, nm_zpo, kd_im, kd_st,
                            kl_rs, tp_rs, st_rs, dt_rs, st_p, kd_p)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
    ")->execute([
        $nm_zpl, $res['nm_zp'], $res['nm_zpd'], $res['nm_zak'], $res['kd_ps'], $res['nm_sk'],
        $res['nm_zpo'], $res['kd_im'], $res['kd_st'], round($consumed, 4),
        $res['tp_rs'], $res['st_rs'], $res['dt_rs'], $res['st_p'], $res['kd_p'],
    ]);
}

/**
 * Откат строки ms_opr: вернуть резервы, которые она погасила. Резерв, который ещё существует
 * (был уменьшен), увеличивается обратно; удалённый создаётся заново под ТЕМ ЖЕ номером
 * ms_res.nm_zp (на него могут ссылаться строки ms_opr.nm_zpr). Журнал по строке очищается.
 */
function rsl_restore_line($conn, $nm_zpl) {
    if (!rsl_enabled($conn)) return;
    $log = $conn->prepare("SELECT * FROM ms_rsl WHERE nm_zpl = ? ORDER BY nm_zp");
    $log->execute([$nm_zpl]);
    foreach ($log->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $cur = $conn->prepare("SELECT nm_zp FROM ms_res WHERE nm_zp = ?" . sql_for_update($conn));
        $cur->execute([$r['nm_zpr']]);
        if ($cur->fetchColumn()) {
            $conn->prepare("UPDATE ms_res SET kl_rs = COALESCE(kl_rs, 0) + ? WHERE nm_zp = ?")
                 ->execute([$r['kl_rs'], $r['nm_zpr']]);
        } else {
            $conn->prepare("
                INSERT INTO ms_res (nm_zp, nm_zpd, nm_zak, kd_ps, nm_sk, nm_zpo, kd_im, kd_st,
                                    kl_rs, tp_rs, st_rs, dt_rs, st_p, kd_p)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ")->execute([
                $r['nm_zpr'], $r['nm_zpd'], $r['nm_zak'], $r['kd_ps'], $r['nm_sk'], $r['nm_zpo'],
                $r['kd_im'], $r['kd_st'], $r['kl_rs'], $r['tp_rs'], $r['st_rs'], $r['dt_rs'],
                $r['st_p'], $r['kd_p'],
            ]);
        }
    }
    $conn->prepare("DELETE FROM ms_rsl WHERE nm_zpl = ?")->execute([$nm_zpl]);
}

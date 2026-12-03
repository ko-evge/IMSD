<?php
//==================================================================================================
// Mass rollback, assemblies/BOM, doc products, components
// Split from database.php for size (see database.php for the loader)
//==================================================================================================
//
// Mass Rollback — откат всех документов за период (BtRestoreClick / FmOtkDok.pas)
//
// Выбирает все обработанные документы (st_dk='0') за период dt_from..dt_to
// в обратном хронологическом порядке и откатывает каждый.
// strict=false — пропускает проверку периода (аналог protk=1 в Delphi).
//==================================================================================================

/** Откатить все обработанные документы за период (см. banner above) — non-strict, best-effort. */
function mass_rollback($conn, $input) {
    $dt_from = $input['dt_from'] ?? '';
    $dt_to   = $input['dt_to']   ?? '';
    if (!$dt_from || !$dt_to) return ['success' => false, 'error' => 'dt_from and dt_to required'];

    // Один пакетный откат за раз. Именованный замок MySQL не мешает обычной работе
    // (проведения ждут только строки, которые трогают сами); он лишь не даёт двум
    // админам одновременно откатывать пересекающиеся периоды. Берём без ожидания —
    // лучше сразу сказать «уже идёт», чем висеть. SQLite (один пользователь) — без замка.
    $isMysql = $conn->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite';
    if ($isMysql) {
        $got = (int)$conn->query("SELECT GET_LOCK('ims_mass_rollback', 0)")->fetchColumn();
        if (!$got) return ['success' => false, 'error' => 'Mass rollback is already running'];
    }

    try {
        // Все обработанные документы за период — в обратном порядке
        $stmt = $conn->prepare("
            SELECT nm_zp, kd_dk, dt_dk, kd_op, st_dk
            FROM ms_dok
            WHERE dt_dk BETWEEN ? AND ?
              AND st_dk = '0'
              AND (pr_dl IS NULL OR pr_dl != '1')
            -- Внутри одного дня откатываем в обратном порядке проведения: сначала по дате
            -- обработки, при равенстве — по номеру записи. Сортировка по kd_op была неверной:
            -- производство (7) откатывалось раньше продажи изделия (5) и удаляло партию,
            -- с которой продажа списывала (аудит 2026-10-03, D-05).
            ORDER BY dt_dk DESC, dt_ob DESC, nm_zp DESC
        ");   // кассовые двойники «G-…» в список попадают, но откатываются вместе с исходным документом
        $stmt->execute([$dt_from, $dt_to]);
        $docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($docs)) return ['success' => false, 'error' => 'No processed documents in this period'];

        $total    = count($docs);
        $rolled   = 0;
        $errors   = [];

        foreach ($docs as $doc) {
            if ((string)$doc['kd_op'] === '3' && strncmp((string)$doc['kd_dk'], 'G-', 2) === 0) { $total--; continue; }
            // strict=false — осознанно (аудит A1-09): пакетный откат — админская операция сброса периода
            // (в т.ч. закрытого), он не должен упираться в «нехватку остатка»; корректность держит порядок
            // обхода (от поздних документов к ранним), при котором потребители партии уходят раньше её источника.
            $r = rollback_document($conn, (int)$doc['nm_zp'], 1, false);
            if ($r['success']) {
                $rolled++;
            } else {
                $errors[] = "Doc #{$doc['kd_dk']} ({$doc['dt_dk']}): {$r['error']}";
            }
        }

        return [
            'success' => true,
            'total'   => $total,
            'rolled'  => $rolled,
            'errors'  => $errors,
            'message' => "Rolled back $rolled of $total documents",
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    } finally {
        if ($isMysql) $conn->query("SELECT RELEASE_LOCK('ims_mass_rollback')")->fetchColumn();
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// BOM / Assemblies — изделия и компоненты (FmSPRIZ.pas, FmSPRIZ1.pas)
//
// spriz  — справочник изделий (рецепты). kd_im = товар-результат, km_iz = название.
// ms_izd — компоненты изделия. nm_zpi → spriz.nm_zp, kd_im = компонент, kl_iz = кол-во.
//
// Себестоимость = Σ(kl_iz × max_price_on_stock) по всем компонентам.
// ═══════════════════════════════════════════════════════════════════════════

/**
 * Список изделий (spriz).
 */
function get_assemblies($conn, $input) {
    try {
        $stmt = $conn->prepare("
            SELECT z.nm_zp, z.kd_im, z.kd_st, z.km_iz, z.st_izs, z.sb_izs, z.nm_sk,
                   COALESCE(z.kl_bl, 1) AS kl_bl,
                   COALESCE(i.im_tb, '') AS im_iz,
                   COALESCE(sk.im_sk, '') AS sk_name
            FROM spriz z
            LEFT JOIN sprim i  ON i.kd_im = z.kd_im
            LEFT JOIN sprsk sk ON sk.nm_sk = z.nm_sk
            WHERE (z.pr_dl IS NULL OR z.pr_dl != '1')
            ORDER BY i.im_tb
        ");
        $stmt->execute();
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Размер партии рецепта (kl_bl) — сколько порций/единиц даёт рецепт как
 * записан у поставщика/технолога. kl_iz на компонентах при этом остаётся
 * "на 1 единицу изделия" (та же семантика, что и раньше) — kl_bl используется
 * только фронтендом как удобство ввода: пользователь вводит количество "на
 * партию", а kl_iz на компоненте вычисляется как qty/kl_bl. Не меняет
 * себестоимость/списание — те по-прежнему считают через kl_iz как есть.
 */
function update_assembly_batch($conn, $nm_zp, $kl_bl) {
    $nm_zp = (int)$nm_zp;
    $kl_bl = (float)$kl_bl;
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    if ($kl_bl <= 0) return ['success' => false, 'error' => 'Batch size must be greater than zero'];
    $conn->prepare("UPDATE spriz SET kl_bl = ? WHERE nm_zp = ?")->execute([$kl_bl, $nm_zp]);
    return ['success' => true];
}

/**
 * Компоненты одного изделия (ms_izd по nm_zpi).
 */
function get_assembly_components($conn, $input) {
    $nm_zpi = (int)($input['nm_zpi'] ?? 0);
    if (!$nm_zpi) return ['success' => false, 'error' => 'nm_zpi required'];

    try {
        $stmt = $conn->prepare("
            SELECT c.nm_zp, c.kd_im, c.kd_st, c.kl_iz, c.st_izs, c.st_izd,
                   c.kd_ps, c.kd_zv, c.text,
                   COALESCE(i.im_tb, '') AS nm_im
            FROM ms_izd c
            LEFT JOIN sprim i ON i.kd_im = c.kd_im
            WHERE c.nm_zpi = ?
              AND (c.pr_dl IS NULL OR c.pr_dl != '1')
            ORDER BY c.nm_zp
        ");
        $stmt->execute([$nm_zpi]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Добавить компонент в изделие.
 */
function add_assembly_component($conn, $input) {
    $nm_zpi = (int)($input['nm_zpi'] ?? 0);
    $kd_im  = (int)($input['kd_im']  ?? 0);
    $kl_iz  = (float)($input['kl_iz'] ?? 0);
    $kd_st  = $input['kd_st'] ?? '';

    if (!$nm_zpi || !$kd_im) return ['success' => false, 'error' => 'nm_zpi and kd_im required'];

    try {
        $stmt = $conn->prepare("
            INSERT INTO ms_izd (nm_zpi, kd_im, kd_st, kl_iz)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$nm_zpi, $kd_im, $kd_st, $kl_iz]);
        return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Удалить компонент из изделия.
 */
function delete_assembly_component($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    try {
        $conn->prepare("DELETE FROM ms_izd WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Обновить количество компонента.
 */
function update_assembly_component($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    $kl_iz = (float)($input['kl_iz'] ?? 0);
    $kd_st = $input['kd_st'] ?? null;

    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    try {
        $sql = "UPDATE ms_izd SET kl_iz = ?";
        $params = [$kl_iz];
        if ($kd_st !== null) { $sql .= ", kd_st = ?"; $params[] = $kd_st; }
        $sql .= " WHERE nm_zp = ?";
        $params[] = $nm_zp;
        $conn->prepare($sql)->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Расчёт себестоимости изделия (RASSTIZ).
 * Для каждого компонента берёт максимальную цену на складе.
 * sb_izs = Σ(kl_iz × max_price).
 */
function calculate_assembly_cost($conn, $input) {
    $nm_zpi = (int)($input['nm_zpi'] ?? 0);
    $nm_sk  = (int)($input['nm_sk']  ?? 0);

    if (!$nm_zpi) return ['success' => false, 'error' => 'nm_zpi required'];

    try {
        // Компоненты изделия
        $stmt = $conn->prepare("
            SELECT nm_zp, kd_im, kl_iz FROM ms_izd
            WHERE nm_zpi = ? AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $stmt->execute([$nm_zpi]);
        $components = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($components)) return ['success' => false, 'error' => 'No components'];

        $total_cost = 0;
        $updComp = $conn->prepare("UPDATE ms_izd SET st_izs = ? WHERE nm_zp = ?");

        foreach ($components as $comp) {
            // Максимальная цена на складе
            $where = "kd_im = ? AND kol_tk > 0 AND (pr_dl IS NULL OR pr_dl != '1')";
            $params = [$comp['kd_im']];
            if ($nm_sk) { $where .= " AND nm_sk = ?"; $params[] = $nm_sk; }

            $stmt = $conn->prepare("SELECT MAX(sm_tk) AS max_price FROM ms_skl WHERE $where");
            $stmt->execute($params);
            $max_price = (float)($stmt->fetchColumn() ?: 0);

            if ($max_price > 0) {
                $updComp->execute([$max_price, $comp['nm_zp']]);
            }

            $total_cost += round((float)$comp['kl_iz'] * $max_price, 5);
        }

        // Обновить себестоимость в spriz
        $conn->prepare("UPDATE spriz SET sb_izs = ? WHERE nm_zp = ?")->execute([$total_cost, $nm_zpi]);

        return ['success' => true, 'cost' => $total_cost, 'message' => "Cost calculated: $total_cost"];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Добавить новое изделие в spriz.
 */
function add_assembly($conn, $input) {
    $kd_im = (int)($input['kd_im'] ?? 0);
    $km_iz = $input['km_iz'] ?? '';
    $nm_sk = (int)($input['nm_sk'] ?? 1);

    if (!$kd_im) return ['success' => false, 'error' => 'kd_im required'];

    try {
        $stmt = $conn->prepare("
            INSERT INTO spriz (kd_im, km_iz, nm_sk, st_izs, sb_izs)
            VALUES (?, ?, ?, 0, 0)
        ");
        $stmt->execute([$kd_im, $km_iz, $nm_sk]);
        return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Удалить изделие и его компоненты.
 */
function delete_assembly($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    try {
        $conn->beginTransaction();
        $conn->prepare("DELETE FROM ms_izd WHERE nm_zpi = ?")->execute([$nm_zp]);
        $conn->prepare("DELETE FROM spriz WHERE nm_zp = ?")->execute([$nm_zp]);
        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Получить привязанные изделия к документу (ms_obp).
 */
function get_doc_products($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        // expanded_count — сколько строк-компонентов уже развёрнуто из этого
        // изделия (ms_opr.kd_iz = ms_obp.nm_zp, см. expand_doc_products) —
        // чтобы в UI было видно "уже собрано", а не только "привязано".
        $stmt = $conn->prepare("
            SELECT p.nm_zp, p.kd_im, p.kl_iz, p.st_izs,
                   COALESCE(i.im_tb, '') AS im_iz,
                   (SELECT COUNT(*) FROM ms_opr o
                    WHERE o.kd_iz = p.nm_zp AND (o.pr_dl IS NULL OR o.pr_dl != '1')) AS expanded_count
            FROM ms_obp p
            LEFT JOIN sprim i ON i.kd_im = p.kd_im
            WHERE p.nm_zpd = ? AND (p.pr_dl IS NULL OR p.pr_dl != '1')
            ORDER BY p.nm_zp
        ");
        $stmt->execute([$nm_zpd]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Привязать изделие к документу.
 */
function add_doc_product($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    $nm_zpi = (int)($input['nm_zpi'] ?? 0);
    $kd_im  = (int)($input['kd_im']  ?? 0);
    if (!$nm_zpd || !$kd_im) return ['success' => false, 'error' => 'nm_zpd and kd_im required'];

    try {
        $conn->prepare("
            INSERT INTO ms_obp (nm_zpd, nm_izm, kd_im, kl_iz, st_dk)
            VALUES (?, ?, ?, 1, '1')
        ")->execute([$nm_zpd, $nm_zpi, $kd_im]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Отвязать изделие от документа — вместе со всеми уже развёрнутыми из него
 * строками-компонентами (ms_opr.kd_iz = ms_obp.nm_zp), иначе после Remove
 * в документе остаются "осиротевшие" строки без исходного изделия.
 * Затрагивает только непроведённые строки (st_dk='1') — проведённые уже
 * ушли со склада, откатывать их тут не наша забота (rollback_document).
 */
function remove_doc_product($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    $kd_im  = (int)($input['kd_im']  ?? 0);
    if (!$nm_zpd || !$kd_im) return ['success' => false, 'error' => 'nm_zpd and kd_im required'];

    try {
        $conn->beginTransaction();

        $prod = $conn->prepare("SELECT nm_zp FROM ms_obp WHERE nm_zpd = ? AND kd_im = ?");
        $prod->execute([$nm_zpd, $kd_im]);
        $products = $prod->fetchAll(PDO::FETCH_ASSOC);

        foreach ($products as $p) {
            $conn->prepare("
                DELETE FROM ms_opr WHERE nm_zpd = ? AND kd_iz = ? AND st_dk = '1'
            ")->execute([$nm_zpd, $p['nm_zp']]);
        }

        $conn->prepare("DELETE FROM ms_obp WHERE nm_zpd = ? AND kd_im = ?")->execute([$nm_zpd, $kd_im]);

        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Развернуть привязанные изделия в строки-компоненты (RASPROD для расхода).
 * Для каждого изделия в ms_obp → добавить строки "-" из ms_izd.
 *
 * Идемпотентно: каждая созданная строка-компонент помечается
 * kd_iz = ms_obp.nm_zp (изделие-источник). Перед вставкой старые строки
 * с этим kd_iz (ещё непроведённые) удаляются и создаются заново — повторный
 * клик по "Components" пересобирает набор, а не плодит дубликаты.
 */
function expand_doc_products($conn, $input) {
    $nm_zpd = (int)($input['nm_zpd'] ?? 0);
    $kd_dk  = $input['kd_dk'] ?? '';
    $kd_op  = $input['kd_op'] ?? '2';
    $dt_dk  = $input['dt_dk'] ?? date('Y-m-d');
    $nm_sk  = (int)($input['nm_sk'] ?? 0);

    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("
            SELECT p.nm_zp, p.nm_izm, p.kd_im, p.kl_iz FROM ms_obp p
            WHERE p.nm_zpd = ? AND (p.pr_dl IS NULL OR p.pr_dl != '1')
        ");
        $stmt->execute([$nm_zpd]);
        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($products)) { $conn->rollBack(); return ['success' => false, 'error' => 'No products linked']; }

        $del = $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ? AND kd_iz = ? AND st_dk = '1'");

        $ins = $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, pr_op, st_dk, ed_iz, kd_iz)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, '-', '1', ?, ?)
        ");

        $total = 0;
        foreach ($products as $prod) {
            $nm_obp   = (int)$prod['nm_zp'];
            $nm_zpi   = (int)$prod['nm_izm'];
            $qty_prod = (float)($prod['kl_iz'] ?: 1);

            $del->execute([$nm_zpd, $nm_obp]);

            $stmt = $conn->prepare("
                SELECT c.kd_im, c.kd_st, c.kl_iz,
                       COALESCE((SELECT s.ed_iz FROM ms_skl s WHERE s.kd_im = c.kd_im AND s.ed_iz IS NOT NULL AND s.ed_iz != '' LIMIT 1), '') AS ed_iz
                FROM ms_izd c
                WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
            ");
            $stmt->execute([$nm_zpi]);
            $comps = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($comps as $comp) {
                $qty = round((float)$comp['kl_iz'] * $qty_prod, 4);
                $ins->execute([$nm_zpd, $kd_dk, $kd_op, $dt_dk, $nm_sk, $comp['kd_im'], $comp['kd_st'] ?? '', $qty, $comp['ed_iz'], $nm_obp]);
                $total++;
            }
        }

        $conn->commit();
        return ['success' => true, 'components' => $total];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Развернуть изделие в строки документа (Workshop).
 * Создаёт строку "+" для продукта и строки "−" для каждого компонента.
 * kol_prod = сколько единиц изделия производим. Компоненты × kol_prod.
 */
function expand_bom($conn, $input) {
    $nm_zpd   = (int)($input['nm_zpd']   ?? 0);
    $kd_dk    = $input['kd_dk']           ?? '';
    $kd_op    = $input['kd_op']           ?? '7';
    $dt_dk    = $input['dt_dk']           ?? date('Y-m-d');
    $nm_sk    = (int)($input['nm_sk']     ?? 0);
    $nm_zpi   = (int)($input['nm_zpi']    ?? 0);
    $kol_prod = (float)($input['kol_prod'] ?? 1);
    // sm_op — цена за единицу изделия, введённая пользователем в LineQtyDialog.
    // Если не указана, будет рассчитана автоматически из себестоимости компонентов.
    $sm_op    = (float)($input['sm_op']    ?? 0);

    if (!$nm_zpd || !$nm_zpi) return ['success' => false, 'error' => 'nm_zpd and nm_zpi required'];
    if ($kol_prod <= 0) return ['success' => false, 'error' => 'kol_prod must be > 0'];

    try {
        $conn->beginTransaction();

        // Изделие из spriz
        $stmt = $conn->prepare("
            SELECT z.kd_im, z.kd_st, COALESCE(i.im_tb,'') AS im_iz,
                   COALESCE((SELECT s.ed_iz FROM ms_skl s WHERE s.kd_im = z.kd_im AND s.ed_iz IS NOT NULL AND s.ed_iz != '' LIMIT 1), '') AS ed_iz
            FROM spriz z LEFT JOIN sprim i ON i.kd_im = z.kd_im WHERE z.nm_zp = ?");
        $stmt->execute([$nm_zpi]);
        $asm = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$asm) { $conn->rollBack(); return ['success' => false, 'error' => 'Assembly not found']; }

        // Идемпотентно: если это же изделие в этом документе уже разворачивали
        // (черновая "+" строка с тем же kd_im ещё не проведена) — удаляем её и
        // все привязанные компоненты (kd_iz), пересобираем заново. Повторный
        // клик "Add Product" по тому же изделию иначе плодил бы дубли компонентов.
        $old = $conn->prepare("
            SELECT nm_zp FROM ms_opr
            WHERE nm_zpd = ? AND pr_op = '+' AND kd_im = ? AND st_dk = '1'
              AND (pr_dl IS NULL OR pr_dl != '1')
        ");
        $old->execute([$nm_zpd, $asm['kd_im']]);
        foreach ($old->fetchAll(PDO::FETCH_ASSOC) as $oldLine) {
            $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ? AND kd_iz = ? AND st_dk = '1'")
                 ->execute([$nm_zpd, (int)$oldLine['nm_zp']]);
            $conn->prepare("DELETE FROM ms_opr WHERE nm_zp = ?")->execute([(int)$oldLine['nm_zp']]);
        }

        // Режим цен документа (ms_dok.pr_pcm) — либо ВСЕ изделия документа
        // считаются автоматически, либо ВСЕ вводятся вручную, без исключений
        // по отдельным строкам. 2026-07: сначала пробовали пометку "цена
        // введена вручную — табу" НА СТРОКЕ (поле pr_1 у "+"-строки), но
        // отказались: calculate_workshop_cost делит общий пул (Charges +
        // неприкреплённые компоненты) пропорционально между ВСЕМИ изделиями,
        // и непонятно, как быть с изделием, чья цена и так зафиксирована —
        // пропускать его целиком из расчёта или только не перезаписывать
        // финальную цифру. Один флаг на документ убирает эту двусмысленность.
        // Первое изделие документа (по количеству ДРУГИХ "+"-строк, не считая
        // эту же при повторном Add Product) устанавливает режим; дальше он
        // закреплён до конца документа — даже если все изделия потом удалить
        // и добавить заново, pr_pcm документа не сбрасывается автоматически
        // (иначе можно было бы обойти "табу", удалив и пересоздав строку).
        $docStmt = $conn->prepare("SELECT pr_pcm FROM ms_dok WHERE nm_zp = ?");
        $docStmt->execute([$nm_zpd]);
        $pcmRaw = $docStmt->fetchColumn();

        $otherStmt = $conn->prepare("
            SELECT COUNT(*) FROM ms_opr
            WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
              AND (pr_dl IS NULL OR pr_dl != '1') AND kd_im != ?
        ");
        $otherStmt->execute([$nm_zpd, $asm['kd_im']]);
        $otherProducts = (int)$otherStmt->fetchColumn();

        if ($otherProducts === 0 && ($pcmRaw === null || $pcmRaw === false || (int)$pcmRaw === 0)) {
            $pcm = $sm_op > 0 ? 1 : 0;
            $conn->prepare("UPDATE ms_dok SET pr_pcm = ? WHERE nm_zp = ?")->execute([$pcm, $nm_zpd]);
        } else {
            $pcm = (int)$pcmRaw;
        }

        if ($pcm === 1 && $sm_op <= 0) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'This document uses manual pricing — enter a price for this product.'];
        }
        if ($pcm === 0 && $sm_op > 0) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'This document uses automatic pricing — price is calculated from components, leave it empty.'];
        }

        // Строка "+" — продукт. Если пользователь указал цену (sm_op), используем её,
        // иначе — 0 (будет рассчитана позже через calculate_workshop_cost).
        // dt_god — дата годности готового изделия: задаётся здесь, на производстве
        // (второе и последнее место, где это поле вообще заполняется, наравне с
        // приходом — см. i18n/expiry-date заметку в docs; после создания партии
        // не редактируется нигде, включая уценку/переоценку, которая только
        // наследует значение от исходной партии, см. process_discount_doc).
        $dt_god = trim($input['dt_god'] ?? '') ?: null;
        $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_op1, dt_god, pr_op, st_dk, ed_iz)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '+', '1', ?)
        ")->execute([$nm_zpd, $kd_dk, $kd_op, $dt_dk, $nm_sk, $asm['kd_im'], $asm['kd_st'] ?? '', $kol_prod, $sm_op, $sm_op, $dt_god, $asm['ed_iz']]);
        $productLineId = (int)$conn->lastInsertId();

        // Компоненты из ms_izd
        $stmt = $conn->prepare("
            SELECT c.kd_im, c.kd_st, c.kl_iz,
                   COALESCE((SELECT s.ed_iz FROM ms_skl s WHERE s.kd_im = c.kd_im AND s.ed_iz IS NOT NULL AND s.ed_iz != '' LIMIT 1), '') AS ed_iz
            FROM ms_izd c
            WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
        ");
        $stmt->execute([$nm_zpi]);
        $components = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Реальная партия компонента на складе документа — нужна и для цены
        // (иначе себестоимость изделия посчитать не из чего, см.
        // calculate_workshop_cost), и для Processing (требует nm_zps>0).
        // Если товара на этом складе нет вообще — nm_zps/цена останутся 0
        // (строка всё равно создаётся, но её надо будет дозаполнить вручную).
        // Предпочитаем партию, где реально хватает на нужное количество —
        // иначе просто первую попавшуюся (Processing тогда честно заблокирует
        // по нехватке, как обычный расход, но хотя бы не случайную мелкую партию
        // при наличии другой, где хватило бы).
        // <=> (NULL-safe equality) — MySQL-only; COALESCE(...,'') на обеих
        // сторонах даёт тот же результат (kd_st='' и NULL считаются
        // одинаковыми) и работает и на SQLite.
        $batchStmt = $conn->prepare("
            SELECT nm_zp, sm_tk FROM ms_skl
            WHERE kd_im = ? AND COALESCE(kd_st,'') = COALESCE(?,'') AND nm_sk = ? AND pr_zp = '1'
            ORDER BY (kol_tk >= ?) DESC, nm_zp LIMIT 1
        ");

        // kd_iz = id "+"-строки изделия — связка компонента с конкретным
        // изделием (переиспользуем неиспользуемое поле, как и в
        // expand_doc_products для расхода) — нужна для идемпотентности выше
        // и для каскадного удаления компонентов при удалении изделия.
        $ins = $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, pr_op, st_dk, ed_iz, nm_zps, sm_op, sm_op1, kd_iz)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, '-', '1', ?, ?, ?, ?, ?)
        ");

        $missingBatch = 0;
        foreach ($components as $comp) {
            $qty = round((float)$comp['kl_iz'] * $kol_prod, 4);

            $batchStmt->execute([$comp['kd_im'], $comp['kd_st'] ?: null, $nm_sk, $qty]);
            $batch = $batchStmt->fetch(PDO::FETCH_ASSOC);
            $nm_zps_comp = $batch ? (int)$batch['nm_zp'] : 0;
            $price       = $batch ? (float)$batch['sm_tk'] : 0;
            if (!$batch) $missingBatch++;

            $ins->execute([
                $nm_zpd, $kd_dk, $kd_op, $dt_dk, $nm_sk, $comp['kd_im'], $comp['kd_st'] ?? '', $qty, $comp['ed_iz'],
                $nm_zps_comp, $price, $price, $productLineId,
            ]);
        }

        // Если пользователь указал цену (sm_op > 0) — используем её и НЕ
        // перезаписываем расчётом из компонентов (calculate_workshop_cost).
        // Иначе — автоматически рассчитываем себестоимость из компонентов
        // (+ Charges), чтобы цена появилась в панели Products сразу.
        $calc = ['success' => $sm_op > 0, 'unit_cost' => $sm_op > 0 ? $sm_op : 0];
        if ($sm_op <= 0) {
            $calc = calculate_workshop_cost($conn, $nm_zpd);
        }

        $conn->commit();
        $result = [
            'success' => true,
            'product' => 1,
            'components' => count($components),
            'product_line' => $productLineId,
            'unit_cost' => $calc['success'] ? $calc['unit_cost'] : ($sm_op > 0 ? $sm_op : null),
        ];
        // Компоненты без партии на складе документа получают цену 0 — себестоимость
        // изделия будет занижена/нулевой без явного объяснения, если не предупредить.
        if ($missingBatch > 0) {
            $result['warning'] = "{$missingBatch} of " . count($components)
                . " component(s) not found in stock on this warehouse — their price is 0, product cost may be incomplete.";
        }
        return $result;
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Удалить строку изделия ("+", из expand_bom) вместе со всеми привязанными
 * компонентами (kd_iz = nm_zp этой строки) — иначе после удаления изделия
 * компоненты остаются висеть в документе без изделия, для которого списаны.
 * Только черновые строки (st_dk='1') — проведённые не трогает.
 */
function delete_product_line($conn, $nm_zp) {
    try {
        $stmt = $conn->prepare("SELECT nm_zpd, pr_op, st_dk FROM ms_opr WHERE nm_zp = ?");
        $stmt->execute([$nm_zp]);
        $line = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$line) return ['success' => false, 'error' => 'Line not found'];
        if ($line['st_dk'] !== '1') return ['success' => false, 'error' => 'Cannot delete: line is already processed'];

        $conn->beginTransaction();
        $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ? AND kd_iz = ? AND st_dk = '1'")
             ->execute([$line['nm_zpd'], $nm_zp]);
        $conn->prepare("DELETE FROM ms_opr WHERE nm_zp = ?")->execute([$nm_zp]);
        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("delete_product_line: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

//==================================================================================================
// Components (ms_skz) — BOM breakdown for orders
//==================================================================================================

/** Компоненты заказа (ms_skz) с накопленными кол-вами заказано/на складе/резерв. */
function get_components($conn, $nm_zak, $lg = 1) {
    $im_field = ($lg == 2) ? 'i.im_tb2' : 'i.im_tb';
    $sql = "
        SELECT s.nm_zp, s.nm_zak, s.kd_im, s.kd_st,
               s.kl_zk, s.kl_sk, s.kl_skz, s.kl_rs, s.kl_rr,
               s.text, s.textp, s.kd_ps, s.nm_zpz,
               COALESCE({$im_field}, i.im_tb, '') AS nm_im
        FROM ms_skz s
            LEFT JOIN sprim i ON s.kd_im = i.kd_im
        WHERE s.nm_zak = ?
        ORDER BY nm_im
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute([$nm_zak]);
    return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

/**
 * Пересоздать компоненты заказа (ms_skz) из строк заказа (ms_opr, kd_op=4),
 * разворачивая BOM (spriz/ms_izd) там, где он есть; товары без BOM входят как есть.
 * Удаляет старые компоненты заказа и вставляет агрегированный набор заново.
 */
function create_components($conn, $input) {
    $nm_zak = $input['nm_zak'] ?? '';
    $nm_zpz = (int)($input['nm_zpz'] ?? 0);
    $kd_ps  = (int)($input['kd_ps'] ?? 0);
    $lg     = (int)($input['lg'] ?? 1);
    if (!$nm_zak) return ['success' => false, 'error' => 'nm_zak required'];

    $conn->beginTransaction();
    try {
        // delete old components for this order
        $conn->prepare("DELETE FROM ms_skz WHERE nm_zak = ?")->execute([$nm_zak]);

        // get order lines (items) — order lines have no pr_op sign
        $lines = $conn->prepare("
            SELECT kd_im, kd_st, kol_op FROM ms_opr
            WHERE nm_zak = ? AND st_dk = '1' AND kd_im > 0 AND kol_op > 0
        ");
        $lines->execute([$nm_zak]);
        $orderLines = $lines->fetchAll(PDO::FETCH_ASSOC);

        $components = []; // key = "kd_im|kd_st" => accumulated row

        foreach ($orderLines as $line) {
            $kdIm = (int)$line['kd_im'];
            $kdSt = $line['kd_st'] ?? '';
            $qty  = (float)$line['kol_op'];
            if ($kdIm <= 0 || $qty <= 0) continue;

            // look up BOM: spriz for this item, then ms_izd for components
            $bom = $conn->prepare("
                SELECT i.kd_im, i.kd_st, i.kl_iz
                FROM spriz s
                    JOIN ms_izd i ON i.nm_zpi = s.nm_zp
                WHERE s.kd_im = ? AND (s.kd_st = ? OR s.kd_st IS NULL OR s.kd_st = '')
                  AND i.kl_iz > 0
            ");
            $bom->execute([$kdIm, $kdSt]);
            $bomLines = $bom->fetchAll(PDO::FETCH_ASSOC);

            if (count($bomLines) > 0) {
                // BOM exists — add each component
                foreach ($bomLines as $comp) {
                    $cIm  = (int)$comp['kd_im'];
                    $cSt  = $comp['kd_st'] ?? '';
                    $cQty = round($qty * (float)$comp['kl_iz'], 4);
                    $key  = "{$cIm}|{$cSt}";
                    if (isset($components[$key])) {
                        $components[$key]['kl_zk'] = round($components[$key]['kl_zk'] + $cQty, 4);
                    } else {
                        $components[$key] = ['kd_im' => $cIm, 'kd_st' => $cSt, 'kl_zk' => $cQty];
                    }
                }
            } else {
                // no BOM — item itself is the component
                $key = "{$kdIm}|{$kdSt}";
                if (isset($components[$key])) {
                    $components[$key]['kl_zk'] = round($components[$key]['kl_zk'] + $qty, 4);
                } else {
                    $components[$key] = ['kd_im' => $kdIm, 'kd_st' => $kdSt, 'kl_zk' => $qty];
                }
            }
        }

        // insert aggregated components
        $ins = $conn->prepare("
            INSERT INTO ms_skz (nm_zak, nm_zpz, kd_ps, kd_im, kd_st, kl_zk, st_zak)
            VALUES (?, ?, ?, ?, ?, ?, '1')
        ");
        foreach ($components as $c) {
            $ins->execute([$nm_zak, $nm_zpz, $kd_ps, $c['kd_im'], $c['kd_st'], $c['kl_zk']]);
        }

        $conn->commit();

        // update stock/order/reservation counts
        update_components($conn, $nm_zak);

        return ['success' => true, 'count' => count($components)];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Пересчитать для каждого компонента заказа: остаток на складе, заказано, зарезервировано (всего/по этому заказу). */
function update_components($conn, $nm_zak) {
    if (!$nm_zak) return ['success' => false, 'error' => 'nm_zak required'];

    // get all components for this order
    $rows = $conn->prepare("SELECT nm_zp, kd_im FROM ms_skz WHERE nm_zak = ?");
    $rows->execute([$nm_zak]);
    $components = $rows->fetchAll(PDO::FETCH_ASSOC);

    // warehouse stock per item: SUM(kol_tk) from ms_skl
    $qStock = $conn->prepare("SELECT COALESCE(SUM(kol_tk), 0) FROM ms_skl WHERE kd_im = ? AND kol_tk > 0");

    // ordered qty: SUM(kol_op) from ms_opr WHERE kd_op='4' (purchase orders)
    $qOrdered = $conn->prepare("
        SELECT COALESCE(SUM(kol_op), 0) FROM ms_opr
        WHERE kd_im = ? AND nm_zak = ? AND st_dk = '1'
    ");

    // total reserved
    $qRes = $conn->prepare("SELECT COALESCE(SUM(kl_rs), 0) FROM ms_res WHERE kd_im = ?");

    // reserved for this order
    $qResOrder = $conn->prepare("SELECT COALESCE(SUM(kl_rs), 0) FROM ms_res WHERE kd_im = ? AND nm_zak = ?");

    $upd = $conn->prepare("UPDATE ms_skz SET kl_sk = ?, kl_skz = ?, kl_rs = ?, kl_rr = ? WHERE nm_zp = ?");

    foreach ($components as $c) {
        $kdIm = (int)$c['kd_im'];

        $qStock->execute([$kdIm]);
        $stock = (float)$qStock->fetchColumn();

        $qOrdered->execute([$kdIm, $nm_zak]);
        $ordered = (float)$qOrdered->fetchColumn();

        $qRes->execute([$kdIm]);
        $resTotal = (float)$qRes->fetchColumn();

        $qResOrder->execute([$kdIm, $nm_zak]);
        $resOrder = (float)$qResOrder->fetchColumn();

        $upd->execute([$stock, $ordered, $resTotal, $resOrder, $c['nm_zp']]);
    }

    return ['success' => true, 'updated' => count($components)];
}

/** Удалить одну строку компонента заказа. */
function delete_component($conn, $nm_zp) {
    $stmt = $conn->prepare("DELETE FROM ms_skz WHERE nm_zp = ?");
    $stmt->execute([$nm_zp]);
    return ['success' => true];
}

/**
 * Create Purchase Order из нехватки компонентов заказа — портировано из
 * FmDokOrd.pas::BtPOrderClick. Берёт компоненты заказа (ms_skz) с реальной
 * нехваткой (kl_zk − kl_sk − kl_skz > 0 — то, что нужно, минус то, что уже
 * на складе или уже заказано ранее) и создаёт НОВЫЙ документ заказа
 * поставщику (kd_op=4, pr_ch=41) с одной строкой на каждый недостающий
 * компонент. Цена берётся из последней известной закупочной цены у этого
 * поставщика (ms_prs), если есть — иначе 0 (пользователь дозаполнит вручную,
 * как и было в старой системе, если цены в прайс-листе нет).
 *
 * Не трогает исходный заказ и его компоненты (ms_skz) — их количество
 * "уже заказано" (kl_skz) обновится отдельным вызовом update_components()
 * после создания нового документа, как и раньше в UI-потоке.
 */
function create_purchase_order_from_shortage($conn, $input) {
    $nm_zak = trim($input['nm_zak'] ?? '');
    $kd_ps  = (int)($input['kd_ps'] ?? 0); // поставщик — FROM для нового заказа
    if (!$nm_zak) return ['success' => false, 'error' => 'nm_zak required'];
    if (!$kd_ps)  return ['success' => false, 'error' => 'Supplier (kd_ps) required'];

    try {
        $conn->beginTransaction();

        // Нехватка = требуется − на складе − уже заказано.
        $stmt = $conn->prepare("
            SELECT s.kd_im, s.kd_st, COALESCE(i.im_tb, '') AS nm_im,
                   ROUND(s.kl_zk - s.kl_sk - s.kl_skz, 4) AS shortage
            FROM ms_skz s
                LEFT JOIN sprim i ON i.kd_im = s.kd_im
            WHERE s.nm_zak = ? AND (s.kl_zk - s.kl_sk - s.kl_skz) > 0.0001
        ");
        $stmt->execute([$nm_zak]);
        $shortages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($shortages)) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'No shortage — nothing to order'];
        }

        // Свой код компании (FROM) — из sprarm, как и везде в проекте.
        $arm = $conn->query("SELECT kd_ps FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $ownKdPs = (int)($arm['kd_ps'] ?? 0);

        $today = date('Y-m-d');
        // "G-xxxxxxxx" — авто-сгенерированный документ, явно отличим в
        // списках/отчётах от заказов, введённых вручную (см. gen_document_code
        // в database/core.php). Сюда специально подмешан microtime() — этот
        // код НЕ должен быть идемпотентным (в отличие от auto_create_cash_operation):
        // каждый вызов создаёт НОВЫЙ заказ поставщику, даже для того же nm_zak.
        // Коллизия по хэшу маловероятна, но проверка на занятость с перебором
        // суффикса оставлена как дешёвая страховка.
        $kd_dk = gen_document_code($nm_zak . '|' . microtime());
        $checkDk = $conn->prepare("SELECT COUNT(*) FROM ms_dok WHERE kd_dk = ?");
        $suffix = 0;
        while (true) {
            $candidate = $suffix === 0 ? $kd_dk : substr($kd_dk, 0, 9) . chr(ord('a') + $suffix - 1);
            $checkDk->execute([$candidate]);
            if ((int)$checkDk->fetchColumn() === 0) { $kd_dk = $candidate; break; }
            $suffix++;
            if ($suffix > 25) { // крайне маловероятно, но не зацикливаться вечно
                $conn->rollBack();
                return ['success' => false, 'error' => 'Could not generate a unique document number, try again'];
            }
        }

        $pr_us = (int)($input['user_id'] ?? 1);
        $dt_us = date('Y-m-d H:i:s');
        $newDocId = create_document_header($conn, [
            'dt_dk' => $today, 'kd_op' => '4', 'kd_dk' => $kd_dk, 'st_dk' => '1', 'pr_ch' => 41,
            'kd_ps' => $ownKdPs, 'ou_ps' => $kd_ps, 'nm_zak' => $nm_zak, 'pr_us' => $pr_us, 'dt_us' => $dt_us,
        ]);

        // Цена — последняя известная закупочная у ЭТОГО поставщика (ms_prs).
        $priceStmt = $conn->prepare("SELECT sm_sp FROM ms_prs WHERE kd_im = ? AND kd_ps = ? ORDER BY dt_prs DESC LIMIT 1");

        $ins = $conn->prepare("
            INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, kd_im, kd_st, kol_op, sm_op, st_dk, pr_us, dt_us)
            VALUES (?, ?, '4', ?, ?, ?, ?, ?, '1', ?, ?)
        ");
        foreach ($shortages as $row) {
            $priceStmt->execute([$row['kd_im'], $kd_ps]);
            $price = (float)($priceStmt->fetchColumn() ?: 0);
            $ins->execute([
                $newDocId, $kd_dk, $today,
                $row['kd_im'], $row['kd_st'] ?: null,
                $row['shortage'], $price,
                $pr_us, $dt_us,
            ]);
        }

        $conn->commit();
        return ['success' => true, 'nm_zpd' => $newDocId, 'kd_dk' => $kd_dk, 'lines' => count($shortages)];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("create_purchase_order_from_shortage error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Добавить компонент к заказу вручную (минуя авторасчёт BOM). */
function add_component($conn, $input) {
    $stmt = $conn->prepare("
        INSERT INTO ms_skz (nm_zak, nm_zpz, kd_ps, kd_im, kd_st, kl_zk, text, st_zak)
        VALUES (?, ?, ?, ?, ?, ?, ?, '1')
    ");
    $stmt->execute([
        $input['nm_zak'] ?? '',
        (int)($input['nm_zpz'] ?? 0),
        (int)($input['kd_ps'] ?? 0),
        (int)($input['kd_im'] ?? 0),
        $input['kd_st'] ?? '',
        (float)($input['kl_zk'] ?? 0),
        $input['text'] ?? '',
    ]);
    return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
}

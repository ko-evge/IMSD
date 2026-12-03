<?php
//==================================================================================================
// POS, cash/discount/order document processing
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

/**
 * POS: поиск товара в остатках склада по коду учёта, штрих-коду или наименованию.
 * Аналог MEpoiExit / QSKLL в FmOprKas.pas.
 *
 * @param string $query  — текст поиска (kd_st, br_kod, или кусок im_tb)
 * @param int    $nm_sk  — склад (0 = все)
 * @param int    $lg     — язык (1=default)
 * @return array
 */
function pos_lookup_item($conn, $query, $nm_sk = 0, $lg = 1) {
    $q = '%' . trim($query) . '%';
    $nm_field = $lg === 1 ? 'IM.IM_TB2' : 'IM.IM_TB';
    try {
        $where = "S.pr_zp = '1' AND S.kol_tk > 0 AND (S.kd_st LIKE ? OR S.br_kod LIKE ? OR $nm_field LIKE ?)";
        $params = [$q, $q, $q];
        if ($nm_sk > 0) {
            $where .= ' AND S.nm_sk = ?';
            $params[] = $nm_sk;
        }
        $stmt = $conn->prepare("
            SELECT S.nm_zp, S.nm_sk, S.kd_im, S.kd_st, S.br_kod,
                   S.sm_tk, S.sm_tkdl, S.kol_tk, S.ed_iz, S.bs_iz,
                   S.kd_ps, S.kd_tg, S.kd_ig, S.kd_ds, S.kd_kl,
                   S.kd_md, S.nm_zpo, S.nm_zpr, S.pr_aa,
                   SK.im_sk AS wh_name,
                   COALESCE($nm_field, IM.IM_TB) AS im_name
            FROM ms_skl S
            LEFT JOIN sprim IM ON S.kd_im = IM.kd_im
            LEFT JOIN sprsk SK ON S.nm_sk  = SK.nm_sk
            WHERE $where
            ORDER BY im_name, S.nm_sk
            LIMIT 50
        ");
        $stmt->execute($params);
        return ['success' => true, 'rows' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * POS: превью налога по корзине ДО продажи (Total в UI, пока F1 Sell не
 * нажат). Документа ещё нет — считает тем же ядром (calculate_lines_tax),
 * что и реальная продажа, с той же операцией по умолчанию (sprarm.kd_pos,
 * см. resolve_pos_chk_tax в database/taxes.php), но ничего не пишет в БД.
 *
 * @param array $items  — [{kd_tg, kol_op, sm_op}, ...] — корзина как есть,
 *                         остальные поля корзины (nm_zp, kd_im и т.п.) не нужны
 */
function pos_preview_cart_tax($conn, $items, $dt_dk) {
    if (!$items) return ['success' => true, 'subtotal' => 0, 'tax_total' => 0, 'total' => 0, 'steps' => []];

    $lines = [];
    foreach ($items as $i => $it) {
        $lines[] = [
            'key'    => $i,
            'kd_tg'  => (int)($it['kd_tg'] ?? 0),
            'amount' => (float)($it['kol_op'] ?? 0) * (float)($it['sm_op'] ?? 0),
        ];
    }

    $chkTax   = resolve_pos_chk_tax($conn);
    $calc     = calculate_lines_tax($conn, $lines, $dt_dk, $chkTax);
    $subtotal = round(array_sum(array_column($lines, 'amount')), 2);

    return [
        'success'   => true,
        'subtotal'  => $subtotal,
        'tax_total' => $calc['total_tax'],
        'total'     => round($subtotal + $calc['total_tax'], 2),
        'steps'     => $calc['steps'],
    ];
}

/**
 * POS: провести продажу корзины.
 * Аналог PROD() в FmOprKas.pas:
 *   — для каждой строки корзины создаёт/находит ms_dok (kd_op='5', kd_dk='SELL'+nm_sk)
 *     уже со st_dk='0' (касса проводится мгновенно)
 *   — INSERT ms_opr (pr_op='-', st_dk='0')
 *   — UPDATE ms_skl: kol_tk -= kol_op
 *
 * pos_sell_items была написана независимо от process_expenditure_doc и не
 * получила тех же доработок (2026-07-12, см. [[business_logic_audit_2026_07_12]]
 * в памяти) — теперь синхронизировано:
 *   1. Проверка закрытого периода (sprarm.dt_zk) — process_cash_doc в этом же
 *      файле её уже имел, здесь не было вообще.
 *   2. Авто-создание кассовой операции (kd_op=3) при указанном счёте ($nm_ka,
 *      теперь параметр функции, не жёстко 0) — тот же механизм, что в
 *      process_expenditure_doc. Розница почти всегда = деньги сразу, поэтому
 *      здесь это скорее правило, чем опция, но оставлено опциональным
 *      (nm_ka=0 — просто не создаём, поведение как раньше).
 *   3. Обновление баланса контрагента (sprps.sm_os), если строка привязана
 *      к kd_ps И нет счёта (т.е. "продажа в долг клиенту", не за наличные).
 *
 * @param array $items  — [{nm_zp, nm_zpo, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_opdl,
 *                          kol_op1, sm_op1, sm_op1dl, kd_ps, kd_tg, kd_ig, kd_ds, kd_kl,
 *                          kd_md, nm_zpr, bs_iz, ed_iz, pr_aa}, ...]
 * @param int   $user_id
 * @param string $dt_dk  — дата продажи (YYYY-MM-DD)
 * @param int   $nm_ka   — счёт оплаты (0 = не создавать кассовую операцию)
 */
function pos_sell_items($conn, $items, $user_id, $dt_dk, $nm_ka = 0) {
    if (empty($items)) return ['success' => false, 'error' => 'No items'];
    try {
        $conn->beginTransaction();

        // Проверка закрытого периода — как во всех остальных process_*_doc.
        // FOR UPDATE — блокируем строку sprarm сразу: следующий чек в очереди
        // подождёт своей транзакции, не получит тот же nm_chk (см. ниже).
        // SQLite не знает FOR UPDATE — транзакция и так блокирует всю БД (см. core.php).
        $forUpdate = $conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $arm = $conn->query("SELECT dt_zk, kd_pos, nm_chk FROM sprarm LIMIT 1$forUpdate")->fetch(PDO::FETCH_ASSOC);
        if ($arm && !empty($arm['dt_zk']) && $dt_dk <= $arm['dt_zk']) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB'];
        }

        // Операция продажи по умолчанию — sprarm.kd_pos (Tools → System Settings),
        // не хардкод. Проставляется в ms_dok.pr_ch, чтобы calculate_document_taxes()
        // мог применить налоги, настроенные на уровне операции (sprchk.kd_n1/2/3),
        // а не только на уровне товарной группы — см. docs/taxes_ru.md §2.1.
        $pr_ch_sale = !empty($arm['kd_pos']) ? (int)$arm['kd_pos'] : null;

        $total = 0;
        $dt_ms = date('n-Y', strtotime($dt_dk));
        // Кассовая сумма и баланс контрагента — накапливаем ЗА ДОКУМЕНТ
        // (ms_dok), т.к. один чек может задеть несколько складов → несколько
        // документов kd_op='5' (см. группировку по kd_dk='SELL'+nm_sk ниже).
        $cashByDoc = []; // nm_zpd => сумма
        $balanceByPs = []; // kd_ps => сумма (для "продажи в долг", nm_ka=0)
        $debtByDoc = [];   // nm_zpd => сумма «в долг» — пишется в шапку (sm_zd), по ней откат узнаёт, что долг был
        $touchedDocs = []; // nm_zpd => true — какие документы задела эта продажа (для расчёта налогов)
        $linesByDoc  = []; // nm_zpd => [{key: nm_zp строки ms_opr, kd_tg, amount}, ...] — только строки ЭТОГО чека
        $whChecked   = []; // nm_sk => true — склад уже проверен на закрытый период
        $hookLines   = []; // строки для control hooks (sprctl), см. после цикла

        // Номер чека — сквозной счётчик sprarm.nm_chk (монотонный, без риска
        // коллизии), не unix-timestamp: секундной точности time() не хватает —
        // два чека в одну секунду получили бы одинаковый id. Время продажи
        // по-прежнему нужно для отображения — храним отдельно (ms_opr.pr_2),
        // номер чека — в ms_opr.pr_1 (свободное поле, см. unused_db_fields).
        // Один номер на весь вызов pos_sell_items() — общий для всех строк
        // ОДНОЙ продажи, даже если она задела несколько складов/ms_dok.
        $receiptNo = ((int)($arm['nm_chk'] ?? 0)) + 1;
        $conn->prepare("UPDATE sprarm SET nm_chk = ?")->execute([$receiptNo]);
        $saleTime = time();

        lock_batches($conn, array_column($items, 'nm_zp'));   // партии корзины — по возрастанию nm_zp (A1-13)

        foreach ($items as $item) {
            $nm_skl  = (int)$item['nm_zp'];
            $nm_zpo  = (int)($item['nm_zpo'] ?? 0);
            $nm_sk   = (int)$item['nm_sk'];
            $kol_op  = (float)$item['kol_op'];
            $sm_op   = (float)$item['sm_op'];
            $sm_opdl = (float)($item['sm_opdl'] ?? 0);
            $kd_ps   = (int)($item['kd_ps'] ?? 0);

            // Верифицировать остаток. Читаем партию целиком (FOR UPDATE) — товар, склад,
            // себестоимость берём ИЗ ПАРТИИ, а не из корзины клиента, как в
            // process_expenditure_doc: иначе испорченная/устаревшая корзина записывала бы в
            // строку чужой товар или произвольную себестоимость (аудит 2026-10-03, D-12).
            $chk = $conn->prepare("SELECT * FROM ms_skl WHERE nm_zp = ?$forUpdate");
            $chk->execute([$nm_skl]);
            $skl = $chk->fetch(PDO::FETCH_ASSOC);
            // Допуск 0.0001 — как в process_expenditure_doc (дробные количества)
            if (!$skl || $skl['pr_zp'] != '1' || round((float)$skl['kol_tk'] - $kol_op, 4) < -0.0001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "Insufficient stock for nm_zp=$nm_skl"];
            }
            $nm_sk  = (int)($skl['nm_sk'] ?: $nm_sk);
            $nm_zpo = (int)($skl['nm_zpo'] ?: $nm_zpo);
            $item['kd_im'] = $skl['kd_im'];
            $item['kd_st'] = $skl['kd_st'];
            $item['sm_op1']   = (float)$skl['sm_tk'];      // себестоимость партии (== ms_skl.sm_tk)
            $item['sm_op1dl'] = (float)($skl['sm_tkdl'] ?? 0);

            // Закрытый склад (sprsk.dt_zk) — та же проверка, что в contdok() для расхода/продажи.
            // contdok целиком сюда не подходит (требует pr_ch, которого у розницы может не быть).
            if (!isset($whChecked[$nm_sk])) {
                $wh = $conn->prepare("SELECT dt_zk, im_sk FROM sprsk WHERE nm_sk = ?");
                $wh->execute([$nm_sk]);
                $whRow = $wh->fetch(PDO::FETCH_ASSOC);
                if ($whRow && !empty($whRow['dt_zk']) && $dt_dk <= $whRow['dt_zk']) {
                    $conn->rollBack();
                    return ['success' => false, 'error' => 'WAREHOUSE IS CLOSED FOR JOB: ' . $whRow['im_sk']];
                }
                $whChecked[$nm_sk] = true;
            }

            // Найти или создать шапку (одна на склад+дату, все чеки дня туда
            // накапливаются). "G-xxxxxxxx" — авто-сгенерированный документ,
            // явно отличим в списках/отчётах от введённых вручную (см.
            // gen_document_code в database/core.php). Детерминирован по
            // (склад, дата) — идемпотентно, повторный вызов в тот же день на
            // тот же склад находит уже созданную шапку, не плодит новую.
            $kd_dk_val = gen_document_code('SELL|' . $nm_sk . '|' . $dt_dk);
            $hdr = $conn->prepare(
                "SELECT nm_zp FROM ms_dok WHERE kd_op='5' AND kd_dk=? AND dt_dk=?"
            );
            $hdr->execute([$kd_dk_val, $dt_dk]);
            $dok = $hdr->fetch(PDO::FETCH_ASSOC);
            if (!$dok) {
                $nm_zpd = create_document_header($conn, [
                    'kd_dk' => $kd_dk_val, 'dt_dk' => $dt_dk, 'kd_op' => '5', 'st_dk' => '0',
                    'nm_ka' => $nm_ka ?: null, 'nm_sk' => $nm_sk, 'pr_ch' => $pr_ch_sale,
                    'pr_us' => $user_id, 'dt_us' => date('Y-m-d H:i:s'),
                ]);
            } else {
                $nm_zpd = (int)$dok['nm_zp'];
            }

            $touchedDocs[$nm_zpd] = true;

            // Остаток ПОСЛЕ операции — как в process_expenditure_doc (там kol_op1 = остаток
            // после списания). Раньше здесь писался остаток ДО: одно и то же поле означало
            // разное в двух путях проведения продажи (D-12). Округление и нижняя граница — те же.
            $new_kol   = max(0.0, round((float)$skl['kol_tk'] - $kol_op, 4));
            $kol_op1   = $new_kol;
            $pr_zp_new = ($new_kol < 0.0001) ? '0' : '1';

            // INSERT ms_opr (мгновенно проведено: st_dk='0')
            $conn->prepare("
                INSERT INTO ms_opr
                  (kd_dk, dt_dk, kd_op, nm_zps, nm_zpo, nm_zpd, nm_zpr,
                   kd_im, kd_st, kd_md, kd_kl, kd_ps, kd_tg, kd_ig, kd_ds, kd_prs,
                   nm_sk, kol_op, sm_op, sm_opdl, kol_op1, sm_op1, sm_op1dl,
                   bs_iz, ed_iz, pr_aa, pr_op, st_dk, pr_prd, pr_us, dt_ms, pr_1, pr_2, dt_us, nm_ka)
                VALUES
                  (?, ?, '5', ?, ?, ?, ?,
                   ?, ?, ?, ?, ?, ?, ?, ?, ?,
                   ?, ?, ?, ?, ?, ?, ?,
                   ?, ?, ?, '-', '0', 1, ?, ?, ?, ?, ?, ?)
            ")->execute([
                $kd_dk_val, $dt_dk, $nm_skl, $nm_zpo, $nm_zpd, (int)($item['nm_zpr'] ?? 0),
                (int)($item['kd_im'] ?? 0), (string)($item['kd_st'] ?? ''),
                (string)($item['kd_md'] ?? ''), (int)($item['kd_kl'] ?? 0),
                $kd_ps, (int)($item['kd_tg'] ?? 0), (int)($item['kd_ig'] ?? 0),
                (int)($item['kd_ds'] ?? 0), (int)($item['kd_prs'] ?? 0),
                $nm_sk, $kol_op, $sm_op, $sm_opdl,
                $kol_op1, (float)($item['sm_op1'] ?? 0), (float)($item['sm_op1dl'] ?? 0),
                (float)($item['bs_iz'] ?? 0), (string)($item['ed_iz'] ?? ''),
                (int)($item['pr_aa'] ?? 0),
                $user_id, $dt_ms, $receiptNo, $saleTime, date('Y-m-d H:i:s'),
                $nm_ka ?: null,   // счёт оплаты на строке: по нему откат отличает «в долг» от оплаченного
            ]);

            $linesByDoc[$nm_zpd][] = [
                'key'    => (int)$conn->lastInsertId(),
                'kd_tg'  => (int)($item['kd_tg'] ?? 0),
                'amount' => $kol_op * $sm_op,
            ];

            // UPDATE ms_skl — тот же вид, что в process_expenditure_doc: dt_us двигается
            // только вперёд и по ДАТЕ ДОКУМЕНТА (раньше — по текущей дате сервера).
            $conn->prepare("
                UPDATE ms_skl SET
                    kol_tk = ?,
                    pr_zp  = ?,
                    dt_us  = CASE WHEN dt_us < ? THEN ? ELSE dt_us END
                WHERE nm_zp = ?
            ")->execute([$new_kol, $pr_zp_new, $dt_dk, $dt_dk, $nm_skl]);

            $hookLines[] = [
                'kd_im' => $item['kd_im'], 'kol_op' => $kol_op, 'sm_op' => $sm_op,
                'sm_op1' => $item['sm_op1'], 'nm_zps' => $nm_skl, 'pr_op' => '-',
                'nm_sk' => $nm_sk, 'kd_ps' => $kd_ps,
            ];

            $lineAmount = $kol_op * $sm_op;
            $total += $lineAmount;

            if ($nm_ka) {
                $cashByDoc[$nm_zpd] = ($cashByDoc[$nm_zpd] ?? 0) + $lineAmount;
            } elseif ($kd_ps) {
                // Продажа без счёта, но с привязкой к контрагенту — "в долг",
                // тот же принцип, что в process_expenditure_doc.
                $balanceByPs[$kd_ps] = ($balanceByPs[$kd_ps] ?? 0) + $lineAmount;
                $debtByDoc[$nm_zpd] = ($debtByDoc[$nm_zpd] ?? 0) + $lineAmount;
            }
        }

        // Control hooks (Tools → Control, sprctl) — настраиваемые проверки, которые
        // process_expenditure_doc запускает перед проведением; розница их обходила
        // (например «не продавать ниже себестоимости»). Здесь остатки уже списаны, но мы
        // внутри транзакции: отказ хука откатывает ВСЮ продажу целиком.
        if ($hookLines) {
            $hookDoc = ['kd_op' => '5', 'dt_dk' => $dt_dk, 'nm_sk' => $hookLines[0]['nm_sk'],
                        'pr_ch' => $pr_ch_sale, 'nm_ka' => $nm_ka ?: null, 'kd_ps' => $hookLines[0]['kd_ps'] ?: null];
            $ctl = run_control_hooks($conn, '5', $hookDoc, $hookLines);
            if (!$ctl['ok']) {
                $conn->rollBack();
                return ['success' => false, 'error' => $ctl['error']];
            }
        }

        // Авто-создание кассовой операции (kd_op=3) на сумму продажи по
        // каждому затронутому документу — см. process_expenditure_doc для
        // того же механизма и docblock выше.
        if ($nm_ka && $cashByDoc) {
            foreach ($cashByDoc as $nm_zpd => $amount) {
                $amount = round($amount, 4);
                if ($amount <= 0) continue;

                $docRow = $conn->prepare("SELECT kd_dk, dt_dk, kd_ps FROM ms_dok WHERE nm_zp = ?");
                $docRow->execute([$nm_zpd]);
                $d = $docRow->fetch(PDO::FETCH_ASSOC);
                if (!$d) continue;

                // Общая логика — auto_create_cash_operation() в database/core.php
                // (та же используется в process_receiving_doc/process_expenditure_doc,
                // раньше была скопирована трижды). Продажа = деньги ПРИШЛИ → CREDIT.
                auto_create_cash_operation(
                    $conn, ['kd_op' => '5', 'kd_dk' => $d['kd_dk'], 'dt_dk' => $d['dt_dk'], 'nm_ka' => $nm_ka, 'kd_ps' => $d['kd_ps']],
                    $amount, 0, false, $user_id
                );
            }
        }

        // Шапка дневного POS-документа: дата обработки и сумма долга (sm_zd) — как у остальных
        // проведённых документов. Раньше они оставались пустыми: отчёты считали шапку «не
        // обработанной», а откат не знал, что по документу был долг (аудит A1-08, A6-04).
        foreach (array_keys($touchedDocs) as $hdrId) {
            $conn->prepare("UPDATE ms_dok SET dt_ob = COALESCE(dt_ob, ?), sm_zd = COALESCE(sm_zd, 0) + ? WHERE nm_zp = ?")
                 ->execute([date('Y-m-d'), round($debtByDoc[$hdrId] ?? 0, 4), $hdrId]);
        }

        // Баланс контрагента (sprps.sm_os) — только для строк "в долг" (без счёта).
        if ($balanceByPs) {
            foreach ($balanceByPs as $kd_ps => $amount) {
                $amount = round($amount, 4);
                if ($amount <= 0) continue;
                $conn->prepare("
                    UPDATE sprps SET
                        sm_os = COALESCE(sm_os, 0) - ?,
                        dt_os = CASE WHEN dt_os < ? THEN ? ELSE dt_os END
                    WHERE kd_ps = ?
                ")->execute([$amount, $dt_dk, $dt_dk, $kd_ps]);
            }
        }

        // Налоги — продажа считается автоматически (в отличие от прихода, где
        // налог вводится вручную). В отличие от process_expenditure_doc (там
        // используется calculate_document_taxes(), пересчитывающий ВЕСЬ
        // документ разом), здесь считаем ТОЛЬКО строки этого чека и пишем в
        // ms_sum с привязкой к чеку (nm_skz = receiptNo, свободное поле, см.
        // docs/db_fields.md) — иначе несколько чеков за день на одном складе
        // слились бы в одну сумму без возможности разделить их обратно.
        // Реестр/чек потом ЧИТАЮТ это как факт (SUM ms_sum WHERE nm_skz=?),
        // не пересчитывают заново — расчёт остаётся только для превью
        // (корзина до продажи) и explain-отчёта "как посчитан налог".
        $chkTax = resolve_pos_chk_tax($conn);
        foreach ($linesByDoc as $nm_zpd => $lines) {
            $calc = calculate_lines_tax($conn, $lines, $dt_dk, $chkTax);
            foreach ($calc['per_code'] as $code => $r) {
                if (abs($r['amount']) < 0.005) continue;
                $conn->prepare("
                    INSERT INTO ms_sum (nm_zpd, dt_dk, kd_op, pr_sum, kd_sm, sm_op, kd_n1, nm_skz, text)
                    VALUES (?, ?, '5', 1, ?, ?, ?, ?, ?)
                ")->execute([$nm_zpd, $dt_dk, $r['kd_sm'], $r['amount'], $code, $receiptNo, $r['name']]);
            }
        }

        $conn->commit();
        return ['success' => true, 'total' => round($total, 2), 'items_sold' => count($items), 'receipt_id' => $receiptNo];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * POS: реестр продаж за день (F5 REPORT).
 *
 * Группировка по чекам (O.pr_2 — unix-timestamp, проставляется в
 * pos_sell_items() один на весь вызов, см. docblock там же). Раньше все
 * продажи дня отдавались одним плоским списком без всякой границы между
 * отдельными продажами — теперь строки собраны в receipts[], каждый со
 * своим временем и суммой, plus общий total/lines за день.
 */
function pos_daily_report($conn, $dt_dk, $lg = 0) {
    $nm_field = $lg === 1 ? 'IM.IM_TB2' : 'IM.IM_TB';
    try {
        $stmt = $conn->prepare("
            SELECT O.nm_zp, O.nm_sk, O.kd_st, O.kol_op, O.sm_op, O.pr_2 AS receipt_id,
                   COALESCE($nm_field, O.kd_st, '') AS im_name
            FROM ms_opr O
            LEFT JOIN ms_skl S ON O.nm_zps = S.nm_zp
            LEFT JOIN sprim IM ON S.kd_im  = IM.kd_im
            WHERE O.kd_op='5' AND O.dt_dk=? AND O.st_dk='0'
            ORDER BY O.pr_2, O.nm_zp
        ");
        $stmt->execute([$dt_dk]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $receipts = [];
        foreach ($rows as $r) {
            $rid = (int)($r['receipt_id'] ?? 0);
            if (!isset($receipts[$rid])) {
                $receipts[$rid] = [
                    'receipt_id' => $rid,
                    'time'       => $rid ? date('H:i:s', $rid) : null,
                    'rows'       => [],
                    'total'      => 0,
                ];
            }
            $receipts[$rid]['rows'][]  = $r;
            $receipts[$rid]['total']  += $r['kol_op'] * $r['sm_op'];
        }
        foreach ($receipts as &$rc) $rc['total'] = round($rc['total'], 2);

        $total = array_sum(array_map(fn($r) => $r['kol_op'] * $r['sm_op'], $rows));
        return [
            'success'  => true,
            'rows'     => $rows,
            'receipts' => array_values($receipts),
            'total'    => round($total, 2),
            'lines'    => count($rows),
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * POS: реестр продаж за ПЕРИОД, с налогом на чек (F5 REPORT, период вместо дня).
 *
 * Налог в ms_sum лежит слитым по документу (склад+день, см. docblock
 * pos_sell_items) — если в тот же день на тот же склад пробито несколько
 * чеков, ms_sum их не различает. Чтобы дать разбивку именно по чекам, здесь
 * налог считается заново отдельно для каждого чека через calculate_lines_tax()
 * (то же ядро, что и у самого движка, см. database/taxes.php) — не читается
 * из ms_sum, а пересчитывается на лету по составу конкретного чека.
 *
 * @return short-режим и full-режим — один и тот же receipts[], разница только
 *         в том, разворачивает ли фронт rows[] каждого чека или нет.
 */
function pos_period_register($conn, $dt_from, $dt_to, $lg = 0) {
    $nm_field = $lg === 1 ? 'IM.IM_TB2' : 'IM.IM_TB';
    try {
        // Группировка по pr_1 (сквозной номер чека, sprarm.nm_chk) — монотонный
        // счётчик, не время: секундной точности time() не хватало бы для
        // отличения двух чеков подряд. Время продажи — отдельно, из pr_2.
        $stmt = $conn->prepare("
            SELECT O.nm_zp, O.dt_dk, O.nm_sk, O.kd_st, O.kd_tg, O.kol_op, O.sm_op,
                   O.pr_1 AS receipt_no, O.pr_2 AS sale_time,
                   COALESCE($nm_field, O.kd_st, '') AS im_name
            FROM ms_opr O
            LEFT JOIN ms_skl S ON O.nm_zps = S.nm_zp
            LEFT JOIN sprim IM ON S.kd_im  = IM.kd_im
            WHERE O.kd_op='5' AND O.dt_dk BETWEEN ? AND ? AND O.st_dk='0'
            ORDER BY O.dt_dk, O.pr_1, O.nm_zp
        ");
        $stmt->execute([$dt_from, $dt_to]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $receipts = [];
        foreach ($rows as $r) {
            $rid = (int)($r['receipt_no'] ?? 0);
            if (!isset($receipts[$rid])) {
                $receipts[$rid] = [
                    'receipt_id' => $rid,
                    'date'       => $r['dt_dk'],
                    'time'       => !empty($r['sale_time']) ? date('H:i:s', (int)$r['sale_time']) : null,
                    'rows'       => [],
                ];
            }
            $receipts[$rid]['rows'][] = $r;
        }

        // Налог — ФАКТ из ms_sum (nm_skz = чек, см. docblock pos_sell_items()),
        // не пересчёт: продажа уже проведена, ms_sum — источник истины.
        // Пересчёт (calculate_lines_tax) остаётся только для превью корзины
        // ДО продажи и explain-отчёта "как посчитан налог".
        //
        // До 3 налогов на чек (столько же слотов kd_n1/kd_n2/kd_n3 у sprtg/
        // sprchk, см. docs/taxes_ru.md) — раскладываем позиционно по kd_n1
        // в 3 колонки (tax1/tax2/tax3), а не одной слитной суммой.
        $taxStmt = $conn->prepare("
            SELECT nm_skz, sm_op AS amount, text AS name
            FROM ms_sum
            WHERE pr_sum = 1 AND kd_op = '5' AND dt_dk BETWEEN ? AND ? AND nm_skz > 0
            ORDER BY nm_skz, kd_n1
        ");
        $taxStmt->execute([$dt_from, $dt_to]);
        $taxByReceipt = [];
        foreach ($taxStmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $taxByReceipt[(int)$t['nm_skz']][] = ['name' => $t['name'], 'amount' => round((float)$t['amount'], 2)];
        }

        $grandSubtotal = 0; $grandTax = 0;
        $grandTaxSlots = [0, 0, 0];
        foreach ($receipts as &$rc) {
            $subtotal = array_sum(array_map(fn($r) => (float)$r['kol_op'] * (float)$r['sm_op'], $rc['rows']));
            $taxSlots = $taxByReceipt[$rc['receipt_id']] ?? [];
            $tax = round(array_sum(array_column($taxSlots, 'amount')), 2);

            for ($i = 0; $i < 3; $i++) {
                $rc["tax{$i}_name"]   = $taxSlots[$i]['name']   ?? '';
                $rc["tax{$i}_amount"] = $taxSlots[$i]['amount'] ?? 0;
                $grandTaxSlots[$i]   += $rc["tax{$i}_amount"];
            }

            $rc['subtotal'] = round($subtotal, 2);
            $rc['tax']      = $tax;
            $rc['total']    = round($subtotal + $tax, 2);

            $grandSubtotal += $rc['subtotal'];
            $grandTax      += $rc['tax'];
        }
        unset($rc);

        return [
            'success'       => true,
            'tax_slots'     => array_map(fn($v) => round($v, 2), $grandTaxSlots),
            'receipts'  => array_values($receipts),
            'subtotal'  => round($grandSubtotal, 2),
            'tax_total' => round($grandTax, 2),
            'total'     => round($grandSubtotal + $grandTax, 2),
            'lines'     => count($rows),
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * POS: сумма продаж по кассе за дату.
 * Аналог ITKAS() в FmOprKas.pas.
 */
function pos_daily_total($conn, $dt_dk) {
    try {
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(kol_op * sm_op), 0) AS total, COUNT(*) AS line_count
             FROM ms_opr WHERE kd_op='5' AND dt_dk=? AND st_dk='0'"
        );
        $stmt->execute([$dt_dk]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $subtotal = (float)$row['total'];

        // Налоги — считаются автоматически при продаже (calculate_document_taxes,
        // см. database/taxes.php), лежат в ms_sum (pr_sum=1) отдельно от sm_op
        // строк ms_opr, поэтому в общий Total нужно добавлять отдельным запросом.
        $taxStmt = $conn->prepare(
            "SELECT COALESCE(SUM(sm_op), 0) AS tax_total
             FROM ms_sum WHERE kd_op='5' AND dt_dk=? AND pr_sum=1"
        );
        $taxStmt->execute([$dt_dk]);
        $taxTotal = (float)$taxStmt->fetch(PDO::FETCH_ASSOC)['tax_total'];

        return [
            'success'   => true,
            'subtotal'  => round($subtotal, 2),
            'tax_total' => round($taxTotal, 2),
            'total'     => round($subtotal + $taxTotal, 2),
            'lines'     => (int)$row['line_count'],
        ];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * OBRKASD — обработка кассового документа (kd_op=3).
 *
 * Логика (FmOpr.pas OBRKASD):
 *  1. Проверки: период открыт, kd_op=3, документ не обработан
 *  2. Для каждой открытой строки ms_opr (st_dk='1'):
 *     - Записываем nm_ka, nm_zak, nm_zpd, pr_ch, kd_dkk, dt_dkk в ms_opr
 *     - Ставим st_dk='0'
 *     - Обновляем баланс контрагента sprps.sm_os += (sm_op - sm_op1)
 *     - Обновляем sprps.dt_os если дата новее
 *  3. Ставим ms_dok.st_dk='0', dt_ob=today
 */
function process_cash_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        // 1. Load document
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$doc['kd_op'] !== '3') { $conn->rollBack(); return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=3']; }
        if ($doc['st_dk'] !== '1') { $conn->rollBack(); return ['success' => false, 'error' => 'Document already processed']; }

        // Проверка периода
        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && $doc['dt_dk'] <= $arm['dt_zk']) { $conn->rollBack(); return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB']; }

        // 2. Load open lines
        $stmt = $conn->prepare("SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' ORDER BY nm_zp");
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($lines)) { $conn->rollBack(); return ['success' => false, 'error' => 'No open lines to process']; }

        $nm_ka  = (int)($doc['nm_ka']  ?? 0);
        $nm_zak = (int)($doc['nm_zak'] ?? 0);
        $pr_ch  = $doc['pr_ch'] ?? null;
        $kd_dk  = $doc['kd_dk'];
        $dt_dk  = $doc['dt_dk'];

        foreach ($lines as $ln) {
            $nm_zp   = (int)$ln['nm_zp'];
            $sm_op   = (float)($ln['sm_op']  ?? 0);
            $sm_op1  = (float)($ln['sm_op1'] ?? 0);
            $kd_ps   = (int)($ln['kd_ps']   ?? 0);
            $dt_dkk  = $ln['dt_dkk'] ?? null;

            // Обновляем строку: привязываем к документу, закрываем
            $conn->prepare(
                "UPDATE ms_opr SET
                    nm_ka   = ?,
                    nm_zak  = ?,
                    nm_zpd  = ?,
                    pr_ch   = ?,
                    kd_dkk  = COALESCE(NULLIF(kd_dkk,''), ?),
                    dt_dkk  = COALESCE(dt_dkk, ?),
                    st_dk   = '0'
                 WHERE nm_zp = ?"
            )->execute([$nm_ka, $nm_zak, $nm_zpd, $pr_ch, $kd_dk, $dt_dk, $nm_zp]);

            // Обновляем баланс контрагента sprps.sm_os
            if ($kd_ps > 0) {
                $saldo = $sm_op - $sm_op1;
                // GREATEST() — MySQL-only, нет в SQLite; CASE WHEN работает везде,
                // ISO-даты (YYYY-MM-DD) сравниваются как строки лексикографически
                // так же, как по значению.
                $conn->prepare(
                    "UPDATE sprps SET
                        sm_os = COALESCE(sm_os, 0) + ?,
                        dt_os = CASE WHEN COALESCE(dt_os, '1900-01-01') > ?
                                     THEN COALESCE(dt_os, '1900-01-01') ELSE ? END
                     WHERE kd_ps = ?"
                )->execute([$saldo, $dt_dkk ?? $dt_dk, $dt_dkk ?? $dt_dk, $kd_ps]);
            }
        }

        // 3. Закрыть документ
        // CURDATE() — MySQL-only, портируем как bind-параметр (см. authenticate_user_db в core.php).
        $conn->prepare(
            "UPDATE ms_dok SET st_dk='0', dt_ob=?, pr_us=? WHERE nm_zp=?"
        )->execute([date('Y-m-d'), $user_id, $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'processed' => count($lines)];

    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * OBRYCND — обработка уценки/переоценки (kd_op=9).
 *
 * Логика (FmOpr.pas OBRYCND):
 *  1. Проверки: период открыт, kd_op=9, документ не обработан
 *  2. Для каждой открытой строки:
 *     - Находим исходную партию ms_skl (nm_zps) — проверяем kd_im, kd_st, sm_tk == sm_op1
 *     - Проверяем что kol_tk == kol_op (нужно брать всё количество)
 *     - Уменьшаем kol_tk исходной партии до 0, pr_zp='0'
 *     - Создаём новую партию ms_skl с ценой sm_op (новая учётная цена)
 *     - Создаём запись в ms_ops (движение) pr_op='+' с ссылками nm_zps↔nm_zpp
 *     - Обновляем строку ms_opr: nm_zpd, nm_zpa, nm_zps, nm_zpp, kol_op1=0, st_dk='0'
 *  3. Закрыть документ ms_dok
 */
function process_discount_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        // 1. Load document
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$doc['kd_op'] !== '9') { $conn->rollBack(); return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=9']; }
        if ($doc['st_dk'] !== '1') { $conn->rollBack(); return ['success' => false, 'error' => 'Document already processed']; }

        // Проверка периода
        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && $doc['dt_dk'] <= $arm['dt_zk']) { $conn->rollBack(); return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB']; }
        if ($whErr = warehouse_closed_error($conn, $doc)) { $conn->rollBack(); return ['success' => false, 'error' => $whErr]; }

        // 2. Load open lines
        $stmt = $conn->prepare("SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' ORDER BY nm_zp");
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($lines)) { $conn->rollBack(); return ['success' => false, 'error' => 'No open lines to process']; }

        $processed = 0;
        lock_batches($conn, array_merge(array_column($lines, 'nm_zps'), array_column($lines, 'nm_zpp')));   // A1-13

        foreach ($lines as $ln) {
            $opr_nm_zp = (int)$ln['nm_zp'];
            $nm_zps    = (int)($ln['nm_zps'] ?? 0);  // исходная партия ms_skl
            $nm_zpp    = (int)($ln['nm_zpp'] ?? 0);  // приёмная партия ms_skl
            $nm_zpo    = (int)($ln['nm_zpo'] ?? 0);  // товарная запись ms_opr
            $kol_op    = (float)$ln['kol_op'];
            $sm_op     = (float)$ln['sm_op'];         // новая цена
            $sm_op1    = (float)$ln['sm_op1'];        // старая цена (должна совпасть с sm_tk партии)
            $sm_opdl   = (float)($ln['sm_opdl']  ?? 0);
            $sm_op1dl  = (float)($ln['sm_op1dl'] ?? 0);
            $kd_im     = $ln['kd_im'];
            $kd_st     = $ln['kd_st'] ?? '';
            $dt_dk     = $doc['dt_dk'];

            // Исходная партия
            $stmt = $conn->prepare("SELECT * FROM ms_skl WHERE nm_zp = ?" . sql_for_update($conn));
            $stmt->execute([$nm_zps]);
            $skl = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$skl) {
                $conn->rollBack();
                return ['success' => false, 'error' => "Source batch nm_zps=$nm_zps not found (line nm_zp=$opr_nm_zp)"];
            }

            // Проверяем совпадение kd_im, kd_st, sm_tk == sm_op1
            if ($skl['kd_im'] != $kd_im || $skl['kd_st'] != $kd_st ||
                abs((float)$skl['sm_tk'] - $sm_op1) > 0.001) {
                $conn->rollBack();
                return ['success' => false, 'error' => "PROCESSING STOPPED. INVALID DATA. Line=$opr_nm_zp: batch kd_im={$skl['kd_im']}, expected $kd_im; sm_tk={$skl['sm_tk']}, expected $sm_op1"];
            }

            // Проверяем количество — нужно взять всё
            if (abs((float)$skl['kol_tk'] - $kol_op) > 0.001 || (string)$skl['pr_zp'] === '0') {
                $conn->rollBack();
                return ['success' => false, 'error' => "NECESSARY TO CHOOSE ALL QUANTITY (line $opr_nm_zp)"];
            }

            // Уменьшаем исходную партию до 0
            $conn->prepare(
                "UPDATE ms_skl SET kol_tk=0, pr_zp='0', dt_us=? WHERE nm_zp=?"
            )->execute([$dt_dk, $nm_zps]);

            // Создаём или находим новую партию (nm_zpp)
            if ($nm_zpp <= 0) {
                // Создаём placeholder запись
                $conn->prepare(
                    "INSERT INTO ms_skl (nm_zpo, nm_zps, pr_zp) VALUES (?, ?, '0')"
                )->execute([$nm_zpo, -1]);
                $nm_zpp = (int)$conn->lastInsertId();
            }

            // Заполняем новую партию
            $conn->prepare(
                "UPDATE ms_skl SET
                    nm_sk    = ?,
                    kd_im    = ?,
                    kd_st    = ?,
                    kd_ps    = ?,
                    nm_zpo   = ?,
                    nm_zps   = ?,
                    sm_tk    = ?,
                    sm_tkdl  = ?,
                    kol_tk   = ?,
                    pr_zp    = '1',
                    dt_prs   = ?,
                    dt_us    = ?,
                    nm_zak   = ?,
                    dt_god   = ?
                 WHERE nm_zp = ?"
            )->execute([
                $ln['nm_sk']  ?? $skl['nm_sk'],
                $kd_im,
                $kd_st,
                $skl['kd_ps'] ?? 0,
                $nm_zpo,
                $nm_zps,
                $sm_op,
                $sm_opdl,
                $kol_op,
                $dt_dk,
                $dt_dk,
                $ln['nm_zak'] ?? 0,
                // Уценка/переоценка меняет только цену — срок годности партии
                // наследуется от исходной партии, не вводится заново (см. ln['dt_god']
                // в DokRasDialog.js QtyDialog._confirm — тоже снимок со старой партии).
                $skl['dt_god'] ?? null,
                $nm_zpp,
            ]);

            // ms_ops — сохранить исходную цену для возможного отката
            $nm_zpa = 0;

            // Закрываем строку ms_opr
            $conn->prepare(
                "UPDATE ms_opr SET
                    nm_ka   = ?,
                    nm_zak  = ?,
                    nm_zpd  = ?,
                    pr_ch   = ?,
                    nm_zpa  = ?,
                    nm_zps  = ?,
                    nm_zpp  = ?,
                    kol_op1 = 0,
                    st_dk   = '0',
                    pr_zp   = 1
                 WHERE nm_zp = ?"
            )->execute([
                $doc['nm_ka'] ?? 0,
                $doc['nm_zak'] ?? 0,
                $nm_zpd,
                $doc['pr_ch'],
                $nm_zpa,
                $nm_zps,
                $nm_zpp,
                $opr_nm_zp,
            ]);

            $processed++;
        }

        // 3. Закрыть документ
        // CURDATE() — MySQL-only, портируем как bind-параметр (см. authenticate_user_db в core.php).
        $conn->prepare(
            "UPDATE ms_dok SET st_dk='0', dt_ob=?, pr_us=? WHERE nm_zp=?"
        )->execute([date('Y-m-d'), $user_id, $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'processed' => $processed];

    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

// ═══════════════════════════════════════════════════════════════════════════
// OBRORD — обработка заказа (kd_op=4). Простейшая обработка:
// только ставит st_dk='0' строкам и шапке. Без складских операций.
// ═══════════════════════════════════════════════════════════════════════════

function process_order_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$doc['kd_op'] !== '4') { $conn->rollBack(); return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=4']; }
        if ($doc['st_dk'] !== '1') { $conn->rollBack(); return ['success' => false, 'error' => 'Document already processed']; }

        // Проверка закрытого периода — как во всех остальных process_*_doc
        // (Receiving/Expenditure/Cash/Workshop/Discount). Order был единственным
        // исключением без этой защиты (аудит 2026-07-23).
        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($arm && !empty($arm['dt_zk']) && $doc['dt_dk'] <= $arm['dt_zk']) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB'];
        }

        // Пометить строки + заполнить поля из шапки (OBRCHD)
        $stmt = $conn->prepare("
            UPDATE ms_opr SET st_dk = '0',
                nm_ka  = ?, nm_zak = ?, nm_zpd = ?, pr_ch = ?
            WHERE nm_zpd = ? AND st_dk = '1'
        ");
        $stmt->execute([
            $doc['nm_ka'] ?? 0, $doc['nm_zak'] ?? '', $nm_zpd, $doc['pr_ch'] ?? 0,
            $nm_zpd,
        ]);
        $processed = $stmt->rowCount();

        // Пометить шапку (CURDATE() — MySQL-only, портируем как bind-параметр)
        $conn->prepare("
            UPDATE ms_dok SET st_dk = '0', dt_ob = ?, pr_us = ?
            WHERE nm_zp = ?
        ")->execute([date('Y-m-d'), $user_id, $nm_zpd]);

        $conn->commit();
        return ['success' => true, 'processed' => $processed];

    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

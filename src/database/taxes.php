<?php
//==================================================================================================
// Расчёт налогов для расходных документов.
//
// Правило (см. память tax_mechanism / roadmap_widen_audience): приход (kd_op=1) —
// налог вводится вручную в ms_sum (SumsDialog/reservations_sums.php), движок его
// не считает и не трогает никогда, даже если сумма "выглядит неправильно" — так
// решили бухгалтера. Расход — движок считает автоматически, источник ставок:
// sprtg.kd_n1/2/3 (товарная группа строки) переопределяется sprchk.kd_n1/2/3
// (операция документа), слот за слотом — если у операции слот пуст (0), берётся
// ставка товарной группы.
//
// sprnl — справочник ставок С ПЕРИОДАМИ действия (см. docs/db_fields.md): один
// kd_nl может иметь несколько строк-периодов (dt_from/dt_to), старые НЕ удаляются
// при смене ставки — закрываются dt_to и добавляется новая строка. Расчёт всегда
// берёт ставку, действовавшую на dt_dk документа — так исторические документы не
// "переезжают" на новую ставку задним числом.
//
// tp_ur/nm_prd/kd_baz на sprnl описывают ПОЧЕМУ так посчиталось:
//   tp_ur   — уровень: 0=построчно (на каждой строке ms_opr), 1=по документу целиком
//   nm_prd  — порядок применения относительно других налогов документа
//   kd_baz  — база: 0=от исходной суммы, 1=от (сумма + налоги с меньшим nm_prd) — tax-on-tax
//
// calculate_document_taxes($explain=true) не пишет в БД, а возвращает шаги
// расчёта — это и есть "отчёт как посчитан налог", вызывается по требованию.
//==================================================================================================

/**
 * Найти ставку sprnl, действовавшую на дату документа.
 */
function resolve_tax_rate($conn, $kd_nl, $dt_dk) {
    if (empty($kd_nl)) return null;
    $stmt = $conn->prepare("
        SELECT * FROM sprnl
        WHERE kd_nl = ? AND dt_from <= ? AND (dt_to IS NULL OR dt_to >= ?)
        ORDER BY dt_from DESC LIMIT 1
    ");
    $stmt->execute([$kd_nl, $dt_dk, $dt_dk]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Налоговые коды строки: sprchk (операция) переопределяет sprtg (товарная
 * группа строки), слот за слотом (kd_n1/kd_n2/kd_n3).
 */
function resolve_line_tax_codes($conn, $kd_tg, $chkTax) {
    $itemTax = ['kd_n1' => 0, 'kd_n2' => 0, 'kd_n3' => 0];
    if (!empty($kd_tg)) {
        $stmt = $conn->prepare("SELECT kd_n1, kd_n2, kd_n3 FROM sprtg WHERE kd_tg = ?");
        $stmt->execute([$kd_tg]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $itemTax = $row;
    }
    $codes = [];
    foreach (['kd_n1', 'kd_n2', 'kd_n3'] as $slot) {
        $code = !empty($chkTax[$slot]) ? (int)$chkTax[$slot] : (int)($itemTax[$slot] ?? 0);
        if ($code > 0) $codes[] = $code;
    }
    return array_values(array_unique($codes));
}

/**
 * Слоты налога операции продажи по умолчанию (sprarm.kd_pos → sprchk), для
 * превью налога в POS ДО того, как появился документ (нечего ещё читать
 * ms_dok.pr_ch — используется тот же код, что pos_sell_items() потом
 * реально проставит в pr_ch, см. Tools → System Settings).
 */
function resolve_pos_chk_tax($conn) {
    $chkTax = ['kd_n1' => 0, 'kd_n2' => 0, 'kd_n3' => 0];
    $arm = $conn->query("SELECT kd_pos FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($arm && !empty($arm['kd_pos'])) {
        $stmt = $conn->prepare("SELECT kd_n1, kd_n2, kd_n3 FROM sprchk WHERE pr_ch = ?");
        $stmt->execute([$arm['kd_pos']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $chkTax = $row;
    }
    return $chkTax;
}

/**
 * Ядро расчёта — общее для документа целиком (calculate_document_taxes) и для
 * произвольного набора строк (pos_period_register: посчитать налог отдельно
 * для каждого чека, хотя в ms_sum он лежит уже слитым по документу за день).
 *
 * @param array $lines  [{key, kd_tg, amount}, ...] — key должен быть уникален
 *                       в пределах вызова (используется для per_line_tax)
 * @param array $chkTax  ['kd_n1'=>, 'kd_n2'=>, 'kd_n3'=>] — слоты операции
 *                        (переопределяют sprtg строки); пусто = только sprtg
 */
function calculate_lines_tax($conn, $lines, $dt_dk, $chkTax = ['kd_n1' => 0, 'kd_n2' => 0, 'kd_n3' => 0]) {
    if (!$lines) return ['steps' => [], 'total_tax' => 0, 'per_line_tax' => [], 'per_code' => []];

    $lineCodes  = []; // key => [kd_nl, ...]
    $lineAmount = []; // key => сумма строки
    $allCodes   = [];
    foreach ($lines as $ln) {
        $codes = resolve_line_tax_codes($conn, $ln['kd_tg'], $chkTax);
        $lineCodes[$ln['key']]  = $codes;
        $lineAmount[$ln['key']] = (float)$ln['amount'];
        foreach ($codes as $c) $allCodes[$c] = true;
    }
    $allCodes = array_keys($allCodes);
    if (!$allCodes) return ['steps' => [], 'total_tax' => 0, 'per_line_tax' => [], 'per_code' => []];

    // Ставки на дату документа, по порядку применения (nm_prd)
    $rates = [];
    foreach ($allCodes as $code) {
        $r = resolve_tax_rate($conn, $code, $dt_dk);
        if ($r) $rates[$code] = $r;
    }
    uasort($rates, fn($a, $b) => ((int)($a['nm_prd'] ?? 0)) <=> ((int)($b['nm_prd'] ?? 0)));

    $docNet    = array_sum($lineAmount);
    $docExtra  = 0;                                   // накопленный налог для tax-on-tax по документу/набору
    $lineExtra = array_fill_keys(array_keys($lineAmount), 0); // то же самое, но по каждой строке

    $steps        = [];
    $results      = []; // kd_nl => ['amount'=>, 'kd_sm'=>, 'name'=>]
    $perLineTax   = array_fill_keys(array_keys($lineAmount), 0);

    foreach ($rates as $code => $rate) {
        $pct        = (float)$rate['pr_nl'];
        $isPerDoc   = ((int)($rate['tp_ur']  ?? 0)) === 1;
        $cumulative = ((int)($rate['kd_baz'] ?? 0)) === 1;

        if ($isPerDoc) {
            $base = $docNet + ($cumulative ? $docExtra : 0);
            $amt  = round($base * $pct / 100, 2);
            $docExtra += $amt;
            $steps[] = [
                'kd_nl' => $code, 'name' => $rate['im_nl'], 'level' => 'document',
                'base' => round($base, 2), 'rate' => $pct, 'amount' => $amt,
            ];
        } else {
            $amt = 0; $baseTotal = 0;
            foreach ($lineCodes as $key => $codes) {
                if (!in_array($code, $codes, true)) continue;
                $base = $lineAmount[$key] + ($cumulative ? $lineExtra[$key] : 0);
                $t = round($base * $pct / 100, 2);
                $lineExtra[$key] += $t;
                $perLineTax[$key] += $t;
                $amt += $t;
                $baseTotal += $base;
            }
            $docExtra += $amt; // последующий per-document tax-on-tax видит и построчные налоги тоже
            $steps[] = [
                'kd_nl' => $code, 'name' => $rate['im_nl'], 'level' => 'line',
                'base' => round($baseTotal, 2), 'rate' => $pct, 'amount' => $amt,
            ];
        }
        $results[$code] = ['amount' => $amt, 'kd_sm' => $rate['kd_sm'] ?? null, 'name' => $rate['im_nl']];
    }

    return [
        'steps'        => $steps,
        'total_tax'    => round(array_sum(array_column($results, 'amount')), 2),
        'per_line_tax' => $perLineTax,
        'per_code'     => $results,
    ];
}

/**
 * Общая часть для calculate_document_taxes()/preview_document_taxes() —
 * найти документ, его слоты налогов (sprchk по pr_ch) и посчитать налог по
 * уже отобранному вызывающим набору строк ($rows: nm_zp, kd_tg, kol_op,
 * sm_op). Сам список строк выбирается по-разному: проведённые (st_dk='0')
 * для окончательного/explain-расчёта, непроведённые (st_dk='1') — для
 * превью во время сборки документа, см. вызовы ниже.
 */
function _resolve_document_tax($conn, $doc, array $rows) {
    $dt_dk = $doc['dt_dk'];

    // Операция → её слоты налогов (переопределяют товарную группу строки)
    $chkTax = ['kd_n1' => 0, 'kd_n2' => 0, 'kd_n3' => 0];
    if (!empty($doc['pr_ch'])) {
        $stmt = $conn->prepare("SELECT kd_n1, kd_n2, kd_n3 FROM sprchk WHERE pr_ch = ?");
        $stmt->execute([$doc['pr_ch']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $chkTax = $row;
    }

    if (!$rows) return ['calc' => null, 'lines' => [], 'subtotal' => 0, 'chkTax' => $chkTax, 'dt_dk' => $dt_dk];

    $lines = array_map(fn($ln) => [
        'key' => $ln['nm_zp'], 'kd_tg' => $ln['kd_tg'],
        'amount' => (float)$ln['kol_op'] * (float)$ln['sm_op'],
    ], $rows);

    $calc = calculate_lines_tax($conn, $lines, $dt_dk, $chkTax);
    $subtotal = round(array_sum(array_column($lines, 'amount')), 2);

    return ['calc' => $calc, 'lines' => $lines, 'subtotal' => $subtotal, 'chkTax' => $chkTax, 'dt_dk' => $dt_dk];
}

/**
 * Посчитать налоги документа по ПРОВЕДЁННЫМ строкам (st_dk='0') — источник
 * истины после process_expenditure_doc().
 *
 * @param bool $explain  true — только вернуть шаги расчёта, ничего не писать
 *                        (отчёт "как посчитан налог" по готовому документу);
 *                        false — посчитать и записать в ms_sum (pr_sum=1),
 *                        заменив предыдущий авто-расчёт по тем же кодам
 *                        (идемпотентно).
 */
function calculate_document_taxes($conn, $nm_zpd, $explain = false) {
    $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
    $doc->execute([$nm_zpd]);
    $doc = $doc->fetch(PDO::FETCH_ASSOC);
    if (!$doc) return ['success' => false, 'error' => 'Document not found'];

    if ((string)$doc['kd_op'] === '1') {
        return ['success' => false, 'error' => 'Receiving documents: tax is entered manually, not calculated'];
    }

    $stmt = $conn->prepare("SELECT nm_zp, kd_tg, kol_op, sm_op FROM ms_opr WHERE nm_zpd = ? AND st_dk = '0'");
    $stmt->execute([$nm_zpd]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $r = _resolve_document_tax($conn, $doc, $rows);
    if (!$r['calc']) return ['success' => true, 'steps' => [], 'total_tax' => 0, 'subtotal' => 0, 'total' => 0];
    $calc = $r['calc'];

    if (!$explain && $calc['per_code']) {
        $codes = array_keys($calc['per_code']);
        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $conn->prepare("DELETE FROM ms_sum WHERE nm_zpd = ? AND pr_sum = 1 AND kd_n1 IN ($placeholders)")
             ->execute(array_merge([$nm_zpd], $codes));

        foreach ($calc['per_code'] as $code => $rr) {
            if (abs($rr['amount']) < 0.005) continue;
            $conn->prepare("
                INSERT INTO ms_sum (nm_zpd, dt_dk, kd_op, pr_sum, kd_sm, sm_op, kd_n1, text)
                VALUES (?, ?, ?, 1, ?, ?, ?, ?)
            ")->execute([$nm_zpd, $r['dt_dk'], $doc['kd_op'], $rr['kd_sm'], $rr['amount'], $code, $rr['name']]);
        }
    }

    return [
        'success' => true, 'steps' => $calc['steps'], 'total_tax' => $calc['total_tax'],
        'subtotal' => $r['subtotal'], 'total' => round($r['subtotal'] + $calc['total_tax'], 2),
    ];
}

/**
 * Превью налога ВО ВРЕМЯ СБОРКИ документа (строки ещё непроведённые,
 * st_dk='1') — ничего не пишет в БД, тем же движком (calculate_lines_tax),
 * что и итоговый расчёт при проведении. Используется live-панелью итогов в
 * DokRasDialog (см. explain_document_taxes для уже проведённых документов —
 * это разные случаи, не дублирование: там строки в другом состоянии).
 */
function preview_document_taxes($conn, $nm_zpd) {
    $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
    $doc->execute([$nm_zpd]);
    $doc = $doc->fetch(PDO::FETCH_ASSOC);
    if (!$doc) return ['success' => false, 'error' => 'Document not found'];

    if ((string)$doc['kd_op'] === '1') {
        return ['success' => false, 'error' => 'Receiving documents: tax is entered manually, not calculated'];
    }

    $stmt = $conn->prepare("
        SELECT nm_zp, kd_tg, kol_op, sm_op FROM ms_opr
        WHERE nm_zpd = ? AND st_dk = '1' AND (pr_dl IS NULL OR pr_dl != '1')
    ");
    $stmt->execute([$nm_zpd]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $r = _resolve_document_tax($conn, $doc, $rows);
    if (!$r['calc']) return ['success' => true, 'steps' => [], 'total_tax' => 0, 'subtotal' => 0, 'total' => 0];

    return [
        'success' => true, 'steps' => $r['calc']['steps'], 'total_tax' => $r['calc']['total_tax'],
        'subtotal' => $r['subtotal'], 'total' => round($r['subtotal'] + $r['calc']['total_tax'], 2),
    ];
}

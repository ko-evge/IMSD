<?php
//==================================================================================================
// Calculate: cost distribution (sm_op/sm_op1)
// Split from database.php for size (see database.php for the loader)
//==================================================================================================
//
// Calculate — пересчёт цен прихода (FmOpSum.pas)
//
// БИЗНЕС-ЛОГИКА:
//
// При приёмке товара от поставщика возникают две цены:
//   sm_op  (Cost)  — фактическая стоимость для учёта на складе
//   sm_op1 (Price) — цена поставщика из счёта/инвойса
// Аналогично в валюте: sm_opdl / sm_op1dl.
//
// Разница между Cost и Price возникает из-за дополнительных расходов:
//   доставка, таможня, страховка, брокерские услуги и т.д.
// Эти расходы записываются в ms_sum (pr_sum=0, тип "Services").
//
// Calculate распределяет расходы пропорционально стоимости каждой позиции:
//   коэффициент = сумма_расходов / сумма_товаров
//   новая_цена  = исходная_цена + исходная_цена × коэффициент
// Остаток от округления добавляется к самой дорогой позиции, чтобы
// сумма строк точно совпала с расходами + товары.
//
// ms_ops хранит "исходную" цену товара (sm_pr) до распределения расходов.
// Это нужно для повторного пересчёта: если расходы изменились, Calculate
// берёт цену из ms_ops, а не из уже модифицированной sm_op.
//
// Пример:
//   Товар A: 100 шт × $10 = $1000
//   Товар B:  50 шт × $20 = $1000
//   Итого товаров: $2000
//   Доставка (Services): $200
//   Коэффициент: 200/2000 = 0.1
//   Товар A: $10 + $10×0.1 = $11.00
//   Товар B: $20 + $20×0.1 = $22.00
//==================================================================================================

/**
 * 1. Cost = Price — синхронизация: если одна пустая, копирует из другой.
 */
function calc_sync($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $stmt = $conn->prepare("SELECT nm_zpd FROM ms_dok WHERE nm_zp = ?");
    $stmt->execute([$nm_zp]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    $nm_zpd = $doc ? (int)$doc['nm_zpd'] : $nm_zp;

    // IF() — MySQL-only, CASE WHEN — портируемый эквивалент (работает и на SQLite).
    $conn->prepare("
        UPDATE ms_opr SET
            sm_op  = CASE WHEN sm_op  = 0 AND sm_op1   != 0 THEN sm_op1   ELSE sm_op  END,
            sm_op1 = CASE WHEN sm_op1 = 0 AND sm_op    != 0 THEN sm_op    ELSE sm_op1 END,
            sm_opdl  = CASE WHEN sm_opdl  = 0 AND sm_op1dl != 0 THEN sm_op1dl ELSE sm_opdl  END,
            sm_op1dl = CASE WHEN sm_op1dl = 0 AND sm_opdl  != 0 THEN sm_opdl  ELSE sm_op1dl END
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
    ")->execute([$nm_zp]);

    return ['success' => true, 'message' => 'Prices synchronized'];
}

/**
 * 2. Convert from $ — sm_op = sm_opdl × rate, sm_op1 = sm_op1dl × rate.
 */
function calc_from_dollar($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    $rate  = (float)($input['rate'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    if ($rate <= 0) return ['success' => false, 'error' => 'Rate must be > 0'];

    $conn->prepare("
        UPDATE ms_opr SET
            sm_op  = ROUND(sm_opdl  * ?, 5),
            sm_op1 = ROUND(sm_op1dl * ?, 5)
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
          AND (sm_opdl > 0 OR sm_op1dl > 0)
    ")->execute([$rate, $rate, $nm_zp]);

    return ['success' => true, 'message' => "Converted from $ at rate $rate"];
}

/**
 * 3. Convert to $ — sm_opdl = sm_op / rate, sm_op1dl = sm_op1 / rate.
 */
function calc_to_dollar($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    $rate  = (float)($input['rate'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    if ($rate <= 0) return ['success' => false, 'error' => 'Rate must be > 0'];

    $conn->prepare("
        UPDATE ms_opr SET
            sm_opdl  = ROUND(sm_op  / ?, 5),
            sm_op1dl = ROUND(sm_op1 / ?, 5)
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
          AND (sm_op > 0 OR sm_op1 > 0)
    ")->execute([$rate, $rate, $nm_zp]);

    return ['success' => true, 'message' => "Converted to $ at rate $rate"];
}

/**
 * 4/5. Add expenses — распределение Services (ms_sum, pr_sum=0) в цены.
 *
 * tip=0: Cost(sm_op) И Price(sm_op1)
 * tip=1: только Cost(sm_op)
 *
 * Алгоритм (из FmOpr.pas RASZATD):
 *   1. Собрать сумму расходов из ms_sum (pr_sum=0)
 *   2. Собрать сумму товаров = Σ(original_price × qty) из ms_ops
 *   3. Коэффициент = расходы / сумма_товаров
 *   4. Новая цена = original_price + original_price × коэффициент
 *   5. Остаток округления добавить к самой дорогой позиции
 *   6. Пометить Services как использованные (pr_pr=1)
 */
function calc_add_expenses($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    $tip   = (int)($input['tip'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    // Получаем документ
    $doc = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
    $doc->execute([$nm_zp]);
    $dok = $doc->fetch(PDO::FETCH_ASSOC);
    if (!$dok) return ['success' => false, 'error' => 'Document not found'];

    // 1. Сумма расходов (Services: pr_sum=0)
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(sm_op), 0) AS sum_exp, COALESCE(SUM(sm_opdl), 0) AS sum_expdl
        FROM ms_sum
        WHERE nm_zpd = ? AND pr_sum = 0 AND (pr_pr IS NULL OR pr_pr != 1)
    ");
    $stmt->execute([$nm_zp]);
    $exp = $stmt->fetch(PDO::FETCH_ASSOC);
    $sumzt  = (float)$exp['sum_exp'];
    $sumztd = (float)$exp['sum_expdl'];

    if ($sumzt == 0 && $sumztd == 0) {
        return ['success' => false, 'error' => 'No expenses (Services) defined'];
    }

    // 2. Строки операций (+)
    $stmt = $conn->prepare("
        SELECT o.nm_zp, o.kol_op, o.sm_op, o.sm_op1, o.sm_opdl, o.sm_op1dl,
               COALESCE(p.sm_pr, 0) AS orig_price, COALESCE(p.sm_prdl, 0) AS orig_pricedl
        FROM ms_opr o
        LEFT JOIN ms_ops p ON p.nm_zp = o.nm_zpo
        WHERE o.nm_zpd = ? AND o.pr_op = '+' AND o.st_dk = '1'
        ORDER BY o.nm_zp
    ");
    $stmt->execute([$nm_zp]);
    $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($lines)) {
        return ['success' => false, 'error' => 'No active lines found'];
    }

    // Если ms_ops ещё не заполнен, используем sm_op1 как исходную цену
    foreach ($lines as &$line) {
        if ($line['orig_price'] == 0 && $line['sm_op1'] > 0) {
            $line['orig_price'] = (float)$line['sm_op1'];
        }
        if ($line['orig_pricedl'] == 0 && $line['sm_op1dl'] > 0) {
            $line['orig_pricedl'] = (float)$line['sm_op1dl'];
        }
    }
    unset($line);

    // Работаем в той валюте, где есть и расходы и товары
    $use_local = ($sumzt != 0);
    $use_dl    = ($sumztd != 0);

    // 3. Сумма товаров (original_price × kol_op)
    $sumzk  = 0;
    $sumzkd = 0;
    foreach ($lines as $line) {
        $sumzk  += $line['orig_price']   * (float)$line['kol_op'];
        $sumzkd += $line['orig_pricedl'] * (float)$line['kol_op'];
    }

    if ($use_local && $sumzk == 0) {
        return ['success' => false, 'error' => 'Total goods value is zero (local currency)'];
    }
    if ($use_dl && !$use_local && $sumzkd == 0) {
        return ['success' => false, 'error' => 'Total goods value is zero (dollar)'];
    }

    $upd = $conn->prepare("UPDATE ms_opr SET sm_op = ?, sm_op1 = ?, sm_opdl = ?, sm_op1dl = ? WHERE nm_zp = ?");

    // ── Локальная валюта ──
    if ($use_local && $sumzk != 0) {
        $zat = round($sumzt / $sumzk, 5);
        $sumpr = 0;
        $maxPrice = 0;
        $maxNmZp = 0;
        $updates = [];

        foreach ($lines as $line) {
            $kolp = round((float)$line['kol_op'], 4);
            $smnc = $line['orig_price'] * $zat;
            $smpr = round($line['orig_price'] + $smnc, 2);
            $sumpr += $smpr * $kolp;

            if ($smpr > $maxPrice) {
                $maxPrice = $smpr;
                $maxNmZp  = $line['nm_zp'];
            }

            $newOp  = $smpr;
            $newOp1 = ($tip == 0) ? $smpr : (float)$line['sm_op1'];
            $updates[$line['nm_zp']] = [
                'sm_op' => $newOp, 'sm_op1' => $newOp1,
                'sm_opdl' => (float)$line['sm_opdl'], 'sm_op1dl' => (float)$line['sm_op1dl'],
            ];
        }

        // Остаток округления → самая дорогая позиция
        $remainder = ($sumzt + $sumzk) - $sumpr;
        if (abs($remainder) > 0.001 && $maxNmZp && isset($updates[$maxNmZp])) {
            $maxLine = null;
            foreach ($lines as $l) { if ($l['nm_zp'] == $maxNmZp) { $maxLine = $l; break; } }
            if ($maxLine) {
                $kolp = round((float)$maxLine['kol_op'], 4);
                if ($kolp > 0) {
                    $adj = $remainder / $kolp;
                    $updates[$maxNmZp]['sm_op'] = round($updates[$maxNmZp]['sm_op'] + $adj, 2);
                    if ($tip == 0) $updates[$maxNmZp]['sm_op1'] = $updates[$maxNmZp]['sm_op'];
                }
            }
        }

        foreach ($updates as $nmzp => $u) {
            $upd->execute([$u['sm_op'], $u['sm_op1'], $u['sm_opdl'], $u['sm_op1dl'], $nmzp]);
        }
    }

    // ── Долларовая валюта ──
    if ($use_dl && $sumzkd != 0) {
        $zat = round($sumztd / $sumzkd, 5);
        $sumpr = 0;
        $maxPrice = 0;
        $maxNmZp = 0;
        $updates = [];

        foreach ($lines as $line) {
            $kolp = round((float)$line['kol_op'], 4);
            $smnc = $line['orig_pricedl'] * $zat;
            $smpr = round($line['orig_pricedl'] + $smnc, 2);
            $sumpr += $smpr * $kolp;

            if ($smpr > $maxPrice) {
                $maxPrice = $smpr;
                $maxNmZp  = $line['nm_zp'];
            }

            $newOpdl  = $smpr;
            $newOp1dl = ($tip == 0) ? $smpr : (float)$line['sm_op1dl'];
            $updates[$line['nm_zp']] = [
                'sm_opdl' => $newOpdl, 'sm_op1dl' => $newOp1dl,
            ];
        }

        $remainder = ($sumztd + $sumzkd) - $sumpr;
        if (abs($remainder) > 0.001 && $maxNmZp && isset($updates[$maxNmZp])) {
            $maxLine = null;
            foreach ($lines as $l) { if ($l['nm_zp'] == $maxNmZp) { $maxLine = $l; break; } }
            if ($maxLine) {
                $kolp = round((float)$maxLine['kol_op'], 4);
                if ($kolp > 0) {
                    $adj = $remainder / $kolp;
                    $updates[$maxNmZp]['sm_opdl'] = round($updates[$maxNmZp]['sm_opdl'] + $adj, 2);
                    if ($tip == 0) $updates[$maxNmZp]['sm_op1dl'] = $updates[$maxNmZp]['sm_opdl'];
                }
            }
        }

        $updDl = $conn->prepare("UPDATE ms_opr SET sm_opdl = ?, sm_op1dl = ? WHERE nm_zp = ?");
        foreach ($updates as $nmzp => $u) {
            $updDl->execute([$u['sm_opdl'], $u['sm_op1dl'], $nmzp]);
        }
    }

    // Пометить Services как использованные
    $conn->prepare("
        UPDATE ms_sum SET pr_pr = 1
        WHERE nm_zpd = ? AND pr_sum = 0 AND (pr_pr IS NULL OR pr_pr != 1)
    ")->execute([$nm_zp]);

    return ['success' => true, 'message' => 'Expenses distributed into prices'];
}

/**
 * 6. Margin/Discount — Cost = Price + Price × (percent / 100).
 */
function calc_margin($conn, $input) {
    $nm_zp   = (int)($input['nm_zp'] ?? 0);
    $percent = (float)($input['percent'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];
    if ($percent == 0) return ['success' => false, 'error' => 'Discount % required'];

    $conn->prepare("
        UPDATE ms_opr SET
            sm_op   = sm_op1   + ROUND(sm_op1   * (? / 100), 2),
            sm_opdl = sm_op1dl + ROUND(sm_op1dl * (? / 100), 2)
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
    ")->execute([$percent, $percent, $nm_zp]);

    return ['success' => true, 'message' => "Margin/discount $percent% applied"];
}

/**
 * 7/8. Round prices.
 * field='dl' → sm_opdl, field='op' → sm_op.
 */
function calc_round($conn, $input) {
    $nm_zp    = (int)($input['nm_zp'] ?? 0);
    $field    = ($input['field'] ?? 'op');
    $decimals = (int)($input['decimals'] ?? 2);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $col = ($field === 'dl') ? 'sm_opdl' : 'sm_op';
    $conn->prepare("
        UPDATE ms_opr SET $col = ROUND($col, ?)
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
    ")->execute([$decimals, $nm_zp]);

    return ['success' => true, 'message' => "Prices rounded to $decimals decimals"];
}

/**
 * 9. Clear all prices.
 */
function calc_clear($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $conn->prepare("
        UPDATE ms_opr SET sm_op = 0, sm_op1 = 0, sm_opdl = 0, sm_op1dl = 0
        WHERE nm_zpd = ? AND pr_op = '+' AND st_dk = '1'
    ")->execute([$nm_zp]);

    return ['success' => true, 'message' => 'All prices cleared'];
}


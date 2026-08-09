<?php
/**
 * report_ledger_direction_helper.php — направление движения строки ms_opr
 * (In/Out) для company_turnover.php и client_turnover.php (общий движок,
 * см. докблок обоих файлов).
 *
 * kd_op=1/2/5 — по pr_op ('+' → In, '-' → Out).
 * kd_op=3 (касса) — своя пара полей, НЕ pr_op (см. докблок DokKasDialog.js):
 * sm_op = DEBIT (деньги уходят) → Out, sm_op1 = CREDIT (деньги приходят)
 * → In. У денег нет количества (qty), только сумма.
 */
declare(strict_types=1);

function ctDirection(array $line): array {
    $base = ['in_qty' => 0.0, 'in_price' => 0.0, 'in_sum' => 0.0, 'out_qty' => 0.0, 'out_price' => 0.0, 'out_sum' => 0.0];
    if ($line['kd_op'] === '3') {
        return array_merge($base, ['in_sum' => (float)($line['sm_op1'] ?? 0), 'out_sum' => (float)($line['sm_op'] ?? 0)]);
    }
    $qty = (float)$line['kol_op'];
    $price = (float)$line['sm_op'];
    $amount = $qty * $price;
    if ($line['pr_op'] === '+') return array_merge($base, ['in_qty' => $qty, 'in_price' => $price, 'in_sum' => $amount]);
    if ($line['pr_op'] === '-') return array_merge($base, ['out_qty' => $qty, 'out_price' => $price, 'out_sum' => $amount]);
    return $base;
}

<?php
/**
 * Bank Operation — кассовый/банковский документ (kd_op=3).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd = (int)($_REQUEST['nm_zpd'] ?? 0);
if (!$nm_zpd) report_fail(400, 'nm_zpd required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.kd_dk, d.dt_dk, d.nm_zak, d.text,
           COALESCE(ps.im_ps, '') AS customer,
           COALESCE(ka.im_ka, '') AS cash_bank
    FROM ms_dok d
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN sprka ka ON ka.nm_ka = d.nm_ka
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

// Те же поля/JOIN'ы, что и в форме (get_kas_lines(), database/core.php) —
// печатная форма обязана показывать ту же структуру, что и таблица на экране.
$stmt = $conn->prepare("
    SELECT
        o.textp,
        o.sm_op,
        o.sm_op1,
        o.kd_dkk,
        o.dt_dkk,
        o.nm_zak,
        COALESCE(ka.im_ka, '')  AS nm_ka_name,
        COALESCE(kap.im_ka, '') AS nm_kap_name,
        COALESCE(kl.im_kl, '')  AS nm_kl,
        COALESCE(ps.im_ps, '')  AS ps_name,
        COALESCE(opk.im_op, '') AS nm_opk
    FROM ms_opr o
        LEFT JOIN sprka ka   ON o.nm_ka  = ka.nm_ka
        LEFT JOIN sprka kap  ON o.nm_kap = kap.nm_ka
        LEFT JOIN sprkl kl   ON o.kd_kl  = kl.kd_kl
        LEFT JOIN sprps ps   ON o.kd_ps  = ps.kd_ps
        LEFT JOIN spropk opk ON o.kd_opk = opk.kd_opk
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* статичны на весь рендер, а onStartPage авто-повторяет colheads БЕЗ
// vars — подставляем перевод строковой заменой до компиляции шаблона.
$template = file_get_contents(__DIR__ . '/bank_operation.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Bank Operation'), 'UTF-8'),
    '{$tr_docnum}'  => tr($L, 'Document #'),
    '{$tr_date}'    => tr($L, 'Date'),
    '{$tr_company}' => tr($L, 'Company'),
    '{$tr_ordernum}'=> tr($L, 'Order #'),
    '{$tr_cashbank}'=> tr($L, 'Cash/Bank'),
    '{$tr_comment}' => tr($L, 'Comment'),
    '{$tr_num}'     => tr($L, '#'),
    '{$tr_operation}' => tr($L, 'Operation'),
    '{$tr_out}'     => mb_strtoupper(tr($L, 'Out'), 'UTF-8'),
    '{$tr_in}'      => mb_strtoupper(tr($L, 'In'), 'UTF-8'),
    '{$tr_acctfrom}'=> tr($L, 'Account FROM'),
    '{$tr_acctto}'  => tr($L, 'Account TO'),
    '{$tr_total}'   => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Bank Operation ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'cash_bank' => $doc['cash_bank'],
    'order_num' => $doc['nm_zak'] ?? '', 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $i => $line) {
    $gen->rowNumber++;
    // Зебра keyed по записи (не по под-строке) — data и её noteline красятся
    // одинаково, чередование идёт от строки к строке документа, а не от
    // визуальной строки таблицы.
    $rowbg = $i % 2 === 1 ? 'background-color:#f7f7f7;' : '';
    $gen->print('data', [
        'rowbg'     => $rowbg,
        'operation' => $line['nm_opk'] ?: '',
        'debit'     => (float)$line['sm_op'],
        'credit'    => (float)$line['sm_op1'],
        'acct_from' => $line['nm_ka_name'] ?: '',
        'acct_to'   => $line['nm_kap_name'] ?: '',
        'company'   => $line['ps_name'] ?: '',
    ]);

    // Вторая строка — редко заполненные детали (person/связанный документ/
    // заказ/примечание), одной строкой через пробел, без колонок и без
    // заголовка, начинается на уровне Account FROM (деньги — OUT/IN — должны
    // оставаться визуально "чистыми", без текста под ними). В большинстве
    // случаев всех пяти полей нет — строка не печатается вовсе, а не
    // остаётся пустой рамкой.
    $refDate = $line['dt_dkk'] ? substr((string)$line['dt_dkk'], 0, 10) : '';
    $note = trim(implode(' ', array_filter([
        $line['nm_kl'] ?: '',
        $line['kd_dkk'] ?: '',
        $refDate,
        $line['nm_zak'] ?: '',
        $line['textp'] ?: '',
    ], fn($v) => $v !== '')));
    if ($note !== '') {
        $gen->print('noteline', ['rowbg' => $rowbg, 'note' => $note]);
    }
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';

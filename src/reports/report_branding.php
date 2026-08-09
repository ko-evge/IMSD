<?php
/**
 * report_branding.php — реквизиты компании для всех отчётов (логотип + адрес/телефон).
 *
 * Картинки в корне проекта:
 *   logo.png         — логотип компании (48×48, PNG, прозрачный фон)
 *   company_name.png — название компании (PNG, прозрачный фон)
 *
 * Текстовые реквизиты — из sprarm (справочник глобальных параметров, ровно 1 строка):
 *   im_m — название компании, ad_m — адрес, in_m — почтовый индекс, tl_m — телефон.
 *
 * Использование в PHP-скрипте отчёта:
 *   require_once __DIR__ . '/../services/DBConnection.php'; // $conn должен существовать раньше
 *   require_once __DIR__ . '/../report_branding.php';
 *   $branding = get_report_branding($conn);
 *   // передать в шаблон: {$logo}, {$company_name}, {$company_address}, {$company_phone}
 *
 * Использование в PForm2-шаблоне:
 *   {$logo}             — вставляет <img> с логотипом
 *   {$company_name}      — вставляет <img> с названием компании (картинка)
 *   {$company_address}  — адрес + индекс, текстом (может отсутствовать в старых шаблонах)
 *   {$company_phone}     — телефон, текстом
 *
 * $conn необязателен: если не передан, company_address/company_phone будут пустыми
 * (не ломает шаблоны, которые их не используют).
 */

function get_report_branding($conn = null, int $logoHeight = 48, int $nameHeight = 28): array {
    $root = realpath(__DIR__ . '/../');
    $result = [
        'logo'             => '',
        'company_name'     => '',
        'company_address'  => '',
        'company_phone'    => '',
    ];

    $logoFile = $root . '/logo.png';
    if (file_exists($logoFile)) {
        $b64 = base64_encode(file_get_contents($logoFile));
        $result['logo'] = '<img src="data:image/png;base64,' . $b64
            . '" style="height:' . $logoHeight . 'px" alt="Logo">';
    }

    $nameFile = $root . '/company_name.png';
    if (file_exists($nameFile)) {
        $b64 = base64_encode(file_get_contents($nameFile));
        $result['company_name'] = '<img src="data:image/png;base64,' . $b64
            . '" style="height:' . $nameHeight . 'px" alt="Company">';
    }

    if ($conn) {
        $row = $conn->query("SELECT ad_m, in_m, tl_m FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $result['company_address'] = trim(($row['ad_m'] ?? '') . ' ' . ($row['in_m'] ?? ''));
            $result['company_phone']   = trim($row['tl_m'] ?? '');
        }
    }

    return $result;
}

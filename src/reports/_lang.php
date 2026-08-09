<?php
/**
 * _lang.php — helper для перевода подписей в PForm2-отчётах.
 * Аналог trs() из i18n.js, но на PHP-снэпшоте (reports/lang/*.php),
 * не на sprtr напрямую — движок PForm2 не должен зависеть от БД.
 *
 * Использование в отчётном .php (после _auth_guard.php, $auth уже есть):
 *   require __DIR__ . '/../_lang.php';
 *   $L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
 *   $data['tr_item'] = tr($L, 'Item');
 */
declare(strict_types=1);

const REPORT_LANG_MAP = [1 => null, 2 => 'ru', 3 => 'fr'];

function load_report_lang(?int $kdLg): array
{
    $code = REPORT_LANG_MAP[$kdLg] ?? null;
    if ($code === null) {
        return [];
    }
    $path = __DIR__ . "/lang/$code.php";
    return is_file($path) ? require $path : [];
}

function load_report_lang_for_user(PDO $conn, ?int $userId): array
{
    if (!$userId) {
        return [];
    }
    $stmt = $conn->prepare('SELECT kd_lg FROM sprus WHERE kd_p = ?');
    $stmt->execute([$userId]);
    $kdLg = $stmt->fetchColumn();
    return load_report_lang($kdLg !== false ? (int)$kdLg : null);
}

function tr(array $dict, string $key): string
{
    return $dict[$key] ?? $key;
}

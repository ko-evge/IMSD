<?php
/**
 * Словарь перевода интерфейса (sprtr) — читается ОДНИМ запросом целиком
 * (не постранично, как обычные справочники через get_reference_data_dynamic)
 * и кэшируется на клиенте в памяти на всю сессию (i18n.js:loadDictionary()).
 *
 * Публичное действие (см. server.php $PUBLIC_ACTIONS) — словарь нужен ДО
 * входа в систему, чтобы переводить сам экран логина.
 *
 * Не путать с sprlg — тот справочник рынков сбыта (im_sk/im_sk2 и т.п.,
 * см. память lg_market_parameter), к переводу интерфейса отношения не имеет.
 */

function get_full_dictionary($conn) {
    try {
        $stmt = $conn->query("
            SELECT im_tr, im_tr2, im_tr3
            FROM sprtr
            WHERE pr_dl IS NULL OR pr_dl != '1'
        ");
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_full_dictionary error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

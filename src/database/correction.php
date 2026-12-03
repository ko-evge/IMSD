<?php
//==================================================================================================
// Correction document (kd_op=7, pr_ch=70) — свободная правка остатка склада
// (аналог "привести базу в актуальное состояние" — найденный физически товар,
// расхождение после смены и т.п.). НЕ путать с Manufacture (pr_ch=71, BOM) —
// та же таблица ms_dok/kd_op=7, но отдельные функции, отдельная логика.
//
// Модель строки (переиспользуем суффикс "1"=после из конвенции полей):
//   kol_op  = количество ДО  (снимок остатка на момент добавления строки)
//   kol_op1 = количество ПОСЛЕ (вводит пользователь — целевое состояние)
//   sm_op   = цена ДО (снимок)
//   sm_op1  = цена ПОСЛЕ (вводит пользователь, >0 — ноль не принимаем)
//   nm_zps  = конкретная партия ms_skl, которую правим (0 = новая позиция —
//             партии на складе ещё нет, как "нашли масло на кухне")
//
// Партия выбирается явно на фронтенде (как в обычном расходе — конкретная
// строка ms_skl из списка), а не угадывается сервером: одна позиция товара
// может лежать в нескольких партиях с разными ценами одновременно — сервер
// не вправе решать, какую из них считать "той самой".
//
// Удаления позиции нет — только kol_after=0 (аналог расхода в ноль), история
// (до/после) не переписывается.
//==================================================================================================

/**
 * Текущий остаток/цена конкретной партии — снимок "до" для строки
 * корректировки. nm_zps=0 значит "новой партии ещё нет" → до=0/0.
 */
function get_stock_snapshot($conn, $nm_zps) {
    $nm_zps = (int)$nm_zps;
    if ($nm_zps <= 0) {
        return ['success' => true, 'kol_before' => 0.0, 'sm_before' => 0.0];
    }
    try {
        $stmt = $conn->prepare("SELECT kol_tk, sm_tk FROM ms_skl WHERE nm_zp = ?");
        $stmt->execute([$nm_zps]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['success' => false, 'error' => "Batch not found: $nm_zps"];
        return [
            'success' => true,
            'kol_before' => (float)$row['kol_tk'],
            'sm_before'  => (float)$row['sm_tk'],
        ];
    } catch (Exception $e) {
        error_log("get_stock_snapshot: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Добавить строку корректировки. "До" всегда берётся сервером из реальной
 * партии (nm_zps) в момент добавления (не доверяем клиенту) — пользователь
 * вводит только "после". nm_zps=0 — новая позиция (партии ещё нет).
 */
function add_correction_line($conn, $data) {
    $nm_zpd = (int)($data['nm_zpd'] ?? 0);
    $kd_dk  = trim($data['kd_dk']  ?? '');
    $dt_dk  = trim($data['dt_dk']  ?? '');
    $nm_sk  = (int)($data['nm_sk'] ?? 0);
    $kd_im  = (int)($data['kd_im'] ?? 0);
    $kd_st  = trim($data['kd_st']  ?? '');
    $ed_iz  = trim($data['ed_iz']  ?? '');
    $nm_zps = (int)($data['nm_zps'] ?? 0);
    $kol_after = (float)($data['kol_after'] ?? -1);
    $sm_after  = (float)($data['sm_after']  ?? 0);
    $pr_us     = (int)($data['user_id'] ?? 0) ?: null;
    $dt_us     = date('Y-m-d H:i:s');

    if (!$nm_zpd || !$nm_sk || !$kd_im) {
        return ['success' => false, 'error' => 'nm_zpd, nm_sk and kd_im required'];
    }
    if ($kol_after < 0) {
        return ['success' => false, 'error' => 'Quantity after is required'];
    }
    if ($sm_after <= 0) {
        return ['success' => false, 'error' => 'Price after must be greater than zero'];
    }

    try {
        $snap = get_stock_snapshot($conn, $nm_zps);
        if (!$snap['success']) return $snap;

        $pr_op = ($kol_after < $snap['kol_before']) ? '-' : '+';

        $stmt = $conn->prepare("
            INSERT INTO ms_opr
                (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, ed_iz, nm_zps,
                 kol_op, kol_op1, sm_op, sm_op1, pr_op, st_dk, pr_us, dt_us)
            VALUES
                (?, ?, '7', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '1', ?, ?)
        ");
        $stmt->execute([
            $nm_zpd, $kd_dk, $dt_dk, $nm_sk, $kd_im, $kd_st ?: null, $ed_iz ?: null, $nm_zps,
            $snap['kol_before'], $kol_after, $snap['sm_before'], $sm_after, $pr_op,
            $pr_us, $dt_us,
        ]);
        return ['success' => true, 'nm_zp' => (int)$conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_correction_line: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Изменить "после"-значения ещё непроведённой строки корректировки.
 * "До" не трогаем — снимок фиксируется один раз, при добавлении строки.
 */
function update_correction_line($conn, $data) {
    $nm_zp = (int)($data['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $kol_after = (float)($data['kol_after'] ?? -1);
    $sm_after  = (float)($data['sm_after']  ?? 0);
    if ($kol_after < 0) return ['success' => false, 'error' => 'Quantity after is required'];
    if ($sm_after <= 0) return ['success' => false, 'error' => 'Price after must be greater than zero'];

    try {
        $cur = $conn->prepare("SELECT kol_op, st_dk FROM ms_opr WHERE nm_zp = ?");
        $cur->execute([$nm_zp]);
        $row = $cur->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['success' => false, 'error' => 'Line not found'];
        if ($row['st_dk'] !== '1') return ['success' => false, 'error' => 'Line is already processed'];

        $pr_op = ($kol_after < (float)$row['kol_op']) ? '-' : '+';
        $conn->prepare("UPDATE ms_opr SET kol_op1 = ?, sm_op1 = ?, pr_op = ? WHERE nm_zp = ?")
             ->execute([$kol_after, $sm_after, $pr_op, $nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_correction_line: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * OBRKOR — провести документ корректировки (kd_op=7, pr_ch=70).
 * В отличие от Manufacture, НЕ проверяет "хватает ли" — сама суть операции:
 * прямо ЗАДАЁТ партии целевое состояние (kol_op1/sm_op1), а не считает дельту.
 * nm_zps=0 (новая позиция) → создаём новую партию, поставщик — главная фирма
 * (sprarm.kd_ps), т.к. реального поставщика нет (найденный излишек, не поставка).
 */
function process_correction_doc($conn, $nm_zpd, $user_id) {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { $conn->rollBack(); return ['success' => false, 'error' => 'Document not found']; }
        if ((string)$doc['kd_op'] !== '7' || (int)$doc['pr_ch'] !== 70) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'OPERATION TYPE ERROR: expected kd_op=7, pr_ch=70'];
        }
        if ($doc['st_dk'] !== '1') {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document is already processed (st_dk=0)'];
        }

        $arm = $conn->query("SELECT dt_zk, kd_ps FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($doc['dt_dk'] <= ($arm['dt_zk'] ?? '1900-01-01')) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'PERIOD IS CLOSED FOR JOB'];
        }
        $main_kdps = (int)($arm['kd_ps'] ?? 0);
        if ($whErr = warehouse_closed_error($conn, $doc)) {
            $conn->rollBack();
            return ['success' => false, 'error' => $whErr];
        }

        $stmt = $conn->prepare("SELECT * FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1' ORDER BY nm_zp");
        $stmt->execute([$nm_zpd]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($lines)) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'No open lines to process'];
        }

        $dt_dk = $doc['dt_dk'];
        foreach ($lines as $ln) {
            $nm_zps    = (int)$ln['nm_zps'];
            $kol_after = (float)$ln['kol_op1'];
            $sm_after  = (float)$ln['sm_op1'];

            if ($nm_zps > 0) {
                $skl = $conn->prepare("SELECT nm_zp, kol_tk, sm_tk FROM ms_skl WHERE nm_zp = ?" . sql_for_update($conn));
                $skl->execute([$nm_zps]);
                $cur = $skl->fetch(PDO::FETCH_ASSOC);
                if (!$cur) {
                    $conn->rollBack();
                    return ['success' => false, 'error' => "PROCESSING STOPPED. Batch $nm_zps not found."];
                }
                // Снимок «до» взят при добавлении строки, а с тех пор партию могли продать. Откат считает
                // дельту (после − до) от значений строки, поэтому перед проведением обновляем «до» по
                // партии под блокировкой — иначе откат вернул бы лишние штуки (аудит A1-06).
                $kol_now = round((float)$cur['kol_tk'], 4);
                $conn->prepare("UPDATE ms_opr SET kol_op = ?, sm_op = ?, pr_op = ? WHERE nm_zp = ?")
                     ->execute([$kol_now, (float)$cur['sm_tk'], ($kol_after < $kol_now) ? '-' : '+', $ln['nm_zp']]);
                $new_pr_zp = ($kol_after < 0.0001) ? '0' : '1';
                $conn->prepare("
                    UPDATE ms_skl SET kol_tk = ?, sm_tk = ?, pr_zp = ?, dt_us = ?
                    WHERE nm_zp = ?
                ")->execute([$kol_after, $sm_after, $new_pr_zp, $dt_dk, $nm_zps]);
                $new_skl_nm_zp = $nm_zps;
            } else {
                $conn->prepare("
                    INSERT INTO ms_skl
                        (nm_sk, kd_im, kd_st, ed_iz, kd_ps, kol_tk, sm_tk, pr_zp,
                         dt_prs, dt_us, nm_zps, nm_zpr)
                    VALUES (?, ?, ?, ?, ?, ?, ?, '1', ?, ?, ?, ?)
                ")->execute([
                    $ln['nm_sk'], $ln['kd_im'], $ln['kd_st'], $ln['ed_iz'], $main_kdps,
                    $kol_after, $sm_after, $dt_dk, $dt_dk, $ln['nm_zp'], $ln['nm_zp'],
                ]);
                $new_skl_nm_zp = (int)$conn->lastInsertId();
                // Запомнить партию в строке — нужно для отката (см. rollback.php).
                $conn->prepare("UPDATE ms_opr SET nm_zps = ? WHERE nm_zp = ?")
                     ->execute([$new_skl_nm_zp, $ln['nm_zp']]);
            }

            $conn->prepare("UPDATE ms_opr SET st_dk = '0' WHERE nm_zp = ?")->execute([$ln['nm_zp']]);
        }

        // CURDATE() — MySQL-only, портируем как bind-параметр
        $conn->prepare("UPDATE ms_dok SET st_dk = '0', dt_ob = ?, pr_us = ? WHERE nm_zp = ?")
             ->execute([date('Y-m-d'), $user_id, $nm_zpd]);

        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        $conn->rollBack();
        error_log("process_correction_doc: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

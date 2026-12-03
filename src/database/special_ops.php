<?php
/**
 * Tools → Special Operations — точечная правка номера/даты документа в обход
 * обычного цикла документ→проведение→откат.
 *
 * Зачем: по опыту эксплуатации основная масса ошибок пользователя — не та
 * дата при СОЗДАНИИ документа. Единственный штатный способ исправить —
 * откатить документ и создать заново, что для простой опечатки неэффективно.
 *
 * Код операции (kd_op) сюда сознательно НЕ входит — он размножен в
 * ms_opr.kd_op и определяет саму трактовку sm_op/sm_op1 в уже созданных
 * строках (методология в docs/db_fields.md), плюс диспетчеризацию отката
 * (rollback.php:100 читает kd_op заново из шапки). Даже смена в рамках
 * "похожих" операций (напр. 2↔5, оба расход) может означать другую
 * трактовку введённых сумм — правки этого поля нет ни для черновика, ни
 * тем более для проведённого документа.
 *
 * Ограничения на дату:
 *  - Не переносится в закрытый период (sprarm.dt_zk) — тот же барьер, что и
 *    у отката.
 *  - Не переносится так, чтобы нарушить хронологию партий, ПО ВСЕЙ ЦЕПОЧКЕ
 *    движения товара, а не только на один шаг: приход не может стать позже
 *    любого документа, который прямо или через дальнейшую переработку
 *    (напр. производство) в итоге списал из его партии; расход не может
 *    стать раньше прихода партии, из которой он списывает. Проверка
 *    одинакова для обработанных и необработанных документов — старая
 *    Delphi-логика (FMOPR.PAS) тоже никогда не откатывала служебные даты
 *    (ZPRSDT_PRS/QSKLPDT_US) назад молча, только двигала вперёд.
 */

/**
 * Партии склада (ms_skl.nm_zp), которые СОЗДАЛ документ. Связь у типов документов разная:
 *  - приход (1) и «+» строка производства (7): партия — ms_opr.nm_zps самой строки (после
 *    проведения; у ms_skl.nm_zps при этом 0);
 *  - расход/перемещение (2/5) и уценка (9): партия-приёмник — это ms_opr.nm_zpp расходной
 *    строки, а её собственный ms_skl.nm_zps содержит id ИСТОЧНИКА, а не строки документа.
 * Раньше для всех типов искали «ms_skl.nm_zps IN (строки документа)»: для перемещения и уценки
 * это не находит приёмник (dt_prs не двигался), а совпадение чисел из разных нумераций
 * (id партии и id строки) цепляло чужие партии (аудит 2026-10-03, D-15).
 */
function _doc_created_batches($conn, $nm_zpd) {
    $d = $conn->prepare("SELECT kd_op FROM ms_dok WHERE nm_zp = ?");
    $d->execute([$nm_zpd]);
    $kd_op = (string)$d->fetchColumn();
    if ($kd_op === '1' || $kd_op === '7') {
        $plus = ($kd_op === '7') ? " AND pr_op = '+'" : '';
        // После проведения ms_skl.nm_zps = 0, а партию хранит сама строка: ms_opr.nm_zps (так её
        // находит и rollback_document). Прежний поиск через ms_skl.nm_zps ничего не находил
        // (аудит 2026-10-06, A1-01), и дату прихода можно было сдвинуть позже расхода.
        $q = $conn->prepare("SELECT DISTINCT nm_zps AS nm_zp FROM ms_opr WHERE nm_zpd = ? AND nm_zps > 0$plus");
    } elseif ($kd_op === '2' || $kd_op === '5' || $kd_op === '9') {
        $q = $conn->prepare("SELECT DISTINCT nm_zpp AS nm_zp FROM ms_opr WHERE nm_zpd = ? AND nm_zpp > 0");
    } else {
        return [];   // касса, заказ — склад не создают
    }
    $q->execute([$nm_zpd]);
    return array_map('intval', array_column($q->fetchAll(PDO::FETCH_ASSOC), 'nm_zp'));
}

// Рекурсивно ищет самую раннюю дату среди документов, которые прямо или
// через цепочку дальнейшей переработки потребили партии, созданные
// документом $nm_zpd. $visited — защита от цикла (теоретически невозможного
// в товарном учёте, но дешёвая подстраховка).
function _earliest_downstream_date($conn, $nm_zpd, array &$visited) {
    $nm_zpd = (int)$nm_zpd;   // id приходят то числом, то строкой — строгое сравнение иначе не сработает
    if (in_array($nm_zpd, $visited, true)) return null;
    $visited[] = $nm_zpd;

    $partitionIds = _doc_created_batches($conn, $nm_zpd);
    if (!$partitionIds) return null;

    $in = implode(',', array_fill(0, count($partitionIds), '?'));
    $stmt = $conn->prepare("
        SELECT DISTINCT o.nm_zpd, d.dt_dk
        FROM ms_opr o
        JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        WHERE o.nm_zps IN ($in) AND o.nm_zpd <> ?
    ");   // свои же строки документа (приход ссылается на свою партию) потребителем не считаются
    $stmt->execute(array_merge($partitionIds, [$nm_zpd]));

    $earliest = null;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($earliest === null || $row['dt_dk'] < $earliest) $earliest = $row['dt_dk'];
        $childEarliest = _earliest_downstream_date($conn, $row['nm_zpd'], $visited);
        if ($childEarliest !== null && ($earliest === null || $childEarliest < $earliest)) {
            $earliest = $childEarliest;
        }
    }
    return $earliest;
}

function fix_document_header($conn, $nm_zp, $newKdDk, $newDtDk) {
    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?" . sql_for_update($conn));
        $stmt->execute([$nm_zp]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) {
            $conn->rollBack();
            return ['success' => false, 'error' => 'Document not found'];
        }

        $arm = $conn->query("SELECT dt_zk FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $arm_dt_zk = $arm['dt_zk'] ?? '1900-01-01';

        $changeDate = ($newDtDk !== null && $newDtDk !== '' && $newDtDk !== $doc['dt_dk']);
        $changeNum  = ($newKdDk !== null && $newKdDk !== '' && (string)$newKdDk !== (string)$doc['kd_dk']);

        if ($changeDate && $newDtDk <= $arm_dt_zk) {
            $conn->rollBack();
            return ['success' => false, 'error' => "PERIOD IS CLOSED FOR JOB (up to $arm_dt_zk)"];
        }
        // Проведённый документ нельзя «вытащить» из закрытого периода: его складские и денежные
        // следы уже в закрытых итогах. Черновик (st_dk='1') можно — это как раз исправление
        // опечатки в дате при создании, проводиться в закрытом периоде он всё равно не мог.
        if ($changeDate && $doc['st_dk'] === '0' && $doc['dt_dk'] <= $arm_dt_zk) {
            $conn->rollBack();
            return ['success' => false, 'error' => "Document is processed and its current date is in a closed period (up to $arm_dt_zk)"];
        }

        // Номер уникален по (kd_op, kd_dk, dt_dk) — индекс ms_dok_num_uq. Без этой проверки повтор
        // упирался в индекс и пользователь видел «Database error» вместо понятного отказа; удалённые
        // (pr_dl='1') считаем, как и при создании (insert_dok в server.php) — индекс их не различает.
        if ($changeNum || $changeDate) {
            $finalKd = $changeNum ? (string)$newKdDk : (string)$doc['kd_dk'];
            $finalDt = $changeDate ? $newDtDk : $doc['dt_dk'];
            $dupNum = $conn->prepare("SELECT 1 FROM ms_dok WHERE kd_dk = ? AND kd_op = ? AND dt_dk = ? AND nm_zp <> ? LIMIT 1");
            $dupNum->execute([$finalKd, $doc['kd_op'], $finalDt, $nm_zp]);
            if ($dupNum->fetch()) {
                $conn->rollBack();
                return ['success' => false, 'error' => 'Document already exists'];
            }
        }

        if ($changeDate) {
            // Партии, созданные этим документом — проверяем ВСЮ цепочку
            // потребления, не только прямых потребителей.
            $partitionIds = _doc_created_batches($conn, $nm_zp);

            // $visited должен быть ПУСТЫМ: раньше в нём лежал сам документ, и первый же вызов
            // _earliest_downstream_date() возвращал null — вся проверка цепочки потребления не работала
            $visited = [];
            $earliest = _earliest_downstream_date($conn, $nm_zp, $visited);
            if ($earliest !== null && $earliest < $newDtDk) {
                $conn->rollBack();
                return ['success' => false, 'error' =>
                    "Cannot move date forward — stock from this document was already " .
                    "issued (directly or through further processing) by a document dated " .
                    "$earliest, earlier than the new date"];
            }

            // Партии, из которых этот документ (расход) СПИСЫВАЕТ — новая дата
            // не может быть раньше прихода партии-источника. dt_prs партии уже
            // учитывает всю цепочку выше (обновляется этой же функцией при
            // правке даты документа-создателя), рекурсия здесь не нужна.
            $consumed = $conn->prepare("
                SELECT MAX(s.dt_prs) AS latest_source
                FROM ms_opr o
                JOIN ms_skl s ON s.nm_zp = o.nm_zps
                WHERE o.nm_zpd = ? AND o.nm_zps IS NOT NULL
            ");
            $consumed->execute([$nm_zp]);
            $latestSource = $consumed->fetchColumn();
            if ($latestSource && $latestSource > $newDtDk) {
                $conn->rollBack();
                return ['success' => false, 'error' =>
                    "Cannot move date before $latestSource — this document issues stock " .
                    "from a batch that arrived on that date"];
            }

            $conn->prepare("UPDATE ms_dok SET dt_dk = ? WHERE nm_zp = ?")->execute([$newDtDk, $nm_zp]);
            // Дата продублирована в строках и суммах документа — реестры и остатки на дату
            // читают именно её (ms_opr.dt_dk, ms_sum.dt_dk), поэтому без обновления документ
            // оставался в старом месяце во всех отчётах (D-15). dt_ms — «м-ГГГГ» строки,
            // заполняется у POS-продаж, пересчитываем только если заполнено.
            $conn->prepare("UPDATE ms_opr SET dt_dk = ? WHERE nm_zpd = ?")->execute([$newDtDk, $nm_zp]);
            $conn->prepare("UPDATE ms_opr SET dt_ms = ? WHERE nm_zpd = ? AND dt_ms IS NOT NULL")
                 ->execute([date('n-Y', strtotime($newDtDk)), $nm_zp]);
            $conn->prepare("UPDATE ms_sum SET dt_dk = ? WHERE nm_zpd = ?")->execute([$newDtDk, $nm_zp]);

            // Партии, созданные этим документом, двигаем вместе с ним — dt_prs
            // (дата прихода партии) обязана оставаться в согласии с датой
            // документа, иначе доступность остатка (core.php: `dt_prs <= ?`)
            // будет проверяться по устаревшей дате, и цепочка выше перестанет
            // быть валидной для будущих правок дальше по цепочке.
            if ($partitionIds) {
                $in = implode(',', array_fill(0, count($partitionIds), '?'));
                $conn->prepare("UPDATE ms_skl SET dt_prs = ? WHERE nm_zp IN ($in)")
                     ->execute(array_merge([$newDtDk], $partitionIds));
            }
        }

        if ($changeNum) {
            $conn->prepare("UPDATE ms_dok SET kd_dk = ? WHERE nm_zp = ?")->execute([$newKdDk, $nm_zp]);
            // Номер документа тоже продублирован в строках и суммах
            $conn->prepare("UPDATE ms_opr SET kd_dk = ? WHERE nm_zpd = ?")->execute([$newKdDk, $nm_zp]);
            $conn->prepare("UPDATE ms_sum SET kd_dk = ? WHERE nm_zpd = ?")->execute([$newKdDk, $nm_zp]);
        }

        // Кассовый двойник (создаётся при указанном счёте, auto_create_cash_operation): его
        // собственный номер выводится из (номер|дата) исходного документа, а откат ищет его,
        // пересчитывая тот же код по ТЕКУЩЕЙ шапке. После правки номера/даты двойник не
        // находился: деньги оставались проведёнными, а повторное проведение создавало
        // второй (D-09). Переносим двойник вместе с документом — и ссылки kd_dkk/dt_dkk.
        if (($changeDate || $changeNum) && !empty($doc['nm_ka']) && $doc['st_dk'] === '0') {
            $cmpId = cash_companion_id($conn, $doc);
            if ($cmpId) {
                $finalKd = $changeNum ? (string)$newKdDk : (string)$doc['kd_dk'];
                $finalDt = $changeDate ? $newDtDk : $doc['dt_dk'];
                $newCode = cash_companion_code($finalKd, $finalDt, (string)$doc['kd_op']);
                $dup = $conn->prepare("SELECT COUNT(*) FROM ms_dok WHERE kd_dk = ? AND dt_dk = ? AND kd_op = '3' AND nm_zp <> ?");
                $dup->execute([$newCode, $finalDt, $cmpId]);
                if ((int)$dup->fetchColumn() > 0) {
                    $conn->rollBack();
                    return ['success' => false, 'error' => 'Cash document for the new number/date already exists'];
                }
                $conn->prepare("UPDATE ms_dok SET kd_dk = ?, dt_dk = ? WHERE nm_zp = ?")->execute([$newCode, $finalDt, $cmpId]);
                $conn->prepare("UPDATE ms_opr SET kd_dk = ?, dt_dk = ?, kd_dkk = ?, dt_dkk = ? WHERE nm_zpd = ?")
                     ->execute([$newCode, $finalDt, $finalKd, $finalDt, $cmpId]);
                $conn->prepare("UPDATE ms_sum SET kd_dk = ?, dt_dk = ? WHERE nm_zpd = ?")->execute([$newCode, $finalDt, $cmpId]);
            }
        }

        $conn->commit();

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
        $stmt->execute([$nm_zp]);
        return ['success' => true, 'data' => $stmt->fetch(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("fix_document_header error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

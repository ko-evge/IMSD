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

// Рекурсивно ищет самую раннюю дату среди документов, которые прямо или
// через цепочку дальнейшей переработки потребили партии, созданные
// документом $nm_zpd. $visited — защита от цикла (теоретически невозможного
// в товарном учёте, но дешёвая подстраховка).
function _earliest_downstream_date($conn, $nm_zpd, array &$visited) {
    if (in_array($nm_zpd, $visited, true)) return null;
    $visited[] = $nm_zpd;

    $stmt = $conn->prepare("
        SELECT s.nm_zp
        FROM ms_skl s
        WHERE s.nm_zps IN (SELECT nm_zp FROM ms_opr WHERE nm_zpd = ?)
    ");
    $stmt->execute([$nm_zpd]);
    $partitionIds = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'nm_zp');
    if (!$partitionIds) return null;

    $in = implode(',', array_fill(0, count($partitionIds), '?'));
    $stmt = $conn->prepare("
        SELECT DISTINCT o.nm_zpd, d.dt_dk
        FROM ms_opr o
        JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        WHERE o.nm_zps IN ($in)
    ");
    $stmt->execute($partitionIds);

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

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ? FOR UPDATE");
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

        if ($changeDate) {
            // Партии, созданные этим документом — проверяем ВСЮ цепочку
            // потребления, не только прямых потребителей.
            $created = $conn->prepare("
                SELECT s.nm_zp AS partition_id
                FROM ms_skl s
                WHERE s.nm_zps IN (SELECT nm_zp FROM ms_opr WHERE nm_zpd = ?)
            ");
            $created->execute([$nm_zp]);
            $partitionIds = array_column($created->fetchAll(PDO::FETCH_ASSOC), 'partition_id');

            $visited = [$nm_zp];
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
        }

        $conn->commit();

        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
        $stmt->execute([$nm_zp]);
        return ['success' => true, 'data' => $stmt->fetch(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("fix_document_header error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

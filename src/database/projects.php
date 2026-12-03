<?php
//==================================================================================================
// Projects (F4): ms_prj/ms_prjp
// Split from database.php for size (see database.php for the loader)
//==================================================================================================
//
// Projects (F4) — «мы заказываем/производим». Справочная подсистема, зеркальная
// Orders (F3), но строки = ИЗДЕЛИЯ (не сырые компоненты). ms_prj = шапка проекта
// (период дат), ms_prjp = строки (изделие, хотим сделать kl_zk, уже сделано
// kl_sk). Компоненты, нужные для проекта, НЕ хранятся — вычисляются на лету
// разложением BOM (spriz/ms_izd) по всем строкам проекта, см.
// get_project_components. Кнопка "Project" в форме производства (DokStoDialog,
// kd_op=7) создаёт '+' строку ms_opr со ссылкой nm_st → ms_prjp.nm_zp; при
// обработке документа (process_workshop_doc → fulfill_project_line)
// накапливается kl_sk и, при полном закрытии, пишется событие в ms_eve.
//==================================================================================================

/**
 * Список проектов (Projects/F4) с агрегатом хотим/сделано по всем строкам.
 * По умолчанию — только открытые (st_prj='1'); show_closed=true показывает все.
 */
function get_projects($conn, $input) {
    $search = trim($input['search'] ?? '');
    $showClosed = !empty($input['show_closed']);
    $where = "(p.pr_dl IS NULL OR p.pr_dl != '1')";
    $params = [];
    if (!$showClosed) {
        $where .= " AND p.st_prj = '1'";
    }
    if ($search !== '') {
        $where .= " AND p.nm_prj LIKE ?";
        $params[] = "%$search%";
    }
    try {
        $stmt = $conn->prepare("
            SELECT p.nm_zp, p.nm_prj, p.dt_dks, p.dt_dke, p.st_prj, p.text,
                   COALESCE(SUM(l.kl_zk), 0) AS total_req,
                   COALESCE(SUM(l.kl_sk), 0) AS total_shp
            FROM ms_prj p
            LEFT JOIN ms_prjp l ON l.nm_prj = p.nm_prj AND (l.pr_dl IS NULL OR l.pr_dl != '1')
            WHERE $where
            GROUP BY p.nm_zp, p.nm_prj, p.dt_dks, p.dt_dke, p.st_prj, p.text
            ORDER BY p.nm_zp DESC
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_projects error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Создать проект (шапка). nm_prj — номер/код проекта, вводится пользователем
 * (не авто-генерируется из PK) и должен быть уникален среди неудалённых проектов.
 */
function add_project($conn, $input) {
    $nm_prj = trim($input['nm_prj'] ?? '');
    $dt_dks = trim($input['dt_dks'] ?? '');
    $dt_dke = trim($input['dt_dke'] ?? '') ?: null;
    $text   = trim($input['text']   ?? '');
    $pr_us  = (int)($input['pr_us'] ?? 0);

    if (!$nm_prj) return ['success' => false, 'error' => 'Project # is required'];
    if (!$dt_dks) return ['success' => false, 'error' => 'Start date is required'];

    try {
        $chk = $conn->prepare("SELECT 1 FROM ms_prj WHERE nm_prj = ? AND (pr_dl IS NULL OR pr_dl != '1')");
        $chk->execute([$nm_prj]);
        if ($chk->fetch()) return ['success' => false, 'error' => "Project # \"$nm_prj\" already exists"];

        // CURDATE() — MySQL-only, портируем как bind-параметр
        $stmt = $conn->prepare("
            INSERT INTO ms_prj (nm_prj, dt_dks, dt_dke, st_prj, text, pr_us, dt_us)
            VALUES (?, ?, ?, '1', ?, ?, ?)
        ");
        $stmt->execute([$nm_prj, $dt_dks, $dt_dke, $text ?: null, $pr_us ?: null, date('Y-m-d')]);
        $nm_zp = (int)$conn->lastInsertId();
        return ['success' => true, 'nm_zp' => $nm_zp, 'nm_prj' => $nm_prj];
    } catch (Exception $e) {
        error_log("add_project error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Изменить проект (шапка) */
function update_project($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    $fields = []; $params = [];
    foreach (['dt_dks', 'dt_dke', 'text'] as $f) {
        if (array_key_exists($f, $input)) {
            $fields[] = "$f = ?";
            $params[] = $input[$f] !== '' ? $input[$f] : null;
        }
    }
    if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];
    $params[] = $nm_zp;

    try {
        $conn->prepare("UPDATE ms_prj SET " . implode(', ', $fields) . " WHERE nm_zp = ?")->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_project error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Закрыть проект вручную (в обход авто-закрытия по полному изготовлению в
 * fulfill_project_line). Используется когда проект решили считать выполненным
 * не дожидаясь полного изготовления всех позиций.
 */
function close_project($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $conn->prepare("UPDATE ms_prj SET st_prj = '0' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("close_project error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Открыть закрытый проект обратно (отмена ручного/авто закрытия).
 */
function reopen_project($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $conn->prepare("UPDATE ms_prj SET st_prj = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("reopen_project error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Удалить проект (мягко) — запрещено если хоть одна строка уже частично сделана */
function delete_project($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT nm_prj FROM ms_prj WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $prj = $row->fetch(PDO::FETCH_ASSOC);
        if (!$prj) return ['success' => false, 'error' => 'Project not found'];

        $chk = $conn->prepare("SELECT COALESCE(SUM(kl_sk),0) AS made FROM ms_prjp WHERE nm_prj = ?");
        $chk->execute([$prj['nm_prj']]);
        if ((float)$chk->fetch(PDO::FETCH_ASSOC)['made'] > 0) {
            return ['success' => false, 'error' => 'Cannot delete: project has production recorded'];
        }

        $conn->prepare("UPDATE ms_prj SET pr_dl = '1' WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("delete_project error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Строки проекта (изделия) — хотим/сделано/остаток по каждому */
function get_prj_lines($conn, $input) {
    $nm_prj = trim($input['nm_prj'] ?? '');
    if ($nm_prj === '') return ['success' => false, 'error' => 'nm_prj is required'];

    try {
        $stmt = $conn->prepare("
            SELECT l.nm_zp, l.kd_im, COALESCE(i.im_tb, '') AS nm_im, l.kd_st,
                   l.kl_zk, l.kl_sk, ROUND(l.kl_zk - l.kl_sk, 4) AS remaining,
                   l.st_iz, l.text,
                   (SELECT COUNT(*) FROM spriz z WHERE z.kd_im = l.kd_im) AS has_bom
            FROM ms_prjp l
            LEFT JOIN sprim i ON i.kd_im = l.kd_im
            WHERE l.nm_prj = ? AND (l.pr_dl IS NULL OR l.pr_dl != '1')
            ORDER BY l.nm_zp
        ");
        $stmt->execute([$nm_prj]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_prj_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Добавить строку проекта (изделие). Товар должен иметь спецификацию (BOM) в
 * spriz — «проверяем через справочник изделий». Без BOM разложение компонентов
 * (get_project_components) для этой строки просто не даст результата, но
 * строку завести не запрещаем — изделие может позже получить спецификацию.
 */
function add_prj_line($conn, $input) {
    $nm_prj = trim($input['nm_prj'] ?? '');
    $kd_im  = (int)($input['kd_im'] ?? 0);
    $kd_st  = trim($input['kd_st'] ?? '');
    $kl_zk  = (float)($input['kl_zk'] ?? 0);
    $text   = trim($input['text'] ?? '');

    if ($nm_prj === '') return ['success' => false, 'error' => 'nm_prj is required'];
    if (!$kd_im)         return ['success' => false, 'error' => 'Product is required'];
    if ($kl_zk <= 0)     return ['success' => false, 'error' => 'Quantity must be > 0'];

    try {
        // CURDATE() — MySQL-only, портируем как bind-параметр
        $conn->prepare("
            INSERT INTO ms_prjp (nm_prj, kd_im, kd_st, kl_zk, kl_sk, st_iz, text, dt_zak)
            VALUES (?, ?, ?, ?, 0, '1', ?, ?)
        ")->execute([$nm_prj, $kd_im, $kd_st ?: null, $kl_zk, $text ?: null, date('Y-m-d')]);
        return ['success' => true, 'nm_zp' => $conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_prj_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Изменить строку проекта — нельзя уменьшить план ниже уже сделанного */
function update_prj_line($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT kl_sk FROM ms_prjp WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $cur = $row->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['success' => false, 'error' => 'Line not found'];

        $fields = []; $params = [];
        if (array_key_exists('kl_zk', $input)) {
            $kl_zk = (float)$input['kl_zk'];
            if ($kl_zk < (float)$cur['kl_sk']) {
                return ['success' => false, 'error' => 'Cannot set target qty below already made (' . $cur['kl_sk'] . ')'];
            }
            $fields[] = 'kl_zk = ?'; $params[] = $kl_zk;
        }
        if (array_key_exists('text', $input)) { $fields[] = 'text = ?'; $params[] = $input['text'] ?: null; }
        if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];
        $params[] = $nm_zp;

        $conn->prepare("UPDATE ms_prjp SET " . implode(', ', $fields) . " WHERE nm_zp = ?")->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_prj_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/** Удалить строку проекта — нельзя если уже что-то сделано */
function delete_prj_line($conn, $input) {
    $nm_zp = (int)($input['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp is required'];

    try {
        $row = $conn->prepare("SELECT kl_sk FROM ms_prjp WHERE nm_zp = ?");
        $row->execute([$nm_zp]);
        $cur = $row->fetch(PDO::FETCH_ASSOC);
        if (!$cur) return ['success' => false, 'error' => 'Line not found'];
        if ((float)$cur['kl_sk'] > 0) {
            return ['success' => false, 'error' => 'Cannot delete: production already recorded'];
        }
        $conn->prepare("DELETE FROM ms_prjp WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("delete_prj_line error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Открытые строки проектов — для кнопки "Project" в форме производства
 * (DokStoDialog). Показывает изделия ещё не сделанные полностью
 * (остаток = kl_zk - kl_sk > 0).
 */
function get_open_project_lines($conn, $input) {
    $kd_im = (int)($input['kd_im'] ?? 0);

    $where = "l.st_iz = '1' AND (l.kl_zk - l.kl_sk) > 0.0001 AND (l.pr_dl IS NULL OR l.pr_dl != '1') AND (p.pr_dl IS NULL OR p.pr_dl != '1')";
    $params = [];
    if ($kd_im) { $where .= " AND l.kd_im = ?"; $params[] = $kd_im; }

    try {
        $stmt = $conn->prepare("
            SELECT l.nm_zp, l.nm_prj, l.kd_im, COALESCE(i.im_tb, '') AS nm_im, l.kd_st,
                   l.kl_zk, l.kl_sk, ROUND(l.kl_zk - l.kl_sk, 4) AS remaining,
                   p.dt_dks, p.dt_dke
            FROM ms_prjp l
            JOIN ms_prj p ON p.nm_prj = l.nm_prj
            LEFT JOIN sprim i ON i.kd_im = l.kd_im
            WHERE $where
            ORDER BY p.dt_dks, l.nm_zp
        ");
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_open_project_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Компоненты, нужные для проекта — НЕ хранится, разложение BOM (spriz/ms_izd)
 * на лету по всем открытым строкам проекта, агрегировано по компоненту.
 * Остаток нужды считается от (kl_zk - kl_sk) строки — то что ещё осталось
 * сделать, не от полного плана (уже сделанное не требует новых компонентов).
 * Возвращает: компонент, сколько нужно всего, сколько есть на складе, дефицит.
 */
function get_project_components($conn, $input) {
    $nm_prj = trim($input['nm_prj'] ?? '');
    if ($nm_prj === '') return ['success' => false, 'error' => 'nm_prj is required'];

    try {
        $stmt = $conn->prepare("
            SELECT l.kd_im, ROUND(l.kl_zk - l.kl_sk, 4) AS remaining
            FROM ms_prjp l
            WHERE l.nm_prj = ? AND (l.pr_dl IS NULL OR l.pr_dl != '1') AND (l.kl_zk - l.kl_sk) > 0.0001
        ");
        $stmt->execute([$nm_prj]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($lines)) return ['success' => true, 'data' => []];

        $qAsm  = $conn->prepare("SELECT nm_zp FROM spriz WHERE kd_im = ? LIMIT 1");
        $qComp = $conn->prepare("
            SELECT c.kd_im, COALESCE(i.im_tb, '') AS nm_im, c.kl_iz
            FROM ms_izd c LEFT JOIN sprim i ON i.kd_im = c.kd_im
            WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
        ");

        // Агрегация: kd_im компонента → сколько всего нужно
        $needed = []; // kd_im => ['nm_im'=>.., 'need'=>float]
        foreach ($lines as $ln) {
            $qAsm->execute([(int)$ln['kd_im']]);
            $nm_zpi = $qAsm->fetchColumn();
            if (!$nm_zpi) continue; // нет спецификации — пропускаем (изделие без BOM)

            $qComp->execute([(int)$nm_zpi]);
            foreach ($qComp->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $need = (float)$ln['remaining'] * (float)$c['kl_iz'];
                $kd = (int)$c['kd_im'];
                if (!isset($needed[$kd])) $needed[$kd] = ['kd_im' => $kd, 'nm_im' => $c['nm_im'], 'need' => 0.0];
                $needed[$kd]['need'] += $need;
            }
        }

        if (empty($needed)) return ['success' => true, 'data' => []];

        // Остаток на складе по каждому компоненту (та же формула что в Orders)
        $qStock = $conn->prepare("SELECT COALESCE(SUM(kol_tk), 0) FROM ms_skl WHERE kd_im = ? AND kol_tk > 0");
        $result = [];
        foreach ($needed as $kd => $row) {
            $qStock->execute([$kd]);
            $stock = (float)$qStock->fetchColumn();
            $row['need']    = round($row['need'], 4);
            $row['stock']   = $stock;
            $row['deficit'] = round(max(0, $row['need'] - $stock), 4);
            $result[] = $row;
        }
        usort($result, fn($a, $b) => strcmp($a['nm_im'], $b['nm_im']));

        return ['success' => true, 'data' => $result];
    } catch (Exception $e) {
        error_log("get_project_components error: " . $e->getMessage());
        return ['success' => false, 'error' => client_error($e)];
    }
}

/**
 * Накопить сделанное количество по строке проекта и, при полном закрытии,
 * поставить событие в ms_eve. Вызывается из process_workshop_doc для '+'
 * строк со ссылкой nm_st, внутри уже открытой транзакции.
 *
 * ms_eve.pr_ev: 4 = строка проекта закрыта, 5 = проект закрыт целиком
 * (2/3 заняты Orders — fulfill_order_line). nm_zpe оставлен NULL (см. Orders).
 * ms_eve.nm_zak используется для номера проекта — отдельного поля под проект
 * в ms_eve нет, но это тот же паттерн «номер справочной сущности», конфликта
 * с Orders не будет: consumers различают событие по pr_ev.
 */
function fulfill_project_line($conn, $nm_st, $made_qty, $dt_dk) {
    $row = $conn->prepare("SELECT * FROM ms_prjp WHERE nm_zp = ?");
    $row->execute([$nm_st]);
    $line = $row->fetch(PDO::FETCH_ASSOC);
    if (!$line) return; // строка проекта удалена/не найдена — не блокируем производство

    $new_kl_sk  = round((float)$line['kl_sk'] + $made_qty, 4);
    $closed_now = ($new_kl_sk >= (float)$line['kl_zk'] - 0.0001) && $line['st_iz'] !== '0';

    $conn->prepare(
        "UPDATE ms_prjp SET kl_sk = ?" . ($closed_now ? ", st_iz = '0'" : "") . " WHERE nm_zp = ?"
    )->execute([$new_kl_sk, $nm_st]);

    if (!$closed_now) return;

    $conn->prepare("
        INSERT INTO ms_eve (nm_zak, kd_im, kl_op, kl_ev, pr_ev, dt_ev, st_ev, dt_ob)
        VALUES (?, ?, ?, ?, 4, ?, 0, ?)
    ")->execute([$line['nm_prj'], $line['kd_im'], $line['kl_zk'], $new_kl_sk, $dt_dk, $dt_dk]);

    $chk = $conn->prepare("
        SELECT COUNT(*) AS open_cnt FROM ms_prjp
        WHERE nm_prj = ? AND st_iz = '1' AND (pr_dl IS NULL OR pr_dl != '1')
    ");
    $chk->execute([$line['nm_prj']]);
    if ((int)$chk->fetch(PDO::FETCH_ASSOC)['open_cnt'] === 0) {
        $conn->prepare("UPDATE ms_prj SET st_prj = '0' WHERE nm_prj = ?")->execute([$line['nm_prj']]);
        $conn->prepare("
            INSERT INTO ms_eve (nm_zak, pr_ev, dt_ev, st_ev, dt_ob)
            VALUES (?, 5, ?, 0, ?)
        ")->execute([$line['nm_prj'], $dt_dk, $dt_dk]);
    }
}

/**
 * Обратная операция к fulfill_project_line — откат производства (rollback_line,
 * kd_op=7, '+' строка). Уменьшает kl_sk на отменённое количество; если
 * позиция/проект были закрыты — открывает их обратно.
 */
function unfulfill_project_line($conn, $nm_st, $qty) {
    $row = $conn->prepare("SELECT * FROM ms_prjp WHERE nm_zp = ?");
    $row->execute([$nm_st]);
    $line = $row->fetch(PDO::FETCH_ASSOC);
    if (!$line) return;

    $new_kl_sk = max(0.0, round((float)$line['kl_sk'] - $qty, 4));
    $reopened  = $new_kl_sk < (float)$line['kl_zk'] - 0.0001;

    $conn->prepare(
        "UPDATE ms_prjp SET kl_sk = ?" . ($reopened ? ", st_iz = '1'" : "") . " WHERE nm_zp = ?"
    )->execute([$new_kl_sk, $nm_st]);

    if ($reopened) {
        $conn->prepare("UPDATE ms_prj SET st_prj = '1' WHERE nm_prj = ?")->execute([$line['nm_prj']]);
    }
}

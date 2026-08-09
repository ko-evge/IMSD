<?php
//==================================================================================================
// Core: auth, documents list, warehouse stock, opr/kas/order lines
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

//==================================================================================================
// Database Functions — SQL queries
// Centralized SQL repository (like OLD/allsql.php)
// All SQL queries and database functions in one place
//==================================================================================================

//==================================================================================================
// SQL identifier guards — защита от инъекции через имена таблиц/колонок.
//
// PDO параметризует только ЗНАЧЕНИЯ (?), но не идентификаторы. В reference-CRUD
// имя таблицы и имена колонок приходят от клиента и подставляются в строку запроса.
// Без проверки это прямая SQL-инъекция (напр. table = "x; DROP TABLE ms_dok").
//
// db_table()  — whitelist по реальной схеме БД (information_schema): возвращает
//               настоящее имя в бэктиках или бросает исключение. Это надёжнее
//               хардкод-списка — список таблиц всегда актуален.
// db_ident()  — для колонок/ключевых полей: пропускает только [A-Za-z_][A-Za-z0-9_]*,
//               т.е. ничего, чем можно вырваться из идентификатора. Возвращает в бэктиках.
//==================================================================================================

/**
 * Validate a table name against the live schema. Returns the real (correctly-cased)
 * name wrapped in backticks, or throws InvalidArgumentException if it does not exist.
 */
function db_table($conn, $table) {
    static $known = null;
    if ($known === null) {
        $known = [];
        // information_schema — MySQL-only; sqlite_master — эквивалент на SQLite
        // (десктоп-сборка). Ветвим по реальному драйверу PDO, не по конфигу —
        // так гарантированно совпадает с тем, к чему $conn реально подключён.
        if ($conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $rows = $conn->query(
                "SELECT name FROM sqlite_master WHERE type = 'table'"
            )->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $rows = $conn->query(
                "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()"
            )->fetchAll(PDO::FETCH_COLUMN);
        }
        foreach ($rows as $t) {
            $known[strtolower($t)] = $t;
        }
    }
    $key = strtolower((string)$table);
    if (!isset($known[$key])) {
        throw new InvalidArgumentException("Unknown table: " . $table);
    }
    return '`' . $known[$key] . '`';
}

/**
 * Имена колонок таблицы — DESCRIBE (MySQL) vs PRAGMA table_info (SQLite),
 * ветвим по реальному драйверу PDO. $qtable — уже провалидированное и
 * забэктиченное имя из db_table()/db_ident(), не сырой ввод.
 */
function db_table_columns($conn, $qtable) {
    if ($conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $bare = trim($qtable, '`');
        $stmt = $conn->query("PRAGMA table_info($bare)");
        return array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'name');
    }
    $stmt = $conn->prepare("DESCRIBE $qtable");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Validate a column / key-field name. Only a bare SQL identifier passes — no quotes,
 * spaces, semicolons or other syntax can survive. Returns it backtick-quoted.
 */
function db_ident($name) {
    if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException("Invalid identifier: " . $name);
    }
    return '`' . $name . '`';
}

/**
 * Insert a new ms_dok header row from a column=>value map. Shared by every
 * document-creation call site (api_external.php, import.php, assemblies.php,
 * core.php, pos_cash.php) — previously each built its own INSERT string with
 * an independently drifting column list. This centralizes only the SQL
 * construction (identifier guard, placeholder building); callers still decide
 * which columns/defaults apply to their own document type.
 */
function create_document_header($conn, array $fields): int {
    $cols = array_map('db_ident', array_keys($fields));
    $placeholders = array_fill(0, count($cols), '?');
    $sql = "INSERT INTO ms_dok (" . implode(',', $cols) . ") VALUES (" . implode(',', $placeholders) . ")";
    $conn->prepare($sql)->execute(array_values($fields));
    return (int)$conn->lastInsertId();
}

/**
 * Authenticate user — login function
 * Search in SPRUS table
 *
 * pr_p теперь хеш (password_hash, PASSWORD_DEFAULT — сейчас bcrypt), не
 * открытый текст — сравнение через password_verify(), не SQL WHERE pr_p=?
 * (иначе пришлось бы искать по хешу, а он разный при каждом password_hash()
 * даже для одного и того же пароля — соль). Ищем по имени, сверяем пароль
 * в PHP. См. миграцию существующих значений — [[ims2_audit_2026_07_09]] в
 * памяти, разовый скрипт при внедрении, не часть обычного кода.
 *
 * При успехе — реальная сессия в ms_sessions (token → user_id → срок),
 * не просто случайная строка "для вида" (см. get_user_by_token ниже —
 * раньше проверялась только длина токена, не факт существования сессии).
 */
function authenticate_user_db($conn, $username, $password, $kd_lg = null) {
    try {
        $stmt = $conn->prepare('SELECT * FROM sprus WHERE im_p = ? AND (pr_dl IS NULL OR pr_dl != "1")');
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        $ok = false;
        if ($user) {
            $stored = (string)($user['pr_p'] ?? '');
            if ($stored === '') {
                // Аккаунт без пароля (как и раньше — разрешено намеренно)
                $ok = ($password === '' || $password === null);
            } else {
                $ok = password_verify((string)$password, $stored);
            }
        }

        if ($user && $ok) {
            $token = bin2hex(random_bytes(32));
            // NOW()/+INTERVAL — MySQL-only; считаем в PHP и биндим как обычные
            // параметры, чтобы то же выражение работало и на SQLite (десктоп-сборка).
            $nowStr    = date('Y-m-d H:i:s');
            $expiresStr = date('Y-m-d H:i:s', strtotime('+12 hours'));
            $conn->prepare(
                "INSERT INTO ms_sessions (token, user_id, created_at, expires_at)
                 VALUES (?, ?, ?, ?)"
            )->execute([$token, (int)$user['kd_p'], $nowStr, $expiresStr]);

            // Язык интерфейса выбирается кнопками на экране ДО логина
            // (см. shell.js createLanguageSwitcher) и передаётся сюда вместе
            // с формой — если отличается от сохранённого, обновляем sprus,
            // чтобы при следующем входе с ДРУГОГО браузера/устройства выбор
            // подхватился автоматически (localStorage хранит его только
            // локально на этом браузере).
            $effectiveLg = (int)($user['kd_lg'] ?? 1);
            if ($kd_lg !== null && (int)$kd_lg !== $effectiveLg) {
                $effectiveLg = (int)$kd_lg;
                $conn->prepare("UPDATE sprus SET kd_lg = ? WHERE kd_p = ?")
                     ->execute([$effectiveLg, (int)$user['kd_p']]);
            }

            error_log("AUTH SUCCESS: user=" . $user['im_p'] . ", kd_p=" . $user['kd_p']);
            return [
                'success' => true,
                'data' => [
                    'user_id' => intval($user['kd_p']),
                    'username' => $user['im_p'],
                    'full_name' => $user['im_p'],
                    'token' => $token,
                    'kd_lg' => $effectiveLg,
                ]
            ];
        } else {
            // Без имени пользователя в логе (аудит 2026-07-23) — раньше попытки
            // входа с любым введённым текстом писались в лог открытым текстом,
            // что позволяло собирать по логам реальные логины/опечатки паролей.
            error_log("AUTH FAILED");
            return ['success' => false, 'error' => 'Invalid username or password'];
        }
    } catch (Exception $e) {
        error_log("AUTH ERROR: " . $e->getMessage());
        return ['success' => false, 'error' => 'Authentication error: ' . $e->getMessage()];
    }
}

/**
 * Проверка токена — реальная (ищет в ms_sessions, не просто длину строки).
 * Возвращает user_id при успехе — server.php использует это как гейт перед
 * диспетчеризацией действий (кроме login/verify_token).
 */
function get_user_by_token($conn, $token) {
    if (empty($token) || strlen($token) !== 64) {
        return ['success' => false, 'authenticated' => false];
    }
    // NOW() — MySQL-only, см. authenticate_user_db() выше для того же приёма.
    $stmt = $conn->prepare(
        "SELECT user_id FROM ms_sessions WHERE token = ? AND expires_at > ?"
    );
    $stmt->execute([$token, date('Y-m-d H:i:s')]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['success' => false, 'authenticated' => false];
    }
    return ['success' => true, 'authenticated' => true, 'user_id' => (int)$row['user_id']];
}

/**
 * Get all documents (similar to old alldoc)
 *
 * @param PDO $conn Database connection
 * @param int $lg Language (1 or 2)
 * @return array SQL query result
 */
function sql_alldoc($conn, $lg = 1) {
    $lg_suffix = ($lg == 2) ? '_2' : '';  // for multilingual fields

    $sql = "
        SELECT
            m.kd_dk,
            m.dt_dk,
            COALESCE(ch.im_ch{$lg_suffix}, '') as prch,
            m.nm_zak,
            COALESCE(ps.im_ps{$lg_suffix}, '') as kdps,
            COALESCE(sk.im_sk{$lg_suffix}, '') as nmsk,
            COALESCE(ka.im_ka{$lg_suffix}, '') as nmka,
            COALESCE(os.im_sk{$lg_suffix}, '') as ousk,
            COALESCE(kl.im_kl{$lg_suffix}, '') as kdkl,
            m.text,
            m.pr_dl,
            m.nm_zp,
            m.color,
            m.kd_op,
            m.pr_prd,
            m.pr_ch,
            m.kd_ps,
            m.nm_sk,
            COALESCE(us.im_p{$lg_suffix}, '') as impl,
            COALESCE(sm.im_sm{$lg_suffix}, '') as imsm,
            COALESCE(opl.im_opl{$lg_suffix}, '') as imopl,
            COALESCE(dg.im_dg{$lg_suffix}, '') as kddg,
            COALESCE(re.im_ps{$lg_suffix}, '') as kdre,
            COALESCE(op.im_ps{$lg_suffix}, '') as oups

        FROM ms_dok m
            LEFT JOIN sprkl kl ON m.kd_kl = kl.kd_kl
            LEFT JOIN sprsk sk ON m.nm_sk = sk.nm_sk
            LEFT JOIN sprsk os ON m.ou_sk = os.nm_sk
            LEFT JOIN sprka ka ON m.nm_ka = ka.nm_ka
            LEFT JOIN sprchk ch ON m.pr_ch = ch.pr_ch
            LEFT JOIN sprdg dg ON m.kd_dg = dg.kd_dg
            LEFT JOIN sprps ps ON m.kd_ps = ps.kd_ps
            LEFT JOIN sprps re ON m.kd_re = re.kd_ps
            LEFT JOIN sprus us ON m.kd_p = us.kd_p
            LEFT JOIN sprsm sm ON m.kd_sm = sm.kd_sm
            LEFT JOIN spropl opl ON m.kd_opl = opl.kd_opl
            LEFT JOIN sprps op ON m.ou_ps = op.kd_ps

        WHERE m.st_dk = '1'
        ORDER BY m.dt_dk DESC
    ";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("sql_alldoc error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get warehouse stock — items available in a warehouse (ms_skl, pr_zp='1', kol_tk>0)
 */
function get_warehouse_stock($conn, $nm_sk, $lg = 1, $search = '', $historical = false, $dt_dk = '', $nm_zpd = 0) {
    $im_field = ($lg == 2) ? 'i.im_tb2' : 'i.im_tb';
    $ps_field = ($lg == 2) ? 'ps.im_ps2' : 'ps.im_ps';
    $params   = [];

    $where = "s.pr_zp = '1' AND s.kol_tk > 0";
    if ($nm_sk > 0) {
        $where   .= " AND s.nm_sk = ?";
        $params[] = $nm_sk;
    }
    if ($search !== '') {
        $where   .= " AND ({$im_field} LIKE ? OR s.kd_st LIKE ?)";
        $like     = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($dt_dk !== '') {
        $where   .= " AND s.dt_prs <= ?";
        $params[] = $dt_dk;
    }

    // kol_in_doc: how much of each batch is already in this document (for yellow coloring).
    // Join всегда присутствует (иначе SELECT dq.kol_in_doc падает с "unknown column"
    // при nm_zpd=0) — просто ни с чем не матчится, когда документ не передан.
    $doc_join = "LEFT JOIN (
        SELECT nm_zps, SUM(kol_op) AS kol_in_doc
        FROM ms_opr
        WHERE nm_zpd = " . (int)$nm_zpd . " AND st_dk = '1' AND pr_op = '-'
        GROUP BY nm_zps
    ) dq ON dq.nm_zps = s.nm_zp";

    $sql = "
        SELECT
            s.nm_zp,
            s.kd_im,
            COALESCE({$im_field}, i.im_tb, '') AS nm_im,
            s.kd_st,
            s.kol_tk   AS qty,
            s.kol_rzm,
            s.kol_rzs,
            s.sm_tk    AS price,
            s.sm_tkdl  AS price_dl,
            s.ed_iz,
            s.nm_sk,
            s.nm_zpo,
            s.kd_tg,
            s.kd_kl,
            s.kd_ps,
            s.kd_ig,
            s.kd_ds,
            s.kd_md,
            s.br_kod,
            s.nm_par,
            s.nm_zak,
            s.bs_iz,
            s.dt_prs,
            s.dt_god,
            COALESCE(s.pr_aa,  0) AS pr_aa,
            COALESCE(s.pr_prz, 0) AS pr_prz,
            COALESCE(sk.im_sk, '') AS nm_sk_name,
            COALESCE({$ps_field}, ps.im_ps, '') AS kdps,
            COALESCE(dq.kol_in_doc, 0) AS kol_in_doc
        FROM ms_skl s
            LEFT JOIN sprim i  ON s.kd_im = i.kd_im
            LEFT JOIN sprsk sk ON s.nm_sk  = sk.nm_sk
            LEFT JOIN sprps ps ON s.kd_ps  = ps.kd_ps
            {$doc_join}
        WHERE {$where}
        ORDER BY nm_im
        LIMIT 500
    ";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_warehouse_stock error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * find_stock_for_revaluation — расширенный запрос для массовой уценки/наценки
 * (Discount/kd_op=9, кнопка "Mass Revaluation" в DokRasDialog). В отличие от
 * get_warehouse_stock (поиск по одному товару при добавлении обычной строки),
 * здесь нужно ОТОБРАТЬ ГРУППУ партий сразу по нескольким осям: название
 * товара, товарная группа (kd_ig), поставщик партии (ms_skl.kd_ps) — чтобы
 * одним движением уценить, например, "все консервы от поставщика X".
 *
 * Возвращает те же поля, что get_warehouse_stock (совместимо с QtyDialog/
 * add_opr_line), плюс явно исключает уже нулевые/неактивные партии — та же
 * основа (pr_zp='1', kol_tk>0), что и предполагает OBRYCND (полная партия).
 */
function find_stock_for_revaluation($conn, $input) {
    $nm_sk    = (int)($input['nm_sk']  ?? 0);
    // kd_im — точечный выбор конкретного товара (Combo в MassRevalCriteriaDialog,
    // выбор ИЗ справочника, не текстовый поиск). Раньше был текстовый 'name'
    // с LIKE по названию ИЛИ коду разом — по просьбе пользователя разделено
    // на точный выбор товара (combo) и отдельный текстовый поиск по коду.
    $kd_im    = (int)($input['kd_im']  ?? 0);
    $code     = trim($input['code']    ?? '');
    $kd_ig    = (int)($input['kd_ig']  ?? 0);
    $kd_ps    = (int)($input['kd_ps']  ?? 0);
    // dt_god_before — "товар, у которого дата годности истекает ДО/НА эту
    // дату" (типичный триггер массовой уценки: скоропорт с близким сроком).
    // NULL/бессрочные партии сюда никогда не попадают — нет даты истечения,
    // значит нет и повода их уценивать по этому критерию.
    $dt_god_before = trim($input['dt_god_before'] ?? '');

    $where  = "s.pr_zp = '1' AND s.kol_tk > 0";
    $params = [];
    if ($nm_sk > 0) { $where .= " AND s.nm_sk = ?"; $params[] = $nm_sk; }
    if ($kd_im > 0) { $where .= " AND s.kd_im = ?"; $params[] = $kd_im; }
    if ($code !== '') { $where .= " AND s.kd_st LIKE ?"; $params[] = "%$code%"; }
    if ($kd_ig > 0) { $where .= " AND i.kd_ig = ?"; $params[] = $kd_ig; }
    if ($kd_ps > 0) { $where .= " AND s.kd_ps = ?"; $params[] = $kd_ps; }
    if ($dt_god_before !== '') { $where .= " AND s.dt_god IS NOT NULL AND s.dt_god <= ?"; $params[] = $dt_god_before; }

    $sql = "
        SELECT
            s.nm_zp, s.kd_im, COALESCE(i.im_tb, '') AS nm_im, s.kd_st,
            s.kol_tk AS qty, s.sm_tk AS price, s.sm_tkdl AS price_dl, s.ed_iz,
            s.nm_sk, s.nm_zpo, s.kd_tg, s.kd_kl, s.kd_ps, s.kd_ig, s.kd_ds,
            s.kd_md, s.br_kod, s.nm_par, s.nm_zak, s.bs_iz, s.dt_prs, s.dt_god,
            COALESCE(s.pr_aa, 0) AS pr_aa,
            COALESCE(sk.im_sk, '') AS nm_sk_name,
            COALESCE(ps.im_ps, '') AS kdps,
            COALESCE(ig.im_ig, '') AS kdig
        FROM ms_skl s
            LEFT JOIN sprim i  ON s.kd_im = i.kd_im
            LEFT JOIN sprsk sk ON s.nm_sk = sk.nm_sk
            LEFT JOIN sprps ps ON s.kd_ps = ps.kd_ps
            LEFT JOIN sprig ig ON i.kd_ig = ig.kd_ig
        WHERE {$where}
        ORDER BY nm_im
        LIMIT 1000
    ";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("find_stock_for_revaluation error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * auto_consume_stock — авто-разбор нужного количества по НЕСКОЛЬКИМ партиям
 * одного товара (FIFO по nm_zp), без ручного перебора строк склада пользователем.
 *
 * Портирован из старой программы (FMZAPKOL.PAS::NEklopExit + FMSKLAD.PAS::
 * InsStrDok, флаг prkl): пользователь вводит в QtyDialog количество больше,
 * чем есть в выбранной партии — DokRasDialog._onNew() спрашивает
 * подтверждение и вызывает этот эндпоинт вместо обычного add_opr_line.
 * Та же идея, что у rasprod() (тоже FIFO по ms_skl), но rasprod жёстко
 * привязан к разворачиванию BOM (Workshop); здесь — для обычного
 * расхода/продажи одной позиции, без спецификации.
 *
 * $samePriceOnly — ограничить донорские партии той же ценой, что и первая
 * выбранная (аналог RBsty в старой программе) — иначе можно незаметно для
 * пользователя подмешать более старую/новую закупочную цену в одну операцию.
 *
 * Создаёт одну строку ms_opr на каждую задействованную партию (как и раньше
 * при ручном выборе по одной) — Processing/Rollback не меняются, они уже
 * умеют работать с произвольным числом строк на документ.
 */
function auto_consume_stock($conn, $data) {
    $nm_zpd  = (int)($data['nm_zpd'] ?? 0);
    $nm_sk   = (int)($data['nm_sk']  ?? 0);
    $kd_im   = (int)($data['kd_im']  ?? 0);
    $kd_st   = trim($data['kd_st']   ?? '');
    $needed  = (float)($data['kol_needed'] ?? 0);
    $samePriceOnly = !empty($data['same_price_only']);
    $priceFilter   = (float)($data['price_filter'] ?? 0);

    if (!$nm_zpd || !$kd_im || $needed <= 0) {
        return ['success' => false, 'error' => 'nm_zpd, kd_im and kol_needed are required'];
    }

    try {
        $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
        $stmt->execute([$nm_zpd]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) return ['success' => false, 'error' => 'Document not found'];

        // kd_st='' и kd_st=NULL считаем одним и тем же "нет парт-номера" — партии
        // от производства (expand_bom) хранят '', приход — NULL; <=> их различал
        // и партии производства никогда не находились при списании (реальный баг,
        // не только для демо-данных).
        if ($kd_st !== '') {
            $where = "kd_im = ? AND kd_st = ? AND nm_sk = ? AND kol_tk > 0 AND pr_zp = '1' AND (pr_dl IS NULL OR pr_dl != '1')";
            $params = [$kd_im, $kd_st, $nm_sk];
        } else {
            $where = "kd_im = ? AND (kd_st IS NULL OR kd_st = '') AND nm_sk = ? AND kol_tk > 0 AND pr_zp = '1' AND (pr_dl IS NULL OR pr_dl != '1')";
            $params = [$kd_im, $nm_sk];
        }
        if ($samePriceOnly && $priceFilter > 0) {
            $where .= " AND sm_tk = ?";
            $params[] = $priceFilter;
        }
        $skl = $conn->prepare("SELECT * FROM ms_skl WHERE $where ORDER BY nm_zp");
        $skl->execute($params);
        $batches = $skl->fetchAll(PDO::FETCH_ASSOC);

        $conn->beginTransaction();
        $linesCreated = 0;
        $remaining = $needed;
        foreach ($batches as $b) {
            if ($remaining <= 0.0001) break;
            $avail = round((float)$b['kol_tk'], 4);
            if ($avail <= 0) continue;
            $take = min($avail, $remaining);
            $remaining -= $take;

            add_opr_line($conn, [
                'nm_zpd' => $nm_zpd, 'kd_dk' => $doc['kd_dk'], 'kd_op' => $doc['kd_op'],
                'dt_dk'  => $doc['dt_dk'], 'nm_sk' => $nm_sk, 'pr_op' => '-',
                'kd_im'  => $kd_im, 'kd_st' => $b['kd_st'] ?? '',
                'kol_op' => round($take, 4), 'kol_op1' => $avail,
                'sm_op'  => (float)$b['sm_tk'], 'sm_op1' => (float)$b['sm_tk'],
                'sm_op1dl' => (float)($b['sm_tkdl'] ?? 0), 'ed_iz' => $b['ed_iz'] ?? '',
                'bs_iz'  => (float)($b['bs_iz'] ?? 0), 'dt_god' => $b['dt_god'] ?? '',
                'nm_zps' => (int)$b['nm_zp'], 'nm_zpo' => (int)($b['nm_zpo'] ?? 0),
                'nm_zak' => $b['nm_zak'] ?? '', 'nm_par' => (int)($b['nm_par'] ?? 0),
                'kd_tg'  => (int)($b['kd_tg'] ?? 0), 'kd_kl' => (int)($b['kd_kl'] ?? 0),
                'kd_ps'  => (int)($b['kd_ps'] ?? 0), 'kd_ig' => (int)($b['kd_ig'] ?? 0),
                'kd_ds'  => (int)($b['kd_ds'] ?? 0), 'kd_md' => $b['kd_md'] ?? '',
                'br_kod' => $b['br_kod'] ?? '', 'pr_aa'  => (int)($b['pr_aa'] ?? 0),
            ]);
            $linesCreated++;
        }
        $conn->commit();

        return [
            'success' => true,
            'lines_created' => $linesCreated,
            'fulfilled' => round($needed - $remaining, 4),
            'shortfall' => round(max(0, $remaining), 4),
        ];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("auto_consume_stock error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Add a line to ms_opr
 */
function add_opr_line($conn, $data) {
    $nm_zpd   = (int)($data['nm_zpd']   ?? 0);
    $kd_dk    = trim($data['kd_dk']     ?? '');
    $kd_op    = trim($data['kd_op']     ?? '');
    $dt_dk    = trim($data['dt_dk']     ?? '');
    $kd_im    = (int)($data['kd_im']    ?? 0);
    $kol_op   = (float)($data['kol_op'] ?? 0);
    $sm_op    = (float)($data['sm_op']  ?? 0);
    $sm_opdl  = (float)($data['sm_opdl'] ?? 0);
    // sm_op1 = warehouse cost price (sm_tk), NOT kol*price
    $sm_op1   = (float)($data['sm_op1']   ?? 0);
    $sm_op1dl = (float)($data['sm_op1dl'] ?? 0);
    $kol_op1  = (float)($data['kol_op1']  ?? 0);
    $bs_iz    = (float)($data['bs_iz']    ?? 0);
    $kd_st    = trim($data['kd_st']    ?? '');
    // dt_god — дата годности партии; на приходе вводится пользователем, на
    // остальных документах наследуется от партии-источника (см. вызовы
    // add_opr_line в DokRasDialog.js/database/*.php, передающие row.dt_god).
    $dt_god   = trim($data['dt_god']   ?? '') ?: null;
    $ed_iz    = trim($data['ed_iz']    ?? '');
    $textp    = trim($data['textp']    ?? '');
    $nm_sk    = (int)($data['nm_sk']   ?? 0);
    $pr_op    = in_array($data['pr_op'] ?? '', ['+', '-']) ? $data['pr_op'] : '+';
    // warehouse batch fields (ms_skl)
    $nm_zps   = (int)($data['nm_zps']  ?? 0);   // ms_skl.nm_zp
    $nm_zpo   = (int)($data['nm_zpo']  ?? 0);
    $kd_tg    = (int)($data['kd_tg']   ?? 0) ?: null;
    $kd_kl    = (int)($data['kd_kl']   ?? 0) ?: null;
    $kd_ps    = (int)($data['kd_ps']   ?? 0) ?: null;
    $kd_ig    = (int)($data['kd_ig']   ?? 0) ?: null;
    $kd_ds    = (int)($data['kd_ds']   ?? 0) ?: null;
    $kd_md    = trim($data['kd_md']    ?? '') ?: null;
    $br_kod   = trim($data['br_kod']   ?? '') ?: null;
    $nm_par   = (int)($data['nm_par']  ?? 0) ?: null;
    $nm_zak   = trim($data['nm_zak']   ?? '') ?: null;
    $pr_aa    = (int)($data['pr_aa']   ?? 0);
    // nm_zpg — FK на ms_opz.nm_zp (строка заказа Orders/F3, которую отгружает эта строка
    // расхода). Поле было неиспользуемым (см. docs/db_fields.md, unused_db_fields), переиспользовано.
    $nm_zpg   = (int)($data['nm_zpg']  ?? 0) ?: null;
    // nm_st — FK на ms_prjp.nm_zp (строка проекта Projects/F4, которую производит эта
    // '+' строка изготовления). Поле тоже было неиспользуемым, переиспользовано аналогично.
    $nm_st    = (int)($data['nm_st']   ?? 0) ?: null;
    // pr_us/dt_us — кто и когда создал строку. user_id подставляется на
    // сервере из проверенного токена (см. server.php, единый auth-гейт),
    // не полагаемся на то, что фронтенд его пришлёт. dt_us — полный
    // datetime (не только дата), см. ms_dok/ms_opr.dt_us DATETIME.
    $pr_us    = (int)($data['user_id'] ?? 0) ?: null;
    $dt_us    = date('Y-m-d H:i:s');

    if (!$nm_zpd) {
        return ['success' => false, 'error' => 'nm_zpd is required'];
    }

    try {
        $sql = "INSERT INTO ms_opr
                    (nm_zpd, kd_dk, kd_op, dt_dk, kd_im, kd_st, ed_iz, textp,
                     kol_op, sm_op, sm_opdl, sm_op1, sm_op1dl, kol_op1, bs_iz, dt_god,
                     nm_sk, nm_zps, nm_zpo, kd_tg, kd_kl, kd_ps, kd_ig, kd_ds,
                     kd_md, br_kod, nm_par, nm_zak, nm_zpg, nm_st, pr_aa, st_dk, pr_op,
                     pr_us, dt_us)
                VALUES
                    (:nm_zpd, :kd_dk, :kd_op, :dt_dk, :kd_im, :kd_st, :ed_iz, :textp,
                     :kol_op, :sm_op, :sm_opdl, :sm_op1, :sm_op1dl, :kol_op1, :bs_iz, :dt_god,
                     :nm_sk, :nm_zps, :nm_zpo, :kd_tg, :kd_kl, :kd_ps, :kd_ig, :kd_ds,
                     :kd_md, :br_kod, :nm_par, :nm_zak, :nm_zpg, :nm_st, :pr_aa, '1', :pr_op,
                     :pr_us, :dt_us)";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':nm_zpd'   => $nm_zpd,
            ':kd_dk'    => $kd_dk,
            ':kd_op'    => $kd_op,
            ':dt_dk'    => $dt_dk,
            ':kd_im'    => $kd_im,
            ':kd_st'    => $kd_st    ?: null,
            ':ed_iz'    => $ed_iz    ?: null,
            ':textp'    => $textp    ?: null,
            ':dt_god'   => $dt_god,
            ':kol_op'   => $kol_op,
            ':sm_op'    => $sm_op,
            ':sm_opdl'  => $sm_opdl,
            ':sm_op1'   => $sm_op1,
            ':sm_op1dl' => $sm_op1dl,
            ':kol_op1'  => $kol_op1,
            ':bs_iz'    => $bs_iz,
            ':nm_sk'    => $nm_sk    ?: null,
            ':nm_zps'   => $nm_zps   ?: null,
            ':nm_zpo'   => $nm_zpo   ?: null,
            ':kd_tg'    => $kd_tg,
            ':kd_kl'    => $kd_kl,
            ':kd_ps'    => $kd_ps,
            ':kd_ig'    => $kd_ig,
            ':kd_ds'    => $kd_ds,
            ':kd_md'    => $kd_md,
            ':br_kod'   => $br_kod,
            ':nm_par'   => $nm_par,
            ':nm_zak'   => $nm_zak,
            ':nm_zpg'   => $nm_zpg,
            ':nm_st'    => $nm_st,
            ':pr_aa'    => $pr_aa,
            ':pr_op'    => $pr_op,
            ':pr_us'    => $pr_us,
            ':dt_us'    => $dt_us,
        ]);
        $nm_zp = (int)$conn->lastInsertId();
        return ['success' => $nm_zp > 0, 'nm_zp' => $nm_zp];
    } catch (Exception $e) {
        error_log("add_opr_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Серийные номера, реально числящиеся в остатке склада nm_sk для товара kd_im.
 * sprser.nm_zpo указывает на СТРОКУ, которая сейчас "владеет" серийником
 * (изначально — строка прихода); st_dk='0' = ещё в остатке (не отгружен).
 */
function get_available_serials($conn, $kd_im, $nm_sk) {
    try {
        $stmt = $conn->prepare("
            SELECT s.nm_zp, s.nm_ser, s.nm_srp
            FROM sprser s
            JOIN ms_opr o ON o.nm_zp = s.nm_zpo
            JOIN ms_dok d ON d.nm_zp = o.nm_zpd
            WHERE s.kd_im = ? AND s.st_dk = '0' AND d.nm_sk = ?
              AND (d.pr_dl IS NULL OR d.pr_dl != '1')
            ORDER BY s.nm_ser
        ");
        $stmt->execute([$kd_im, $nm_sk]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_available_serials error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Списать выбранные S/N со склада на строку расхода/продажи (nm_zpo).
 * sprser переоформляется на новую строку (st_dk='1' — вышел со склада),
 * ms_ser получает лог-запись движения (история не теряется — старая
 * привязка видна через ms_ser по старому nm_zpo строки прихода).
 * Проверяет доступность каждого S/N заново (гонка: два пользователя
 * могли одновременно открыть один и тот же остаток).
 */
function consume_serial_numbers($conn, $nm_zpo, $nm_zpr, $kd_im, $nm_sk, array $serials) {
    try {
        $conn->beginTransaction();
        foreach ($serials as $nm_ser) {
            $nm_ser = trim($nm_ser);
            if ($nm_ser === '') continue;

            $check = $conn->prepare("
                SELECT s.nm_zp
                FROM sprser s
                JOIN ms_opr o ON o.nm_zp = s.nm_zpo
                JOIN ms_dok d ON d.nm_zp = o.nm_zpd
                WHERE s.nm_ser = ? AND s.kd_im = ? AND s.st_dk = '0' AND d.nm_sk = ?
                  AND (d.pr_dl IS NULL OR d.pr_dl != '1')
                LIMIT 1
            ");
            $check->execute([$nm_ser, $kd_im, $nm_sk]);
            if (!$check->fetch()) {
                $conn->rollBack();
                return ['success' => false, 'error' => "Serial number no longer available: $nm_ser"];
            }

            $conn->prepare("
                UPDATE sprser SET nm_zpo = ?, nm_zpr = ?, st_dk = '1'
                WHERE nm_ser = ? AND kd_im = ? AND st_dk = '0'
            ")->execute([$nm_zpo, $nm_zpr, $nm_ser, $kd_im]);

            $conn->prepare("
                INSERT INTO ms_ser (nm_zpo, nm_zpr, kd_im, nm_ser, st_dk) VALUES (?, ?, ?, ?, '0')
            ")->execute([$nm_zpo, $nm_zpr, $kd_im, $nm_ser]);
        }
        $conn->commit();
        return ['success' => true];
    } catch (Exception $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log("consume_serial_numbers error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Удалить все непроведённые строки документа разом (кнопка Clear).
 * Как и delete_opr_line — трогает только st_dk='1' (проведённые строки
 * защищены точно так же, как при удалении по одной).
 */
function clear_doc_lines($conn, $nm_zpd) {
    try {
        $stmt = $conn->prepare("DELETE FROM ms_opr WHERE nm_zpd = ? AND st_dk = '1'");
        $stmt->execute([$nm_zpd]);
        return ['success' => true, 'deleted' => $stmt->rowCount()];
    } catch (Exception $e) {
        error_log("clear_doc_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update qty/price of an ms_opr line
 */
function update_opr_line($conn, $data) {
    $nm_zp  = (int)($data['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $fields = [];
    $params = [':nm_zp' => $nm_zp];

    foreach (['kol_op','sm_op','sm_op1','bs_iz','kd_st','ed_iz','textp'] as $f) {
        if (array_key_exists($f, $data)) {
            $fields[] = "$f = :$f";
            $params[":$f"] = $data[$f];
        }
    }
    // auto-calc sm_op1 if not provided but kol_op or sm_op changed
    if (!array_key_exists('sm_op1', $data) &&
        (array_key_exists('kol_op', $data) || array_key_exists('sm_op', $data))) {
        // fetch current values
        $curStmt = $conn->prepare("SELECT kol_op, sm_op FROM ms_opr WHERE nm_zp = ?");
        $curStmt->execute([$nm_zp]);
        $cur = $curStmt->fetch();
        $kol = isset($params[':kol_op']) ? (float)$params[':kol_op'] : (float)($cur['kol_op'] ?? 0);
        $smo = isset($params[':sm_op'])  ? (float)$params[':sm_op']  : (float)($cur['sm_op']  ?? 0);
        $fields[]         = 'sm_op1 = :sm_op1';
        $params[':sm_op1'] = $kol * $smo;
    }

    if (!$fields) return ['success' => false, 'error' => 'nothing to update'];

    try {
        $sql = "UPDATE ms_opr SET " . implode(', ', $fields) . " WHERE nm_zp = :nm_zp";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_opr_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Delete a line from ms_opr (soft-delete or hard-delete)
 */
function delete_opr_line($conn, $nm_zp) {
    try {
        // st_dk='1' = доступна для редактирования; st_dk='0' = обработана, нельзя удалить
        $stStmt = $conn->prepare("SELECT st_dk FROM ms_opr WHERE nm_zp = ?");
        $stStmt->execute([$nm_zp]);
        $row = $stStmt->fetch();
        if (!$row) return ['success' => false, 'error' => 'Line not found'];
        if ($row['st_dk'] !== '1') return ['success' => false, 'error' => 'Cannot delete: line is already processed (st_dk=0)'];

        $conn->prepare("DELETE FROM ms_opr WHERE nm_zp = ?")->execute([$nm_zp]);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("delete_opr_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get document lines with item names (ms_opr + sprim JOIN)
 */
function get_doc_lines($conn, $nm_zp, $lg = 1) {
    $im_field = ($lg == 2) ? 'i.im_tb2' : 'i.im_tb';
    $lg_suffix = ($lg == 2) ? '_2' : '';

    $sql = "
        SELECT
            o.nm_zp,
            o.kd_im,
            COALESCE({$im_field}, i.im_tb, '') AS nm_im,
            o.kd_st,
            o.kd_md,
            o.br_kod,
            o.ed_iz,
            o.kol_op,
            o.kol_op1,
            o.sm_op,
            o.sm_op1,
            o.bs_iz,
            o.dt_god,
            o.textp,
            o.nm_zak,
            o.pr_op,
            o.pr_prd,
            o.pr_dl,
            o.nm_zps,
            o.kd_iz,
            COALESCE(sk.im_sk{$lg_suffix}, '') AS nm_sk_name,
            oz.nm_zak AS order_num,
            -- Строки без привязанной партии (nm_zps=0 — компоненты изделия,
            -- см. expand_doc_products) не проверялись на остаток при создании.
            -- Считаем текущий остаток по складу документа для подсветки в UI —
            -- сама строка/проведение не блокируются, только показываем нехватку.
            COALESCE((
                SELECT SUM(s.kol_tk) FROM ms_skl s
                WHERE s.kd_im = o.kd_im AND s.kol_tk > 0 AND s.nm_sk = d.nm_sk
            ), 0) AS stock_avail
        FROM ms_opr o
            LEFT JOIN sprim i ON o.kd_im = i.kd_im
            LEFT JOIN sprsk sk ON o.nm_sk = sk.nm_sk
            LEFT JOIN ms_dok d ON d.nm_zp = o.nm_zpd
            -- nm_zpg — реальная связь строки с позицией заказа (ms_opz.nm_zp),
            -- не o.nm_zak (тот почти всегда пуст для строк, отгружаемых по кнопке Order).
            LEFT JOIN ms_opz oz ON oz.nm_zp = o.nm_zpg
        WHERE o.nm_zpd = ? AND o.st_dk = '1'
        ORDER BY o.nm_zp
    ";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zp]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return ['success' => true, 'data' => $rows];
    } catch (Exception $e) {
        error_log("get_doc_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get cash/bank lines for kd_op=3
 */
function get_kas_lines($conn, $nm_zp, $lg = 1) {
    $kl_field = ($lg == 2) ? 'kl.im_kl2' : 'kl.im_kl';
    $ps_field = ($lg == 2) ? 'ps.im_ps2' : 'ps.im_ps';
    $ka_field = ($lg == 2) ? 'ka.im_ka2' : 'ka.im_ka';

    $opk_field = ($lg == 2) ? 'opk.im_op2' : 'opk.im_op';

    $sql = "
        SELECT
            o.nm_zp,
            o.textp,
            o.sm_op,
            o.sm_op1,
            o.kd_dkk,
            o.dt_dkk,
            o.kd_kl,
            COALESCE({$kl_field}, '') AS nm_kl,
            o.kd_ps,
            COALESCE({$ps_field}, '') AS nm_ps,
            o.nm_zak,
            o.nm_ka,
            COALESCE({$ka_field}, '') AS nm_ka_name,
            o.nm_kap,
            COALESCE(kap.im_ka, '') AS nm_kap_name,
            o.kd_opk,
            COALESCE({$opk_field}, '') AS nm_opk,
            o.pr_dl
        FROM ms_opr o
            LEFT JOIN sprkl kl  ON o.kd_kl = kl.kd_kl
            LEFT JOIN sprps ps  ON o.kd_ps  = ps.kd_ps
            LEFT JOIN sprka ka  ON o.nm_ka  = ka.nm_ka
            LEFT JOIN sprka kap ON o.nm_kap = kap.nm_ka
            LEFT JOIN spropk opk ON o.kd_opk = opk.kd_opk
        WHERE o.nm_zpd = ? AND o.st_dk = '1'
        ORDER BY o.nm_zp
    ";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zp]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_kas_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get bank accounts list (sprka)
 */
function get_accounts($conn, $lg = 1) {
    $field = ($lg == 2) ? 'im_ka2' : 'im_ka';
    $sql = "SELECT nm_ka, {$field} AS im_ka FROM sprka WHERE pr_dl IS NULL OR pr_dl != '1' ORDER BY {$field}";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * search_documents — поиск документов для полей "связанный документ"
 * (например Linked doc в кассовой строке). Раньше номер и дата документа
 * вводились вручную текстом — kd_dk не уникален сам по себе (составной ключ
 * kd_dk+dt_dk), опечатка в любом из двух полей давала несуществующую или
 * не ту связку без всякой проверки.
 *
 * Полнотекстовый Combo-поиск здесь не годится — документов могут быть сотни,
 * один текстовый инпут не даёт точно найти нужный. Полноценная панель
 * фильтров (по отдельности или вместе): номер документа, контрагент, диапазон
 * дат, тип операции — как в модальном DocPickerDialog (DokKasDialog.js).
 *
 * @param array $f — kd_dk (LIKE), company (LIKE по имени контрагента),
 *   dt_from/dt_to (диапазон dt_dk), pr_ch (точный тип операции).
 */
function search_documents($conn, array $f, $lg = 1, $limit = 200) {
    $ps_field = ($lg == 2) ? 'ps.im_ps2' : 'ps.im_ps';
    $ch_field = ($lg == 2) ? 'ch.im_ch2' : 'ch.im_ch';

    $where = ["d.st_dk = '1'"];
    $params = [];

    if (!empty($f['kd_dk'])) {
        $where[] = 'd.kd_dk LIKE ?';
        $params[] = '%' . $f['kd_dk'] . '%';
    }
    if (!empty($f['company'])) {
        $where[] = "{$ps_field} LIKE ?";
        $params[] = '%' . $f['company'] . '%';
    }
    if (!empty($f['dt_from'])) {
        $where[] = 'd.dt_dk >= ?';
        $params[] = $f['dt_from'];
    }
    if (!empty($f['dt_to'])) {
        $where[] = 'd.dt_dk <= ?';
        $params[] = $f['dt_to'];
    }
    if (!empty($f['pr_ch'])) {
        $where[] = 'd.pr_ch = ?';
        $params[] = $f['pr_ch'];
    }

    $sql = "
        SELECT
            d.nm_zp,
            d.kd_dk,
            d.dt_dk,
            d.kd_op,
            d.pr_ch,
            COALESCE({$ch_field}, '') AS op_name,
            COALESCE({$ps_field}, '') AS nm_ps
        FROM ms_dok d
            LEFT JOIN sprps ps  ON d.kd_ps = ps.kd_ps
            LEFT JOIN sprchk ch ON d.pr_ch = ch.pr_ch
        WHERE " . implode(' AND ', $where) . "
        ORDER BY d.dt_dk DESC
        LIMIT " . (int)$limit . "
    ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("search_documents error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * gen_document_code — короткий код документа с префиксом "G-" для ЛЮБОГО
 * документа, который система создаёт САМА (не пользователь вручную) — авто-
 * касса при указанном счёте, авто-заказ поставщику из нехватки, шапки
 * POS-продаж. Цель — чтобы такие документы были сразу узнаваемы в списках/
 * отчётах, не перепутаны с введёнными вручную.
 *
 * kd_dk ограничен varchar(10) → "G-" (2 символа) + 8 hex-символов = ровно 10.
 * Детерминирован по $seed (crc32, не случайно) — при том же $seed каждый раз
 * получается ОДИН И ТОТ ЖЕ код: нужно для идемпотентности авто-кассы (один
 * и тот же исходный документ должен находить свой уже созданный двойник, а
 * не плодить новый при повторной обработке/пересчёте).
 *
 * @param string $seed — что делает код воспроизводимым для одного и того же
 *   случая; для НЕ идемпотентных случаев (напр. каждый авто-заказ поставщику
 *   должен быть новым, даже если вызван дважды подряд) добавляйте в seed
 *   что-то меняющееся каждый раз (напр. microtime()).
 */
function gen_document_code(string $seed): string {
    return 'G-' . sprintf('%08x', crc32($seed));
}

/**
 * auto_create_cash_operation — общий помощник "авто-создать кассовую
 * операцию-двойник при указанном счёте (nm_ka)". Раньше эта логика (~25-30
 * строк: найти-или-создать ms_dok kd_op=3 + вставить ms_opr) была
 * скопирована трижды (process_receiving_doc, process_expenditure_doc,
 * pos_sell_items) — вынесено сюда, чтобы будущие правки (напр. риск
 * коллизии по kd_dk+dt_dk) вносились в одном месте, не в трёх.
 *
 * Собственный kd_dk кассового документа теперь "G-xxxxxxxx" (см.
 * gen_document_code) — детерминирован по исходному kd_dk+dt_dk, так что
 * повторный вызов для того же документа находит уже созданную запись, а не
 * плодит вторую. Связь с исходным документом видна через kd_dkk (там
 * остаётся настоящий номер продажи/прихода), а не через совпадение kd_dk,
 * как было раньше (два разных документа с ОДИНАКОВЫМ видимым номером
 * путали в списках — не было понятно, какой из двух ввёл пользователь).
 *
 * @param array $doc      — минимум: kd_dk, dt_dk, nm_ka; опционально pr_ch, kd_ps, ps_pd
 * @param float $amount   — сумма операции, уже round(abs(...), 4)
 * @param float $amountDl — сумма в валюте, тоже abs
 * @param bool  $isDebit  — true → sm_op (деньги УШЛИ, напр. приход/оплата поставщику),
 *                          false → sm_op1 (деньги ПРИШЛИ, напр. продажа/POS)
 */
function auto_create_cash_operation($conn, array $doc, float $amount, float $amountDl, bool $isDebit, int $user_id): void {
    if (empty($doc['nm_ka']) || $amount <= 0) return;

    $origKdDk = $doc['kd_dk'];
    $dt_dk    = $doc['dt_dk'];
    $kd_dk    = gen_document_code($origKdDk . '|' . $dt_dk);

    $cashDocStmt = $conn->prepare("SELECT nm_zp FROM ms_dok WHERE kd_dk = ? AND dt_dk = ? AND kd_op = '3'");
    $cashDocStmt->execute([$kd_dk, $dt_dk]);
    $cashDocId = (int)$cashDocStmt->fetchColumn();

    if (!$cashDocId) {
        $cashDocId = create_document_header($conn, [
            'kd_dk' => $kd_dk, 'dt_dk' => $dt_dk, 'kd_op' => '3', 'st_dk' => '0',
            'pr_ch' => $doc['pr_ch'] ?? null, 'nm_ka' => $doc['nm_ka'],
            'kd_ps' => $doc['kd_ps'] ?? null, 'ps_pd' => $doc['ps_pd'] ?? null,
            'pr_us' => $user_id, 'dt_us' => date('Y-m-d H:i:s'),
        ]);
    }

    // Направление кодируется полем (sm_op/sm_op1), не pr_op — устоявшаяся в
    // IMS2 конвенция кассовых строк (см. add_kas_line/get_kas_lines выше).
    $amountField   = $isDebit ? 'sm_op'   : 'sm_op1';
    $amountDlField = $isDebit ? 'sm_opdl' : 'sm_op1dl';

    $conn->prepare("
        INSERT INTO ms_opr (kd_dk, dt_dk, kd_op, pr_ch, st_dk,
                             nm_ka, nm_zpd, kd_dkk, dt_dkk, kd_ps, ps_pd,
                             {$amountField}, {$amountDlField})
        VALUES (?, ?, '3', ?, '0', ?, ?, ?, ?, ?, ?, ?, ?)
    ")->execute([
        $kd_dk, $dt_dk, $doc['pr_ch'] ?? null,
        $doc['nm_ka'], $cashDocId, $origKdDk, $dt_dk,
        $doc['kd_ps'] ?? null, $doc['ps_pd'] ?? null,
        $amount, $amountDl,
    ]);
}

/**
 * Add a cash line (ms_opr for kd_op=3)
 */
function add_kas_line($conn, $data) {
    $nm_zpd  = (int)($data['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    $kd_dk   = trim($data['kd_dk']  ?? '');
    $kd_op   = '3';
    $dt_dk   = trim($data['dt_dk']  ?? '');
    $sm_op   = (float)($data['sm_op']  ?? 0);
    $sm_op1  = (float)($data['sm_op1'] ?? 0);
    $textp   = trim($data['textp']  ?? '');
    $kd_kl   = (int)($data['kd_kl']  ?? 0);
    $kd_ps   = (int)($data['kd_ps']  ?? 0);
    $nm_ka   = (int)($data['nm_ka']  ?? 0);
    $nm_kap  = (int)($data['nm_kap'] ?? 0);
    $kd_dkk  = trim($data['kd_dkk'] ?? '');
    $dt_dkk  = trim($data['dt_dkk'] ?? '') ?: null;
    $nm_zak  = trim($data['nm_zak'] ?? '');
    // kd_opk — причина операции (spropk: продажа/покупка/оплата услуг и т.п.),
    // опциональное поле — старая система тоже не делала его обязательным
    // (см. [[unimplemented_doc_types_2026_07_11]] в памяти).
    $kd_opk  = (int)($data['kd_opk'] ?? 0);
    $pr_us   = (int)($data['user_id'] ?? 0) ?: null;
    $dt_us   = date('Y-m-d H:i:s');

    try {
        $sql = "INSERT INTO ms_opr
                    (nm_zpd, kd_dk, kd_op, dt_dk, sm_op, sm_op1, textp,
                     kd_kl, kd_ps, nm_ka, nm_kap, kd_dkk, dt_dkk, nm_zak, kd_opk, st_dk,
                     pr_us, dt_us)
                VALUES
                    (:nm_zpd, :kd_dk, :kd_op, :dt_dk, :sm_op, :sm_op1, :textp,
                     :kd_kl, :kd_ps, :nm_ka, :nm_kap, :kd_dkk, :dt_dkk, :nm_zak, :kd_opk, '1',
                     :pr_us, :dt_us)";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':nm_zpd'  => $nm_zpd,
            ':kd_dk'   => $kd_dk,
            ':kd_op'   => $kd_op,
            ':dt_dk'   => $dt_dk,
            ':sm_op'   => $sm_op ?: null,
            ':sm_op1'  => $sm_op1 ?: null,
            ':textp'   => $textp ?: null,
            ':kd_kl'   => $kd_kl ?: null,
            ':kd_ps'   => $kd_ps ?: null,
            ':nm_ka'   => $nm_ka ?: null,
            ':nm_kap'  => $nm_kap ?: null,
            ':kd_dkk'  => $kd_dkk ?: null,
            ':dt_dkk'  => $dt_dkk,
            ':nm_zak'  => $nm_zak ?: null,
            ':kd_opk'  => $kd_opk ?: null,
            ':pr_us'   => $pr_us,
            ':dt_us'   => $dt_us,
        ]);
        $nm_zp = (int)$conn->lastInsertId();
        return ['success' => $nm_zp > 0, 'nm_zp' => $nm_zp];
    } catch (Exception $e) {
        error_log("add_kas_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update a cash line
 */
function update_kas_line($conn, $data) {
    $nm_zp = (int)($data['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $allowed = ['sm_op','sm_op1','textp','kd_kl','kd_ps','nm_ka','nm_kap','kd_dkk','dt_dkk','nm_zak','kd_opk'];
    $fields  = [];
    $params  = [':nm_zp' => $nm_zp];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $data)) {
            $fields[]    = "$f = :$f";
            $params[":$f"] = $data[$f] !== '' ? $data[$f] : null;
        }
    }
    if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];

    try {
        $sql = "UPDATE ms_opr SET " . implode(', ', $fields) . " WHERE nm_zp = :nm_zp AND st_dk = '1'";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_kas_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get order lines (ms_opr for kd_op=4) with item names
 */
function get_order_lines($conn, $nm_zp, $lg = 1) {
    $im_field = ($lg == 2) ? 'i.im_tb2' : 'i.im_tb';
    $sql = "
        SELECT
            o.nm_zp,
            o.kd_im,
            COALESCE({$im_field}, i.im_tb, '') AS nm_im,
            o.kd_st,
            o.kol_op,
            o.sm_op,
            ROUND(o.kol_op * o.sm_op, 4) AS sm_total,
            o.kol_op1,
            o.textp,
            o.ed_iz
        FROM ms_opr o
            LEFT JOIN sprim i ON o.kd_im = i.kd_im
        WHERE o.nm_zpd = ? AND o.st_dk = '1'
        ORDER BY o.nm_zp
    ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zp]);
        return ['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
    } catch (Exception $e) {
        error_log("get_order_lines error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Get documents linked to a work order number
 */
function get_linked_docs($conn, $nm_zak, $exclude_nm_zp, $lg = 1) {
    $ps_field = ($lg == 2) ? 'ps.im_ps2' : 'ps.im_ps';
    $op_labels = [
        '1' => 'Receiving', '2' => 'Expenditure', '3' => 'Cash/Bank',
        '4' => 'Order',     '5' => 'Selling',      '7' => 'Workshop',
        '9' => 'Discount',
    ];
    $sql = "
        SELECT
            d.nm_zp,
            d.kd_dk,
            d.dt_dk,
            d.kd_op,
            d.st_dk,
            COALESCE({$ps_field}, '') AS nm_ps
        FROM ms_dok d
            LEFT JOIN sprps ps ON d.kd_ps = ps.kd_ps
        WHERE d.nm_zak = ?
          AND d.nm_zp  != ?
          AND d.st_dk = '1'
        ORDER BY d.dt_dk, d.nm_zp
    ";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$nm_zak, $exclude_nm_zp]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // add human label for kd_op
        $labels = ['1'=>'Receiving','2'=>'Expenditure','3'=>'Cash/Bank',
                   '4'=>'Order','5'=>'Selling','7'=>'Workshop','9'=>'Discount'];
        foreach ($rows as &$r) {
            $r['op_name'] = $labels[$r['kd_op']] ?? "Op {$r['kd_op']}";
        }
        return ['success' => true, 'data' => $rows];
    } catch (Exception $e) {
        error_log("get_linked_docs error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Add an order line (ms_opr for kd_op=4)
 */
function add_order_line($conn, $data) {
    $nm_zpd = (int)($data['nm_zpd'] ?? 0);
    if (!$nm_zpd) return ['success' => false, 'error' => 'nm_zpd required'];

    $kd_dk  = trim($data['kd_dk']  ?? '');
    $dt_dk  = trim($data['dt_dk']  ?? '');
    $kd_im  = (int)($data['kd_im']  ?? 0);
    $kd_st  = trim($data['kd_st']  ?? '');
    $kol_op = (float)($data['kol_op'] ?? 0);
    $sm_op  = (float)($data['sm_op']  ?? 0);
    $kol_op1= (float)($data['kol_op1']?? 0);
    $ed_iz  = trim($data['ed_iz']  ?? '');
    $textp  = trim($data['textp']  ?? '');
    $pr_us  = (int)($data['user_id'] ?? 0) ?: null;
    $dt_us  = date('Y-m-d H:i:s');

    try {
        $sql = "INSERT INTO ms_opr
                    (nm_zpd, kd_dk, kd_op, dt_dk, kd_im, kd_st, kol_op, sm_op, kol_op1, ed_iz, textp, st_dk, pr_us, dt_us)
                VALUES
                    (:nm_zpd, :kd_dk, '4', :dt_dk, :kd_im, :kd_st, :kol_op, :sm_op, :kol_op1, :ed_iz, :textp, '1', :pr_us, :dt_us)";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            ':nm_zpd'  => $nm_zpd,
            ':kd_dk'   => $kd_dk,
            ':dt_dk'   => $dt_dk,
            ':kd_im'   => $kd_im ?: null,
            ':kd_st'   => $kd_st ?: null,
            ':kol_op'  => $kol_op,
            ':sm_op'   => $sm_op,
            ':kol_op1' => $kol_op1 ?: null,
            ':ed_iz'   => $ed_iz ?: null,
            ':textp'   => $textp ?: null,
            ':pr_us'   => $pr_us,
            ':dt_us'   => $dt_us,
        ]);
        $nm_zp = (int)$conn->lastInsertId();
        return ['success' => $nm_zp > 0, 'nm_zp' => $nm_zp];
    } catch (Exception $e) {
        error_log("add_order_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update an order line
 */
function update_order_line($conn, $data) {
    $nm_zp = (int)($data['nm_zp'] ?? 0);
    if (!$nm_zp) return ['success' => false, 'error' => 'nm_zp required'];

    $allowed = ['kd_im','kd_st','kol_op','sm_op','kol_op1','ed_iz','textp'];
    $fields  = [];
    $params  = [':nm_zp' => $nm_zp];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $data)) {
            $fields[]    = "$f = :$f";
            $params[":$f"] = $data[$f] !== '' ? $data[$f] : null;
        }
    }
    if (!$fields) return ['success' => false, 'error' => 'Nothing to update'];

    try {
        $sql = "UPDATE ms_opr SET " . implode(', ', $fields) . " WHERE nm_zp = :nm_zp AND st_dk = '1'";
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        return ['success' => true];
    } catch (Exception $e) {
        error_log("update_order_line error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update document comment (text field)
 */
function sql_update_doc_text($conn, $nm_zp, $text) {
    $sql = "UPDATE ms_dok SET text = ? WHERE nm_zp = ?";
    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$text, $nm_zp]);
        return true;
    } catch (Exception $e) {
        error_log("sql_update_doc_text error: " . $e->getMessage());
        return false;
    }
}

/**
 * Update document color (importance marking)
 */
function sql_update_document_color($conn, $doc_id, $color) {
    $sql = "UPDATE ms_dok SET color = ? WHERE kd_dk = ?";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->execute([$color, $doc_id]);
        return true;
    } catch (Exception $e) {
        error_log("sql_update_document_color error: " . $e->getMessage());
        return false;
    }
}

/**
 * get_company_history — быстрый ответ на "мы вам всё оплатили?" без формы
 * параметров/периода (History [F7]). sprps.sm_os — уже поддерживаемое живое
 * сальдо (то же поле использует Debt Report), а не пересчёт из истории —
 * пересчитывать задним числом баланс из документов отдельная и более
 * рискованная задача (см. память report_rollback_mechanism), здесь не нужна.
 *
 * Сумма по документу берётся по-разному в зависимости от типа: товарные
 * документы (kd_op=1,2,5) — kol_op*sm_op1 (сумма по цене продажи/прихода),
 * касса (kd_op=3) — sm_op1-sm_op (нетто по документу).
 */
function get_company_history($conn, $kd_ps, $lg = 1, $limit = 100) {
    $ps_field = ($lg == 2) ? 'im_ps2' : 'im_ps';
    $ch_field = ($lg == 2) ? 'ch.im_ch2' : 'ch.im_ch';

    $companyStmt = $conn->prepare("SELECT kd_ps, {$ps_field} AS im_ps, COALESCE(sm_os, 0) AS sm_os FROM sprps WHERE kd_ps = ?");
    $companyStmt->execute([$kd_ps]);
    $company = $companyStmt->fetch(PDO::FETCH_ASSOC);
    if (!$company) return ['success' => false, 'error' => 'Company not found'];

    $docsStmt = $conn->prepare("
        SELECT
            d.nm_zp, d.kd_dk, d.dt_dk, d.kd_op,
            COALESCE({$ch_field}, '') AS op_name,
            (SELECT SUM(o.kol_op * o.sm_op1) FROM ms_opr o
              WHERE o.nm_zpd = d.nm_zp AND d.kd_op IN ('1','2','5')
                AND (o.pr_dl IS NULL OR o.pr_dl != '1')) AS goods_total,
            (SELECT SUM(COALESCE(o.sm_op1,0) - COALESCE(o.sm_op,0)) FROM ms_opr o
              WHERE o.nm_zpd = d.nm_zp AND d.kd_op = '3'
                AND (o.pr_dl IS NULL OR o.pr_dl != '1')) AS cash_net
        FROM ms_dok d
            LEFT JOIN sprchk ch ON ch.pr_ch = d.pr_ch
        WHERE d.kd_ps = ? AND d.st_dk = '1'
        ORDER BY d.dt_dk DESC, d.nm_zp DESC
        LIMIT " . (int)$limit . "
    ");
    $docsStmt->execute([$kd_ps]);
    $docs = $docsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($docs as &$d) {
        $d['amount'] = $d['kd_op'] === '3' ? (float)$d['cash_net'] : (float)$d['goods_total'];
        unset($d['goods_total'], $d['cash_net']);
    }

    return ['success' => true, 'company' => $company, 'documents' => $docs];
}

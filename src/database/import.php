<?php
//==================================================================================================
// Import — onboarding data load from user-supplied files (import/import.html).
// Users hand over data as plain text (names), never internal codes — this file resolves
// text -> existing code, creating the reference row if it doesn't exist yet. Reused across all
// import targets instead of duplicating the pattern per target.
//==================================================================================================

function import_resolve_ref(PDO $conn, string $table, string $keyField, string $nameField, string $name): int {
    $name = trim($name);
    if ($name === '') return 0;
    // db_table()/db_ident() — injection guard, same as references.php. Callers today
    // only ever pass hardcoded literals, but this function has no whitelist of its
    // own (unlike import_reference_row()'s $allowed list), so guard it here too.
    $qtable = db_table($conn, $table);
    $qkey   = db_ident($keyField);
    $qname  = db_ident($nameField);
    $chk = $conn->prepare("SELECT $qkey FROM $qtable WHERE $qname = ? LIMIT 1");
    $chk->execute([$name]);
    $id = (int)$chk->fetchColumn();
    if ($id) return $id;
    $conn->prepare("INSERT INTO $qtable ($qname) VALUES (?)")->execute([$name]);
    return (int)$conn->lastInsertId();
}

function import_reference_row(PDO $conn, string $table, array $input): array {
    $allowed = ['sprim', 'sprps', 'sprsk', 'sprchk', 'sprus', 'sprka', 'sprsm'];
    if (!in_array($table, $allowed)) return ['success' => false, 'error' => "Table $table not allowed"];

    // Plain fields copied as-is; fields ending in "_text" are names resolved against another table.
    $fieldMap = [
        'sprim'  => ['im_tb', 'im_tb2', 'kd_st'],
        'sprps'  => ['im_ps', 'ad_ps', 'tl_ps', 'eml_ps', 'kn_ps', 'in_ps'],
        'sprsk'  => ['im_sk'],
        'sprchk' => ['im_ch', 'kd_ch'],
        'sprus'  => ['im_p', 'pr_p'],
        'sprka'  => ['im_ka'],
        'sprsm'  => ['im_sm'],
    ];
    $input = ref_hash_password_field($table, $input);   // пароль пользователя — только хешем (A2-11)
    $cols = []; $vals = []; $params = [];
    foreach ($fieldMap[$table] ?? [] as $f) {
        if (isset($input[$f]) && $input[$f] !== '') {
            $cols[] = $f; $vals[] = '?'; $params[] = $input[$f];
        }
    }

    // sprim.kd_tg — товарная группа, приходит текстом (имя группы), не кодом.
    if ($table === 'sprim' && !empty($input['im_tg'])) {
        $kd_tg = import_resolve_ref($conn, 'sprtg', 'kd_tg', 'im_tg', $input['im_tg']);
        if ($kd_tg) { $cols[] = 'kd_tg'; $vals[] = '?'; $params[] = $kd_tg; }
    }

    if (empty($cols)) return ['success' => false, 'error' => 'No fields to insert'];
    try {
        $conn->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")")->execute($params);
        return ['success' => true, 'id' => $conn->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'error' => client_error($e)];
    }
}

function import_stock(PDO $conn, array $input): array {
    $wh_name = trim($input['warehouse_name'] ?? 'Default');
    $kd_ps   = (int)($input['kd_ps'] ?? 0);
    $dt_dk   = $input['dt_dk'] ?? date('Y-m-d');
    $lines   = $input['lines'] ?? [];
    if (empty($lines)) return ['success' => false, 'error' => 'No lines'];

    try {
        $conn->beginTransaction();
        $items_created = 0;
        $groups_created = 0;

        $nm_sk = import_resolve_ref($conn, 'sprsk', 'nm_sk', 'im_sk', $wh_name);

        $pr_us = (int)($input['user_id'] ?? 1);
        $dt_us = date('Y-m-d H:i:s');
        // Номер документа уникален в паре (тип, дата): раньше все импорты назывались 'IMPORT', и два
        // импорта за день давали одинаковые номера (аудит A6-05). kd_dk — varchar(10): IMP1, IMP2…
        $numChk = $conn->prepare("SELECT COUNT(*) FROM ms_dok WHERE kd_op = '1' AND dt_dk = ? AND kd_dk = ?");
        for ($n = 1; ; $n++) {
            $kd_dk_imp = 'IMP' . $n;
            $numChk->execute([$dt_dk, $kd_dk_imp]);
            if ((int)$numChk->fetchColumn() === 0) break;
        }
        $nm_zpd = create_document_header($conn, [
            'kd_dk' => $kd_dk_imp, 'dt_dk' => $dt_dk, 'kd_op' => '1', 'st_dk' => '1',
            'nm_sk' => $nm_sk, 'kd_ps' => $kd_ps, 'pr_us' => $pr_us, 'pr_ch' => 10, 'dt_us' => $dt_us,
        ]);

        $ins = $conn->prepare("INSERT INTO ms_opr (nm_zpd, kd_dk, kd_op, dt_dk, nm_sk, kd_im, kd_st, kol_op, sm_op, sm_op1, ed_iz, kd_tg, pr_op, st_dk, pr_us, dt_us) VALUES (?,?,'1',?,?,?,?,?,?,?,?,?,'+','1',?,?)");
        $lineCount = 0;

        // Предзагрузка справочников в PHP-массив — раньше каждая строка импорта
        // делала 2-4 отдельных SELECT (sprtg по имени, sprim по имени/артикулу),
        // при импорте тысяч товаров это тысячи round-trip'ов к БД. Справочники
        // небольшие (сотни-тысячи строк), читаем один раз до цикла; при создании
        // новой записи внутри цикла — сразу дописываем в тот же массив, чтобы
        // повторное имя в этом же импорте нашлось без обращения к БД.
        $tgMap = [];
        foreach ($conn->query("SELECT im_tg, kd_tg FROM sprtg") as $r) {
            $tgMap[$r['im_tg']] = (int)$r['kd_tg'];
        }
        $imByName = [];
        $imByCode = [];
        foreach ($conn->query("SELECT kd_im, im_tb, kd_st FROM sprim") as $r) {
            if ($r['im_tb'] !== null && $r['im_tb'] !== '') $imByName[$r['im_tb']] = (int)$r['kd_im'];
            if ($r['kd_st'] !== null && $r['kd_st'] !== '') $imByCode[$r['kd_st']] = (int)$r['kd_im'];
        }

        foreach ($lines as $ln) {
            $name  = trim($ln['im_tb'] ?? '');
            $kd_st = trim($ln['kd_st'] ?? '');
            $kol   = (float)($ln['kol_op'] ?? 0);
            $price = (float)($ln['sm_op'] ?? 0);
            $ed    = trim($ln['ed_iz'] ?? '');
            $group = trim($ln['im_tg'] ?? '');
            if ($kol <= 0 && !$name && !$kd_st) continue;

            $kd_tg = 0;
            if ($group) {
                $tgBefore = $tgMap[$group] ?? null;
                if ($tgBefore) {
                    $kd_tg = $tgBefore;
                } else {
                    $conn->prepare("INSERT INTO sprtg (im_tg) VALUES (?)")->execute([$group]);
                    $kd_tg = (int)$conn->lastInsertId();
                    $tgMap[$group] = $kd_tg;
                    $groups_created++;
                }
            }

            $kd_im = 0;
            if ($name) {
                $kd_im = $imByName[$name] ?? 0;
                if (!$kd_im) {
                    $conn->prepare("INSERT INTO sprim (im_tb, kd_st, kd_tg) VALUES (?, ?, ?)")
                         ->execute([$name, $kd_st, $kd_tg]);
                    $kd_im = (int)$conn->lastInsertId();
                    $imByName[$name] = $kd_im;
                    if ($kd_st) $imByCode[$kd_st] = $kd_im;
                    $items_created++;
                }
            } elseif ($kd_st) {
                $kd_im = $imByCode[$kd_st] ?? 0;
            }
            if (!$kd_im || $kol <= 0) continue;

            $ins->execute([$nm_zpd, $kd_dk_imp, $dt_dk, $nm_sk, $kd_im, $kd_st, $kol, $price, $price, $ed, $kd_tg, $pr_us, $dt_us]);
            $lineCount++;
        }
        $conn->commit();

        $processed = false;
        if ($lineCount > 0) {
            $r = process_receiving_doc($conn, $nm_zpd, 1);
            $processed = $r['success'] ?? false;
        }

        return [
            'success' => true, 'nm_zpd' => $nm_zpd, 'lines' => $lineCount,
            'items_created' => $items_created, 'groups_created' => $groups_created,
            'processed' => $processed,
        ];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

function import_bom(PDO $conn, array $input): array {
    $assemblies = $input['assemblies'] ?? [];
    if (empty($assemblies)) return ['success' => false, 'error' => 'No assemblies'];

    try {
        $conn->beginTransaction();
        $asm_created = 0; $comp_added = 0;

        // Та же предзагрузка, что в import_stock() — избегаем 2 SELECT на
        // каждый компонент BOM (имя товара + товарная группа).
        $tgMap = [];
        foreach ($conn->query("SELECT im_tg, kd_tg FROM sprtg") as $r) {
            $tgMap[$r['im_tg']] = (int)$r['kd_tg'];
        }
        $imByName = [];
        foreach ($conn->query("SELECT kd_im, im_tb FROM sprim") as $r) {
            if ($r['im_tb'] !== null && $r['im_tb'] !== '') $imByName[$r['im_tb']] = (int)$r['kd_im'];
        }

        foreach ($assemblies as $asmName => $components) {
            $kd_im_asm = $imByName[trim($asmName)] ?? 0;
            if (!$kd_im_asm) {
                $conn->prepare("INSERT INTO sprim (im_tb) VALUES (?)")->execute([trim($asmName)]);
                $kd_im_asm = (int)$conn->lastInsertId();
                $imByName[trim($asmName)] = $kd_im_asm;
            }

            $chk = $conn->prepare("SELECT nm_zp FROM spriz WHERE kd_im = ? LIMIT 1");
            $chk->execute([$kd_im_asm]);
            $nm_zp_iz = (int)$chk->fetchColumn();
            if (!$nm_zp_iz) {
                $conn->prepare("INSERT INTO spriz (kd_im, km_iz, nm_sk) VALUES (?, ?, 1)")->execute([$kd_im_asm, trim($asmName)]);
                $nm_zp_iz = (int)$conn->lastInsertId();
                $asm_created++;
            } else {
                $conn->prepare("DELETE FROM ms_izd WHERE nm_zpi = ?")->execute([$nm_zp_iz]);
            }

            foreach ($components as $comp) {
                $compName = trim($comp['im_tb'] ?? '');
                $kd_st = trim($comp['kd_st'] ?? '');
                $kl_iz = (float)($comp['kl_iz'] ?? 1);
                $group = trim($comp['im_tg'] ?? '');
                if (!$compName) continue;

                $kd_tg = 0;
                if ($group) {
                    $kd_tg = $tgMap[$group] ?? 0;
                    if (!$kd_tg) {
                        $conn->prepare("INSERT INTO sprtg (im_tg) VALUES (?)")->execute([$group]);
                        $kd_tg = (int)$conn->lastInsertId();
                        $tgMap[$group] = $kd_tg;
                    }
                }

                $kd_im_comp = $imByName[$compName] ?? 0;
                if (!$kd_im_comp) {
                    $conn->prepare("INSERT INTO sprim (im_tb, kd_st, kd_tg) VALUES (?, ?, ?)")->execute([$compName, $kd_st, $kd_tg]);
                    $kd_im_comp = (int)$conn->lastInsertId();
                    $imByName[$compName] = $kd_im_comp;
                }

                $conn->prepare("INSERT INTO ms_izd (nm_zpi, kd_im, kd_st, kl_iz, kd_tg) VALUES (?, ?, ?, ?, ?)")
                     ->execute([$nm_zp_iz, $kd_im_comp, $kd_st, $kl_iz, $kd_tg]);
                $comp_added++;
            }
        }
        $conn->commit();
        return ['success' => true, 'assemblies_created' => $asm_created, 'components_added' => $comp_added];
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => client_error($e)];
    }
}

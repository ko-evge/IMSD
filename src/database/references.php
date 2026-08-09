<?php
//==================================================================================================
// References: generic + dynamic reference CRUD
// Split from database.php for size (see database.php for the loader)
//==================================================================================================

//==================================================================================================
// UNIVERSAL REFERENCE SYSTEM (справочники)
//==================================================================================================

/**
 * Get reference configuration by ID
 * Returns config JSON with list columns, record fields, validation rules
 */
function get_reference_config($conn, $ref_id) {
    try {
        $stmt = $conn->prepare('SELECT * FROM reference_config WHERE ref_id = ? LIMIT 1');
        $stmt->execute([$ref_id]);
        $config = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$config) {
            error_log("Reference config not found: $ref_id");
            return null;
        }

        // Parse JSON config if it's a string
        if (is_string($config['config'])) {
            $config['config'] = json_decode($config['config'], true);
        }

        return $config;
    } catch (Exception $e) {
        error_log("get_reference_config error: " . $e->getMessage());
        return null;
    }
}

/**
 * Get all reference configurations
 * Used to build Directory menu
 */
function get_all_reference_configs($conn) {
    try {
        $stmt = $conn->query('SELECT ref_id, ref_title, ref_table FROM reference_config ORDER BY ref_title');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("get_all_reference_configs error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get reference data (records from reference table)
 * Supports search and filtering
 */
function get_reference_data($conn, $table, $search = '', $limit = 50) {
    try {
        if (empty($table)) {
            return [];
        }
        $qtable = db_table($conn, $table);

        // Get table columns to find the search field
        // (DESCRIBE — MySQL-only; db_table_columns() ветвит на PRAGMA для SQLite)
        $columns = db_table_columns($conn, $qtable);

        // Find search column (prefer 'name', then 'text', then first text column)
        $searchCol = null;
        if (in_array('name', $columns)) {
            $searchCol = 'name';
        } elseif (in_array('text', $columns)) {
            $searchCol = 'text';
        } elseif (in_array('kod', $columns)) {
            $searchCol = 'kod';
        } else {
            // Use first column that's not an ID
            foreach ($columns as $col) {
                if (!preg_match('/(id|_id|kd_)/', $col)) {
                    $searchCol = $col;
                    break;
                }
            }
        }

        // Build WHERE clause
        $where = '';
        $params = [];

        // Filter out deleted records (pr_dl = 1)
        if (in_array('pr_dl', $columns)) {
            $where = "(pr_dl IS NULL OR pr_dl != 1)";
        }

        // Add search filter
        if (!empty($search) && $searchCol) {
            $search = '%' . $search . '%';
            if ($where) {
                $where .= " AND $searchCol LIKE ?";
            } else {
                $where = "$searchCol LIKE ?";
            }
            $params[] = $search;
        }

        // Get total count (without LIMIT)
        $countSql = "SELECT COUNT(*) as total FROM $qtable";
        if ($where) {
            $countSql .= " WHERE " . $where;
        }
        $countStmt = $conn->prepare($countSql);
        $countStmt->execute($params);
        $countResult = $countStmt->fetch(PDO::FETCH_ASSOC);
        $total = $countResult['total'] ?? 0;

        // Build final SQL with LIMIT
        $sql = "SELECT * FROM $qtable";
        if ($where) {
            $sql .= " WHERE " . $where;
        }
        $sql .= " LIMIT $limit";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'data' => $data,
            'total' => $total,
            'limit' => $limit,
            'shown' => count($data)
        ];
    } catch (Exception $e) {
        error_log("get_reference_data error: " . $e->getMessage());
        return [];
    }
}

/**
 * Add new reference record
 */
function add_reference_record($conn, $table, $data) {
    try {
        if (empty($table) || empty($data)) {
            return ['success' => false, 'error' => 'Table or data not specified'];
        }
        $qtable = db_table($conn, $table);

        // Build INSERT query — column names validated via db_ident (injection guard)
        $columns = array_map('db_ident', array_keys($data));
        $placeholders = array_fill(0, count($columns), '?');

        $sql = "INSERT INTO $qtable (" . implode(', ', $columns) . ")
                VALUES (" . implode(', ', $placeholders) . ")";

        $stmt = $conn->prepare($sql);
        $stmt->execute(array_values($data));

        return [
            'success' => true,
            'id' => $conn->lastInsertId(),
            'message' => 'Record added successfully'
        ];
    } catch (Exception $e) {
        error_log("add_reference_record error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update reference record
 */
function update_reference_record($conn, $table, $key_field, $key_value, $data) {
    try {
        if (empty($table) || empty($key_field) || empty($key_value)) {
            return ['success' => false, 'error' => 'Table, key field or key value not specified'];
        }
        $qtable = db_table($conn, $table);
        $qkey   = db_ident($key_field);

        // Build UPDATE query — column / key names validated via db_ident (injection guard)
        $set_clauses = [];
        $values = [];

        foreach ($data as $column => $value) {
            $set_clauses[] = db_ident($column) . " = ?";
            $values[] = $value;
        }

        $values[] = $key_value;

        $sql = "UPDATE $qtable SET " . implode(', ', $set_clauses) . " WHERE $qkey = ?";

        $stmt = $conn->prepare($sql);
        $stmt->execute($values);

        return [
            'success' => true,
            'message' => 'Record updated successfully'
        ];
    } catch (Exception $e) {
        error_log("update_reference_record error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Delete reference record
 */
function delete_reference_record($conn, $table, $key_field, $key_value) {
    try {
        if (empty($table) || empty($key_field) || empty($key_value)) {
            return ['success' => false, 'error' => 'Table, key field or key value not specified'];
        }

        $sql = "DELETE FROM " . db_table($conn, $table) . " WHERE " . db_ident($key_field) . " = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$key_value]);

        return [
            'success' => true,
            'message' => 'Record deleted successfully'
        ];
    } catch (Exception $e) {
        error_log("delete_reference_record error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

//==================================================================================================
// NEW SYSTEM: Dynamic Configuration-based References (sysfl, syspl)
// =============================================================================

/**
 * Get all reference definitions from sysfl
 * Returns list of all available references
 */
function get_all_references_sysfl($conn) {
    try {
        $stmt = $conn->query('
            SELECT im_fe as code, im_fl as name, ds_fl as description
            FROM sysfl
            WHERE pr_dl IS NULL
            ORDER BY im_fl
        ');
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("get_all_references_sysfl error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get all field-to-reference mappings from sys_field_ref
 * Returns map: { field_name -> { ref_table, ref_key, ref_display } }
 */
function get_field_ref_map($conn) {
    try {
        $rows = $conn->query('SELECT field_name, ref_table, ref_key, ref_display FROM sys_field_ref')
                     ->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $row) {
            $map[$row['field_name']] = [
                'ref_table'   => $row['ref_table'],
                'ref_key'     => $row['ref_key'],
                'ref_display' => $row['ref_display'],
            ];
        }
        return ['success' => true, 'data' => $map];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Resolve multiple field codes to display labels in one SQL round-trip per ref_table.
 * Input:  [ { field_name: 'kd_tg', code_value: 5 }, ... ]
 * Output: { 'kd_tg:5' => 'Electronics', ... }
 */
function resolve_ref_labels($conn, $items) {
    if (empty($items)) return ['success' => true, 'data' => []];

    // Load mapping once
    $mapResult = get_field_ref_map($conn);
    if (!$mapResult['success']) return $mapResult;
    $map = $mapResult['data'];

    // Group items by ref_table to minimise queries
    $byTable = [];
    foreach ($items as $item) {
        $fn = $item['field_name'] ?? '';
        $cv = $item['code_value'] ?? null;
        if (!$fn || $cv === null || !isset($map[$fn])) continue;
        $m = $map[$fn];
        $byTable[$m['ref_table']][] = [
            'field_name'  => $fn,
            'code_value'  => $cv,
            'ref_key'     => $m['ref_key'],
            'ref_display' => $m['ref_display'],
        ];
    }

    $labels = [];
    foreach ($byTable as $table => $entries) {
        $codes  = array_unique(array_column($entries, 'code_value'));
        $refKey = $entries[0]['ref_key'];
        $refDis = $entries[0]['ref_display'];
        $ph     = implode(',', array_fill(0, count($codes), '?'));
        try {
            $qt = db_table($conn, $table); $qk = db_ident($refKey); $qd = db_ident($refDis);
            $stmt = $conn->prepare("SELECT $qk, $qd FROM $qt WHERE $qk IN ($ph)");
            $stmt->execute($codes);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $lookup = [];
            foreach ($rows as $row) $lookup[$row[$refKey]] = $row[$refDis];
            foreach ($entries as $e) {
                $key = $e['field_name'] . ':' . $e['code_value'];
                $labels[$key] = $lookup[$e['code_value']] ?? null;
            }
        } catch (Exception $e) { /* skip bad table */ }
    }

    return ['success' => true, 'data' => $labels];
}

/**
 * Get reference structure from syspl
 * Returns field definitions for a reference
 */
function get_reference_structure_syspl($conn, $ref_code) {
    try {
        // Normalize ref_code to uppercase
        $ref_code = strtoupper($ref_code);

        $stmt = $conn->prepare('
            SELECT
                field_code, field_name, field_type, field_format, ref_link,
                required, description, sort_order, readonly
            FROM syspl
            WHERE UPPER(ref_code) = ? AND deleted = 0
            ORDER BY sort_order, field_code
        ');
        $stmt->execute([$ref_code]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("get_reference_structure_syspl error: " . $e->getMessage());
        return [];
    }
}

/**
 * Get reference data dynamically from any table
 * Uses syspl to determine which fields to fetch and how to format them
 */
function get_reference_data_dynamic($conn, $ref_code, $table, $search = '', $limit = 50, $offset = 0, $include_deleted = false) {
    try {
        if (empty($table) || empty($ref_code)) {
            return ['success' => false, 'error' => 'Table or reference code not specified'];
        }
        $qtable = db_table($conn, $table);

        // Normalize ref_code to uppercase
        $ref_code = strtoupper($ref_code);

        // Get field structure
        $fields = get_reference_structure_syspl($conn, $ref_code);
        if (empty($fields)) {
            return ['success' => false, 'error' => 'Reference structure not found'];
        }

        // Build SELECT clause - only requested fields
        $field_codes = array_column($fields, 'field_code');
        $select_fields = implode(', ', array_map(function($f) { return "`$f`"; }, $field_codes));

        // Build WHERE clause for search
        $where = '1=1';
        $params = [];

        if (!empty($search)) {
            // Search in first text field
            $text_fields = array_filter($fields, function($f) {
                return $f['field_type'] === 'text';
            });
            if (!empty($text_fields)) {
                $first_field = reset($text_fields)['field_code'];
                $where = "`$first_field` LIKE ?";
                $params[] = "%$search%";
            }
        }

        // In management mode show all records; in select mode hide soft-deleted
        if (!$include_deleted) {
            $where .= " AND (COALESCE(pr_dl, 0) != 1)";
        }

        // Get total count
        $countStmt = $conn->prepare("SELECT COUNT(*) as total FROM $qtable WHERE $where");
        $countStmt->execute($params);
        $total = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];

        // Get paginated data
        $sql = "SELECT $select_fields FROM $qtable WHERE $where LIMIT ? OFFSET ?";
        $dataStmt = $conn->prepare($sql);
        $dataStmt->execute(array_merge($params, [$limit, $offset]));
        $data = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'success' => true,
            'data' => $data,
            'total' => intval($total),
            'shown' => count($data),
            'limit' => $limit
        ];
    } catch (Exception $e) {
        error_log("get_reference_data_dynamic error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Add reference record dynamically
 * Validates fields according to syspl definition
 */
function add_reference_record_dynamic($conn, $ref_code, $table, $data) {
    try {
        if (empty($table) || empty($data)) {
            return ['success' => false, 'error' => 'Table or data not specified'];
        }
        $qtable = db_table($conn, $table);

        // Get field structure for validation
        $fields = get_reference_structure_syspl($conn, $ref_code);
        if (empty($fields)) {
            return ['success' => false, 'error' => 'Reference structure not found'];
        }

        // Validate required fields
        foreach ($fields as $field) {
            if ($field['required'] && empty($data[$field['field_code']])) {
                return ['success' => false, 'error' => "Required field is empty: {$field['field_name']}"];
            }
        }

        // Prepare INSERT — column names validated via db_ident (injection guard)
        $columns = implode(', ', array_map('db_ident', array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $sql = "INSERT INTO $qtable ($columns) VALUES ($placeholders)";
        $stmt = $conn->prepare($sql);
        $stmt->execute(array_values($data));

        return ['success' => true, 'message' => 'Record added successfully', 'id' => $conn->lastInsertId()];
    } catch (Exception $e) {
        error_log("add_reference_record_dynamic error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Update reference record dynamically
 */
function update_reference_record_dynamic($conn, $ref_code, $table, $key_field, $key_value, $data) {
    try {
        if (empty($table) || empty($data) || empty($key_field) || empty($key_value)) {
            return ['success' => false, 'error' => 'Required parameters not specified'];
        }
        $qtable = db_table($conn, $table);
        $qkey   = db_ident($key_field);

        // Get field structure for validation
        $fields = get_reference_structure_syspl($conn, $ref_code);
        if (empty($fields)) {
            return ['success' => false, 'error' => 'Reference structure not found'];
        }

        // Validate required fields
        foreach ($fields as $field) {
            if ($field['required'] && empty($data[$field['field_code']])) {
                return ['success' => false, 'error' => "Required field is empty: {$field['field_name']}"];
            }
        }

        // Prepare UPDATE — column / key names validated via db_ident (injection guard)
        $set_clause = implode(', ', array_map(function($k) { return db_ident($k) . " = ?"; }, array_keys($data)));
        $sql = "UPDATE $qtable SET $set_clause WHERE $qkey = ?";

        $stmt = $conn->prepare($sql);
        $params = array_merge(array_values($data), [$key_value]);
        $stmt->execute($params);

        return ['success' => true, 'message' => 'Record updated successfully'];
    } catch (Exception $e) {
        error_log("update_reference_record_dynamic error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Delete reference record dynamically (soft-delete)
 * Sets pr_dl=1 instead of physical deletion
 */
function delete_reference_record_dynamic($conn, $table, $key_field, $key_value) {
    try {
        if (empty($table) || empty($key_field) || empty($key_value)) {
            return ['success' => false, 'error' => 'Required parameters not specified'];
        }

        // Soft-delete: mark as deleted instead of physical deletion
        $sql = "UPDATE " . db_table($conn, $table) . " SET pr_dl = '1' WHERE " . db_ident($key_field) . " = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([$key_value]);

        return ['success' => true, 'message' => 'Record marked as deleted successfully'];
    } catch (Exception $e) {
        error_log("delete_reference_record_dynamic error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

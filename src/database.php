<?php
//==================================================================================================
// Database Functions — SQL queries
// Centralized SQL repository (the Delphi-era allsql.php, now in git history)
// Split into domain files under database/ (was one 6200-line file) — loaded here so
// server.php's single `require_once 'database.php'` keeps working unchanged.
//==================================================================================================

require_once __DIR__ . '/database/core.php';
require_once __DIR__ . '/database/references.php';
require_once __DIR__ . '/database/documents.php';
require_once __DIR__ . '/database/rollback.php';
require_once __DIR__ . '/database/correction.php';
require_once __DIR__ . '/database/reservations_sums.php';
require_once __DIR__ . '/database/pos_cash.php';
require_once __DIR__ . '/database/calc.php';
require_once __DIR__ . '/database/locations_events.php';
require_once __DIR__ . '/database/assemblies.php';
require_once __DIR__ . '/database/orders.php';
require_once __DIR__ . '/database/projects.php';
require_once __DIR__ . '/database/taxes.php';
require_once __DIR__ . '/database/import.php';
require_once __DIR__ . '/database/pricelists.php';
require_once __DIR__ . '/database/discounts.php';
require_once __DIR__ . '/database/control_hooks.php';
require_once __DIR__ . '/database/special_ops.php';
require_once __DIR__ . '/database/dictionary.php';
require_once __DIR__ . '/database/api_external.php';

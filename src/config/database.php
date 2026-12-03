<?php
/**
 * Database Configuration — безопасный шаблон, идёт в git БЕЗ реальных
 * учётных данных.
 *
 * Реальные значения — в config/database.local.php (не в git, см.
 * .gitignore) или в переменных окружения (DB_HOST/DB_PORT/DB_NAME/
 * DB_USER/DB_PASS) — например, для деплоя без локального файла.
 * database.local.php имеет приоритет, если существует.
 */

$local = __DIR__ . '/database.local.php';
if (file_exists($local)) {
    return require $local;
}

$config = [
    'host'     => getenv('DB_HOST') ?: 'localhost',
    'port'     => (int)(getenv('DB_PORT') ?: 3306),
    'database' => getenv('DB_NAME') ?: 'ims',
    'username' => getenv('DB_USER') ?: 'root',
    'password' => getenv('DB_PASS') ?: '',
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',

    // Connection options
    'options'  => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => 30,
    ],

    // Pool settings
    'pool'     => [
        'min' => 1,
        'max' => 5,
    ]
];

// Десктоп-сборка (IMSD): база — файл data/ims.sqlite внутри папки. Локального конфига в git нет
// (он для паролей), поэтому без этой ветки копия IMSD с GitHub или из архива искала бы MySQL.
// Переменная DB_HOST явно выбирает MySQL даже при наличии файла.
$sqlite = __DIR__ . '/../data/ims.sqlite';
if (!getenv('DB_HOST') && file_exists($sqlite)) {
    $config['driver'] = 'sqlite';
    $config['path']   = $sqlite;
}

return $config;

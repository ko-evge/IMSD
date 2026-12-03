<?php
/** Переносимые между MySQL и SQLite кусочки SQL для отчётов. */
declare(strict_types=1);

/**
 * Склейка строк в SQL, переносимая между MySQL (CONCAT) и SQLite десктоп-сборки (||; встроенный
 * concat() есть только с SQLite 3.44, на старых сборках отчёты падали — аудит A4-08).
 * Части — готовые SQL-выражения: sql_cat($conn, "'Item #'", "o.kd_im").
 */
function sql_cat(PDO $conn, string ...$parts): string {
    return $conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? '(' . implode(' || ', $parts) . ')'
        : 'CONCAT(' . implode(', ', $parts) . ')';
}

/** Год-месяц «ГГГГ-ММ» из даты: DATE_FORMAT есть только в MySQL, strftime — только в SQLite (аудит A4-06). */
function sql_ym(PDO $conn, string $col): string {
    return $conn->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? "strftime('%Y-%m', $col)"
        : "DATE_FORMAT($col, '%Y-%m')";
}

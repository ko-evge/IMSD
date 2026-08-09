#!/bin/bash
# Запуск IMSD (десктоп-версия IMS, база — локальный файл SQLite, без MySQL).
cd "$(dirname "$0")"

PHP_BIN="php"
if [ -f "php_path.txt" ]; then
    candidate="$(cat php_path.txt | tr -d '\n\r')"
    if [ -x "$candidate" ]; then
        PHP_BIN="$candidate"
    fi
fi

echo "Using PHP: $PHP_BIN"
echo "Starting IMSD on http://127.0.0.1:8010 ..."
"$PHP_BIN" -S 127.0.0.1:8010 -t src src/router.php

#!/bin/bash
# check_setup.sh — проверяет и, где возможно, сам донастраивает компьютер
# для запуска IMSD (Linux/macOS). Ничего не устанавливает без явного
# согласия пользователя (спрашивает y/n перед sudo/brew install).
#
# Если на машине несколько версий PHP (несколько установок, менеджеры версий
# и т.п.), "php" в PATH может отличаться между запусками check_setup.sh и
# start_imsd.sh (разные шеллы/сессии) — тогда проверка проходит на одной
# версии, а реально сервер стартует на другой (см. кейс 2026-07-24: check_setup
# сказал "pdo_sqlite подключено", а вход упал с "could not find driver" —
# сработало на другом php). Чтобы это исключить: (а) найденный путь
# фиксируется в php_path.txt, start_imsd.sh читает оттуда, не ищет заново;
# (б) сама проверка теперь предупреждает, если в PATH несколько РАЗНЫХ по
# версии php, а не просто смотрит на первый найденный.
cd "$(dirname "$0")"

OK="[OK]"
MISS="[--]"
WARN="[!!]"
FAIL=0
PHP_PATH_FILE="php_path.txt"

echo "=== Проверка компьютера для IMSD ==="
echo

OS="$(uname -s)"

# Если php_path.txt уже есть и указывает на рабочий бинарник — уважаем его
# (профи-пользователь или предыдущий запуск), не ищем заново.
PHP_BIN=""
if [ -f "$PHP_PATH_FILE" ]; then
    candidate="$(cat "$PHP_PATH_FILE" | tr -d '\n\r')"
    if [ -x "$candidate" ] && "$candidate" -v >/dev/null 2>&1; then
        PHP_BIN="$candidate"
    fi
fi
if [ -z "$PHP_BIN" ] && command -v php >/dev/null 2>&1; then
    PHP_BIN="$(command -v php)"
fi

has_php() { [ -n "$PHP_BIN" ]; }

install_php() {
    if [ "$OS" = "Linux" ]; then
        if command -v apt-get >/dev/null 2>&1; then
            echo "Установить PHP через apt-get? Потребуется пароль администратора (sudo)."
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo apt-get update && sudo apt-get install -y php-cli php-sqlite3 php-mbstring
            fi
        elif command -v dnf >/dev/null 2>&1; then
            echo "Установить PHP через dnf (Fedora/RHEL)? Потребуется пароль администратора (sudo)."
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo dnf install -y php-cli php-pdo php-mbstring
            fi
        else
            echo "  Автоматическая установка недоступна (нет apt-get/dnf)."
            echo "  Установите PHP вручную для вашего дистрибутива: https://www.php.net/manual/en/install.php"
        fi
    elif [ "$OS" = "Darwin" ]; then
        if command -v brew >/dev/null 2>&1; then
            echo "Установить PHP через Homebrew?"
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                brew install php
            fi
        else
            echo "  Homebrew не найден. Установите его: https://brew.sh"
            echo "  Затем выполните: brew install php"
        fi
    fi
    if command -v php >/dev/null 2>&1; then
        PHP_BIN="$(command -v php)"
    fi
}

echo "1. PHP"
if has_php; then
    PHP_VERSION=$("$PHP_BIN" -r 'echo PHP_VERSION;')
    PHP_MAJOR=$("$PHP_BIN" -r 'echo PHP_MAJOR_VERSION;')
    echo "   $OK Найден: $PHP_BIN (версия $PHP_VERSION)"
    if [ "$PHP_MAJOR" -lt 8 ]; then
        echo "   $MISS Версия слишком старая, нужна 8.1 или новее"
        FAIL=1
    fi
else
    echo "   $MISS PHP не найден"
    install_php
    if has_php; then
        echo "   $OK PHP теперь установлен: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"
    else
        echo "   Установка не выполнена — см. инструкцию в RUN_ME.md"
        FAIL=1
    fi
fi

# Несколько РАЗНЫХ по версии php в PATH — источник именно того бага, который
# уже ловили (проверка проходит на одном, сервер стартует на другом). Не
# блокируем, но явно предупреждаем — professional-пользователь разберётся
# сам, если знает, о чём речь.
if has_php; then
    ALL_PHP=$( { command -v -a php 2>/dev/null || which -a php 2>/dev/null; } | sort -u)
    ALL_PHP_COUNT=$(echo "$ALL_PHP" | grep -c .)
    if [ "$ALL_PHP_COUNT" -gt 1 ]; then
        VERSIONS=""
        while IFS= read -r p; do
            v=$("$p" -r 'echo PHP_VERSION;' 2>/dev/null)
            VERSIONS="$VERSIONS\n     $p -> $v"
        done <<< "$ALL_PHP"
        UNIQUE_VERSIONS=$(echo -e "$VERSIONS" | awk '{print $NF}' | sort -u | grep -c .)
        if [ "$UNIQUE_VERSIONS" -gt 1 ]; then
            echo "   $WARN На компьютере несколько РАЗНЫХ версий PHP в PATH:"
            echo -e "$VERSIONS"
            echo "     Используется: $PHP_BIN. Если что-то не так — возможно,"
            echo "     start_imsd.sh или другая программа берёт другой php."
        fi
    fi
fi
echo

echo "2. Расширение pdo_sqlite (нужно для базы данных)"
if has_php; then
    # Проверяем не только наличие модуля в списке (php -m), а что PDO реально
    # может открыть sqlite-подключение — это не всегда одно и то же (см.
    # комментарий в шапке файла).
    PDO_CHECK=$("$PHP_BIN" -r '
        try { new PDO("sqlite::memory:"); echo "OK"; }
        catch (Throwable $e) { echo "FAIL: " . $e->getMessage(); }
    ' 2>&1)
    if [ "$PDO_CHECK" = "OK" ]; then
        echo "   $OK Подключено и работает"
    else
        echo "   $MISS Не работает ($PDO_CHECK)"
        if [ "$OS" = "Linux" ] && command -v apt-get >/dev/null 2>&1; then
            echo "   Установить php-sqlite3 через apt-get?"
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo apt-get install -y php-sqlite3
            fi
        elif [ "$OS" = "Linux" ] && command -v dnf >/dev/null 2>&1; then
            echo "   Установить php-pdo через dnf (Fedora/RHEL, включает sqlite-драйвер)?"
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo dnf install -y php-pdo
            fi
        fi
        PDO_CHECK2=$("$PHP_BIN" -r '
            try { new PDO("sqlite::memory:"); echo "OK"; }
            catch (Throwable $e) { echo "FAIL: " . $e->getMessage(); }
        ' 2>&1)
        if [ "$PDO_CHECK2" = "OK" ]; then
            echo "   $OK Теперь работает"
        else
            echo "   Не удалось включить автоматически — см. RUN_ME.md"
            echo "   Если на компьютере несколько версий PHP — убедитесь, что"
            echo "   \"$PHP_BIN\" (именно этот путь) содержит расширение pdo_sqlite,"
            echo "   не какая-то другая установленная версия."
            FAIL=1
        fi
    fi
else
    echo "   $MISS Пропущено — сначала нужен PHP"
    FAIL=1
fi
echo

echo "3. Расширение mbstring (нужно для корректной работы с текстом)"
if has_php; then
    if "$PHP_BIN" -m | grep -qi '^mbstring$'; then
        echo "   $OK Подключено"
    else
        echo "   $MISS Не подключено"
        if [ "$OS" = "Linux" ] && command -v apt-get >/dev/null 2>&1; then
            echo "   Установить php-mbstring через apt-get?"
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo apt-get install -y php-mbstring
            fi
        elif [ "$OS" = "Linux" ] && command -v dnf >/dev/null 2>&1; then
            echo "   Установить php-mbstring через dnf?"
            read -p "Установить? (y/n): " ans
            if [ "$ans" = "y" ] || [ "$ans" = "Y" ]; then
                sudo dnf install -y php-mbstring
            fi
        fi
        if "$PHP_BIN" -m | grep -qi '^mbstring$'; then
            echo "   $OK Теперь подключено"
        else
            echo "   Не удалось включить автоматически — см. RUN_ME.md"
            FAIL=1
        fi
    fi
else
    echo "   $MISS Пропущено — сначала нужен PHP"
fi
echo

if has_php; then
    PDO_FINAL=$("$PHP_BIN" -r '
        try { new PDO("sqlite::memory:"); echo "OK"; } catch (Throwable $e) { echo "FAIL"; }
    ' 2>&1)
    if [ "$PDO_FINAL" = "OK" ]; then
        echo "$PHP_BIN" > "$PHP_PATH_FILE"
    fi
fi

echo "4. Файл базы данных — наличие и права на запись"
DB_FILE="src/data/ims.sqlite"
DB_DIR="src/data"
if [ -f "$DB_FILE" ]; then
    echo "   $OK $DB_FILE на месте"
    # SQLite пишет журнал (WAL/rollback) РЯДОМ с файлом — недостаточно,
    # чтобы сам файл был доступен на запись, нужна ещё и папка.
    if [ -w "$DB_FILE" ] && [ -w "$DB_DIR" ]; then
        echo "   $OK Права на запись есть (файл и папка)"
    else
        echo "   $MISS Нет прав на запись — приложение не сможет сохранять данные"
        echo "     Файл: $([ -w "$DB_FILE" ] && echo "можно писать" || echo "НЕЛЬЗЯ писать") — $DB_FILE"
        echo "     Папка: $([ -w "$DB_DIR" ] && echo "можно писать" || echo "НЕЛЬЗЯ писать") — $DB_DIR"
        FAIL=1
    fi
    # Реальный тест-запрос к самому файлу (не :memory:) — ловит битую БД,
    # блокировку другим процессом, проблемы с путём, которые :memory:-тест
    # не покажет.
    if has_php; then
        REAL_DB_CHECK=$("$PHP_BIN" -r '
            try {
                $pdo = new PDO("sqlite:'"$DB_FILE"'");
                $pdo->query("SELECT 1 FROM sqlite_master LIMIT 1");
                echo "OK";
            } catch (Throwable $e) { echo "FAIL: " . $e->getMessage(); }
        ' 2>&1)
        if [ "$REAL_DB_CHECK" = "OK" ]; then
            echo "   $OK Тестовый запрос к самой базе прошёл успешно"
        else
            echo "   $MISS Тестовый запрос к базе не прошёл: $REAL_DB_CHECK"
            FAIL=1
        fi
    fi
else
    echo "   $MISS $DB_FILE не найден — поставка повреждена"
    FAIL=1
fi
echo

echo "5. Порт 8010"
if command -v curl >/dev/null 2>&1 && curl -s -o /dev/null --max-time 1 "http://127.0.0.1:8010"; then
    echo "   $WARN Порт уже занят — возможно, IMSD уже запущен, или порт нужно сменить"
else
    echo "   $OK Свободен"
fi
echo

echo "6. Свободное место на диске"
AVAIL_KB=$(df -Pk . 2>/dev/null | awk 'NR==2 {print $4}')
if [ -n "$AVAIL_KB" ]; then
    AVAIL_MB=$((AVAIL_KB / 1024))
    if [ "$AVAIL_MB" -lt 200 ]; then
        echo "   $MISS Мало места: ${AVAIL_MB}МБ — нужно хотя бы 200МБ с запасом"
        FAIL=1
    else
        echo "   $OK ${AVAIL_MB}МБ свободно"
    fi
else
    echo "   Не удалось проверить (df недоступен) — пропущено"
fi
echo

echo "======================================"
if [ "$FAIL" -eq 0 ]; then
    echo "Всё готово. Запускайте: ./start_imsd.sh"
else
    echo "Есть нерешённые пункты выше — исправьте их (см. RUN_ME.md) и запустите проверку ещё раз."
fi

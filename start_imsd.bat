@echo off
cd /d "%~dp0"
echo Working folder: %CD%
set PHP_EXE=php
if exist php_path.txt (
    set /p PHP_EXE=<php_path.txt
)
echo Using PHP: %PHP_EXE%
echo.
echo Starting IMSD on http://127.0.0.1:8010 ...
"%PHP_EXE%" -S 127.0.0.1:8010 -t src src/router.php
pause

@echo off
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0check_setup.ps1"
if %ERRORLEVEL% NEQ 0 (
    echo.
    echo PowerShell script failed to run properly ^(error code %ERRORLEVEL%^).
    echo Try right-click check_setup.ps1 -^> Run with PowerShell, or ask for help.
    pause
)

@echo off
title teamitcambodia_Marketing - starter
cd /d "%~dp0"

set PHP=C:\xampp\php\php.exe
if not exist "%PHP%" set PHP=php

echo.
echo  ==============================================
echo   teamitcambodia_Marketing - starting...
echo  ==============================================
echo.

rem ---- 1) MySQL (XAMPP) ----
tasklist /FI "IMAGENAME eq mysqld.exe" 2>nul | %SystemRoot%\System32\find.exe /I "mysqld.exe" >nul
if errorlevel 1 (
    echo  [1/4] Starting MySQL...
    if exist "C:\xampp\mysql_start.bat" (
        start "MySQL (XAMPP)" /min cmd /c "C:\xampp\mysql_start.bat"
    ) else (
        echo        Could not find C:\xampp\mysql_start.bat - start MySQL in the XAMPP Control Panel.
    )
    timeout /t 5 /nobreak >nul
) else (
    echo  [1/4] MySQL is already running.
)

rem ---- 2) Web server on http://localhost:8000 ----
netstat -ano | %SystemRoot%\System32\find.exe ":8000 " | %SystemRoot%\System32\find.exe "LISTENING" >nul
if errorlevel 1 (
    echo  [2/4] Starting web server on http://localhost:8000 ...
    start "1. Web server - http://localhost:8000" cmd /k ""%PHP%" artisan serve --host=127.0.0.1 --port=8000"
) else (
    echo  [2/4] Web server is already running on port 8000.
)

rem ---- 3) Queue workers: emails (mail connection) + imports / campaign building (default) ----
echo  [3/4] Starting queue workers (sending emails + imports)...
start "2a. Mail worker - keep open while sending" cmd /k ""%PHP%" artisan queue:work mail --queue=mail --timeout=90 --tries=3"
start "2b. Import worker - keep open while importing" cmd /k ""%PHP%" artisan queue:work database --queue=default --tries=3"

rem ---- 4) Scheduler: scheduled campaigns, automation wait steps ----
echo  [4/4] Starting scheduler...
start "3. Scheduler" cmd /k ""%PHP%" artisan schedule:work"

echo.
echo  Opening http://localhost:8000 in your browser...
timeout /t 3 /nobreak >nul
start "" "http://localhost:8000"

echo.
echo  All started. Keep the 3 black windows open while you use the system.
echo  To stop everything: close those windows.
echo.
timeout /t 8

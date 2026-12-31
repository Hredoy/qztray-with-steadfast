@echo off
REM Runs the 'prints' queue natively on Windows so DirectPrintService can use
REM SumatraPDF/PowerShell to reach the physically attached printer.
REM The web app + 'default' queue continue to run inside Docker; only print
REM jobs are handled here because Docker's Linux container has no path to a
REM printer connected to this machine.

cd /d "%~dp0.."
REM The shop's database is the Docker one, published to this PC only.
set DB_HOST=127.0.0.1
set DB_PORT=3308
:loop
php artisan queue:work database --queue=prints --tries=1 --timeout=120
timeout /t 5 >nul
goto loop

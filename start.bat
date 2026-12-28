@echo off
title DBMaster Studio
cd /d "%~dp0"

set PORT=8090
if not "%~1"=="" set PORT=%~1

echo ============================================================
echo   DBMaster Studio - Manajemen MySQL
echo   Alamat : http://localhost:%PORT%/
echo   Tekan  Ctrl+C untuk berhenti
echo ============================================================

php -S 0.0.0.0:%PORT% server.php
pause

@echo off
where.exe pwsh.exe >nul 2>nul
if errorlevel 1 (
    echo PowerShell 7 is niet gevonden. Open een PowerShell 7-venster en start de Artikelmonitor daar.
    pause
    exit /b 1
)
pwsh.exe -NoProfile -File "%~dp0tools\artikelmonitor.ps1" %*
if errorlevel 1 pause

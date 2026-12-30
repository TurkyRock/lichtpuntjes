@echo off
powershell.exe -NoProfile -File "%~dp0tools\artikelmonitor.ps1" %*
if errorlevel 1 pause

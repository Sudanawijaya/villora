@echo off
setlocal
cd /d "%~dp0"
powershell.exe -NoLogo -NoProfile -File "%~dp0scripts\start-villora.ps1" %*
if errorlevel 1 pause

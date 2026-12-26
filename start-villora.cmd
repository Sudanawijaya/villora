@echo off
setlocal
cd /d "%~dp0"
powershell.exe -NoLogo -NoProfile -ExecutionPolicy RemoteSigned -File "%~dp0scripts\start-villora.ps1" %*
set "launcherExitCode=%ERRORLEVEL%"
if not "%launcherExitCode%"=="0" pause
exit /b %launcherExitCode%

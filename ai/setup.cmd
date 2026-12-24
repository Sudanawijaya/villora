@echo off
setlocal
cd /d "%~dp0"
if not exist ".venv\Scripts\python.exe" (
    py -3.12 -m venv .venv
    if errorlevel 1 goto failed
)
".venv\Scripts\python.exe" -m pip install -r requirements.txt
if errorlevel 1 goto failed
".venv\Scripts\python.exe" -c "import main, uvicorn"
if errorlevel 1 goto failed
echo FastAPI siap. Jalankan start-villora.cmd.
exit /b 0
:failed
echo Periksa Python 3.12 dan koneksi pip. Villora tetap bisa memakai katalog lokal.
pause
exit /b 1

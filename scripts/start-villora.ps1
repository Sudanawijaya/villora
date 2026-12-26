# Local development only. No administrator rights or global PATH changes.
param([switch]$Gemini, [string]$Model, [switch]$Clipboard)
$ErrorActionPreference = 'Stop'
if ($Clipboard -and !$Gemini) { throw '-Clipboard harus digunakan bersama -Gemini.' }
$root = Split-Path $PSScriptRoot -Parent
Set-Location -LiteralPath $root
$homeDir = Join-Path $env:LOCALAPPDATA 'Villora'
$phpDir = Join-Path $homeDir 'php84'
$php = Join-Path $phpDir 'php.exe'
$bin = Join-Path $homeDir 'postgresql17\pgsql\bin'
$pg = Join-Path $bin 'pg_ctl.exe'
$data = Join-Path $homeDir 'pgdata'
$router = Join-Path $root 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$vite = Join-Path $root 'node_modules\vite\bin\vite.js'
$running = @()
function Get-VilloraListener([int]$Port) {
    Get-NetTCPConnection -State Listen -ErrorAction Stop | Where-Object LocalPort -eq $Port
}
function Wait-VilloraHttp([int]$Port, [string]$Route, $Process) {
    for ($i=0; $i -lt 40; $i++) {
        if ($Process.HasExited) { throw "Server $Port berhenti. Periksa log di $homeDir." }
        try {
            $response = Invoke-WebRequest -UseBasicParsing -Uri "http://127.0.0.1:$Port/$Route" -TimeoutSec 2
            if ($response.StatusCode -eq 200) {
                $listener = @(Get-VilloraListener $Port)
                if ($listener.Count -eq 1 -and $listener[0].OwningProcess -eq $Process.Id) { return }
            }
        } catch { Start-Sleep -Milliseconds 250 }
        Start-Sleep -Milliseconds 250
    }
    throw "Server $Port belum siap. Periksa log di $homeDir."
}
foreach ($file in @($php,$pg,$router,$vite,'.env','artisan',"$data\PG_VERSION","$phpDir\php.ini")) {
    try {
        $available = Test-Path -LiteralPath $file -PathType Leaf
    } catch [System.UnauthorizedAccessException] {
        throw "Akses ditolak untuk $file. Jalankan launcher dari akun Windows yang dipakai untuk menyiapkan Villora."
    }
    if (!$available) { throw "Belum tersedia: $file. Selesaikan instalasi lokal Villora." }
}
$guard = [IO.File]::Open((Join-Path $homeDir 'launcher.lock'),'OpenOrCreate','ReadWrite','None')
try {
    $env:Path = "$phpDir;$bin;$env:Path"
    $env:PHPRC = $phpDir
    $env:MAIL_MAILER = "log"
    $env:PHP = $php
    Get-ChildItem Env: | Where-Object Name -Match '^(PG|DB_|DATABASE_URL$|APP_ENV$|APP_CONFIG_CACHE$|PHP_INI_SCAN_DIR$)' | ForEach-Object { Remove-Item -LiteralPath "Env:$($_.Name)" }
    $node = (Get-Command node.exe -CommandType Application).Source
    & $php -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);'
    if ($LASTEXITCODE) { throw 'PHP 8.4.1+ diperlukan.' }
    foreach ($port in 8000,5173) {
        if (Get-VilloraListener $port) { throw "Port $port terpakai. Hentikan terminal Laravel/Vite Villora lama dengan Ctrl+C dahulu. Proses lain tidak dihentikan." }
    }
    & $pg -D $data status
    if ($LASTEXITCODE -eq 3) {
        if (Get-VilloraListener 5433) { throw 'Port 5433 dipakai proses lain.' }
        & $pg -D $data -l "$homeDir\postgres.log" -w start
        if ($LASTEXITCODE) { throw 'PostgreSQL gagal aktif.' }
    } elseif ($LASTEXITCODE) { throw 'Status PostgreSQL tidak dapat diperiksa.' }
    $listeners = @(Get-VilloraListener 5433)
    $pgProcess = [int](Get-Content -LiteralPath "$data\postmaster.pid")[0]
    if ($listeners.Count -ne 1 -or $listeners[0].OwningProcess -ne $pgProcess -or $listeners[0].LocalAddress -ne '127.0.0.1') { throw 'Port 5433 bukan milik PostgreSQL Villora lokal.' }
    & $php scripts/verify-local.php
    if ($LASTEXITCODE) { throw 'Periksa .env lokal dan jalankan php artisan migrate dari shell Villora.' }
    # Optional companion. Never attach to an existing listener or install Python globally.
    $python = Join-Path $root 'ai\.venv\Scripts\python.exe'
    $env:CONCIERGE_URL = 'http://127.0.0.1:8015'
    $env:CONCIERGE_TOKEN = [guid]::NewGuid().ToString('N')
    $aiUnavailable = if (!(Test-Path -LiteralPath $python)) {
        'Python untuk FastAPI belum tersedia. Jalankan .\ai\setup.cmd.'
    } elseif (Get-VilloraListener 8015) {
        'Port 8015 sudah terpakai. Hentikan proses FastAPI Villora lama jika masih berjalan.'
    }
    if (!$aiUnavailable) {
        if ($Gemini) {
            . "$PSScriptRoot\gemini.ps1"
            Enable-VilloraGemini $Model -Clipboard:$Clipboard
        }
        $aiStep = 'verifikasi Gemini'
        try {
            if ($Gemini) {
                & $python "$root\ai\check_gemini.py"
                if ($LASTEXITCODE) { Write-Warning 'Gemini belum terverifikasi. Gunakan sumber lokal jika AI gagal.' }
            }
            $aiStep = 'menjalankan FastAPI'
            # A Windows venv redirector can have a different PID from its listener.
            $interpreter = & $python -I -c 'import sys; print(sys._base_executable)'
            if ($LASTEXITCODE -or !(Test-Path -LiteralPath $interpreter)) { throw 'Python belum siap.' }
            $ai = Start-Process -FilePath $interpreter -ArgumentList '-I -S serve.py' -WorkingDirectory "$root\ai" -WindowStyle Hidden -RedirectStandardOutput "$homeDir\ai.out" -RedirectStandardError "$homeDir\ai.err" -PassThru
            $running += $ai
            Wait-VilloraHttp 8015 'health' $ai
            Write-Host 'Villora Concierge aktif.'
        } catch {
            $env:CONCIERGE_TOKEN = ''
            Write-Warning "Gagal pada tahap $aiStep. Concierge memakai sumber lokal. Log FastAPI: $homeDir\ai.err."
        }
    } else {
        $env:CONCIERGE_TOKEN = ''
        Write-Warning "$aiUnavailable Concierge memakai sumber lokal."
    }
    Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER -ErrorAction SilentlyContinue
    $web = Start-Process -FilePath $php -ArgumentList ('-S 127.0.0.1:8000 "' + $router + '"') -WorkingDirectory "$root\public" -WindowStyle Hidden -RedirectStandardOutput "$homeDir\web.out" -RedirectStandardError "$homeDir\web.err" -PassThru
    $running += $web
    Remove-Item Env:CONCIERGE_TOKEN -ErrorAction SilentlyContinue
    $front = Start-Process -FilePath $node -ArgumentList ('"' + $vite + '" --host 127.0.0.1 --port 5173 --strictPort') -WorkingDirectory $root -WindowStyle Hidden -RedirectStandardOutput "$homeDir\vite.out" -RedirectStandardError "$homeDir\vite.err" -PassThru
    $running += $front
    Wait-VilloraHttp 5173 '@vite/client' $front
    Wait-VilloraHttp 8000 'login' $web
    Start-Process 'http://127.0.0.1:8000/'
    Write-Host 'Villora aktif. Tekan Ctrl+C di sini untuk menghentikan Laravel dan Vite. PostgreSQL tetap aktif.'
    while (!$web.HasExited -and !$front.HasExited) {
        & $php artisan villora:tick
        if ($LASTEXITCODE) { Write-Warning 'Periksa log Laravel untuk proses notifikasi.' }
        Start-Sleep -Seconds 15
    }
    throw 'Salah satu server berhenti.'
} finally {
    Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER -ErrorAction SilentlyContinue
    foreach ($process in $running) {
        if (!$process.HasExited) { $process.Kill(); $process.WaitForExit() }
    }
    if ($front -and (Test-Path -LiteralPath 'public\hot') -and ((Get-Content -Raw 'public\hot').Trim() -eq 'http://127.0.0.1:5173')) {
        Remove-Item -LiteralPath 'public\hot'
    }
    $guard.Dispose()
}

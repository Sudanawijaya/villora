param([switch]$Stop, [switch]$Gemini, [string]$Model, [switch]$Clipboard)
$ErrorActionPreference='Stop'
if ($Clipboard -and (!$Gemini -or $Stop)) { throw '-Clipboard harus digunakan bersama -Gemini untuk memulai demo.' }
Set-Location (Split-Path $PSScriptRoot -Parent)
if (!(Get-Command docker -ErrorAction SilentlyContinue)) { throw 'Buka Docker Desktop dengan Linux containers terlebih dahulu.' }
function New-TourSecret {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    [Convert]::ToBase64String($bytes)
}
if (!(Test-Path .env.tour)) {
    if ($Stop) { throw 'Belum ada konfigurasi tur.' }
    @("TOUR_KEY=base64:$(New-TourSecret)", "TOUR_TOKEN=$(New-TourSecret)", "TOUR_PASSWORD=$(New-TourSecret)", "TOUR_ADMIN=$(New-TourSecret)") | Set-Content .env.tour -Encoding ascii
}
# Only the concierge service receives these variables. The default launch stays offline/simulated.
$env:CONCIERGE_PROVIDER = 'simulator'
$env:GEMINI_API_KEY = ''
$env:GEMINI_MODEL = ''
$code = 1
try {
    if ($Stop) {
        docker compose --env-file .env.tour -f compose.demo.yaml down
        $code = $LASTEXITCODE
    } else {
        if ($Gemini) {
            . "$PSScriptRoot\gemini.ps1"
            Enable-VilloraGemini $Model -Clipboard:$Clipboard
        }
        docker compose --env-file .env.tour -f compose.demo.yaml up -d --build --wait
        $code = $LASTEXITCODE
        if (!$code) {
            if ($Gemini) {
                docker compose --env-file .env.tour -f compose.demo.yaml exec -T concierge python check_gemini.py
                if ($LASTEXITCODE) { Write-Warning 'Gemini belum terverifikasi. Demo tetap berjalan menggunakan sumber lokal bila AI gagal.' }
            }
            Start-Process 'http://127.0.0.1:8888/demo'
        }
    }
} finally {
    Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER -ErrorAction SilentlyContinue
}
exit $code

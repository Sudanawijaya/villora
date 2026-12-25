param([switch]$Stop)
$ErrorActionPreference='Stop'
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
if ($Stop) {
    docker compose --env-file .env.tour -f compose.demo.yaml down
} else {
    docker compose --env-file .env.tour -f compose.demo.yaml up -d --build --wait
    if (!$LASTEXITCODE) { Start-Process 'http://127.0.0.1:8888/demo' }
}
exit $LASTEXITCODE

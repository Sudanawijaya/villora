# Import only in the launcher process. Never persist the key or put it on a command line.
function Test-VilloraGeminiKey([string]$Key) {
    # Basic completeness guard, not authentication. Google verifies the actual key.
    return $Key -cmatch '^[\x21-\x7E]{20,512}$'
}
function Enable-VilloraGemini([string]$Model, [switch]$Clipboard) {
    if ([string]::IsNullOrWhiteSpace($Model)) { $Model = 'gemini-3.5-flash-lite' }
    if ($Model -cnotmatch '^gemini-[a-zA-Z0-9.-]{1,80}$') { throw 'Nama model Gemini tidak valid.' }
    Write-Host "Gemini ($Model): pemeriksaan model dan hingga dua permintaan data sintetis. Penggunaan dapat mengurangi kuota atau dikenai biaya."
    $secret = $null
    $key = $null
    try {
        if ($Clipboard) {
            $key = ([string](Get-Clipboard -Raw -ErrorAction Stop)).Trim()
        } else {
            $secret = Read-Host 'Tempel API key dari Google AI Studio' -AsSecureString
            $key = [Net.NetworkCredential]::new('', $secret).Password.Trim()
        }
        if (!(Test-VilloraGeminiKey $key)) { throw 'API key tidak lengkap atau mengandung karakter tidak valid. Salin ulang key di AI Studio dan jalankan dengan -Gemini -Clipboard.' }
        Write-Host "API key diterima ($($key.Length) karakter). Belum diverifikasi oleh Google."
        $env:GEMINI_API_KEY = $key
        $env:GEMINI_MODEL = $Model
        $env:CONCIERGE_PROVIDER = 'gemini'
    } finally {
        $key = $null
        if ($secret) { $secret.Dispose() }
    }
}

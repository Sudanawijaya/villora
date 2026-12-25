# Import only in the launcher process. Never persist the key or put it on a command line.
function Enable-VilloraGemini([string]$Model) {
    if ([string]::IsNullOrWhiteSpace($Model)) { $Model = 'gemini-3.5-flash-lite' }
    if ($Model -cnotmatch '^gemini-[a-zA-Z0-9.-]{1,80}$') { throw 'Nama model Gemini tidak valid.' }
    Write-Host "Gemini ($Model): dua permintaan data sintetis untuk verifikasi, lalu AI memakai kutipan publik dan agregat laporan. Penggunaan dapat mengurangi kuota atau dikenai biaya."
    $secret = Read-Host 'Tempel API key dari Google AI Studio' -AsSecureString
    try {
        $key = [Net.NetworkCredential]::new('', $secret).Password.Trim()
        if (!$key -or $key -match '\s') { throw 'API key kosong atau mengandung spasi.' }
        $env:GEMINI_API_KEY = $key
        $env:GEMINI_MODEL = $Model
        $env:CONCIERGE_PROVIDER = 'gemini'
    } finally {
        if ($secret) { $secret.Dispose() }
    }
}

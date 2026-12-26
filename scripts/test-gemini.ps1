# Offline launcher checks; no real clipboard content or API key is used.
$ErrorActionPreference = 'Stop'
. "$PSScriptRoot\gemini.ps1"
$fixture = 'not-a-real-google-key-fixture'
function Get-Clipboard {
    [CmdletBinding()]
    param([switch]$Raw)
    return $script:inputValue
}
function Read-Host {
    param([string]$Prompt, [switch]$AsSecureString)
    return ConvertTo-SecureString -String $script:inputValue -AsPlainText -Force
}
try {
    foreach ($bad in '', 'x', ('a' * 19), ('a' * 20 + ' b')) {
        if (Test-VilloraGeminiKey $bad) { throw 'Incomplete key accepted' }
    }
    foreach ($useClipboard in $true, $false) {
        $script:inputValue = 'x'
        $rejected = $false
        try { Enable-VilloraGemini 'gemini-test' -Clipboard:$useClipboard }
        catch {
            if ($_.Exception.Message -notmatch '^API key tidak lengkap') { throw }
            $rejected = $true
        }
        if (!$rejected -or $env:GEMINI_API_KEY) { throw 'Invalid input reached environment' }
        $script:inputValue = $fixture
        Enable-VilloraGemini 'gemini-test' -Clipboard:$useClipboard
        if ($env:GEMINI_API_KEY -cne $fixture -or $env:CONCIERGE_PROVIDER -ne 'gemini' -or $env:GEMINI_MODEL -ne 'gemini-test') {
            throw 'Launcher failed to pass complete fixture to environment'
        }
        Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER
    }
    Write-Host 'Gemini launcher checks passed.'
} finally {
    Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER -ErrorAction SilentlyContinue
}

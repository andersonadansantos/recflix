param(
    [string]$Apk = (Join-Path $PSScriptRoot 'dist\Recflix-1.1-webview.apk'),
    [string]$Log = (Join-Path $PSScriptRoot 'dist\logcat.txt')
)

$ErrorActionPreference = 'Stop'
if (-not (Test-Path $Apk)) { throw "APK não encontrado: $Apk" }
$adb = Get-Command adb -ErrorAction SilentlyContinue
if (-not $adb) {
    $sdk = Get-Content (Join-Path $PSScriptRoot 'local.properties') | Select-String 'sdk.dir=' | ForEach-Object { $_.Line.Substring(8) -replace '\\:', ':' -replace '\\\\', '\' }
    if ($sdk) { $adb = Join-Path $sdk 'platform-tools\adb.exe' }
}
if (-not $adb) { throw "adb não encontrado. Instale o Android SDK Platform Tools." }

& $adb devices
& $adb install -r $Apk
& $adb shell am start -n com.recflix.com.br/.MainActivity
& $adb logcat -c
Write-Host "App aberto. Pressione Ctrl+C após testar login, cadastro, vídeo, back e retry sem rede."
& $adb logcat -v time | Tee-Object -FilePath $Log

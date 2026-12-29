param(
    [string]$Keystore = $env:RECFLIX_KEYSTORE_FILE,
    [string]$StorePassword = $env:RECFLIX_KEYSTORE_PASSWORD,
    [string]$KeyAlias = $env:RECFLIX_KEY_ALIAS,
    [string]$KeyPassword = $env:RECFLIX_KEY_PASSWORD,
    [switch]$SkipTests
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $root

if (-not $Keystore -or -not (Test-Path $Keystore)) {
    throw "Informe -Keystore (ou RECFLIX_KEYSTORE_FILE) com um arquivo .jks existente."
}
if (-not $StorePassword -or -not $KeyAlias -or -not $KeyPassword) {
    throw "Defina RECFLIX_KEYSTORE_PASSWORD, RECFLIX_KEY_ALIAS e RECFLIX_KEY_PASSWORD."
}

$env:RECFLIX_KEYSTORE_FILE = $Keystore
$env:RECFLIX_KEYSTORE_PASSWORD = $StorePassword
$env:RECFLIX_KEY_ALIAS = $KeyAlias
$env:RECFLIX_KEY_PASSWORD = $KeyPassword

$gradlew = Join-Path $root 'gradlew.bat'
$tasks = @('clean')
if (-not $SkipTests) { $tasks += ':app:testReleaseUnitTest' }
$tasks += @(':app:assembleRelease', ':app:bundleRelease')

# Gradle escreve avisos do javac no stderr; nao devemos tratá-los como erro fatal.
$ErrorActionPreference = 'Continue'
& $gradlew @tasks --no-daemon
$gradleExit = $LASTEXITCODE
$ErrorActionPreference = 'Stop'
if ($gradleExit -ne 0) {
    throw "Gradle falhou com código $gradleExit"
}

$dist = Join-Path $root 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null

$apk = Join-Path $root 'app\build\outputs\apk\release\app-release.apk'
$aab = Join-Path $root 'app\build\outputs\bundle\release\app-release.aab'

$gradleFile = Get-Content -LiteralPath (Join-Path $root 'app\build.gradle') -Raw
if ($gradleFile -match "versionName\s+'([^']+)'") {
    $versionName = $Matches[1]
} else {
    $versionName = '1.2-webview'
}

Copy-Item -LiteralPath $apk -Destination (Join-Path $dist "Recflix-$versionName.apk") -Force
Copy-Item -LiteralPath $aab -Destination (Join-Path $dist "Recflix-$versionName.aab") -Force

Get-ChildItem -LiteralPath $dist | Select-Object Name, Length, LastWriteTime

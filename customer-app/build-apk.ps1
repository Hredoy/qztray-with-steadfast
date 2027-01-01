# Builds a signed APK on this PC.
#   .\build-apk.ps1                                  release, talks to https://kawaicart.com
#   .\build-apk.ps1 -ApiUrl http://127.0.0.1:8000    test build against a local server (use `adb reverse tcp:8000 tcp:8000`)
param([string]$ApiUrl = 'https://kawaicart.com')
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$env:JAVA_HOME = (Get-ChildItem 'C:\Program Files\Amazon Corretto' -Directory -Filter 'jdk17*' | Sort-Object Name | Select-Object -Last 1).FullName
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
$keys = "$env:USERPROFILE\.kawaicart-keys"
$keystore = "$keys\kawaiicart-release.jks"
if (-not (Test-Path $keystore)) { throw "Release keystore not found: $keystore (see docs/customer-app/build-notes.md)" }

$env:EXPO_PUBLIC_API_URL = $ApiUrl
$env:NODE_ENV = 'production'
npm ci --include=dev --no-audit --no-fund
if ($LASTEXITCODE) { throw 'npm ci failed' }
npm test
if ($LASTEXITCODE) { throw 'rule check failed' }
npx tsc --noEmit
if ($LASTEXITCODE) { throw 'typecheck failed' }
npx expo prebuild --platform android --clean
if ($LASTEXITCODE) { throw 'prebuild failed' }
# Gradle's architecture property does not filter prebuilt libraries. Test builds keep x86 for emulators,
# and get their own package id so that one handed out by mistake cannot replace the real app.
$gradle = if ($ApiUrl -eq 'https://kawaicart.com') { "android.defaultConfig.ndk.abiFilters 'armeabi-v7a', 'arm64-v8a'" } else { "android.buildTypes.release.applicationIdSuffix '.test'" }
Add-Content android\app\build.gradle "`n$gradle"

# Passed as project properties through the environment, so the password is never on a command line or in a file of the repo.
$password = (Get-Content "$keys\password.txt" -Raw).Trim()
$signing = @{ 'store.file' = $keystore; 'store.password' = $password; 'key.alias' = 'kawaiicart'; 'key.password' = $password }
try {
    foreach ($name in $signing.Keys) { [Environment]::SetEnvironmentVariable("ORG_GRADLE_PROJECT_android.injected.signing.$name", $signing[$name]) }
    Set-Location android
    .\gradlew.bat assembleRelease --no-daemon '-PreactNativeArchitectures=armeabi-v7a,arm64-v8a'
    if ($LASTEXITCODE) { throw 'gradle failed' }
} finally {
    foreach ($name in $signing.Keys) { [Environment]::SetEnvironmentVariable("ORG_GRADLE_PROJECT_android.injected.signing.$name", $null) }
    Set-Location $PSScriptRoot
}

$apk = 'android\app\build\outputs\apk\release\app-release.apk'
$buildTools = (Get-ChildItem "$env:ANDROID_HOME\build-tools" -Directory | Sort-Object Name | Select-Object -Last 1).FullName
$certs = & "$buildTools\apksigner.bat" verify --print-certs $apk
if ($LASTEXITCODE -or ($certs -match 'Android Debug')) { throw "APK is not signed with the release key: $certs" }
$certs | Select-String 'certificate DN|SHA-256'

$version = (Get-Content app.json -Raw | ConvertFrom-Json).expo.version
$suffix = if ($ApiUrl -eq 'https://kawaicart.com') { '' } else { '-test' }
New-Item -ItemType Directory -Force dist | Out-Null
Copy-Item $apk "dist\kawaiicart-$version$suffix.apk" -Force
Get-Item "dist\kawaiicart-$version$suffix.apk" | Select-Object FullName, Length

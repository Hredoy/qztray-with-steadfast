# Runs the shop API on a throwaway SQLite database for testing the app. It never uses .env's database.
param([switch]$Fresh, [int]$Port = 8000)
$ErrorActionPreference = 'Stop'
$repo = Split-Path $PSScriptRoot -Parent
Set-Location $repo
if (-not (Test-Path .env.apptest)) { throw '.env.apptest is missing: without it Laravel would fall back to .env.' }
if (Test-Path bootstrap\cache\config.php) { throw 'Cached config found (bootstrap\cache\config.php): it would override .env.apptest.' }
$state = "$env:USERPROFILE\.kawaicart-apptest"
$db = "$state\db.sqlite"
New-Item -ItemType Directory -Force "$state\storage\app\public", "$state\storage\framework\cache\data", "$state\storage\framework\sessions", "$state\storage\framework\views", "$state\storage\logs" | Out-Null
if ($Fresh -and (Test-Path $db)) { Remove-Item $db }
if (-not (Test-Path $db)) { New-Item -ItemType File $db | Out-Null }
# Real variables beat every .env file; web requests only take the storage path from $_ENV (variables_order=E below).
$env:LARAVEL_STORAGE_PATH = "$state\storage"
$env:APP_ENV = 'apptest'; $env:DB_CONNECTION = 'sqlite'; $env:DB_DATABASE = $db; $env:DB_URL = ''
$inEffect = (php artisan config:show database.default) -join ' '
if ($inEffect -notmatch 'sqlite') { throw "Refusing to continue: database in effect is not SQLite ($inEffect)." }
php artisan migrate --force
if ($LASTEXITCODE) { throw 'migrate failed' }
php artisan db:seed --class=ShopDemoSeeder --force
if ($LASTEXITCODE) { throw 'seed failed' }
Set-Location public
php -d variables_order=EGPCS -S "127.0.0.1:$Port" "$repo\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php"

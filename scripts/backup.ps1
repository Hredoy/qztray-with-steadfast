# Database + uploaded files (product photos, payment screenshots) to E:\happy-backups\daily, newest 14 kept.
# Needs the app container running. Copy the folder off this PC as well: the same disk can fail.
$ErrorActionPreference = 'Stop'
$root = 'E:\happy-backups\daily'
$dir = Join-Path $root (Get-Date -Format 'yyyyMMdd-HHmm')
New-Item -ItemType Directory -Force $dir | Out-Null

# Dumped inside the container and copied out, so PowerShell never re-encodes the SQL.
docker exec happy-app sh -c 'MYSQL_PWD="$DB_PASSWORD" mysqldump -h "$DB_HOST" -u "$DB_USERNAME" --skip-ssl --single-transaction --routines --result-file=/tmp/backup.sql "$DB_DATABASE"'
if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed' }
docker cp happy-app:/tmp/backup.sql "$dir\db.sql"
if ($LASTEXITCODE -ne 0) { throw 'copying the dump failed' }
docker exec happy-app rm /tmp/backup.sql
if (-not ((Get-Content "$dir\db.sql" -Tail 3) -match 'Dump completed')) { throw 'the dump is incomplete' }
docker cp happy-app:/var/www/html/storage/app "$dir\files"
if ($LASTEXITCODE -ne 0) { throw 'copying uploaded files failed' }

# Only folders this script made (dated names inside daily) are ever removed.
Get-ChildItem $root -Directory | Where-Object Name -match '^\d{8}-\d{4}$' | Sort-Object Name -Descending | Select-Object -Skip 14 | Remove-Item -Recurse -Force
Write-Output "Backup written to $dir"

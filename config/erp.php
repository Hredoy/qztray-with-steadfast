<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    | mysqldump binary (falls back to `mysqldump` on PATH) and the folder
    | where erp:backup writes timestamped migration backups.
    */
    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),

    'backup_path' => storage_path('app/migration-backups'),

];

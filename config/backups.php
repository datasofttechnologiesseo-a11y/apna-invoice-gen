<?php

/**
 * The daily copy of the whole database (php artisan backup:database). What a
 * customer downloads under Settings, Backups is separate: their own records.
 */
return [
    'path' => env('DB_BACKUP_PATH') ?: storage_path('app/db-backups'),
    // Days kept. Older ones go only after a new one has been checked.
    'keep_days' => max(2, (int) env('DB_BACKUP_KEEP_DAYS', 14)),
    'mysqldump' => env('DB_BACKUP_MYSQLDUMP', 'mysqldump'),
];

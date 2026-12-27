<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Copy the whole database into a checked, compressed file and remove copies past their time';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $done = $backup->run();
        } catch (\Throwable $e) {
            report($e);
            $this->error('No backup was made: ' . $e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backed up to {$done['file']} (" . number_format($done['bytes'] / 1048576, 2) . " MB). Old copies removed: {$done['removed']}.");

        return self::SUCCESS;
    }
}

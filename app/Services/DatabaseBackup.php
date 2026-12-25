<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Copies the whole database into one compressed file. A copy counts only once
 * it has been read back to its last line; until then it has another name, so
 * a half-written file is never taken for a backup.
 */
class DatabaseBackup
{
    /** @return array{file: string, bytes: int, removed: int} */
    public function run(): array
    {
        $dir = config('backups.path');
        File::ensureDirectoryExists($dir, 0700);
        foreach (glob("{$dir}/*.part") ?: [] as $left) {
            if (filemtime($left) < now()->subHours(6)->getTimestamp()) {
                @unlink($left);
            }
        }

        $driver = DB::connection()->getDriverName();
        $file = $dir . '/db-' . now()->format('Y-m-d-His') . ($driver === 'sqlite' ? '.sqlite' : '.sql') . '.gz';
        $part = $file . '.part';
        try {
            touch($part);
            @chmod($part, 0600);
            match ($driver) {
                'mysql', 'mariadb' => $this->mysql($part),
                'sqlite' => $this->sqlite($part),
                default => throw new RuntimeException("Backups of a {$driver} database are not supported."),
            };
            if (! rename($part, $file)) {
                throw new RuntimeException('The finished backup could not be put in place.');
            }
        } finally {
            if (is_file($part)) {
                @unlink($part);
            }
        }

        return ['file' => $file, 'bytes' => (int) filesize($file), 'removed' => $this->removeOld($dir)];
    }

    /** When the newest backup was made, or null when there is none. */
    public static function latest(): ?Carbon
    {
        $times = array_map('filemtime', glob(config('backups.path') . '/db-*.gz') ?: []);

        return $times ? Carbon::createFromTimestamp(max($times), config('app.timezone')) : null;
    }

    /** No good copy within the last day and a bit. */
    public static function overdue(): bool
    {
        return self::latest()?->lt(now()->subHours(30)) ?? true;
    }

    private function mysql(string $part): void
    {
        $db = DB::connection()->getConfig();
        // A client file (mode 600), so the password never shows in the process list.
        $options = tempnam(sys_get_temp_dir(), 'dbo');
        chmod($options, 0600);
        $quote = fn ($v) => '"' . addcslashes((string) $v, "\\\"") . '"';
        $lines = ['[client]', 'user=' . $quote($db['username'] ?? ''), 'password=' . $quote($db['password'] ?? '')];
        $lines[] = filled($db['unix_socket'] ?? null)
            ? 'socket=' . $quote($db['unix_socket'])
            : 'host=' . $quote(is_array($db['host'] ?? null) ? $db['host'][0] : ($db['host'] ?? '127.0.0.1')) . "\nport=" . (int) ($db['port'] ?? 3306);
        file_put_contents($options, implode("\n", $lines) . "\n");

        $out = gzopen($part, 'wb6');
        $wrote = true;
        $error = '';
        try {
            // One moment in time, without holding up anyone who is working.
            $dump = new Process([
                config('backups.mysqldump'), "--defaults-extra-file={$options}", '--single-transaction', '--quick',
                '--routines', '--triggers', '--no-tablespaces', '--default-character-set=utf8mb4', $db['database'],
            ], timeout: 3600);
            $dump->disableOutput();
            $dump->run(function ($type, $data) use ($out, &$wrote, &$error) {
                if ($type === Process::ERR) {
                    $error = substr($error . $data, -500);
                } elseif (gzwrite($out, $data) !== strlen($data)) {
                    $wrote = false;
                }
            });
        } finally {
            $wrote = gzclose($out) && $wrote;
            @unlink($options);
        }
        if (! $dump->isSuccessful()) {
            throw new RuntimeException('mysqldump did not finish: ' . (trim($error) ?: 'exit code ' . $dump->getExitCode()));
        }
        if (! $wrote) {
            throw new RuntimeException('The backup could not be written. The disk may be full.');
        }
        if (! str_contains($this->lastLines($part), '-- Dump completed')) {
            throw new RuntimeException('The backup is not complete.');
        }
    }

    private function sqlite(string $part): void
    {
        $copy = $part . '.db';
        try {
            DB::connection()->statement('VACUUM INTO ' . DB::connection()->getPdo()->quote($copy));
            $in = fopen($copy, 'rb');
            $out = gzopen($part, 'wb6');
            $bytes = stream_copy_to_stream($in, $out);
            fclose($in);
            if (! gzclose($out) || $bytes !== filesize($copy)) {
                throw new RuntimeException('The backup could not be written. The disk may be full.');
            }
        } finally {
            @unlink($copy);
        }
    }

    /** Reads the whole file back, so a damaged one is noticed today and not on the day it is needed. */
    private function lastLines(string $path): string
    {
        $in = gzopen($path, 'rb');
        $end = '';
        while (! gzeof($in)) {
            $chunk = gzread($in, 1048576);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $end = substr($end . $chunk, -300);
        }
        gzclose($in);

        return $end;
    }

    private function removeOld(string $dir): int
    {
        $before = now()->subDays(config('backups.keep_days'))->getTimestamp();
        $old = array_filter(glob("{$dir}/db-*.gz") ?: [], fn ($f) => filemtime($f) < $before);

        return count(array_filter($old, fn ($f) => @unlink($f)));
    }
}

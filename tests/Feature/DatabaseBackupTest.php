<?php

namespace Tests\Feature;

use App\Services\DatabaseBackup;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The nightly copy of the whole database, which the security page promises. */
class DatabaseBackupTest extends TestCase
{
    private string $dir;

    private string $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/apna-backup-' . uniqid();
        $this->db = tempnam(sys_get_temp_dir(), 'bak');
        config([
            'backups.path' => $this->dir,
            'database.connections.bak' => ['driver' => 'sqlite', 'database' => $this->db, 'prefix' => ''],
            'database.default' => 'bak',
        ]);
        DB::statement('create table notes (body text)');
        DB::table('notes')->insert(['body' => 'शर्मा "Traders"']);
    }

    protected function tearDown(): void
    {
        DB::purge('bak');
        File::deleteDirectory($this->dir);
        @unlink($this->db);
        parent::tearDown();
    }

    private function files(string $like = 'db-*.gz'): array
    {
        return glob("{$this->dir}/{$like}");
    }

    public function test_a_backup_holds_the_records_and_old_ones_are_removed(): void
    {
        File::ensureDirectoryExists($this->dir);
        foreach (['db-old.sqlite.gz' => 15, 'db-recent.sqlite.gz' => 13] as $name => $days) {
            touch("{$this->dir}/{$name}", now()->subDays($days)->getTimestamp());
        }
        $this->artisan('backup:database')->assertExitCode(0);

        $this->assertFileDoesNotExist("{$this->dir}/db-old.sqlite.gz");
        $this->assertFileExists("{$this->dir}/db-recent.sqlite.gz");
        $new = $this->files('db-20*.gz');
        $this->assertCount(1, $new);
        $this->assertSame([], $this->files('*.part*'));
        $copy = "{$this->dir}/copy.sqlite";
        file_put_contents($copy, gzdecode(file_get_contents($new[0])));
        $pdo = new \PDO("sqlite:{$copy}");
        $this->assertSame('शर्मा "Traders"', $pdo->query('select body from notes')->fetchColumn());
        $this->assertFalse(DatabaseBackup::overdue());
    }

    public function test_a_failed_backup_leaves_nothing_behind_and_keeps_the_old_ones(): void
    {
        File::ensureDirectoryExists($this->dir);
        touch("{$this->dir}/db-old.sql.gz", now()->subDays(40)->getTimestamp());
        config([
            'backups.mysqldump' => 'no-such-program',
            'database.connections.bakmy' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'secret-word', 'prefix' => ''],
            'database.default' => 'bakmy',
        ]);
        $this->artisan('backup:database')->doesntExpectOutputToContain('secret-word')->expectsOutputToContain('No backup was made')->assertExitCode(1);

        $this->assertSame(["{$this->dir}/db-old.sql.gz"], $this->files('*'));
        $this->assertTrue(DatabaseBackup::overdue());
    }

    public function test_it_runs_every_night(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'backup:database'));
        $this->assertSame('30 1 * * *', $event?->expression);
        $this->get('/security')->assertSee('backed up automatically every day');
    }

    public function test_the_admin_is_told_when_the_last_backup_is_late(): void
    {
        config(['billing.upi_id' => 'shop@okbank']);
        $view = fn () => preg_replace('/\s+/', ' ', view('admin.partials.backup-status')->render());
        $this->assertStringContainsString('none has been made yet', $view());
        $this->artisan('backup:database')->assertExitCode(0);
        $this->assertStringNotContainsString('role="alert"', $view());
        touch($this->files()[0], now()->subDays(2)->getTimestamp());
        clearstatcache();
        $this->assertStringContainsString('role="alert"', $view());
    }
}

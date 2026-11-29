<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupStatusTest extends TestCase
{
    public function test_fails_when_no_backup_exists(): void
    {
        Storage::fake('local');
        $this->artisan('backup:status')->assertFailed();
    }

    public function test_passes_with_a_fresh_backup(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/db-20261129-020000.sql.gz', str_repeat('x', 500));
        $this->artisan('backup:status')->assertSuccessful();
    }

    public function test_fails_when_latest_backup_is_too_old(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('backups/db-old.sql.gz', str_repeat('x', 500));
        touch(Storage::disk('local')->path('backups/db-old.sql.gz'), now()->subHours(50)->getTimestamp());
        $this->artisan('backup:status')->assertFailed();
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupStatus extends Command
{
    protected $signature = 'backup:status {--max-hours=30 : Batas umur backup terakhir}';
    protected $description = 'Periksa backup database terakhir ada dan tidak terlalu lama (gagal bila tidak)';

    public function handle(): int
    {
        $disk  = Storage::disk('local');
        $files = collect($disk->files('backups'))->filter(fn ($f) => str_ends_with($f, '.sql.gz'));

        if ($files->isEmpty()) {
            return $this->problem('Belum ada file backup di storage/app/private/backups.');
        }

        $latest = $files->sortByDesc(fn ($f) => $disk->lastModified($f))->first();
        $ageH   = (now()->getTimestamp() - $disk->lastModified($latest)) / 3600;
        $size   = round($disk->size($latest) / 1024, 1);

        if ($ageH > (float) $this->option('max-hours')) {
            return $this->problem(sprintf('Backup terakhir (%s) berumur %.1f jam, melewati batas %s jam.', basename($latest), $ageH, $this->option('max-hours')));
        }

        $this->info(sprintf('OK: %s, %.1f jam lalu, %s KB. Total %d file.', basename($latest), $ageH, $size, $files->count()));
        return self::SUCCESS;
    }

    private function problem(string $message): int
    {
        $this->error($message);
        Log::critical('Backup database bermasalah: ' . $message);
        return self::FAILURE;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PrivatizeFiles extends Command
{
    protected $signature = 'files:privatize {--dry-run : Hanya tampilkan file yang akan dipindah}';
    protected $description = 'Pindahkan file sensitif lama dari disk publik ke disk privat';

    public function handle(): int
    {
        $public  = Storage::disk(PrivateFiles::LEGACY_DISK);
        $private = Storage::disk(PrivateFiles::DISK);
        $moved = 0;

        foreach (PrivateFiles::FOLDERS as $folder) {
            foreach ($public->allFiles($folder) as $path) {
                $this->line(($this->option('dry-run') ? '[dry-run] ' : '') . $path);
                if ($this->option('dry-run')) {
                    $moved++;
                    continue;
                }
                $stream = $public->readStream($path);
                if ($stream === null || !$private->writeStream($path, $stream)) {
                    $this->error("Gagal menyalin {$path}");
                    continue;
                }
                if (is_resource($stream)) {
                    fclose($stream);
                }
                $public->delete($path);
                $moved++;
            }
        }

        $this->info("Selesai: {$moved} file " . ($this->option('dry-run') ? 'akan dipindah.' : 'dipindah.'));
        return self::SUCCESS;
    }
}

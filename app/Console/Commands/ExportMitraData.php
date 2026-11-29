<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ExportMitraData extends Command
{
    protected $signature = 'mitra:export {--purge : Setelah ekspor berhasil, hapus baris di tabel Mitra agar tabelnya bisa di-drop oleh migration}';
    protected $description = 'Ekspor riwayat Mitra lama (mitras, mitra_invoices, mitra_invoice_items) ke CSV';

    private const TABLES = ['mitras', 'mitra_invoices', 'mitra_invoice_items'];

    public function handle(): int
    {
        $dir = 'exports/mitra-' . now()->format('Ymd-His');
        $disk = Storage::disk('local');
        $disk->makeDirectory($dir);
        $counts = [];

        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table)) {
                $this->line("Tabel {$table} sudah tidak ada, dilewati.");
                continue;
            }

            $rows = DB::table($table)->orderBy('id')->get();
            $fh = fopen($disk->path("{$dir}/{$table}.csv"), 'w');
            if ($rows->isNotEmpty()) {
                fputcsv($fh, array_keys((array) $rows->first()));
                foreach ($rows as $row) {
                    fputcsv($fh, (array) $row);
                }
            }
            fclose($fh);

            $counts[$table] = $rows->count();
            $this->info("{$table}: {$rows->count()} baris -> storage/app/private/{$dir}/{$table}.csv");
        }

        if ($this->option('purge')) {
            // Anak dulu, induk belakangan (foreign key).
            foreach (array_reverse(self::TABLES) as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
            $this->warn('Baris Mitra dihapus. Jalankan php artisan migrate untuk men-drop tabelnya.');
        } else {
            $this->line('Tanpa --purge: data tidak diubah.');
        }

        return self::SUCCESS;
    }
}

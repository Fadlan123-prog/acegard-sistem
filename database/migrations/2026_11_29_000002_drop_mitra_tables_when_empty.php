<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur Mitra sudah dihapus. Tabelnya baru di-drop bila SEMUA kosong, agar riwayat tidak hilang diam-diam.
 * Ekspor riwayat lama dengan `php artisan mitra:export --purge`, lalu jalankan migrate lagi
 * (migration ini tidak ditandai selesai selama tabel masih berisi).
 */
return new class extends Migration
{
    private const TABLES = ['mitra_invoice_items', 'mitra_invoices', 'mitras'];

    public function up(): void
    {
        $existing = array_values(array_filter(self::TABLES, fn ($t) => Schema::hasTable($t)));

        foreach ($existing as $table) {
            if (DB::table($table)->exists()) {
                Log::warning("Tabel {$table} masih berisi data; tabel Mitra tidak di-drop. Jalankan mitra:export --purge lalu migrate.");
                return;
            }
        }

        foreach ($existing as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // Struktur lama dibuat ulang oleh migration 2026_10_03_*; tidak ada yang dipulihkan di sini.
    }
};

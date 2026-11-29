<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MitraCleanupTest extends TestCase
{
    use RefreshDatabase;

    // Migration drop sudah menghapus tabel Mitra yang kosong di database tes, jadi dibuat ulang minimal di sini.
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('mitra_invoice_items');
        Schema::dropIfExists('mitra_invoices');
        Schema::dropIfExists('mitras');
        Schema::create('mitras', function ($t) { $t->id(); $t->string('name'); $t->timestamps(); });
        Schema::create('mitra_invoices', function ($t) { $t->id(); $t->unsignedBigInteger('mitra_id'); $t->timestamps(); });
        Schema::create('mitra_invoice_items', function ($t) { $t->id(); $t->unsignedBigInteger('mitra_invoice_id'); $t->timestamps(); });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('mitra_invoice_items');
        Schema::dropIfExists('mitra_invoices');
        Schema::dropIfExists('mitras');
        parent::tearDown();
    }

    public function test_export_writes_csv_and_purge_empties_the_tables(): void
    {
        Storage::fake('local');
        DB::table('mitras')->insert(['name' => 'Mitra Lama', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('mitra:export')->assertSuccessful();
        $this->assertSame(1, DB::table('mitras')->count());
        $files = Storage::disk('local')->allFiles('exports');
        $this->assertNotEmpty(array_filter($files, fn ($f) => str_ends_with($f, 'mitras.csv')));

        $this->artisan('mitra:export --purge')->assertSuccessful();
        $this->assertSame(0, DB::table('mitras')->count());
    }

    public function test_drop_migration_keeps_tables_that_still_have_data(): void
    {
        DB::table('mitras')->insert(['name' => 'Mitra Lama', 'created_at' => now(), 'updated_at' => now()]);
        $migration = require database_path('migrations/2026_11_29_000002_drop_mitra_tables_when_empty.php');

        $migration->up();
        $this->assertTrue(Schema::hasTable('mitras'));

        DB::table('mitras')->delete();
        $migration->up();
        $this->assertFalse(Schema::hasTable('mitras'));
        $this->assertFalse(Schema::hasTable('mitra_invoices'));
    }
}

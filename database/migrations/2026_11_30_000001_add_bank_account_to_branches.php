<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('bank_name', 100)->nullable()->after('email');
            $table->string('bank_account_name', 150)->nullable()->after('bank_name');
            $table->string('bank_account_number', 50)->nullable()->after('bank_account_name');
        });

        // Rekening yang sebelumnya tertulis di template invoice per cabang. Hanya mengisi yang masih kosong.
        $known = [
            'bandung'  => ['Bank Central Asia (BCA)', 'Siok Pin', '6565471116'],
            'bengkulu' => ['BRI', 'DIANAWATI', '011501035876504'],
            'pusat'    => ['Bank Central Asia (BCA)', 'Hendy Tanpratama', '8900140747'],
        ];
        foreach ($known as $keyword => [$bank, $name, $number]) {
            DB::table('branches')
                ->whereNull('bank_account_number')
                ->whereRaw('LOWER(name) LIKE ?', ['%' . $keyword . '%'])
                ->update(['bank_name' => $bank, 'bank_account_name' => $name, 'bank_account_number' => $number]);
        }
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'bank_account_name', 'bank_account_number']);
        });
    }
};

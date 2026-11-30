<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['invoices', 'invoice_building', 'ppf_invoices'];

    public function up(): void
    {
        // Invoice dengan dp_number memakai alur Invoice Uang Muka lalu Invoice Utama.
        // Invoice lama dan invoice tanpa DP (pelanggan dadakan) dp_number-nya kosong dan tetap memakai alur langsung.
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('dp_number', 40)->nullable()->unique();
                $t->timestamp('dp_paid_at')->nullable();
                $t->timestamp('final_issued_at')->nullable();
                $t->unsignedBigInteger('final_issued_by')->nullable();
            });
        }

        Schema::table('invoice_payments', function (Blueprint $t) {
            $t->string('kind', 10)->default('payment')->after('amount'); // payment | dp
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', fn (Blueprint $t) => $t->dropColumn('kind'));

        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->dropUnique($table . '_dp_number_unique');
                $t->dropColumn(['dp_number', 'dp_paid_at', 'final_issued_at', 'final_issued_by']);
            });
        }
    }
};

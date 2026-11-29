<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Run every day at 07:00 — sends hutang/piutang/warranty/stock alerts
Schedule::command('notify:scheduled')->dailyAt('07:00');

// Every 1 January — creates the new year's health-claim balance row per
// active employee (carries forward the previous year's allocation; history
// is never overwritten, see ResetHealthBalances).
Schedule::command('claims:reset-health-balances')->yearlyOn(1, 1, '00:30');

// Backup database harian 02:00 (lihat docs/DEPLOY-HOSTINGER.md untuk salinan off-server & uji restore).
Schedule::command('backup:database')->dailyAt('02:00')->withoutOverlapping()
    ->onFailure(fn () => \Illuminate\Support\Facades\Log::critical('Backup database harian GAGAL (backup:database).'));

// Cek pagi: gagal dan tercatat critical bila backup terakhir hilang atau lebih tua dari 30 jam.
Schedule::command('backup:status')->dailyAt('08:00');

// Skor KPI otomatis dihitung ulang tiap jam untuk bulan berjalan.
Schedule::command('kpi:auto-score')->hourly()->withoutOverlapping();

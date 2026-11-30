<?php

namespace App\Support;

use App\Models\Branch;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Data bersama untuk dokumen invoice PDF (mobil, gedung, PPF): alamat, rekening, status, dan riwayat pembayaran. */
class InvoiceDocument
{
    private const METHODS = [
        'cash' => 'Tunai', 'transfer' => 'Transfer', 'credit' => 'Kartu kredit',
        'debit' => 'Kartu debit', 'tokopedia' => 'Tokopedia',
    ];

    public static function idr(int|float|null $n): string
    {
        return 'Rp ' . number_format((int) ($n ?? 0), 0, ',', '.');
    }

    public static function date(mixed $d, string $format = 'j F Y'): string
    {
        if (empty($d)) {
            return '-';
        }

        return Carbon::parse($d)->locale('id')->translatedFormat($format);
    }

    public static function method(?string $m): string
    {
        return $m ? (self::METHODS[$m] ?? ucfirst($m)) : '-';
    }

    public static function address(?Branch $branch): string
    {
        if (! $branch || ! trim((string) $branch->address)) {
            return config('invoice.default_address');
        }

        // Alamat di data cabang sering sudah lengkap. Kota, provinsi, dan kode pos hanya ditambahkan bila belum tertulis di dalamnya.
        $address = trim((string) $branch->address);
        $extra   = collect([$branch->district, $branch->city, $branch->province, $branch->postal_code])
            ->filter(fn ($v) => filled($v) && ! str_contains(mb_strtolower($address), mb_strtolower(trim((string) $v))));

        return $extra->isEmpty() ? $address : $address . ', ' . $extra->implode(', ');
    }

    /** @return array{bank:string,name:string,number:string} */
    public static function bank(?Branch $branch): array
    {
        $default = config('invoice.default_bank');

        if ($branch && filled($branch->bank_account_number)) {
            return [
                'bank'   => $branch->bank_name ?: $default['bank'],
                'name'   => $branch->bank_account_name ?: $default['name'],
                'number' => $branch->bank_account_number,
            ];
        }

        return $default;
    }

    /** 'dp' = Invoice Uang Muka, 'final' = Invoice Utama. Alur DP menampilkan Invoice Uang Muka sampai invoice utama diterbitkan. */
    public static function mode(Model $invoice, ?string $requested = null): string
    {
        if (! $invoice->usesDpFlow()) {
            return 'final';
        }

        return ($requested === 'dp' || ! $invoice->isFinalIssued()) ? 'dp' : 'final';
    }

    /** @return array{key:string,label:string} status khusus Invoice Uang Muka */
    public static function dpStatus(Model $invoice): array
    {
        if ($invoice->isDpPaid()) {
            return ['key' => 'paid', 'label' => 'Uang muka lunas'];
        }

        return $invoice->dpPaidAmount() > 0
            ? ['key' => 'partial', 'label' => 'Uang muka kurang']
            : ['key' => 'unpaid', 'label' => 'Menunggu uang muka'];
    }

    /** @return array{key:string,label:string} paid | partial | unpaid */
    public static function status(Model $invoice): array
    {
        if ($invoice->status === 'void') {
            return ['key' => 'unpaid', 'label' => 'Dibatalkan'];
        }

        $paid = $invoice->status === 'paid' || ! empty($invoice->pelunasan_at ?? null);
        if ($paid) {
            return ['key' => 'paid', 'label' => 'Lunas'];
        }

        $remaining = (int) $invoice->remaining_payment;
        $total     = (int) $invoice->total_price;

        return $remaining < $total
            ? ['key' => 'partial', 'label' => 'Sebagian dibayar']
            : ['key' => 'unpaid', 'label' => 'Belum dibayar'];
    }

    /**
     * Baris pembayaran yang sudah diterima: DP, cicilan tercatat, dan pelunasan lama
     * (invoice lunas sebelum fitur cicilan tidak punya baris pembayaran).
     *
     * @return array<int,array{date:mixed,label:string,method:?string,amount:int}>
     */
    public static function payments(Model $invoice): array
    {
        $rows = [];
        // Alur DP: uang muka tercatat sebagai pembayaran sendiri, jadi tidak ada baris DP bawaan.
        $dp = $invoice->usesDpFlow() ? 0 : (int) ($invoice->downpayment ?? $invoice->down_payment ?? 0);

        if ($dp > 0) {
            $rows[] = ['date' => $invoice->invoice_date, 'label' => 'Uang muka (DP)', 'method' => null, 'amount' => $dp];
        }

        $recorded = 0;
        if (method_exists($invoice, 'payments')) {
            foreach ($invoice->payments()->whereNull('voided_at')->get() as $p) {
                $recorded += (int) $p->amount;
                $rows[] = ['date' => $p->paid_at, 'label' => $p->kind === 'dp' ? 'Uang muka (DP)' : ($p->notes ?: 'Pembayaran'), 'method' => $p->method, 'amount' => (int) $p->amount];
            }
        }

        $implied = (int) $invoice->total_price - $dp - $recorded;
        if (self::status($invoice)['key'] === 'paid' && $implied > 0) {
            $rows[] = ['date' => $invoice->pelunasan_at ?? $invoice->paid_at ?? $invoice->invoice_date, 'label' => 'Pelunasan', 'method' => $invoice->payment_method ?? $invoice->type ?? null, 'amount' => $implied];
        }

        return $rows;
    }

    /** Logo untuk PDF (path berkas) atau untuk pratinjau di browser ($web = true: URL). */
    public static function logoPath(bool $web = false): string
    {
        return $web ? asset(config('invoice.logo_path')) : public_path(config('invoice.logo_path'));
    }

    /** Berkas tanda tangan digital bila sudah diunggah, selain itu null. */
    public static function signaturePath(bool $web = false): ?string
    {
        $relative = config('invoice.signature_path');

        if (! is_file(public_path($relative))) {
            return null;
        }

        return $web ? asset($relative) : public_path($relative);
    }
}

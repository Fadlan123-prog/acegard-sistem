<?php

namespace App\Services;

use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran (termasuk cicilan dan uang muka) untuk invoice mobil, gedung, dan PPF.
 * Pemanggil wajib sudah berada dalam transaksi dan memegang lock baris invoice.
 */
class InvoicePaymentService
{
    /** Total pembayaran aktif (tidak dibatalkan) yang sudah masuk lewat tabel pembayaran. */
    public function paidTotal(Model $invoice): int
    {
        return (int) InvoicePayment::active()
            ->where('payable_type', $invoice::class)
            ->where('payable_id', $invoice->getKey())
            ->sum('amount');
    }

    public function record(Model $invoice, int $amount, ?string $method, ?string $notes = null, string $kind = 'payment'): InvoicePayment
    {
        $remaining = (int) $invoice->remaining_payment;

        if ($amount < 1 || $amount > $remaining) {
            throw ValidationException::withMessages([
                'amount' => 'Jumlah pembayaran harus antara Rp1 dan sisa tagihan Rp' . number_format($remaining, 0, ',', '.') . '.',
            ]);
        }

        $payment = InvoicePayment::create([
            'payable_type' => $invoice::class,
            'payable_id'   => $invoice->getKey(),
            'amount'       => $amount,
            'kind'         => $kind,
            'method'       => $method,
            'paid_at'      => now(),
            'received_by'  => auth()->id(),
            'notes'        => $notes,
        ]);

        $invoice->remaining_payment = $remaining - $amount;
        $invoice->save();

        return $payment;
    }

    /** Bayar uang muka. Setelah DP terpenuhi, dp_paid_at terisi dan pengerjaan boleh dimulai. */
    public function recordDp(Model $invoice, int $amount, ?string $method, ?string $notes = null): InvoicePayment
    {
        if (! $invoice->usesDpFlow()) {
            throw ValidationException::withMessages(['amount' => 'Invoice ini tidak memakai uang muka.']);
        }
        if ($invoice->isDpPaid()) {
            throw ValidationException::withMessages(['amount' => 'Uang muka sudah lunas.']);
        }

        $due = $invoice->dpRemaining();
        if ($amount < 1 || $amount > $due) {
            throw ValidationException::withMessages([
                'amount' => 'Jumlah uang muka harus antara Rp1 dan sisa uang muka Rp' . number_format($due, 0, ',', '.') . '.',
            ]);
        }

        $payment = $this->record($invoice, $amount, $method, $notes, 'dp');

        $invoice->status = 'partial';
        if ($invoice->dpRemaining() === 0) {
            $invoice->dp_paid_at = now();
        }
        $invoice->save();

        return $payment;
    }

    /**
     * Terbitkan Invoice Utama: data sama dengan Invoice Uang Muka, DP sudah diperhitungkan.
     * $workDone dihitung pemanggil (mobil: pekerjaan selesai; gedung dan PPF: konfirmasi admin).
     */
    public function issueFinal(Model $invoice, bool $workDone): void
    {
        if (! $invoice->usesDpFlow()) {
            throw ValidationException::withMessages(['final' => 'Invoice ini tidak memakai uang muka.']);
        }
        if ($invoice->isFinalIssued()) {
            throw ValidationException::withMessages(['final' => 'Invoice utama sudah diterbitkan.']);
        }
        if (! $invoice->isDpPaid()) {
            throw ValidationException::withMessages(['final' => 'Uang muka belum lunas.']);
        }
        if (! $workDone) {
            throw ValidationException::withMessages(['final' => 'Invoice utama baru bisa diterbitkan setelah pekerjaan selesai.']);
        }

        $invoice->final_issued_at = now();
        $invoice->final_issued_by = auth()->id();
        $invoice->save();
    }

    /** Batalkan pembayaran: sisa tagihan kembali naik. Hanya untuk invoice yang belum lunas. */
    public function void(InvoicePayment $payment): void
    {
        $invoice = $payment->payable()->lockForUpdate()->first();

        if ($payment->voided_at !== null) {
            throw ValidationException::withMessages(['payment' => 'Pembayaran ini sudah dibatalkan.']);
        }
        if ($invoice->isStep2Done()) {
            throw ValidationException::withMessages(['payment' => 'Invoice sudah lunas, pembayaran tidak bisa dibatalkan. Hubungi superadmin.']);
        }
        if ($payment->kind === 'dp' && $invoice->isDpPaid() && ($invoice->final_issued_at !== null || $this->workStarted($invoice))) {
            throw ValidationException::withMessages(['payment' => 'Uang muka tidak bisa dibatalkan karena pengerjaan sudah dimulai atau invoice utama sudah terbit.']);
        }

        $payment->update(['voided_at' => now(), 'voided_by' => auth()->id()]);

        $invoice->remaining_payment = (int) $invoice->remaining_payment + $payment->amount;
        $invoice->status = (int) $invoice->remaining_payment < (int) $invoice->total_price ? 'partial' : 'unpaid';

        if ($payment->kind === 'dp' && $invoice->dpRemaining() > 0) {
            $invoice->dp_paid_at = null;
        }
        $invoice->save();
    }

    /** Mobil: pekerjaan sudah diterima teknisi. Jenis lain tidak punya penanda ini. */
    private function workStarted(Model $invoice): bool
    {
        return isset($invoice->work_status) && $invoice->work_status !== 'pending';
    }
}

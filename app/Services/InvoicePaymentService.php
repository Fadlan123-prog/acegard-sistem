<?php

namespace App\Services;

use App\Models\InvoicePayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pembayaran (termasuk cicilan) untuk invoice mobil dan gedung.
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

    public function record(Model $invoice, int $amount, ?string $method, ?string $notes = null): InvoicePayment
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
            'method'       => $method,
            'paid_at'      => now(),
            'received_by'  => auth()->id(),
            'notes'        => $notes,
        ]);

        $invoice->remaining_payment = $remaining - $amount;
        $invoice->save();

        return $payment;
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

        $payment->update(['voided_at' => now(), 'voided_by' => auth()->id()]);

        $invoice->remaining_payment = (int) $invoice->remaining_payment + $payment->amount;
        $invoice->status = (int) $invoice->remaining_payment < (int) $invoice->total_price ? 'partial' : 'unpaid';
        $invoice->save();
    }
}

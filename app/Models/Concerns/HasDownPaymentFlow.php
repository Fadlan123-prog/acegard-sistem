<?php

namespace App\Models\Concerns;

use App\Models\InvoicePayment;

/**
 * Alur Invoice Uang Muka lalu Invoice Utama. Invoice dengan dp_number:
 *  1. Invoice Uang Muka dibuat dan DP harus lunas sebelum pengerjaan dimulai.
 *  2. Setelah pekerjaan selesai, Invoice Utama diterbitkan (data yang sama, DP sudah diperhitungkan).
 * Invoice tanpa dp_number (lama, atau pelanggan dadakan tanpa DP) memakai alur langsung.
 */
trait HasDownPaymentFlow
{
    public function usesDpFlow(): bool
    {
        return $this->dp_number !== null;
    }

    public function isDpPaid(): bool
    {
        return $this->dp_paid_at !== null;
    }

    /** Alur langsung dianggap sudah "terbit". Alur DP baru terbit setelah diterbitkan manual. */
    public function isFinalIssued(): bool
    {
        return ! $this->usesDpFlow() || $this->final_issued_at !== null;
    }

    public function dpAmount(): int
    {
        return (int) ($this->downpayment ?? $this->down_payment ?? 0);
    }

    public function dpPaidAmount(): int
    {
        return (int) InvoicePayment::active()
            ->where('payable_type', static::class)->where('payable_id', $this->getKey())
            ->where('kind', 'dp')->sum('amount');
    }

    public function dpRemaining(): int
    {
        return max(0, $this->dpAmount() - $this->dpPaidAmount());
    }
}

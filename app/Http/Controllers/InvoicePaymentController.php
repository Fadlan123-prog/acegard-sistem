<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceBuilding;
use App\Models\InvoicePayment;
use App\Services\InvoicePaymentService;
use Illuminate\Support\Facades\DB;

class InvoicePaymentController extends Controller
{
    public function __construct(private InvoicePaymentService $payments) {}

    public function void(InvoicePayment $payment)
    {
        $invoice = $payment->payable;
        abort_unless($invoice instanceof Invoice || $invoice instanceof InvoiceBuilding, 404);
        $this->authorizeBranch($invoice);

        DB::transaction(fn () => $this->payments->void($payment));

        return back()->with('success', 'Pembayaran dibatalkan. Sisa tagihan dikembalikan.');
    }

    private function authorizeBranch(Invoice|InvoiceBuilding $invoice): void
    {
        $user = auth()->user();
        if ($user->hasRole('superadmin')) {
            return;
        }

        $invoice->loadMissing('customer');
        $branchId = (int) ($invoice instanceof Invoice ? $invoice->customer?->branch_id : $invoice->branch_id);
        $allowed  = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

        abort_unless(in_array($branchId, $allowed, true), 403);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceBuilding;
use App\Models\InvoicePayment;
use App\Models\PpfInvoice;
use App\Services\DashboardCacheService;
use App\Services\InvoicePaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoicePaymentController extends Controller
{
    private const TYPES = ['car' => Invoice::class, 'building' => InvoiceBuilding::class, 'ppf' => PpfInvoice::class];

    public function __construct(
        private InvoicePaymentService $payments,
        private DashboardCacheService $dashCache,
    ) {}

    public function void(InvoicePayment $payment)
    {
        $invoice = $payment->payable;
        abort_unless($invoice instanceof Invoice || $invoice instanceof InvoiceBuilding || $invoice instanceof PpfInvoice, 404);
        $this->authorizeBranch($invoice);

        DB::transaction(fn () => $this->payments->void($payment));
        $this->bustCaches($invoice);

        return back()->with('success', 'Pembayaran dibatalkan. Sisa tagihan dikembalikan.');
    }

    /** Bayar uang muka (Invoice Uang Muka). Setelah lunas, pengerjaan boleh dimulai. */
    public function payDp(Request $request, string $type, int $id)
    {
        $class = self::TYPES[$type] ?? abort(404);
        $data  = $this->validatePayment($request);

        $this->authorizeBranch($class::findOrFail($id));

        $message = DB::transaction(function () use ($class, $id, $data) {
            $locked = $class::lockForUpdate()->findOrFail($id);
            $amount = isset($data['amount']) ? (int) $data['amount'] : $locked->dpRemaining();

            $this->payments->recordDp($locked, $amount, $data['method'] ?? null, $data['notes'] ?? null);

            return $locked->isDpPaid()
                ? 'Uang muka lunas. Pengerjaan sudah bisa dimulai.'
                : 'Pembayaran uang muka Rp' . number_format($amount, 0, ',', '.') . ' tercatat. Sisa uang muka Rp' . number_format($locked->dpRemaining(), 0, ',', '.') . '.';
        });

        $this->bustCaches($class::findOrFail($id));

        return back()->with('success', $message);
    }

    /** Terbitkan Invoice Utama setelah pekerjaan selesai. Datanya sama dengan Invoice Uang Muka. */
    public function issueFinal(string $type, int $id)
    {
        $class = self::TYPES[$type] ?? abort(404);
        $this->authorizeBranch($class::findOrFail($id));

        DB::transaction(function () use ($class, $id) {
            $locked   = $class::lockForUpdate()->findOrFail($id);
            // Mobil: pekerjaan harus sudah diselesaikan teknisi. Gedung dan PPF tidak punya penanda ini, admin yang memastikan.
            $workDone = $locked instanceof Invoice ? $locked->work_status === 'completed' : true;

            $this->payments->issueFinal($locked, $workDone);
        });

        return back()->with('success', 'Invoice utama diterbitkan. Pembayaran sisa tagihan sudah bisa dicatat.');
    }

    /** Pembayaran sisa tagihan invoice PPF (mobil dan gedung memakai form pelunasan masing-masing). */
    public function payPpf(Request $request, int $id)
    {
        $data = $this->validatePayment($request);
        $this->authorizeBranch(PpfInvoice::findOrFail($id));

        $message = DB::transaction(function () use ($id, $data) {
            $locked = PpfInvoice::lockForUpdate()->findOrFail($id);

            if ($locked->status === 'void') {
                abort(422, 'Invoice PPF yang dibatalkan tidak bisa dibayar.');
            }
            if ($locked->usesDpFlow() && ! $locked->isFinalIssued()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => 'Terbitkan invoice utama terlebih dahulu sebelum mencatat pembayaran sisa tagihan.',
                ]);
            }

            $amount = isset($data['amount']) ? (int) $data['amount'] : (int) $locked->remaining_payment;
            $this->payments->record($locked, $amount, $data['method'] ?? $locked->payment_method, $data['notes'] ?? null);

            $locked->status = (int) $locked->remaining_payment === 0 ? 'paid' : 'partial';
            $locked->save();

            return $locked->status === 'paid'
                ? 'Pelunasan invoice PPF tercatat.'
                : 'Pembayaran Rp' . number_format($amount, 0, ',', '.') . ' tercatat. Sisa tagihan Rp' . number_format((int) $locked->remaining_payment, 0, ',', '.') . '.';
        });

        return back()->with('success', $message);
    }

    private function validatePayment(Request $request): array
    {
        return $request->validate([
            'amount' => ['nullable', 'integer', 'min:1'],
            'method' => ['nullable', 'in:cash,credit,debit,transfer,tokopedia'],
            'notes'  => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function authorizeBranch(Model $invoice): void
    {
        $user = auth()->user();
        if ($user->hasRole('superadmin')) {
            return;
        }

        $branchId = match (true) {
            $invoice instanceof Invoice => (int) ($invoice->loadMissing('customer')->customer?->branch_id),
            default                     => (int) $invoice->branch_id,
        };
        $allowed = $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();

        abort_unless(in_array($branchId, $allowed, true), 403);
    }

    private function bustCaches(Model $invoice): void
    {
        try {
            $customer = $invoice instanceof Invoice ? $invoice->loadMissing('customer')->customer : null;
            $branchId = $customer?->branch_id ?? $invoice->branch_id ?? null;
            if ($branchId) {
                $this->dashCache->invalidate($branchId);
            }
            foreach ([$customer?->tukang_id, $customer?->kenek_id] as $employeeId) {
                if ($employeeId) {
                    $this->dashCache->invalidateTeknisi($employeeId);
                }
            }
        } catch (\Throwable) {
        }
    }
}

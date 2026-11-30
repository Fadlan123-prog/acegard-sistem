<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Product;
use App\Notifications\UnreleasedCommissionAlert;
use App\Services\AditCommissionService;
use App\Services\BranchContext;
use App\Services\CommissionReleaseService;
use App\Services\DashboardCacheService;
use App\Services\DocumentNumberService;
use App\Services\FilmStockPoolService;
use App\Services\InvoiceCalculationService;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceCalculationService $calc,
        private AditCommissionService $aditCommission,
        private CommissionReleaseService $commissionRelease,
        private FilmStockPoolService $filmStock,
        private DocumentNumberService $docNumbers,
        private DashboardCacheService $dashCache,
        private \App\Services\InvoicePaymentService $payments,
        private BranchContext $branch,
    ) {}

    public function create(Customer $customer)
    {
        $customer = Customer::with('invoice')->findOrFail($customer->id);
        $this->authorizeBranchForCustomer($customer);

        $employees = Employee::orderBy('name')->get();
        $products = Product::orderBy('name')->get();

        return view('invoice.create', compact('customer', 'employees', 'products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'    => ['required', 'exists:customers,id'],
            'price'          => ['required', 'integer', 'min:' . config('pricing.minimum_transaction_amount')],
            'discount'       => ['nullable', 'integer', 'min:0', 'lte:price'],
            'downpayment'    => ['nullable', 'integer', 'min:0', 'lte:price'],
            'payment_method' => ['nullable', 'in:cash,credit,transfer,tokopedia'],
            'status'         => ['required', 'in:paid,unpaid,partial'],
            'invoice_number' => ['nullable', 'string', 'max:255', 'unique:invoices,invoice_number'],
            'invoice_date'   => ['required', 'date'],
        ], [
            'price.min' => 'Harga tampak tidak wajar (minimum Rp ' . number_format(config('pricing.minimum_transaction_amount'), 0, ',', '.') . '). Periksa kembali sebelum menyimpan.',
        ]);

        $this->authorizeBranchForCustomer(Customer::findOrFail($data['customer_id']));

        $invoiceDate = Carbon::parse($data['invoice_date'])->format('Y-m-d H:i:s');

        $priceCalc        = $this->calc->calculate((int) $data['price'], (int) ($data['discount'] ?? 0), (int) ($data['downpayment'] ?? 0));
        $price            = $priceCalc['price'];
        $discount         = $priceCalc['discount'];
        $downpayment      = $priceCalc['downpayment'];
        $totalPrice       = $priceCalc['total_price'];
        $remainingPayment = $priceCalc['remaining_payment'];

        // DP lebih dari 0: alur Invoice Uang Muka. DP baru dianggap masuk saat dibayar, jadi sisa tagihan masih penuh.
        // DP 0 (pelanggan dadakan): alur langsung seperti biasa.
        $dpFlow = $downpayment > 0;
        if ($dpFlow) {
            $remainingPayment = $totalPrice;
            $data['status']   = 'unpaid';
        }

        if ($data['status'] === 'paid' && $priceCalc['remaining_payment'] > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'Status Lunas hanya boleh bila DP sudah menutup total harga.',
            ]);
        }

        // Guard against accidental double-submit (double-click / form resubmit) creating
        // two near-identical invoices for the same job. Customers can legitimately have
        // multiple invoices over time (Customer::invoices() is hasMany), so this only
        // blocks an exact-amount duplicate created moments ago, not repeat business.
        $recentDuplicate = Invoice::where('customer_id', $data['customer_id'])
            ->where('price', $price)
            ->where('total_price', $totalPrice)
            ->where('created_at', '>=', now()->subSeconds(30))
            ->first();

        if ($recentDuplicate) {
            return redirect()
                ->route('invoice.show', $recentDuplicate->id)
                ->with('success', 'Invoice ini baru saja tersimpan.');
        }

        $invoiceNumber = !empty($data['invoice_number'])
            ? $data['invoice_number']
            : $this->docNumbers->generate('invoices', 'invoice_number', 'INV');

        $dpNumber = $dpFlow ? $this->docNumbers->generate('invoices', 'dp_number', 'DPI') : null;

        DB::beginTransaction();

        try {
            $invoice = Invoice::create([
                'customer_id'       => (int) $data['customer_id'],
                'invoice_number'    => $invoiceNumber,
                'invoice_date'      => $invoiceDate,
                'payment_method'    => $data['payment_method'] ?? null,
                'price'             => $price,
                'discount'          => $discount,
                'downpayment'       => $downpayment,
                'total_price'       => $totalPrice,
                'remaining_payment' => $remainingPayment,
                'status'            => $data['status'],
                'dp_number'         => $dpNumber,
            ]);

            DB::commit();

            return redirect()
                ->route('invoice.show', $invoice->id)
                ->with('success', $dpFlow
                    ? 'Invoice uang muka dibuat. Catat pembayaran uang muka sebelum pengerjaan dimulai.'
                    : 'Invoice berhasil disimpan. Catat pelunasan lalu rilis komisi.');

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('[Invoice Store] gagal', [
                'message' => $e->getMessage(),
                'data'    => $data,
            ]);

            return back()
                ->with('error', 'Gagal menyimpan invoice: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function show(Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        $invoice->load([
            'customer.branch',
            'customer.customerProducts.part',
            'customer.customerProducts.product',
            'customer.customerProducts.categoryProduct',
            'customer.tukang:id,name',
            'customer.kenek:id,name',
        ]);

        if (!$invoice->customer) {
            abort(404, 'Customer untuk invoice ini tidak ditemukan.');
        }

        $customer = $invoice->customer;

        // Pratinjau memakai template PDF yang sama, jadi tampilannya selalu identik dengan PDF.
        $previewMode = \App\Support\InvoiceDocument::mode($invoice, request('pratinjau'));
        $previewHtml = view('invoice.pdf', [
            'invoice'  => $invoice,
            'customer' => $customer,
            'branch'   => $customer->branch,
            'mode'     => $previewMode,
            'web'      => true,
        ])->render();

        return view('invoice.show', compact('invoice', 'customer', 'previewMode', 'previewHtml'));
    }

    public function edit(Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        if ($invoice->isStep3Done()) {
            return redirect()
                ->route('invoice.show', $invoice->id)
                ->with('error', 'Invoice tidak dapat diubah setelah komisi dirilis.');
        }

        if ($invoice->isStep2Done()) {
            return redirect()
                ->route('invoice.show', $invoice->id)
                ->with('error', 'Invoice yang sudah lunas tidak dapat diubah. Hubungi superadmin jika perlu koreksi.');
        }

        $invoice->load('customer');

        return view('invoice.edit', compact('invoice'));
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        if ($invoice->isStep3Done()) {
            return back()->with('error', 'Invoice tidak dapat diubah setelah komisi dirilis.');
        }

        if ($invoice->isStep2Done()) {
            return back()->with('error', 'Invoice yang sudah lunas tidak dapat diubah harga atau customernya. Hubungi superadmin.');
        }

        $data = $request->validate([
            'customer_id'    => ['required', 'exists:customers,id'],
            'price'          => ['required', 'integer', 'min:0'],
            'discount'       => ['nullable', 'integer', 'min:0', 'lte:price'],
            'downpayment'    => ['nullable', 'integer', 'min:0', 'lte:price'],
            'payment_method' => ['nullable', 'in:cash,credit,transfer,tokopedia'],
            'status'         => ['required', 'in:paid,unpaid,partial'],
            'invoice_number' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('invoices', 'invoice_number')->ignore($invoice->id),
            ],
        ]);

        // invoice_date tidak boleh berubah setelah dibuat — gunakan nilai asli
        $invoiceDate = $invoice->invoice_date;

        $priceCalc        = $this->calc->calculate((int) $data['price'], (int) ($data['discount'] ?? 0), (int) ($data['downpayment'] ?? 0));
        $price            = $priceCalc['price'];
        $discount         = $priceCalc['discount'];
        $downpayment      = $priceCalc['downpayment'];
        $totalPrice       = $priceCalc['total_price'];
        // Cicilan yang sudah masuk tidak boleh hilang saat harga/DP diedit.
        $priceCalc['remaining_payment'] = max(0, $priceCalc['remaining_payment'] - $this->payments->paidTotal($invoice));
        $remainingPayment = $priceCalc['remaining_payment'];
        if ($remainingPayment > 0 && $this->payments->paidTotal($invoice) > 0) {
            $data['status'] = 'partial';
        }

        if ($invoice->usesDpFlow()) {
            if ($invoice->isDpPaid() && (
                (int) $price !== (int) $invoice->price
                || (int) $discount !== (int) $invoice->discount
                || (int) $downpayment !== (int) $invoice->downpayment
            )) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'price' => 'Harga, diskon, dan uang muka sudah disepakati dan tidak bisa diubah setelah uang muka lunas.',
                ]);
            }
            if ($downpayment < 1) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'downpayment' => 'Invoice uang muka harus memiliki DP lebih dari 0.',
                ]);
            }
            // Pada alur DP, uang muka baru dihitung setelah dibayar, bukan dikurangkan otomatis.
            $paid = $this->payments->paidTotal($invoice);
            $priceCalc['remaining_payment'] = max(0, $totalPrice - $paid);
            $remainingPayment = $priceCalc['remaining_payment'];
            $data['status']   = $paid > 0 ? 'partial' : 'unpaid';
        }

        if ($data['status'] === 'paid' && $priceCalc['remaining_payment'] > 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'status' => 'Status Lunas hanya boleh bila DP sudah menutup total harga.',
            ]);
        }

        $invoiceNumber = !empty($data['invoice_number'])
            ? $data['invoice_number']
            : ($invoice->invoice_number ?: $this->docNumbers->generate('invoices', 'invoice_number', 'INV'));

        DB::beginTransaction();

        try {
            $invoice->update([
                'customer_id'       => (int) $data['customer_id'],
                'invoice_number'    => $invoiceNumber,
                'invoice_date'      => $invoiceDate,
                'payment_method'    => $data['payment_method'] ?? null,
                'price'             => $price,
                'discount'          => $discount,
                'downpayment'       => $downpayment,
                'total_price'       => $totalPrice,
                'remaining_payment' => $remainingPayment,
                'status'            => $data['status'],
            ]);

            DB::commit();

            return redirect()
                ->route('invoice.show', $invoice->id)
                ->with('success', 'Invoice berhasil diperbarui.');

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('[Invoice Update] gagal', [
                'message'    => $e->getMessage(),
                'invoice_id' => $invoice->id,
                'data'       => $data,
            ]);

            return back()
                ->with('error', 'Gagal memperbarui invoice: ' . $e->getMessage())
                ->withInput();
        }
    }

    public function recordPelunasan(Request $request, Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        if ($invoice->usesDpFlow() && ! $invoice->isFinalIssued()) {
            return back()->with('error', 'Terbitkan invoice utama terlebih dahulu sebelum mencatat pelunasan.');
        }

        $data = $request->validate([
            'payment_method' => ['nullable', 'in:cash,credit,transfer,tokopedia'],
            'amount'         => ['nullable', 'integer', 'min:1'],
            'notes'          => ['nullable', 'string', 'max:255'],
        ]);
        $requested = isset($data['amount']) ? (int) $data['amount'] : null;

        // Pembayaran sebagian (kurang dari sisa tagihan) tidak menyelesaikan invoice,
        // jadi tidak ditahan QC. QC hanya menahan pelunasan penuh dan potong stok.
        $isPartial = !$invoice->isStep2Done() && $requested !== null && $requested < (int) $invoice->remaining_payment;

        if (!$isPartial && $invoice->isQcBlocking()) {
            $message = $invoice->isQcFailed()
                ? 'Invoice belum bisa dilunasi — QC ditolak dan menunggu perbaikan teknisi.' . ($invoice->qc_notes ? ' Catatan: ' . $invoice->qc_notes : '')
                : 'Invoice belum bisa dilunasi — menunggu pemeriksaan QC dari supervisor.';

            return back()->with('error', $message);
        }

        // Both pelunasan AND stock deduction are done — nothing left to do.
        if ($invoice->isStep2Done() && $invoice->isStockDeducted()) {
            return back()->with('error', 'Pelunasan sudah dicatat dan stok sudah dipotong sebelumnya.');
        }

        $now = now();

        // Tahap 1: Catat pembayaran — commit terpisah agar tidak ikut rollback jika stok gagal
        $partialMessage = null;
        try {
            DB::beginTransaction();
            // Baca ulang dengan lock: dua request bersamaan (double-click) tidak boleh
            // sama-sama mencatat pembayaran yang sama.
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if (!$locked->isStep2Done()) {
                $method = $data['payment_method'] ?? $locked->payment_method;
                $amount = $requested ?? (int) $locked->remaining_payment;

                if ($amount > 0) {
                    $this->payments->record($locked, $amount, $method, $data['notes'] ?? null);
                }

                if ((int) $locked->remaining_payment === 0) {
                    $locked->update([
                        'status'         => 'paid',
                        'paid_at'        => $now,
                        'pelunasan_at'   => $now,
                        'pelunasan_by'   => auth()->id(),
                        'payment_method' => $method,
                    ]);
                } else {
                    $locked->update(['status' => 'partial', 'payment_method' => $method]);
                    $partialMessage = 'Pembayaran Rp' . number_format($amount, 0, ',', '.')
                        . ' tercatat. Sisa tagihan Rp' . number_format((int) $locked->remaining_payment, 0, ',', '.') . '.';
                }
            }
            DB::commit();
            $invoice->refresh();
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal mencatat pelunasan: ' . $e->getMessage());
        }

        if ($partialMessage !== null) {
            $this->bustInvoiceCaches($invoice);
            return back()->with('success', $partialMessage);
        }

        // Tahap 2: Potong stok kaca film — gagal tidak membatalkan pembayaran.
        // $stockOutcome dipakai untuk pesan akhir: done | none (tidak ada produk) | failed.
        $stockOutcome = $invoice->isStockDeducted() ? 'done' : 'none';
        $stockError = null;
        if (!$invoice->isStockDeducted()) {
            try {
                $invoice->loadMissing('customer.customerProducts');
                $customer = $invoice->customer;

                if ($customer && $customer->customerProducts->isNotEmpty()) {
                    $carProducts = $customer->customerProducts->map(fn ($cp) => [
                        'customer_product' => $cp,
                        'data' => [
                            'product_id'          => $cp->product_id,
                            'category_product_id' => $cp->category_product_id,
                            'part_id'             => $cp->part_id,
                        ],
                    ])->toArray();

                    DB::beginTransaction();
                    // Cek ulang di bawah lock agar stok tidak terpotong dua kali.
                    $lockedForStock = Invoice::lockForUpdate()->findOrFail($invoice->id);
                    if (!$lockedForStock->isStockDeducted()) {
                        $this->filmStock->consumeForCar($customer, $carProducts, $customer->install_type ?? 'fullset');
                        $lockedForStock->update([
                            'stock_deducted_at' => $now,
                            'stock_deducted_by' => auth()->id(),
                        ]);
                    }
                    DB::commit();
                    $stockOutcome = 'done';
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                $stockOutcome = 'failed';
                $stockError = $e->getMessage();
                \Illuminate\Support\Facades\Log::warning('[recordPelunasan] Stok gagal dipotong', [
                    'invoice_id' => $invoice->id,
                    'error'      => $e->getMessage(),
                ]);
                // Pelunasan tetap berhasil — stok bisa dipotong ulang lewat tombol "Potong Stok Ulang"
            }
        }

        $this->bustInvoiceCaches($invoice);

        // Notify admins: commission not yet released
        try {
            $admins = User::whereHas('roles', fn($q) => $q->whereIn('name', ['superadmin', 'admin']))->get();
            \Illuminate\Support\Facades\Notification::send(
                $admins,
                new UnreleasedCommissionAlert($invoice)
            );
        } catch (\Throwable) {
            // Notification failure must never cancel pelunasan
        }

        if ($stockOutcome === 'failed') {
            return back()->with('warning', 'Pelunasan tercatat, tetapi STOK BELUM TERPOTONG: ' . $stockError
                . ' Perbaiki stok lalu tekan "Potong Stok Ulang" di invoice ini.');
        }

        if ($stockOutcome === 'none') {
            return back()->with('warning', 'Pelunasan tercatat. Stok tidak dipotong karena customer ini belum punya produk film terdaftar.');
        }

        return back()->with('success', 'Pelunasan berhasil dicatat dan stok terpotong. Silakan rilis komisi.');
    }

    /** Bust cache dashboard cabang dan teknisi setelah ada perubahan pembayaran/status invoice. */
    private function bustInvoiceCaches(Invoice $invoice): void
    {
        try {
            $invoice->loadMissing('customer');
            $customer = $invoice->customer;
            $branchId = $customer?->branch_id ?? $this->branch->idOrNull();
            if ($branchId) {
                $this->dashCache->invalidate($branchId);
            }
            if ($customer?->tukang_id) {
                $this->dashCache->invalidateTeknisi($customer->tukang_id);
            }
            if ($customer?->kenek_id) {
                $this->dashCache->invalidateTeknisi($customer->kenek_id);
            }
        } catch (\Throwable) {}
    }

    public function releaseCommission(Request $request, Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        if (!$invoice->isStep2Done()) {
            return back()->with('error', 'Pelunasan belum dicatat. Selesaikan step 2 terlebih dahulu.');
        }

        $lebaran = $request->boolean('lebaran');
        // Tarif Lebaran (2x) hanya boleh diaktifkan superadmin/owner dan dicatat di log.
        abort_if($lebaran && ! auth()->user()->hasAnyRole(['superadmin', 'owner']), 403, 'Hanya superadmin/owner yang boleh memakai tarif Lebaran.');
        if ($lebaran) {
            Log::warning('[Komisi] Tarif Lebaran dipakai', ['invoice_id' => $invoice->id, 'user_id' => auth()->id()]);
        }

        try {
            DB::beginTransaction();

            // Re-read with a pessimistic lock to prevent concurrent double-release.
            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);

            if ($locked->isStep3Done()) {
                DB::rollBack();
                return back()->with('error', 'Komisi sudah pernah dirilis untuk invoice ini.');
            }

            $this->commissionRelease->release($locked, auth()->id(), $lebaran);
            DB::commit();

            $note = $lebaran ? ' (Rate Lebaran)' : '';
            return back()->with('success', "Komisi berhasil dirilis{$note}.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal merilis komisi: ' . $e->getMessage());
        }
    }

    /**
     * Reset dan rilis ulang komisi — hanya superadmin.
     * Digunakan untuk memperbaiki komisi yang salah (mis. mobil ke-2 dapat fullset bukan fullset_ekstra).
     */
    public function rereleaseCommission(Request $request, Invoice $invoice)
    {
        if (! auth()->user()->hasRole('superadmin')) {
            abort(403, 'Hanya superadmin yang dapat merilis ulang komisi.');
        }

        $this->authorizeBranchForInvoice($invoice);

        if (! $invoice->isStep2Done()) {
            return back()->with('error', 'Pelunasan belum dicatat.');
        }

        $lebaran = $request->boolean('lebaran');
        // Tarif Lebaran (2x) hanya boleh diaktifkan superadmin/owner dan dicatat di log.
        abort_if($lebaran && ! auth()->user()->hasAnyRole(['superadmin', 'owner']), 403, 'Hanya superadmin/owner yang boleh memakai tarif Lebaran.');
        if ($lebaran) {
            Log::warning('[Komisi] Tarif Lebaran dipakai', ['invoice_id' => $invoice->id, 'user_id' => auth()->id()]);
        }

        try {
            DB::beginTransaction();

            $locked = Invoice::lockForUpdate()->findOrFail($invoice->id);

            // Komisi yang sudah dibayar / masuk batch pencairan tidak boleh dihapus.
            $alreadyPaidOut = DB::table('commissions')
                ->where('invoice_id', $locked->id)
                ->where(fn ($q) => $q->where('status', 'paid')->orWhereNotNull('commission_payment_batch_id'))
                ->exists();
            if ($alreadyPaidOut) {
                DB::rollBack();
                return back()->with('error', 'Komisi invoice ini sudah dibayarkan/masuk batch pencairan, tidak bisa dirilis ulang.');
            }

            // Hapus semua komisi lama untuk invoice ini
            DB::table('commissions')
                ->where('invoice_id', $locked->id)
                ->delete();

            // Hapus komisi customer yang tidak linked invoice (flow lama)
            if ($locked->customer_id) {
                DB::table('commissions')
                    ->where('customer_id', $locked->customer_id)
                    ->whereNull('invoice_id')
                    ->whereIn('role', ['installer', 'marketing', 'adit_override', 'teknisi', 'kenek'])
                    ->delete();
            }

            // Reset flag released agar release() bisa jalan
            $locked->update(['commission_released_at' => null, 'commission_released_by' => null]);

            $this->commissionRelease->release($locked, auth()->id(), $lebaran);

            DB::commit();

            $note = $lebaran ? ' (Rate Lebaran)' : '';
            return back()->with('success', "Komisi berhasil dirilis ulang{$note}.");
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal rilis ulang: ' . $e->getMessage());
        }
    }

    public function destroy(Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        if ($invoice->payments()->whereNull('voided_at')->exists()) {
            return back()->with('error', 'Invoice yang sudah menerima pembayaran tidak bisa dihapus. Batalkan pembayarannya dulu bila salah catat.');
        }

        if ($invoice->isStep2Done()) {
            return back()->with('error',
                'Invoice yang sudah lunas tidak dapat dihapus. Gunakan fitur koreksi atau hubungi superadmin.');
        }

        DB::beginTransaction();

        try {
            DB::table('commissions')
                ->where('invoice_id', $invoice->id)
                ->delete();

            $invoice->delete();

            DB::commit();

            return redirect()
                ->route('customer.index')
                ->with('success', 'Invoice berhasil dihapus.');

        } catch (\Throwable $e) {
            DB::rollBack();

            return back()
                ->with('error', 'Gagal menghapus invoice: ' . $e->getMessage());
        }
    }

    public function download(Invoice $invoice)
    {
        $this->authorizeBranchForInvoice($invoice);

        $invoice->load([
            'customer.branch',
            'customer.customerProducts.part',
            'customer.customerProducts.product',
            'customer.customerProducts.categoryProduct',
            'customer.tukang:id,name',
            'customer.kenek:id,name',
        ]);

        $customer = $invoice->customer;

        if (!$customer) {
            abort(404, 'Customer untuk invoice ini tidak ditemukan.');
        }

        $branch = $customer->branch;

        $publicPath = public_path();

        config([
            'dompdf.public_path'     => $publicPath,
            'dompdf.chroot'          => $publicPath,
            'dompdf.isRemoteEnabled' => true,
        ]);

        $mode = \App\Support\InvoiceDocument::mode($invoice, request('dokumen'));

        $pdf = Pdf::setPaper('A4', 'portrait')
            ->setOptions([
                'chroot'          => $publicPath,
                'isRemoteEnabled' => true,
            ])
            ->loadView('invoice.pdf', [
                'invoice'         => $invoice,
                'customer'        => $customer,
                'customerProduct' => $customer->customerProducts,
                'branch'          => $branch,
                'mode'            => $mode,
            ]);

        return $pdf->stream($mode === 'dp'
            ? 'invoice-uang-muka-' . $invoice->dp_number . '.pdf'
            : 'invoice-' . $invoice->invoice_number . '.pdf');
    }

    private function authorizeBranchForCustomer(Customer $customer): void
    {
        if (auth()->user()->hasRole('superadmin')) {
            return;
        }

        $allowed = auth()->user()
            ->branches()
            ->pluck('branches.id')
            ->map(fn ($id) => (int) $id)
            ->toArray();

        if (!in_array((int) $customer->branch_id, $allowed, true)) {
            abort(403, 'Anda tidak memiliki akses ke customer dari cabang lain.');
        }
    }

    private function authorizeBranchForInvoice(Invoice $invoice): void
    {
        if (auth()->user()->hasRole('superadmin')) {
            return;
        }

        $invoice->loadMissing('customer');
        $branchId = (int) ($invoice->customer?->branch_id ?? 0);

        $allowed = auth()->user()
            ->branches()
            ->pluck('branches.id')
            ->map(fn ($id) => (int) $id)
            ->toArray();

        if (!in_array($branchId, $allowed, true)) {
            abort(403, 'Anda tidak memiliki akses ke invoice dari cabang lain.');
        }
    }
}

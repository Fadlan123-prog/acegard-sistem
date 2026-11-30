<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerBuilding;
use App\Models\CustomerPpf;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceBuilding;
use App\Models\PpfInvoice;
use App\Models\User;
use App\Support\InvoiceDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Invoice Uang Muka lunas dulu, pengerjaan dimulai, lalu Invoice Utama diterbitkan setelah pekerjaan selesai. */
class DownPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Employee $tukang;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch   = Branch::factory()->create();
        $this->tukang   = Employee::factory()->create(['branch_id' => $this->branch->id, 'job_position' => 'Teknisi']);
        $this->customer = Customer::factory()->create(['branch_id' => $this->branch->id, 'tukang_id' => $this->tukang->id]);
    }

    private function admin(): User
    {
        return $this->userWithRole('admin', $this->branch);
    }

    private function createCarInvoice(int $dp, int $price = 5000000): Invoice
    {
        $this->actingAs($this->admin())->post(route('invoice.store'), [
            'customer_id' => $this->customer->id, 'price' => $price, 'discount' => 500000, 'downpayment' => $dp,
            'payment_method' => 'transfer', 'status' => 'unpaid', 'invoice_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        return Invoice::where('customer_id', $this->customer->id)->latest('id')->firstOrFail();
    }

    private function payDp(Invoice $invoice, ?int $amount = null)
    {
        return $this->actingAs($this->admin())->post(route('invoice-dp.pay', ['car', $invoice->id]), array_filter(['amount' => $amount, 'method' => 'transfer']));
    }

    public function test_invoice_with_dp_starts_as_an_unpaid_down_payment_invoice(): void
    {
        $invoice = $this->createCarInvoice(1500000);

        $this->assertNotNull($invoice->dp_number);
        $this->assertTrue($invoice->usesDpFlow());
        $this->assertSame(4500000, (int) $invoice->remaining_payment); // DP belum diterima, jadi sisa masih penuh
        $this->assertSame('unpaid', $invoice->status);
        $this->assertFalse($invoice->isDpPaid());
        $this->assertFalse($invoice->isFinalIssued());
    }

    public function test_walk_in_customer_without_dp_uses_the_direct_flow(): void
    {
        $invoice = $this->createCarInvoice(0);

        $this->assertNull($invoice->dp_number);
        $this->assertFalse($invoice->usesDpFlow());
        $this->assertTrue($invoice->isFinalIssued());
    }

    public function test_technician_cannot_accept_the_job_until_the_down_payment_is_paid(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $teknisi = $this->userWithRole('teknisi', $this->branch);
        $teknisi->update(['employee_id' => $this->tukang->id]);

        $this->actingAs($teknisi)->post(route('teknisi.job.accept', $this->customer->id))->assertSessionHas('error');
        $this->assertSame('pending', $invoice->fresh()->work_status);

        $this->payDp($invoice)->assertSessionHas('success');

        $this->actingAs($teknisi)->post(route('teknisi.job.accept', $this->customer->id))->assertSessionHas('success');
        $this->assertSame('accepted', $invoice->fresh()->work_status);
    }

    public function test_down_payment_can_be_paid_in_parts_and_cannot_exceed_the_due_amount(): void
    {
        $invoice = $this->createCarInvoice(1500000);

        $this->payDp($invoice, 2000000)->assertSessionHasErrors('amount');

        $this->payDp($invoice, 500000)->assertSessionHas('success');
        $this->assertFalse($invoice->fresh()->isDpPaid());

        $this->payDp($invoice, 1000000)->assertSessionHas('success');
        $fresh = $invoice->fresh();
        $this->assertTrue($fresh->isDpPaid());
        $this->assertSame(3000000, (int) $fresh->remaining_payment); // total 4.500.000 dikurangi DP 1.500.000
        $this->assertSame('partial', $fresh->status);

        $this->payDp($invoice)->assertSessionHasErrors('amount'); // sudah lunas
    }

    public function test_main_invoice_needs_completed_work_and_settlement_needs_the_main_invoice(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $admin = $this->admin();
        $this->payDp($invoice);

        // pelunasan sebelum invoice utama terbit ditolak
        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['amount' => 3000000])->assertSessionHas('error');
        $this->assertSame(3000000, (int) $invoice->fresh()->remaining_payment);

        // invoice utama belum bisa terbit sebelum pekerjaan selesai
        $this->actingAs($admin)->post(route('invoice-dp.issue-final', ['car', $invoice->id]))->assertSessionHasErrors('final');
        $this->assertFalse($invoice->fresh()->isFinalIssued());

        $invoice->update(['work_status' => 'completed', 'qc_status' => null]);
        $this->actingAs($admin)->post(route('invoice-dp.issue-final', ['car', $invoice->id]))->assertSessionHas('success');
        $this->assertTrue($invoice->fresh()->isFinalIssued());

        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['payment_method' => 'transfer'])->assertSessionMissing('error');
        $done = $invoice->fresh();
        $this->assertNotNull($done->pelunasan_at);
        $this->assertSame(0, (int) $done->remaining_payment);
        $this->assertSame(4500000, (int) $done->payments()->sum('amount')); // DP + pelunasan
    }

    public function test_price_discount_and_dp_are_locked_once_the_down_payment_is_paid(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $admin = $this->admin();
        $edit = fn (array $over) => $this->actingAs($admin)->put(route('invoice.update', $invoice->id), $over + [
            'customer_id' => $this->customer->id, 'price' => 5000000, 'discount' => 500000, 'downpayment' => 1500000,
            'payment_method' => 'transfer', 'status' => 'unpaid',
        ]);

        $edit(['price' => 5200000])->assertSessionHasNoErrors(); // sebelum DP dibayar masih boleh
        $this->assertSame(5200000, (int) $invoice->fresh()->price);

        $this->payDp($invoice);

        $edit(['price' => 6000000])->assertSessionHasErrors('price');
        $this->assertSame(5200000, (int) $invoice->fresh()->price);
        $edit(['price' => 5200000])->assertSessionHasNoErrors(); // tanpa perubahan angka tetap boleh
    }

    public function test_invoice_with_recorded_payments_cannot_be_deleted(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $this->payDp($invoice);

        $this->actingAs($this->admin())->delete(route('invoice.destroy', $invoice->id))->assertSessionHas('error');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_down_payment_cannot_be_voided_after_work_started(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $this->payDp($invoice);
        $payment = $invoice->payments()->first();
        $admin = $this->admin();

        // masih bisa dibatalkan selama pengerjaan belum dimulai
        $this->actingAs($admin)->post(route('invoice-payments.void', $payment->id))->assertSessionHas('success');
        $this->assertFalse($invoice->fresh()->isDpPaid());
        $this->assertSame(4500000, (int) $invoice->fresh()->remaining_payment);

        $this->payDp($invoice);
        $invoice->update(['work_status' => 'accepted']);
        $second = $invoice->payments()->whereNull('voided_at')->first();

        $this->actingAs($admin)->post(route('invoice-payments.void', $second->id))->assertSessionHasErrors('payment');
        $this->assertTrue($invoice->fresh()->isDpPaid());
    }

    public function test_other_branch_cannot_pay_or_issue(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $stranger = $this->userWithRole('admin', Branch::factory()->create());

        $this->actingAs($stranger)->post(route('invoice-dp.pay', ['car', $invoice->id]), ['amount' => 100000])->assertForbidden();
        $this->actingAs($stranger)->post(route('invoice-dp.issue-final', ['car', $invoice->id]))->assertForbidden();
    }

    public function test_pdf_shows_the_down_payment_invoice_until_the_main_invoice_is_issued(): void
    {
        $invoice = $this->createCarInvoice(1500000)->load('customer.customerProducts');
        $this->payDp($invoice, 1500000);
        $invoice = $invoice->fresh()->load('customer.customerProducts');
        $this->assertSame('dp', InvoiceDocument::mode($invoice));

        $render = fn ($mode) => view('invoice.pdf', ['invoice' => $invoice->fresh()->load('customer.customerProducts'), 'customer' => $invoice->customer, 'branch' => $this->branch, 'mode' => $mode])->render();

        $dp = $render('dp');
        $this->assertStringContainsString('INVOICE UANG MUKA', $dp);
        $this->assertStringContainsString($invoice->dp_number, $dp);
        $this->assertStringContainsString('Uang muka lunas', $dp);
        $this->assertStringContainsString('Pengerjaan dimulai setelah uang muka lunas', $dp);

        $invoice->update(['work_status' => 'completed']);
        $this->actingAs($this->admin())->post(route('invoice-dp.issue-final', ['car', $invoice->id]));
        $final = $invoice->fresh();
        $this->assertSame('final', InvoiceDocument::mode($final));
        $this->assertSame('dp', InvoiceDocument::mode($final, 'dp'));

        $html = $render('final');
        $this->assertStringNotContainsString('INVOICE UANG MUKA', $html);
        $this->assertStringContainsString($invoice->invoice_number, $html);
        $this->assertStringContainsString('Mengacu pada invoice uang muka ' . $invoice->dp_number, $html);
        $this->assertStringContainsString('Uang muka (DP)', $html);
        $this->assertSame(1, substr_count($html, 'Uang muka (DP) (Transfer)')); // baris pembayaran DP tidak dobel
    }

    public function test_real_down_payment_pdf_is_generated(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('invoice.download', $invoice->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->get(route('invoice.download', [$invoice->id, 'dokumen' => 'dp']))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_building_invoice_follows_the_same_flow(): void
    {
        $customer = CustomerBuilding::factory()->create(['branch_id' => $this->branch->id]);
        $invoice = InvoiceBuilding::create([
            'customer_building_id' => $customer->id, 'branch_id' => $this->branch->id, 'user_id' => User::factory()->create()->id,
            'type' => 'transfer', 'price' => 10000000, 'discount' => 0, 'down_payment' => 4000000, 'total_price' => 10000000,
            'remaining_payment' => 10000000, 'status' => 'unpaid', 'invoice_number' => 'IB-DP-1', 'dp_number' => 'DPB-TEST-1', 'invoice_date' => now()->toDateString(),
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('invoice.building.pelunasan', $invoice->id), ['amount' => 1000000])->assertSessionHas('error');

        $this->actingAs($admin)->post(route('invoice-dp.pay', ['building', $invoice->id]), ['method' => 'transfer'])->assertSessionHas('success');
        $this->assertTrue($invoice->fresh()->isDpPaid());
        $this->assertSame(6000000, (int) $invoice->fresh()->remaining_payment);

        $this->actingAs($admin)->post(route('invoice-dp.issue-final', ['building', $invoice->id]))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('invoice.building.pelunasan', $invoice->id), ['type' => 'transfer'])->assertSessionMissing('error');

        $done = $invoice->fresh();
        $this->assertNotNull($done->pelunasan_at);
        $this->assertSame(10000000, (int) $done->payments()->sum('amount'));
        $this->actingAs($admin)->get(route('invoice.building.download', [$invoice->id, 'dokumen' => 'dp']))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_ppf_invoice_follows_the_same_flow_and_balance_is_paid_through_the_payment_form(): void
    {
        $ppfCustomer = CustomerPpf::factory()->create(['branch_id' => $this->branch->id]);
        $productId = DB::table('ppf_products')->insertGetId(['name' => 'P', 'brand' => 'B', 'thickness_microns' => 150, 'finish' => 'gloss', 'created_at' => now(), 'updated_at' => now()]);
        $installation = \App\Models\CustomerPpfInstallation::create([
            'customer_ppf_id' => $ppfCustomer->id, 'ppf_product_id' => $productId, 'branch_id' => $this->branch->id,
            'install_type' => 'full_body', 'install_date' => now()->toDateString(), 'warranty_code' => 'W-' . uniqid(),
            'warranty_start' => now()->toDateString(), 'warranty_years' => 5, 'warranty_end' => now()->addYears(5)->toDateString(),
        ]);
        $invoice = PpfInvoice::create([
            'branch_id' => $this->branch->id, 'customer_ppf_id' => $ppfCustomer->id, 'customer_ppf_installation_id' => $installation->id,
            'invoice_number' => 'PPF-DP-1', 'dp_number' => 'DPP-TEST-1', 'invoice_date' => now()->toDateString(), 'payment_method' => 'transfer',
            'price' => 8000000, 'discount' => 0, 'downpayment' => 2000000, 'total_price' => 8000000, 'remaining_payment' => 8000000, 'status' => 'unpaid',
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('ppf-invoices.pay', $invoice->id), ['amount' => 1000000])->assertSessionHasErrors('amount'); // invoice utama belum terbit

        $this->actingAs($admin)->post(route('invoice-dp.pay', ['ppf', $invoice->id]), ['method' => 'transfer'])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('invoice-dp.issue-final', ['ppf', $invoice->id]))->assertSessionHas('success');
        $this->actingAs($admin)->post(route('ppf-invoices.pay', $invoice->id), ['method' => 'transfer'])->assertSessionHas('success');

        $done = $invoice->fresh();
        $this->assertSame('paid', $done->status);
        $this->assertSame(0, (int) $done->remaining_payment);
        $this->actingAs($admin)->get(route('ppf-invoices.download', $invoice->id))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_detail_pages_show_the_down_payment_panel_for_each_invoice_type(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('invoice.show', $invoice->id))->assertOk()
            ->assertSee('Alur Uang Muka')->assertSee($invoice->dp_number)->assertSee('Catat Pembayaran Uang Muka')->assertSee('Menunggu Invoice Utama');

        $this->payDp($invoice);
        $this->actingAs($admin)->get(route('invoice.show', $invoice->id))->assertOk()
            ->assertSee('Uang muka lunas')->assertSee('Terbitkan Invoice Utama')->assertSee('Riwayat Pembayaran');

        $walkIn = $this->createCarInvoice(0, 3000000);
        $this->actingAs($admin)->get(route('invoice.show', $walkIn->id))->assertOk()->assertDontSee('Alur Uang Muka');
    }

    public function test_detail_page_preview_uses_the_new_invoice_design_and_switches_between_documents(): void
    {
        $invoice = $this->createCarInvoice(1500000);
        $admin = $this->admin();
        $this->payDp($invoice);

        $page = $this->actingAs($admin)->get(route('invoice.show', $invoice->id))->assertOk();
        $page->assertSee('srcdoc=', false)->assertSee('Ditagihkan kepada')->assertSee('INVOICE UANG MUKA')
            ->assertDontSee('CUSTOMER PERSONAL DATA')->assertDontSee('Please transfer in IDR')
            ->assertSee('Invoice Utama (belum terbit)');

        $invoice->update(['work_status' => 'completed']);
        $this->actingAs($admin)->post(route('invoice-dp.issue-final', ['car', $invoice->id]));

        $this->actingAs($admin)->get(route('invoice.show', $invoice->id))->assertOk()
            ->assertSee('Mengacu pada invoice uang muka')->assertDontSee('Invoice Utama (belum terbit)');
        $this->actingAs($admin)->get(route('invoice.show', [$invoice->id, 'pratinjau' => 'dp']))->assertOk()->assertSee('INVOICE UANG MUKA');
    }
}

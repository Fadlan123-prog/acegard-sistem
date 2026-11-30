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

/** Dokumen invoice PDF: satu template, bahasa Indonesia, rekening dari data cabang, pembayaran bertahap tampil. */
class InvoiceDocumentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->branch = Branch::factory()->create([
            'name' => 'Acegard Uji', 'address' => 'Jl. Uji No. 1', 'city' => 'Bandung',
            'bank_name' => 'BRI', 'bank_account_name' => 'PT Uji Coba', 'bank_account_number' => '1234567890',
        ]);
    }

    private function carInvoice(): Invoice
    {
        $tukang = Employee::factory()->create(['branch_id' => $this->branch->id, 'job_position' => 'Teknisi']);
        $customer = Customer::factory()->create(['branch_id' => $this->branch->id, 'tukang_id' => $tukang->id, 'name' => 'Budi Contoh']);

        return Invoice::factory()->create(['customer_id' => $customer->id, 'price' => 4800000, 'discount' => 300000, 'downpayment' => 1000000, 'total_price' => 4500000, 'remaining_payment' => 3500000, 'status' => 'partial']);
    }

    private function html(string $view, array $data): string
    {
        return view($view, $data + ['branch' => $this->branch])->render();
    }

    public function test_car_invoice_renders_in_indonesian_with_branch_bank_and_partial_payments(): void
    {
        $invoice = $this->carInvoice();
        $admin = $this->userWithRole('admin', $this->branch);
        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['amount' => 1500000, 'payment_method' => 'transfer', 'notes' => 'Cicilan 1']);

        $invoice = $invoice->fresh()->load('customer.customerProducts');
        $html = $this->html('invoice.pdf', ['invoice' => $invoice, 'customer' => $invoice->customer]);

        foreach (['INVOICE', 'Ditagihkan kepada', 'Budi Contoh', 'Sebagian dibayar', 'Pembayaran diterima', 'Uang muka (DP)', 'Cicilan 1',
                  'Rp 4.500.000', 'Rp 2.500.000', 'Sisa tagihan', 'Jl. Uji No. 1', 'PT Uji Coba', '1234567890', 'BRI',
                  'SYARAT &amp; KETENTUAN', 'disepakati di awal', 'sah tanpa tanda tangan basah', 'Ditandatangani dan dicap secara digital'] as $text) {
            $this->assertStringContainsString($text, $html, "Tidak ditemukan: {$text}");
        }
        $this->assertStringNotContainsString('Please transfer', $html);
        $this->assertStringNotContainsString('Hendy Tanpratama', $html);
    }

    public function test_branch_without_bank_details_falls_back_to_the_default_account(): void
    {
        $this->branch->update(['bank_name' => null, 'bank_account_name' => null, 'bank_account_number' => null, 'address' => '']);
        $invoice = $this->carInvoice()->load('customer.customerProducts');

        $html = $this->html('invoice.pdf', ['invoice' => $invoice, 'customer' => $invoice->customer, 'branch' => $this->branch->fresh()]);

        $this->assertStringContainsString(config('invoice.default_bank.number'), $html);
        $this->assertStringContainsString('Cipondoh', $html);
    }

    public function test_paid_legacy_invoice_without_payment_rows_shows_a_settlement_row(): void
    {
        $invoice = $this->carInvoice();
        $invoice->update(['status' => 'paid', 'remaining_payment' => 0, 'pelunasan_at' => now()]);

        $rows = InvoiceDocument::payments($invoice->fresh());

        $this->assertSame(['Uang muka (DP)', 'Pelunasan'], array_column($rows, 'label'));
        $this->assertSame(4500000, array_sum(array_column($rows, 'amount')));
        $this->assertSame('paid', InvoiceDocument::status($invoice->fresh())['key']);
    }

    public function test_building_invoice_uses_building_terms_not_car_terms(): void
    {
        $customer = CustomerBuilding::factory()->create(['branch_id' => $this->branch->id]);
        $invoice = InvoiceBuilding::create([
            'customer_building_id' => $customer->id, 'branch_id' => $this->branch->id, 'user_id' => User::factory()->create()->id,
            'type' => 'transfer', 'price' => 38000000, 'discount' => 2000000, 'down_payment' => 10000000, 'total_price' => 36000000,
            'remaining_payment' => 26000000, 'status' => 'partial', 'invoice_number' => 'IB-DOC-1', 'invoice_date' => now()->toDateString(),
        ]);

        $html = $this->html('invoice.building.pdf', ['invoice' => $invoice->load('customer.products'), 'customer' => $customer->load('products')]);

        $this->assertStringContainsString('Lokasi pekerjaan', $html);
        $this->assertStringContainsString('Harga mengikuti kesepakatan di awal', $html);
        $this->assertStringNotContainsString('kabin mobil', $html);
        $this->assertStringNotContainsString('Jangan menurunkan kaca', $html);
    }

    public function test_real_pdfs_are_generated_for_car_building_and_ppf(): void
    {
        $admin = $this->userWithRole('admin', $this->branch);

        $car = $this->carInvoice();
        $this->actingAs($admin)->get(route('invoice.download', $car->id))->assertOk()->assertHeader('content-type', 'application/pdf');

        $customer = CustomerBuilding::factory()->create(['branch_id' => $this->branch->id]);
        $building = InvoiceBuilding::create([
            'customer_building_id' => $customer->id, 'branch_id' => $this->branch->id, 'user_id' => User::factory()->create()->id,
            'type' => 'cash', 'price' => 5000000, 'discount' => 0, 'down_payment' => 0, 'total_price' => 5000000,
            'remaining_payment' => 5000000, 'status' => 'unpaid', 'invoice_number' => 'IB-DOC-2', 'invoice_date' => now()->toDateString(),
        ]);
        $this->actingAs($admin)->get(route('invoice.building.download', $building->id))->assertOk()->assertHeader('content-type', 'application/pdf');

        $ppfCustomer = CustomerPpf::factory()->create(['branch_id' => $this->branch->id]);
        $productId = DB::table('ppf_products')->insertGetId(['name' => 'P', 'brand' => 'B', 'thickness_microns' => 150, 'finish' => 'gloss', 'created_at' => now(), 'updated_at' => now()]);
        $installation = \App\Models\CustomerPpfInstallation::create([
            'customer_ppf_id' => $ppfCustomer->id, 'ppf_product_id' => $productId, 'branch_id' => $this->branch->id,
            'install_type' => 'full_body', 'install_date' => now()->toDateString(), 'warranty_code' => 'W-' . uniqid(),
            'warranty_start' => now()->toDateString(), 'warranty_years' => 5, 'warranty_end' => now()->addYears(5)->toDateString(),
        ]);
        $ppf = PpfInvoice::create([
            'branch_id' => $this->branch->id, 'customer_ppf_id' => $ppfCustomer->id, 'customer_ppf_installation_id' => $installation->id,
            'invoice_number' => 'PPF-DOC-1', 'invoice_date' => now()->toDateString(), 'payment_method' => 'cash',
            'price' => 5000000, 'discount' => 0, 'downpayment' => 1000000, 'total_price' => 5000000, 'remaining_payment' => 4000000, 'status' => 'partial',
        ]);
        $this->actingAs($admin)->get(route('ppf-invoices.download', $ppf->id))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_superadmin_can_save_bank_account_on_the_branch_form(): void
    {
        $super = $this->userWithRole('superadmin', $this->branch);

        $this->actingAs($super)->put(route('branches.update', $this->branch->id), [
            'name' => 'Acegard Uji', 'status' => 'active', 'city' => 'Bandung', 'address' => 'Jl. Uji No. 1',
            'bank_name' => 'Bank Mandiri', 'bank_account_name' => 'PT Baru', 'bank_account_number' => '9988776655',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branches', ['id' => $this->branch->id, 'bank_name' => 'Bank Mandiri', 'bank_account_number' => '9988776655']);
        $this->actingAs($super)->get(route('branches.edit', $this->branch->id))->assertOk()->assertSee('9988776655')->assertSee('Rekening Pembayaran');
    }

    public function test_address_does_not_repeat_the_city_already_written_in_it(): void
    {
        $full = 'Jl. KH. Hasyim Ashari, Nerogtog, Kec. Cipondoh, Kota Tangerang, Banten 15146';
        $this->branch->update(['address' => $full, 'city' => 'Tangerang', 'province' => 'Banten', 'postal_code' => '15146']);
        $this->assertSame($full, InvoiceDocument::address($this->branch->fresh()));

        $this->branch->update(['address' => 'Jl. Uji No. 1', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'postal_code' => '40286']);
        $this->assertSame('Jl. Uji No. 1, Bandung, Jawa Barat, 40286', InvoiceDocument::address($this->branch->fresh()));
    }

    public function test_zero_discount_is_shown_without_a_minus_sign(): void
    {
        $invoice = $this->carInvoice();
        $invoice->update(['discount' => 0, 'total_price' => 4800000, 'remaining_payment' => 3800000]);
        $invoice = $invoice->fresh()->load('customer.customerProducts');

        $html = $this->html('invoice.pdf', ['invoice' => $invoice, 'customer' => $invoice->customer]);

        $this->assertStringNotContainsString('- Rp 0', $html);
        $this->assertStringContainsString('Rp 0', $html);
    }

    public function test_payment_method_is_shown_prominently_from_the_latest_payment(): void
    {
        $invoice = $this->carInvoice();
        $admin = $this->userWithRole('admin', $this->branch);
        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['amount' => 1000000, 'payment_method' => 'cash']);
        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['amount' => 500000, 'payment_method' => 'transfer']);

        $invoice = $invoice->fresh()->load('customer.customerProducts');
        $html = $this->html('invoice.pdf', ['invoice' => $invoice, 'customer' => $invoice->customer]);

        $this->assertStringContainsString('Metode pembayaran', $html);
        $this->assertMatchesRegularExpression('/class="val">TRANSFER</', $html);
    }

    public function test_closing_block_does_not_print_the_signed_by_owner_line(): void
    {
        $invoice = $this->carInvoice()->load('customer.customerProducts');
        $html = $this->html('invoice.pdf', ['invoice' => $invoice, 'customer' => $invoice->customer]);

        $this->assertStringNotContainsString('oleh Owner', $html);
        $this->assertStringContainsString('ACEGARD INDONESIA', $html);
    }
}

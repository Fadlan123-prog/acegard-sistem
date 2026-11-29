<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerBuilding;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\InvoiceBuilding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pelunasan harus mencatat jumlah yang dibayar, termasuk pembayaran sebagian (cicilan). */
class InvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $tukang = Employee::factory()->create(['branch_id' => $this->branch->id, 'job_position' => 'Teknisi']);
        $customer = Customer::factory()->create(['branch_id' => $this->branch->id, 'tukang_id' => $tukang->id]);
        $this->invoice = Invoice::factory()->create(['customer_id' => $customer->id]); // total & sisa Rp1.500.000
        $this->invoice->update(['work_status' => 'completed', 'qc_status' => null]);
    }

    private function pay(int|null $amount, array $extra = [], ?User $as = null)
    {
        $as ??= $this->userWithRole('admin', $this->branch);

        return $this->actingAs($as)->post(route('invoice.pelunasan', $this->invoice->id),
            array_filter(['amount' => $amount, 'payment_method' => 'transfer'] + $extra, fn ($v) => $v !== null));
    }

    public function test_partial_payment_lowers_remaining_without_settling(): void
    {
        $this->pay(500000)->assertSessionHas('success')->assertSessionMissing('error');

        $fresh = $this->invoice->fresh();
        $this->assertSame(1000000, (int) $fresh->remaining_payment);
        $this->assertSame('partial', $fresh->status);
        $this->assertNull($fresh->pelunasan_at);
        $this->assertNull($fresh->stock_deducted_at);
        $this->assertDatabaseHas('invoice_payments', [
            'payable_type' => Invoice::class, 'payable_id' => $this->invoice->id,
            'amount' => 500000, 'method' => 'transfer',
        ]);
    }

    public function test_payments_that_add_up_to_the_balance_settle_the_invoice(): void
    {
        $this->pay(500000);
        $this->pay(1000000)->assertSessionMissing('error');

        $fresh = $this->invoice->fresh();
        $this->assertSame(0, (int) $fresh->remaining_payment);
        $this->assertSame('paid', $fresh->status);
        $this->assertNotNull($fresh->pelunasan_at);
        $this->assertSame(2, $fresh->payments()->count());
        $this->assertSame(1500000, (int) $fresh->payments()->sum('amount'));
    }

    public function test_empty_amount_pays_the_whole_balance_and_records_it(): void
    {
        $this->pay(null);

        $this->assertNotNull($this->invoice->fresh()->pelunasan_at);
        $this->assertDatabaseHas('invoice_payments', ['payable_id' => $this->invoice->id, 'amount' => 1500000]);
    }

    public function test_amount_above_the_balance_is_rejected(): void
    {
        $this->pay(2000000)->assertSessionHasErrors('amount');

        $this->assertSame(1500000, (int) $this->invoice->fresh()->remaining_payment);
        $this->assertDatabaseCount('invoice_payments', 0);
    }

    public function test_partial_payment_is_allowed_while_qc_is_pending_but_full_settlement_is_not(): void
    {
        $this->invoice->update(['qc_status' => 'pending']);

        $this->pay(400000)->assertSessionHas('success');
        $this->pay(null)->assertSessionHas('error');

        $this->assertNull($this->invoice->fresh()->pelunasan_at);
        $this->assertSame(1100000, (int) $this->invoice->fresh()->remaining_payment);
    }

    public function test_voiding_a_payment_restores_the_balance(): void
    {
        $this->pay(500000);
        $payment = $this->invoice->payments()->first();

        $this->actingAs($this->userWithRole('admin', $this->branch))
            ->post(route('invoice-payments.void', $payment->id))->assertSessionHas('success');

        $this->assertSame(1500000, (int) $this->invoice->fresh()->remaining_payment);
        $this->assertSame('unpaid', $this->invoice->fresh()->status);
        $this->assertNotNull($payment->fresh()->voided_at);
    }

    public function test_settled_invoice_payment_cannot_be_voided(): void
    {
        $this->pay(null);
        $payment = $this->invoice->payments()->first();

        $this->actingAs($this->userWithRole('admin', $this->branch))
            ->post(route('invoice-payments.void', $payment->id))->assertSessionHasErrors('payment');

        $this->assertNull($payment->fresh()->voided_at);
        $this->assertNotNull($this->invoice->fresh()->pelunasan_at);
    }

    public function test_other_branch_cannot_void_a_payment(): void
    {
        $this->pay(500000);
        $payment = $this->invoice->payments()->first();
        $stranger = $this->userWithRole('admin', Branch::factory()->create());

        $this->actingAs($stranger)->post(route('invoice-payments.void', $payment->id))->assertForbidden();

        $this->assertNull($payment->fresh()->voided_at);
    }

    public function test_editing_the_invoice_keeps_installments_deducted(): void
    {
        $this->pay(500000);

        $this->actingAs($this->userWithRole('admin', $this->branch))
            ->put(route('invoice.update', $this->invoice->id), [
                'customer_id' => $this->invoice->customer_id, 'price' => 1500000, 'discount' => 0,
                'downpayment' => 0, 'payment_method' => 'cash', 'status' => 'unpaid',
            ])->assertSessionMissing('error');

        $fresh = $this->invoice->fresh();
        $this->assertSame(1000000, (int) $fresh->remaining_payment);
        $this->assertSame('partial', $fresh->status);
    }

    private function buildingInvoice(): InvoiceBuilding
    {
        $customer = CustomerBuilding::factory()->create(['branch_id' => $this->branch->id]);

        return InvoiceBuilding::create([
            'customer_building_id' => $customer->id, 'branch_id' => $this->branch->id, 'user_id' => User::factory()->create()->id,
            'type' => 'cash', 'price' => 5000000, 'discount' => 0, 'down_payment' => 0, 'total_price' => 5000000,
            'remaining_payment' => 5000000, 'status' => 'unpaid',
            'invoice_number' => 'IB-' . uniqid(), 'invoice_date' => now()->toDateString(),
        ]);
    }

    public function test_building_invoice_supports_partial_then_full_payment(): void
    {
        $invoice = $this->buildingInvoice();
        $admin = $this->userWithRole('admin', $this->branch);

        $this->actingAs($admin)->post(route('invoice.building.pelunasan', $invoice->id), ['amount' => 2000000, 'type' => 'transfer'])
            ->assertSessionHas('success');
        $mid = $invoice->fresh();
        $this->assertSame(3000000, (int) $mid->remaining_payment);
        $this->assertNull($mid->pelunasan_at);
        $this->assertNull($mid->stock_deducted_at);

        $this->actingAs($admin)->post(route('invoice.building.pelunasan', $invoice->id), ['amount' => 3000000])
            ->assertSessionMissing('error');
        $done = $invoice->fresh();
        $this->assertSame(0, (int) $done->remaining_payment);
        $this->assertNotNull($done->pelunasan_at);
        $this->assertSame(5000000, (int) $done->payments()->sum('amount'));
    }

    public function test_building_amount_above_the_balance_is_rejected(): void
    {
        $invoice = $this->buildingInvoice();

        $this->actingAs($this->userWithRole('admin', $this->branch))
            ->post(route('invoice.building.pelunasan', $invoice->id), ['amount' => 9000000])
            ->assertSessionHasErrors('amount');

        $this->assertSame(5000000, (int) $invoice->fresh()->remaining_payment);
    }
}

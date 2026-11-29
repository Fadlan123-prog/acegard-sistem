<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicePaymentViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_page_shows_amount_field_and_payment_history(): void
    {
        $branch = Branch::factory()->create();
        $invoice = Invoice::factory()->create(['customer_id' => Customer::factory()->create(['branch_id' => $branch->id])->id]);
        $invoice->update(['work_status' => 'completed', 'qc_status' => null]);
        $admin = $this->userWithRole('admin', $branch);

        $this->actingAs($admin)->post(route('invoice.pelunasan', $invoice->id), ['amount' => 600000, 'payment_method' => 'cash', 'notes' => 'DP kedua']);

        $this->actingAs($admin)->get(route('invoice.show', $invoice->id))
            ->assertOk()
            ->assertSee('name="amount"', false)
            ->assertSee('Riwayat Pembayaran')
            ->assertSee('Rp600.000')
            ->assertSee('DP kedua')
            ->assertSee('Batalkan');
    }

    public function test_building_invoice_page_shows_amount_field_and_history(): void
    {
        $branch = Branch::factory()->create();
        $customer = \App\Models\CustomerBuilding::factory()->create(['branch_id' => $branch->id]);
        $invoice = \App\Models\InvoiceBuilding::create([
            'customer_building_id' => $customer->id, 'branch_id' => $branch->id, 'user_id' => \App\Models\User::factory()->create()->id,
            'type' => 'cash', 'price' => 5000000, 'discount' => 0, 'down_payment' => 0, 'total_price' => 5000000,
            'remaining_payment' => 5000000, 'status' => 'unpaid', 'invoice_number' => 'IB-V1', 'invoice_date' => now()->toDateString(),
        ]);
        $admin = $this->userWithRole('admin', $branch);

        $this->actingAs($admin)->post(route('invoice.building.pelunasan', $invoice->id), ['amount' => 1000000, 'type' => 'cash']);

        $this->actingAs($admin)->get(route('invoice.building.show', $invoice->id))
            ->assertOk()->assertSee('name="amount"', false)->assertSee('Riwayat Pembayaran')->assertSee('Rp1.000.000');
    }
}

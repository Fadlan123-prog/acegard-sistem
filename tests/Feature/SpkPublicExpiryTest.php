<?php

namespace Tests\Feature;

use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpkPublicExpiryTest extends TestCase
{
    use RefreshDatabase;

    private function order(int $daysAgo): SalesOrder
    {
        $so = SalesOrder::create([
            'branch_id' => \App\Models\Branch::factory()->create()->id, 'so_number' => 'SO-T-1', 'date' => now()->toDateString(),
            'prospect_name' => 'Budi', 'category' => 'car_film', 'status' => 'confirmed',
            'subtotal' => 0, 'discount_amount' => 0, 'total_amount' => 0,
        ]);
        $so->forceFill(['spk_token' => str_repeat('a', 40), 'spk_number' => 'SPK-T', 'spk_issued_at' => now()->subDays($daysAgo)])->save();
        return $so;
    }

    public function test_fresh_spk_link_opens_and_is_not_indexable(): void
    {
        $this->order(5);
        $this->get(route('spk.public', str_repeat('a', 40)))
            ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_expired_spk_link_returns_410(): void
    {
        $this->order(120);
        $this->get(route('spk.public', str_repeat('a', 40)))->assertStatus(410);
    }
}

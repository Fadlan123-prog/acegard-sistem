<?php

namespace Tests\Feature;

use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CatalogRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_flex_one_way_cannot_be_added_to_the_car_catalog(): void
    {
        $super = $this->userWithRole('superadmin', Branch::factory()->create());

        $this->actingAs($super)->post(route('product-management.categories.store', 'car'), ['name' => 'Flex One Way', 'duration' => 5])
            ->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('category_products', ['name' => 'Flex One Way']);
    }

    public function test_flex_one_way_is_still_allowed_in_the_building_catalog(): void
    {
        $super = $this->userWithRole('superadmin', Branch::factory()->create());

        $this->actingAs($super)->post(route('product-management.categories.store', 'building'), ['name' => 'FLEX ONE WAY', 'duration' => 5])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('category_product_building', ['name' => 'FLEX ONE WAY']);
    }

    public function test_superadmin_cannot_open_personal_kasbon_even_with_an_employee_record(): void
    {
        $super = $this->userWithRole('superadmin', Branch::factory()->create());

        $this->actingAs($super)->get(route('my-kasbon.index'))->assertForbidden();
        $this->actingAs($super)->get(route('my-kasbon.create'))->assertForbidden();
        $this->actingAs($super)->post(route('my-kasbon.store'), [])->assertForbidden();
    }
}

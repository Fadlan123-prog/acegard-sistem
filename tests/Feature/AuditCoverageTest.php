<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_category_change_is_audited(): void
    {
        $branch = Branch::factory()->create();
        $branch->update(['ownership_type' => 'franchise']);

        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'Branch', 'auditable_id' => $branch->id, 'event' => 'updated']);
    }

    public function test_user_changes_are_audited_without_the_password(): void
    {
        $user = $this->userWithRole('admin', Branch::factory()->create());
        $user->update(['name' => 'Nama Baru', 'password' => 'RahasiaBaru123']);

        $row = DB::table('audit_logs')->where('auditable_type', 'User')->where('auditable_id', $user->id)->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('password', (string) $row->new_values);
        $this->assertStringNotContainsString('RahasiaBaru123', (string) $row->new_values);
    }
}

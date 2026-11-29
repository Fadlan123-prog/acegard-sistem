<?php

namespace Tests\Feature;

use App\Models\Branch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarKpiMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_sees_all_dashboard_links_once(): void
    {
        $o = $this->userWithRole('owner', Branch::factory()->create());
        $html = $this->actingAs($o)->get('/kpi/targets')->assertOk()->getContent();

        foreach (['Ringkasan Eksekutif', 'Dashboard Advertising', 'Dashboard Konten', 'TikTok Live', 'Skor KPI Karyawan'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertSame(1, substr_count($html, '>Target KPI</a>'));
    }

    public function test_admin_sees_kpi_but_not_owner_only_dashboards(): void
    {
        $a = $this->userWithRole('admin', Branch::factory()->create());
        $html = $this->actingAs($a)->get('/kpi/targets')->assertOk()->getContent();

        $this->assertStringContainsString('Skor KPI Karyawan', $html);
        $this->assertStringNotContainsString('Ringkasan Eksekutif', $html);
        $this->assertStringNotContainsString('Dashboard Advertising', $html);
    }

    public function test_my_kasbon_menu_is_hidden_for_superadmin_but_shown_to_admin(): void
    {
        $link = 'href="' . route('my-kasbon.index') . '"';
        $branch = Branch::factory()->create();

        $super = $this->userWithRole('superadmin', $branch);
        $this->assertStringNotContainsString($link, $this->actingAs($super)->get('/kpi/targets')->assertOk()->getContent());

        $admin = $this->userWithRole('admin', $branch);
        $this->assertStringContainsString($link, $this->actingAs($admin)->get('/kpi/targets')->assertOk()->getContent());
    }

    public function test_my_kpi_score_is_hidden_and_blocked_for_teknisi_and_kenek(): void
    {
        $branch = Branch::factory()->create();
        $link = 'href="' . route('kpi.my-scorecard') . '"';

        foreach (['teknisi', 'kenek'] as $role) {
            $user = $this->userWithRole($role, $branch);
            $emp = \App\Models\Employee::factory()->create(['branch_id' => $branch->id]);
            $user->update(['employee_id' => $emp->id]);

            $this->actingAs($user)->get(route('kpi.my-scorecard'))->assertForbidden();
            $this->assertStringNotContainsString($link, $this->actingAs($user)->get('/teknisi/dashboard')->assertOk()->getContent());
        }
    }

    public function test_my_kpi_score_menu_still_shows_for_admin_with_an_employee_record(): void
    {
        $branch = Branch::factory()->create();
        $admin = $this->userWithRole('admin', $branch);
        $admin->update(['employee_id' => \App\Models\Employee::factory()->create(['branch_id' => $branch->id])->id]);

        $this->assertStringContainsString('Skor KPI Saya', $this->actingAs($admin)->get('/kpi/targets')->assertOk()->getContent());
    }
}

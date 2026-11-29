<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Support\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_guest_cannot_open_a_private_file(): void
    {
        Storage::disk('local')->put('job-photos/a.jpg', 'x');

        $this->get(route('private-file', ['path' => 'job-photos/a.jpg']))->assertRedirect();
    }

    public function test_logged_in_user_gets_new_and_legacy_files(): void
    {
        $user = $this->userWithRole('owner', Branch::factory()->create());
        Storage::disk('local')->put('job-photos/new.jpg', 'new');
        Storage::disk('public')->put('ppf/docs/old.jpg', 'old');

        $this->actingAs($user)->get(route('private-file', ['path' => 'job-photos/new.jpg']))->assertOk();
        $this->actingAs($user)->get(route('private-file', ['path' => 'ppf/docs/old.jpg']))->assertOk();
    }

    public function test_paths_outside_the_sensitive_folders_are_refused(): void
    {
        $user = $this->userWithRole('owner', Branch::factory()->create());
        Storage::disk('public')->put('articles/cover.jpg', 'x');
        Storage::disk('local')->put('secret.txt', 'x');

        $this->actingAs($user)->get(route('private-file', ['path' => 'articles/cover.jpg']))->assertNotFound();
        $this->actingAs($user)->get(route('private-file', ['path' => 'job-photos/../secret.txt']))->assertNotFound();
        $this->actingAs($user)->get('/private-files/job-photos/%2e%2e/secret.txt')->assertNotFound();
    }

    public function test_claim_proof_is_limited_to_its_own_branch(): void
    {
        $mine  = Branch::factory()->create();
        $other = Branch::factory()->create();
        $admin = $this->userWithRole('admin', $mine);
        $emp   = \App\Models\Employee::factory()->create(['branch_id' => $other->id]);
        \Illuminate\Support\Facades\DB::table('employee_claims')->insert([
            'employee_id' => $emp->id, 'branch_id' => $other->id, 'type' => 'bensin', 'amount' => 1000,
            'proof_path' => 'employee-claims/p.jpg', 'status' => 'pending_approval', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('local')->put('employee-claims/p.jpg', 'x');

        $this->actingAs($admin)->get(route('private-file', ['path' => 'employee-claims/p.jpg']))->assertForbidden();
        $this->actingAs($this->userWithRole('admin', $other))->get(route('private-file', ['path' => 'employee-claims/p.jpg']))->assertOk();
    }

    public function test_export_documents_need_the_export_import_role(): void
    {
        Storage::disk('local')->put('export-order-documents/d.pdf', 'x');
        $branch = Branch::factory()->create();

        $this->actingAs($this->userWithRole('admin', $branch))->get(route('private-file', ['path' => 'export-order-documents/d.pdf']))->assertForbidden();
        $this->actingAs($this->userWithRole('export_import', $branch))->get(route('private-file', ['path' => 'export-order-documents/d.pdf']))->assertOk();
    }

    public function test_file_without_owner_is_refused_for_branch_staff(): void
    {
        Storage::disk('local')->put('job-photos/orphan.jpg', 'x');

        $this->actingAs($this->userWithRole('admin', Branch::factory()->create()))
            ->get(route('private-file', ['path' => 'job-photos/orphan.jpg']))->assertForbidden();
    }

    public function test_store_writes_to_private_disk_only(): void
    {
        $path = PrivateFiles::store(UploadedFile::fake()->image('a.jpg'), 'job-photos');

        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_privatize_command_moves_legacy_files(): void
    {
        Storage::disk('public')->put('employee-claims/r.jpg', 'x');
        Storage::disk('public')->put('articles/keep.jpg', 'x');

        $this->artisan('files:privatize')->assertSuccessful();

        Storage::disk('local')->assertExists('employee-claims/r.jpg');
        Storage::disk('public')->assertMissing('employee-claims/r.jpg');
        Storage::disk('public')->assertExists('articles/keep.jpg');
    }
}

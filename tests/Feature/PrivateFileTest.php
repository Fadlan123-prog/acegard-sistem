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
        $user = $this->userWithRole('admin', Branch::factory()->create());
        Storage::disk('local')->put('job-photos/new.jpg', 'new');
        Storage::disk('public')->put('ppf/docs/old.jpg', 'old');

        $this->actingAs($user)->get(route('private-file', ['path' => 'job-photos/new.jpg']))->assertOk();
        $this->actingAs($user)->get(route('private-file', ['path' => 'ppf/docs/old.jpg']))->assertOk();
    }

    public function test_paths_outside_the_sensitive_folders_are_refused(): void
    {
        $user = $this->userWithRole('admin', Branch::factory()->create());
        Storage::disk('public')->put('articles/cover.jpg', 'x');
        Storage::disk('local')->put('secret.txt', 'x');

        $this->actingAs($user)->get(route('private-file', ['path' => 'articles/cover.jpg']))->assertNotFound();
        $this->actingAs($user)->get(route('private-file', ['path' => 'job-photos/../secret.txt']))->assertNotFound();
        $this->actingAs($user)->get('/private-files/job-photos/%2e%2e/secret.txt')->assertNotFound();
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

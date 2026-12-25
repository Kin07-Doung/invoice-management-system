<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserAvatarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::ADMIN->value);
    }

    public function test_admin_sets_a_photo_that_is_stored_as_a_small_square_and_shown_to_others(): void
    {
        $driver = User::factory()->create();

        $url = $this->actingAs($this->admin, 'sanctum')
            ->post("/api/v1/users/{$driver->id}/avatar", ['photo' => UploadedFile::fake()->image('me.png', 800, 600)])
            ->assertOk()
            ->json('data.avatar_url');

        $this->assertNotNull($url);
        $path = $driver->fresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $this->assertSame([256, 256], array_slice(getimagesizefromstring(Storage::disk('local')->get($path)), 0, 2));

        // Any signed-in user can see it (header, lists); a new photo replaces the old file.
        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);
        $this->actingAs($sales, 'sanctum')->get($url)->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->post("/api/v1/users/{$driver->id}/avatar", ['photo' => UploadedFile::fake()->image('new.jpg', 300, 300)])
            ->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_photo_can_be_removed(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->post("/api/v1/users/{$this->admin->id}/avatar", ['photo' => UploadedFile::fake()->image('me.jpg', 100, 100)]);
        $path = $this->admin->fresh()->avatar_path;

        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/v1/users/{$this->admin->id}/avatar")
            ->assertOk()
            ->assertJsonPath('data.avatar_url', null);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_only_user_managers_can_change_photos_and_only_images_are_accepted(): void
    {
        $sales = User::factory()->create();
        $sales->assignRole(Role::SALES->value);

        $this->actingAs($sales, 'sanctum')
            ->post("/api/v1/users/{$sales->id}/avatar", ['photo' => UploadedFile::fake()->image('me.jpg')])
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/users/{$sales->id}/avatar", ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');
    }

    public function test_a_wide_logo_is_fitted_whole_inside_the_circle_instead_of_being_cut(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->post("/api/v1/users/{$user->id}/avatar", ['photo' => UploadedFile::fake()->image('logo.png', 800, 200)])
            ->assertOk();

        $stored = imagecreatefromstring(Storage::disk('local')->get($user->fresh()->avatar_path));
        $this->assertSame([256, 256], [imagesx($stored), imagesy($stored)]);
        $brightness = fn (int $x, int $y): int => imagecolorat($stored, $x, $y) & 0xFF;
        $this->assertLessThan(60, $brightness(20, 128), 'the left end of the logo is kept');
        $this->assertGreaterThan(200, $brightness(128, 10), 'space above the logo is white');
    }
}

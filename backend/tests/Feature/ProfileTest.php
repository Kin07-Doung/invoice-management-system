<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->sales = User::factory()->create(['email' => 'sales@ckb.local', 'phone' => '012111111']);
        $this->sales->assignRole(Role::SALES->value);
    }

    public function test_anyone_can_change_their_own_name_and_phone_but_not_their_email(): void
    {
        $this->actingAs($this->sales, 'sanctum')
            ->putJson('/api/v1/me', ['name' => 'Sok Sales', 'phone' => '012999999', 'email' => 'other@ckb.local'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sok Sales')
            ->assertJsonPath('data.phone', '012999999')
            ->assertJsonPath('data.email', 'sales@ckb.local');
    }

    public function test_phone_already_used_by_someone_else_is_refused(): void
    {
        User::factory()->create(['phone' => '012222222']);

        $this->actingAs($this->sales, 'sanctum')
            ->putJson('/api/v1/me', ['name' => 'Sok Sales', 'phone' => '012222222'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone' => 'already used']);
    }

    public function test_password_changes_only_with_the_correct_current_password(): void
    {
        $this->actingAs($this->sales, 'sanctum')
            ->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['current_password' => 'not correct']);

        $this->actingAs($this->sales, 'sanctum')
            ->putJson('/api/v1/me/password', ['current_password' => 'password', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertOk();

        $this->assertTrue(Hash::check('new-secret-1', $this->sales->fresh()->password));
    }

    public function test_anyone_can_set_and_remove_their_own_photo(): void
    {
        $this->actingAs($this->sales, 'sanctum')
            ->post('/api/v1/me/avatar', ['photo' => UploadedFile::fake()->image('me.jpg', 400, 400)])
            ->assertOk();
        $path = $this->sales->fresh()->avatar_path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->sales, 'sanctum')->deleteJson('/api/v1/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
        Storage::disk('local')->assertMissing($path);
    }
}

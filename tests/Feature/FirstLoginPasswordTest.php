<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FirstLoginPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_password_must_be_changed_before_any_workspace_access(): void
    {
        $user = User::factory()->create(['password' => 'initial-password', 'must_change_password' => true]);
        $this->post('/login', ['username' => $user->username, 'password' => 'initial-password'])->assertRedirect('/profile');
        $this->get('/')->assertRedirect('/profile');
        $this->get('/messages')->assertRedirect('/profile');
        $this->getJson('/calls')->assertForbidden()->assertJsonPath('must_change_password', true);
        $this->putJson('/boards/2026-12-30/production', [])->assertForbidden();
        $this->get('/profile')->assertOk()->assertSee('Change your initial password');
        $this->put('/profile/password', ['current_password' => 'wrong-password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrors('current_password');
        $this->put('/profile/password', ['current_password' => 'initial-password', 'password' => 'initial-password', 'password_confirmation' => 'initial-password'])->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);
        $this->put('/profile/password', ['current_password' => 'initial-password', 'password' => 'new-personal-password', 'password_confirmation' => 'new-personal-password'])->assertRedirect('/');
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('new-personal-password', $user->fresh()->password));
        $this->get('/')->assertOk();
    }

    public function test_new_shared_accounts_require_a_password_change_without_relocking_existing_accounts(): void
    {
        config(['warehouse.passwords' => array_fill_keys(['admin', 'production', 'operations', 'sales'], 'initial-password')]);
        $existing = User::factory()->create(['username' => 'sales', 'role' => 'hod', 'department' => 'sales', 'must_change_password' => false]);
        $this->artisan('warehouse:accounts')->assertSuccessful();
        $this->assertTrue(User::where('username', 'production')->firstOrFail()->must_change_password);
        $this->assertFalse($existing->fresh()->must_change_password);
    }
}

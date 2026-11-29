<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginSelectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_lists_only_active_users_without_private_details(): void
    {
        $active = User::factory()->create(['is_active' => true]);
        User::factory()->create(['is_active' => false]);
        User::factory()->trashed()->create(['is_active' => true]);

        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')->has('users', 1)->where('users.0.id', $active->id)
            ->where('users.0.name', $active->name)->missing('users.0.email')->missing('users.0.password'));
    }

    public function test_selected_active_user_can_log_in_with_password(): void
    {
        $user = User::factory()->create(['is_active' => true, 'password' => 'secret-password']);

        $this->post(route('login.store'), ['user_id' => $user->id, 'password' => 'secret-password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_and_inactive_or_deleted_users_cannot_log_in(): void
    {
        $active = User::factory()->create(['is_active' => true, 'password' => 'secret-password']);
        $inactive = User::factory()->create(['is_active' => false, 'password' => 'secret-password']);
        $deleted = User::factory()->trashed()->create(['is_active' => true, 'password' => 'secret-password']);

        foreach ([[$active, 'wrong'], [$inactive, 'secret-password'], [$deleted, 'secret-password']] as [$user, $password]) {
            $this->post(route('login.store'), ['user_id' => $user->id, 'password' => $password])->assertSessionHasErrors('user_id');
            $this->assertGuest();
        }
    }
}

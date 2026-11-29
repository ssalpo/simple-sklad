<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_authenticated_requests_are_logged_without_form_data(): void
    {
        $user = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);

        $this->actingAs($user)->post('/clients', ['name' => 'Аудит клиент', 'phone' => '123456789'])->assertRedirect();

        $this->assertDatabaseHas('activity_log', ['causer_id' => $user->id, 'description' => 'clients.store']);
        $this->assertStringNotContainsString('123456789', json_encode(DB::table('activity_log')->get(), JSON_THROW_ON_ERROR));
    }

    public function test_login_and_logout_are_logged_for_the_user(): void
    {
        $user = User::factory()->create(['is_active' => true, 'password' => 'secret-password']);

        $this->post('/login', ['user_id' => $user->id, 'password' => 'secret-password'])->assertRedirect();
        $this->post('/logout')->assertRedirect();

        $this->assertDatabaseHas('activity_log', ['causer_id' => $user->id, 'description' => 'login.store']);
        $this->assertDatabaseHas('activity_log', ['causer_id' => $user->id, 'description' => 'logout']);
        $this->assertStringNotContainsString('secret-password', json_encode(DB::table('activity_log')->get(), JSON_THROW_ON_ERROR));
    }

    public function test_only_active_administrators_can_view_the_log(): void
    {
        $this->get('/activity-log')->assertRedirect(route('login'));
        $user = User::factory()->withAccess('applicant', [])->create(['is_active' => true]);
        $this->actingAs($user)->get('/activity-log')->assertForbidden();
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $this->actingAs($admin)->get('/activity-log')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Activity/Index')->has('logs.data'));
    }

    public function test_administrator_can_filter_by_user(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $user = User::factory()->withAccess('applicant', [])->create(['is_active' => true]);
        $this->actingAs($user)->get('/')->assertOk();
        $this->actingAs($admin)->get('/')->assertOk();

        $this->get('/activity-log?user_id='.$user->id)->assertOk()->assertInertia(fn (Assert $page) => $page->has('logs.data', 1)->where('logs.data.0.user_id', $user->id));
    }

    public function test_existing_activity_is_preserved_by_the_migration(): void
    {
        $user = User::factory()->create();
        DB::table('activity_logs')->insert([
            'user_id' => $user->id, 'user_name' => 'Старое имя', 'method' => 'POST',
            'route_name' => 'clients.store', 'path' => '/clients', 'status' => 302,
            'created_at' => '2026-11-27 10:00:00',
        ]);

        $migration = require database_path('migrations/2026_11_28_074355_migrate_existing_activity_logs.php');
        $migration->up();

        $this->assertDatabaseHas('activity_log', ['log_name' => 'legacy-http', 'causer_id' => $user->id, 'description' => 'clients.store', 'created_at' => '2026-11-27 10:00:00']);
        $activity = DB::table('activity_log')->where('log_name', 'legacy-http')->first();
        $this->assertSame('Старое имя', json_decode($activity->properties, true, flags: JSON_THROW_ON_ERROR)['user_name']);
    }

    public function test_administrator_can_view_activity_details(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $activity = activity('http')->causedBy($admin)->performedOn($admin)->withProperties([
            'user_name' => 'Имя при событии', 'method' => 'GET', 'route_name' => 'dashboard', 'path' => '/', 'status' => 200,
        ])->log('dashboard');

        $this->actingAs($admin)->get(route('activity-log.show', $activity))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Activity/Show')
            ->where('activity.id', $activity->id)
            ->where('activity.user_name', 'Имя при событии')
            ->where('activity.subject_type', 'User')
            ->where('activity.subject_id', $admin->id)
            ->where('activity.status', 200));
        $this->assertDatabaseHas('activity_log', ['causer_id' => $admin->id, 'description' => 'activity-log.show']);
    }

    public function test_activity_details_require_an_active_administrator(): void
    {
        $user = User::factory()->withAccess('applicant', [])->create(['is_active' => true]);
        $activity = activity('http')->causedBy($user)->log('dashboard');
        $url = route('activity-log.show', $activity);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($user)->get($url)->assertForbidden();
        $inactive = User::factory()->withAccess('administrator', [])->create(['is_active' => false]);
        $this->actingAs($inactive)->get($url)->assertForbidden();
    }

    public function test_unrelated_activity_is_not_exposed(): void
    {
        $admin = User::factory()->withAccess('administrator', [])->create(['is_active' => true]);
        $activity = activity('other')->causedBy($admin)->log('internal');

        $this->actingAs($admin)->get(route('activity-log.show', $activity))->assertNotFound();
    }
}

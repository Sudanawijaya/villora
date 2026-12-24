<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
            || DB::selectOne('select current_database() as db')->db !== 'villora_test') {
            throw new \RuntimeException('Gunakan PostgreSQL villora_test khusus pengujian.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Login'));
    }

    public function test_staff_can_sign_in_and_see_only_their_own_profile(): void
    {
        $user = User::factory()->create(['email' => 'demo@example.test']);
        $this->post('/login', ['email' => 'DEMO@example.test', 'password' => 'password', 'remember' => true])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get('/login')->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')->where('user.name', $user->name)
            ->where('user.email', $user->email)->missing('user.password')->missing('user.remember_token'));
    }

    public function test_wrong_password_keeps_the_visitor_signed_out(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_requires_both_fields(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_temporarily_limited(): void
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }
        $valid = ['email' => $user->email, 'password' => 'password'];
        $this->post('/login', $valid)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/login', $valid)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_invalidates_access(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_demo_command_rejects_non_local_environments(): void
    {
        $this->artisan('villora:demo')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}

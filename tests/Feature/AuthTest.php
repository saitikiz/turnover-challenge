<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_login_page_is_displayed(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="password"', false);
    }

    public function test_admin_can_log_in_and_log_out(): void
    {
        $this->post('/login', ['email' => 'admin@admin.com', 'password' => 'password'])
            ->assertRedirect('/home');
        $this->assertAuthenticatedAs(User::find(1));

        $this->get('/home')->assertRedirect(route('admin.home'));
        $this->get(route('admin.home'))->assertOk()->assertSee('You are logged in!');
        $this->get('/login')->assertRedirect('/home');

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->post('/login', ['email' => 'admin@admin.com', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failures(): void
    {
        $wrong = ['email' => 'admin@admin.com', 'password' => 'wrong'];

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $wrong);
        }

        $this->postJson('/login', $wrong)->assertTooManyRequests();
    }

    public function test_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_password_can_be_reset_by_email(): void
    {
        Notification::fake();
        $user = User::find(1);

        $this->get('/password/reset')->assertOk();
        $this->post('/password/email', ['email' => $user->email])->assertSessionHasNoErrors();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->get('/password/reset/'.$token)->assertOk();
        $this->post('/password/reset', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_user_can_change_own_password_and_profile(): void
    {
        $user = User::find(1);
        $this->actingAs($user);

        $this->get(route('profile.password.edit'))->assertOk();

        $this->post(route('profile.password.update'), [
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])->assertRedirect(route('profile.password.edit'));
        $this->assertTrue(Hash::check('changed-password', $user->fresh()->password));

        $this->post(route('profile.password.updateProfile'), [
            'name' => 'New Name',
            'email' => 'new@example.com',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => 1, 'name' => 'New Name', 'email' => 'new@example.com']);
    }

    public function test_user_can_delete_own_account(): void
    {
        $this->actingAs(User::find(1))
            ->post(route('profile.password.destroyProfile'))
            ->assertRedirect(route('login'));

        $this->assertSoftDeleted('users', ['id' => 1]);
    }
}

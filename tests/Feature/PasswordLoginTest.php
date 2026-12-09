<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_account_logs_in_with_password(): void
    {
        $user = User::factory()->local()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_gebruiker_logs_in_and_resets_with_a_password(): void
    {
        Notification::fake();
        $user = User::factory()->passwordUser()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout');
        $this->post('/wachtwoord-vergeten', ['email' => $user->email])->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_team_account_cannot_log_in_with_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('geheim-wachtwoord')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'geheim-wachtwoord'])
            ->assertSessionHasErrors(['email' => 'Deze combinatie van e-mailadres en wachtwoord is niet correct.']);

        $this->assertGuest();
    }

    public function test_password_reset_is_not_sent_to_team_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/wachtwoord-vergeten', ['email' => $user->email])
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT))
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_password_reset_cannot_be_completed_for_team_accounts(): void
    {
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->post('/wachtwoord-herstellen', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nieuw-wachtwoord',
            'password_confirmation' => 'nieuw-wachtwoord',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}

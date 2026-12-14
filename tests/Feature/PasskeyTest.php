<?php

namespace Tests\Feature;

use App\Auth\PasskeyCeremony;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkey;
use Mockery\MockInterface;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private const CREDENTIAL = ['id' => 'abc', 'rawId' => 'abc', 'type' => 'public-key', 'response' => ['clientDataJSON' => 'x']];

    private function admin(): User
    {
        return User::factory()->local()->create(['email' => 'root@example.com']);
    }

    private function passkeyFor(User $user, string $name = 'Google'): Passkey
    {
        return $user->passkeys()->create([
            'name' => $name,
            'credential_id' => 'cred-'.$name.'-'.$user->id,
            'credential' => [],
        ]);
    }

    /** The browser answered with this passkey (the cryptography itself is laravel/passkeys'). */
    private function browserUses(?Passkey $passkey): void
    {
        $this->mock(PasskeyCeremony::class, function (MockInterface $mock) use ($passkey) {
            $mock->shouldReceive('verificationOptions')->andReturn(['challenge' => 'c']);
            $expectation = $mock->shouldReceive('verify');
            $passkey
                ? $expectation->andReturn($passkey)
                : $expectation->andThrow(ValidationException::withMessages(['credential' => 'Deze passkey werd niet herkend.']));
        });
    }

    /** @return array<string, int> */
    private function confirmed(): array
    {
        return ['auth.password_confirmed_at' => time()];
    }

    // --- login ---

    public function test_login_options_are_real_webauthn_options(): void
    {
        $this->getJson('/login/passkey/opties')
            ->assertOk()
            ->assertJsonPath('options.rpId', 'localhost')
            ->assertJsonPath('options.userVerification', 'required')
            ->assertJsonStructure(['options' => ['challenge']]);
    }

    public function test_the_fallback_admin_logs_in_with_a_passkey(): void
    {
        $admin = $this->admin();
        $this->browserUses($this->passkeyFor($admin));

        $this->postJson('/login/passkey', ['credential' => self::CREDENTIAL])
            ->assertOk()
            ->assertJsonPath('redirect', url('/'));

        $this->assertAuthenticatedAs($admin);
        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_an_unknown_passkey_does_not_log_in(): void
    {
        $this->browserUses(null);

        $this->postJson('/login/passkey', ['credential' => self::CREDENTIAL])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential' => 'Deze passkey werd niet herkend.']);

        $this->assertGuest();
    }

    public function test_a_passkey_of_another_kind_of_account_does_not_log_in(): void
    {
        $user = User::factory()->passwordUser()->create();
        $this->browserUses($this->passkeyFor($user));

        $this->postJson('/login/passkey', ['credential' => self::CREDENTIAL])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_the_password_no_longer_works_once_there_is_a_passkey(): void
    {
        $admin = $this->admin();
        $this->passkeyFor($admin);

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Deze combinatie van e-mailadres en wachtwoord is niet correct.']);

        $this->assertGuest();
    }

    public function test_the_password_still_works_without_a_passkey(): void
    {
        $admin = $this->admin();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_login_page_offers_passkeys(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('autocomplete="username webauthn"', false)
            ->assertSee('Inloggen met een passkey')
            ->assertSee('js/passkeys.js');
    }

    // --- password reset ---

    public function test_no_reset_link_for_an_account_with_a_passkey(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->passkeyFor($admin);

        $this->post('/wachtwoord-vergeten', ['email' => $admin->email])
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT));

        Notification::assertNothingSent();
    }

    public function test_an_older_reset_link_does_not_work_once_there_is_a_passkey(): void
    {
        $admin = $this->admin();
        $token = Password::broker()->createToken($admin);
        $this->passkeyFor($admin);

        $this->post('/wachtwoord-herstellen', [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'nieuw-wachtwoord',
            'password_confirmation' => 'nieuw-wachtwoord',
        ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('nieuw-wachtwoord', $admin->fresh()->password));
    }

    // --- profile ---

    public function test_the_profile_shows_passkeys_only_to_the_fallback_admin(): void
    {
        $this->actingAs(User::factory()->passwordUser()->create())->get('/profiel')->assertDontSee('Passkeys');

        $this->actingAs($this->admin())->withSession($this->confirmed())->get('/profiel')
            ->assertSee('Passkeys')
            ->assertSee('Passkey toevoegen')
            ->assertSee('Wachtwoord wijzigen');
    }

    public function test_with_a_passkey_the_profile_has_no_password_form(): void
    {
        $admin = $this->admin();
        $this->passkeyFor($admin);

        $this->actingAs($admin)->get('/profiel')
            ->assertSee('Google')
            ->assertDontSee('Wachtwoord wijzigen')
            ->assertSee('Bevestigen met passkey')
            ->assertDontSee('Passkey toevoegen');

        $this->actingAs($admin)->put('/profiel/wachtwoord', [
            'current_password' => 'password', 'password' => 'nieuw-wachtwoord', 'password_confirmation' => 'nieuw-wachtwoord',
        ])->assertForbidden();
    }

    public function test_without_a_recent_login_and_without_passkeys_the_profile_asks_to_log_in_again(): void
    {
        $this->actingAs($this->admin())->get('/profiel')
            ->assertSee('Log opnieuw in om een passkey toe te voegen')
            ->assertDontSee('Passkey toevoegen');
    }

    public function test_adding_the_first_passkey_switches_the_password_off(): void
    {
        $admin = $this->admin();
        $this->mock(PasskeyCeremony::class, function (MockInterface $mock) use ($admin) {
            $mock->shouldReceive('register')->once()
                ->withArgs(fn ($session, $user, $name, $credential) => $user->is($admin) && $name === 'Google')
                ->andReturnUsing(fn () => $this->passkeyFor($admin));
        });

        $this->actingAs($admin)->withSession($this->confirmed())
            ->postJson('/profiel/passkeys', ['name' => 'Google', 'credential' => self::CREDENTIAL])
            ->assertOk()
            ->assertJsonPath('redirect', route('profiel'));

        $this->assertFalse(Hash::check('password', $admin->fresh()->password));
        $this->assertStringContainsString('je wachtwoord werkt niet meer', session('status'));
    }

    public function test_adding_a_second_passkey_keeps_things_as_they_are(): void
    {
        $admin = $this->admin();
        $this->passkeyFor($admin);
        $password = $admin->fresh()->password;
        $this->mock(PasskeyCeremony::class, fn (MockInterface $mock) => $mock->shouldReceive('register')->once()
            ->andReturnUsing(fn () => $this->passkeyFor($admin, 'YubiKey')));

        $this->actingAs($admin)->withSession($this->confirmed())
            ->postJson('/profiel/passkeys', ['name' => 'YubiKey', 'credential' => self::CREDENTIAL])
            ->assertOk();

        $this->assertSame($password, $admin->fresh()->password);
        $this->assertSame('De passkey is toegevoegd.', session('status'));
    }

    public function test_managing_passkeys_needs_a_recent_confirmation(): void
    {
        $admin = $this->admin();
        $this->mock(PasskeyCeremony::class, fn (MockInterface $mock) => $mock->shouldNotReceive('register', 'registrationOptions'));

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time() - 16 * 60])
            ->getJson('/profiel/passkeys/opties')
            ->assertStatus(423);

        $this->actingAs($admin)
            ->postJson('/profiel/passkeys', ['name' => 'Google', 'credential' => self::CREDENTIAL])
            ->assertStatus(423);
    }

    public function test_confirming_with_an_own_passkey_allows_managing_again(): void
    {
        $admin = $this->admin();
        $passkey = $this->passkeyFor($admin);
        $this->mock(PasskeyCeremony::class, fn (MockInterface $mock) => $mock->shouldReceive('verify')->once()
            ->withArgs(fn ($session, $credential, $user) => $user->is($admin))
            ->andReturn($passkey));

        $this->actingAs($admin)->postJson('/profiel/passkeys/bevestigen', ['credential' => self::CREDENTIAL])->assertOk();

        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_other_accounts_cannot_manage_passkeys(): void
    {
        $user = User::factory()->passwordUser()->create();

        $this->actingAs($user)->withSession($this->confirmed())->getJson('/profiel/passkeys/opties')->assertForbidden();
        $this->actingAs($user)->withSession($this->confirmed())
            ->postJson('/profiel/passkeys', ['name' => 'x', 'credential' => self::CREDENTIAL])->assertForbidden();
    }

    public function test_a_passkey_can_be_deleted_but_not_the_last_one(): void
    {
        $admin = $this->admin();
        $google = $this->passkeyFor($admin, 'Google');
        $yubikey = $this->passkeyFor($admin, 'YubiKey');

        $this->actingAs($admin)->withSession($this->confirmed())
            ->delete(route('passkeys.destroy', $google))
            ->assertRedirect(route('profiel'))
            ->assertSessionHas('status', 'De passkey is verwijderd.');
        $this->assertModelMissing($google);

        $this->actingAs($admin)->withSession($this->confirmed())
            ->delete(route('passkeys.destroy', $yubikey))
            ->assertSessionHasErrors(['passkeys' => 'Je laatste passkey kan je niet verwijderen.']);
        $this->assertModelExists($yubikey);
    }

    public function test_deleting_needs_a_recent_confirmation_and_an_own_passkey(): void
    {
        $admin = $this->admin();
        $own = $this->passkeyFor($admin, 'Google');
        $this->passkeyFor($admin, 'YubiKey');
        $other = $this->passkeyFor(User::factory()->local()->create(), 'Ander');

        $this->actingAs($admin)->delete(route('passkeys.destroy', $own))
            ->assertSessionHasErrors(['passkeys' => 'Bevestig eerst met je passkey.']);
        $this->assertModelExists($own);

        $this->actingAs($admin)->withSession($this->confirmed())->delete(route('passkeys.destroy', $other))->assertNotFound();
        $this->assertModelExists($other);
    }

    // --- recovery ---

    public function test_the_reset_command_deletes_the_passkeys_and_prints_a_password_link(): void
    {
        $admin = $this->admin();
        $this->passkeyFor($admin, 'Google');
        $this->passkeyFor($admin, 'YubiKey');

        $this->artisan('passkeys:reset', ['email' => $admin->email])
            ->expectsOutputToContain('Deleted 2 passkey(s)')
            ->expectsOutputToContain('/wachtwoord-herstellen/')
            ->assertSuccessful();

        $this->assertSame(0, $admin->passkeys()->count());
        $this->assertTrue($admin->fresh()->usesPassword());
    }

    public function test_the_reset_command_only_takes_a_fallback_admin(): void
    {
        $user = User::factory()->passwordUser()->create();

        $this->assertSame(1, Artisan::call('passkeys:reset', ['email' => $user->email]));
    }

    public function test_after_the_reset_command_the_link_sets_a_new_password(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $this->passkeyFor($admin);

        Artisan::call('passkeys:reset', ['email' => $admin->email]);
        preg_match('#/wachtwoord-herstellen/([^?\s]+)#', Artisan::output(), $matches);

        $this->post('/wachtwoord-herstellen', [
            'token' => $matches[1],
            'email' => $admin->email,
            'password' => 'nieuw-wachtwoord',
            'password_confirmation' => 'nieuw-wachtwoord',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('nieuw-wachtwoord', $admin->fresh()->password));
        Notification::assertNotSentTo($admin, ResetPassword::class);
    }
}

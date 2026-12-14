<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * The WebAuthn side of passkeys (laravel/passkeys does the cryptography): options for the
 * browser, kept in the session until the browser answers, and checking that answer.
 *
 * Every failure is a ValidationException on "credential" with a Dutch message; what went
 * wrong exactly is only logged.
 */
class PasskeyCeremony
{
    private const REGISTRATION = 'passkey.registration_options';

    private const VERIFICATION = 'passkey.verification_options';

    /**
     * Options for logging in (no user: the browser offers any passkey of this site) or for
     * confirming that the logged-in user is present (only that user's passkeys).
     *
     * @return array<string, mixed>
     */
    public function verificationOptions(Session $session, ?User $user = null): array
    {
        $options = app(GenerateVerificationOptions::class)($user);
        $session->put(self::VERIFICATION, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Check the browser's answer to verificationOptions(): the passkey it used. With a user,
     * the passkey must be one of theirs.
     *
     * @param  array<string, mixed>  $credential
     *
     * @throws ValidationException
     */
    public function verify(Session $session, array $credential, ?User $user = null): Passkey
    {
        $options = $this->pullOptions($session, self::VERIFICATION, PublicKeyCredentialRequestOptions::class);

        return $this->attempt('verify', fn () => app(VerifyPasskey::class)($this->credential($credential), $options, $user));
    }

    /** @return array<string, mixed> */
    public function registrationOptions(Session $session, User $user): array
    {
        $options = app(GenerateRegistrationOptions::class)($user);
        $session->put(self::REGISTRATION, WebAuthn::toJson($options));

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Check the browser's answer to registrationOptions() and store the new passkey.
     *
     * @param  array<string, mixed>  $credential
     *
     * @throws ValidationException
     */
    public function register(Session $session, User $user, string $name, array $credential): Passkey
    {
        $options = $this->pullOptions($session, self::REGISTRATION, PublicKeyCredentialCreationOptions::class);

        return $this->attempt('register', fn () => app(StorePasskey::class)($user, $name, $this->credential($credential), $options));
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function pullOptions(Session $session, string $key, string $class): object
    {
        $serialized = $session->pull($key);

        if (! is_string($serialized) || $serialized === '') {
            throw ValidationException::withMessages(['credential' => 'Dat duurde te lang. Probeer het opnieuw.']);
        }

        return WebAuthn::fromJson($serialized, $class);
    }

    /** @param array<string, mixed> $credential */
    private function credential(array $credential): PublicKeyCredential
    {
        return WebAuthn::fromJson(json_encode($credential, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $ceremony
     * @return T
     */
    private function attempt(string $what, callable $ceremony): mixed
    {
        try {
            return $ceremony();
        } catch (Throwable $e) {
            Log::warning("Passkey {$what} failed", ['error' => $e->getMessage()]);

            throw ValidationException::withMessages([
                'credential' => $what === 'register'
                    ? 'Deze passkey kon niet toegevoegd worden. Probeer het opnieuw.'
                    : 'Deze passkey werd niet herkend.',
            ]);
        }
    }
}

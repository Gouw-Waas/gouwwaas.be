<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberSession;
use App\Auth\PasskeyCeremony;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Passkey;

/**
 * Passkeys of the fallback admin: logging in with one, and adding or removing them on the
 * profile. See docs/superpowers/specs/2026-12-15-root-admin-passkey-design.md.
 */
class PasskeyController extends Controller
{
    /** How long a login or passkey confirmation allows managing passkeys. */
    public const CONFIRMATION_SECONDS = 15 * 60;

    public function __construct(private readonly PasskeyCeremony $ceremony) {}

    /** Whether the session logged in or confirmed with a passkey recently enough. */
    public static function recentlyConfirmed(Session $session): bool
    {
        $confirmedAt = (int) $session->get('auth.password_confirmed_at', 0);

        return time() - $confirmedAt < self::CONFIRMATION_SECONDS;
    }

    public function loginOptions(Request $request): JsonResponse
    {
        return response()->json(['options' => $this->ceremony->verificationOptions($request->session())]);
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate(['credential' => ['required', 'array'], 'remember' => ['boolean']]);

        $user = $this->ceremony->verify($request->session(), $request->input('credential'))->user;

        // Only the fallback admin has passkeys; anything else is refused like an unknown one.
        if (! $user instanceof User || ! $user->canUsePasskeys()) {
            throw ValidationException::withMessages(['credential' => 'Deze passkey werd niet herkend.']);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        // A passkey login is no member login: drop whatever an earlier one left behind.
        MemberSession::forget($request->session());
        MemberSession::pullPreferredAccount($request->session());

        return response()->json(['redirect' => redirect()->intended(route('home'))->getTargetUrl()]);
    }

    /** Options to confirm with one of your own passkeys before managing them. */
    public function confirmOptions(Request $request): JsonResponse
    {
        $user = $this->passkeyUser($request);

        return response()->json(['options' => $this->ceremony->verificationOptions($request->session(), $user)]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['credential' => ['required', 'array']]);

        $this->ceremony->verify($request->session(), $request->input('credential'), $this->passkeyUser($request));
        $request->session()->passwordConfirmed();

        return response()->json(['redirect' => route('profiel')]);
    }

    public function registrationOptions(Request $request): JsonResponse
    {
        $user = $this->passkeyUser($request);
        $this->ensureRecentlyConfirmed($request);

        return response()->json(['options' => $this->ceremony->registrationOptions($request->session(), $user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->passkeyUser($request);
        $this->ensureRecentlyConfirmed($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'credential' => ['required', 'array'],
        ], [
            'name.required' => 'Geef de passkey een naam.',
            'name.max' => 'Die naam is te lang.',
        ]);

        $firstPasskey = ! $user->hasPasskeysEnabled();

        $this->ceremony->register($request->session(), $user, $validated['name'], $validated['credential']);

        $status = 'De passkey is toegevoegd.';

        if ($firstPasskey) {
            // From now on the account only logs in with a passkey: make the password unusable
            // and log out every other device (this one stays logged in).
            $user->forceFill(['password' => Str::random(64), 'remember_token' => Str::random(60)])->save();
            $user->endSessions(exceptSessionId: $request->session()->getId());

            $status = 'De passkey is toegevoegd. Je logt voortaan in met een passkey: je wachtwoord werkt niet meer en je bent uitgelogd op andere toestellen.';
        }

        $request->session()->flash('status', $status);

        return response()->json(['redirect' => route('profiel')]);
    }

    public function destroy(Request $request, Passkey $passkey): RedirectResponse
    {
        $user = $this->passkeyUser($request);
        abort_unless((int) $passkey->user_id === $user->id, 404);

        if (! self::recentlyConfirmed($request->session())) {
            return redirect()->route('profiel')->withErrors(['passkeys' => 'Bevestig eerst met je passkey.']);
        }

        // Under a lock, so two requests can't each delete "the other" one.
        $deleted = DB::transaction(function () use ($user, $passkey) {
            if ($user->passkeys()->lockForUpdate()->count() <= 1) {
                return false;
            }

            $passkey->delete();

            return true;
        });

        if (! $deleted) {
            return redirect()->route('profiel')->withErrors(['passkeys' => 'Je laatste passkey kan je niet verwijderen.']);
        }

        return redirect()->route('profiel')->with('status', 'De passkey is verwijderd.');
    }

    private function passkeyUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->canUsePasskeys(), 403);

        return $user;
    }

    private function ensureRecentlyConfirmed(Request $request): void
    {
        if (! self::recentlyConfirmed($request->session())) {
            abort(response()->json(['message' => 'Bevestig eerst met je passkey.', 'confirm' => true], 423));
        }
    }
}

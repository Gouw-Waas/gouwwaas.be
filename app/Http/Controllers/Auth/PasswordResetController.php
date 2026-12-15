<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function create(): View
    {
        return view('auth.wachtwoord-vergeten');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $credentials = [...$request->only('email'), 'kind' => User::PASSWORD_KINDS];

        // A fallback admin with a passkey has no password to reset: send nothing, say the same.
        if (Password::getUser($credentials)?->hasPasskeys()) {
            return back()->with('status', __(Password::RESET_LINK_SENT));
        }

        $status = Password::sendResetLink($credentials);

        if ($status === Password::RESET_THROTTLED) {
            return back()->withInput()->withErrors(['email' => __($status)]);
        }

        // Same message whether or not the address exists, so accounts can't be discovered.
        return back()->with('status', __(Password::RESET_LINK_SENT));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.wachtwoord-herstellen', [
            'token' => $token,
            'email' => $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [...$request->only('email', 'password', 'password_confirmation', 'token'), 'kind' => User::PASSWORD_KINDS],
            function (User $user, string $password) {
                // Links sent before the account got a passkey no longer work
                // (passkeys:reset deletes the passkeys before it makes a link).
                if ($user->hasPasskeys()) {
                    throw ValidationException::withMessages(['email' => __(Password::INVALID_TOKEN)]);
                }

                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $user->endSessions();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()->route('login')->with('status', __($status));
    }
}

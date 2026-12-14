<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\PasskeyController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('profiel', [
            'user' => $user,
            'passkeys' => $user->canUsePasskeys() ? $user->passkeys()->oldest()->get() : collect(),
            'confirmed' => PasskeyController::recentlyConfirmed($request->session()),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        abort_unless($request->user()->usesPassword(), 403);

        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        $user->update(['password' => $validated['password']]);

        // Stay logged in here, but log out on every other device.
        $request->session()->regenerate();
        $user->endSessions(exceptSessionId: $request->session()->getId());

        return redirect()->route('profiel')->with('status', 'Je wachtwoord is gewijzigd.');
    }
}

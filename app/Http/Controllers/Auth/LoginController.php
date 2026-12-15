<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberSession;
use App\Auth\ReturnPage;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(Request $request): View
    {
        ReturnPage::rememberPrevious($request);

        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Vul je e-mailadres in.',
            'email.email' => 'Dit is geen geldig e-mailadres.',
            'password.required' => 'Vul je wachtwoord in.',
        ]);

        // A fallback admin with a passkey can't use its password (same message: nothing is revealed).
        if (! Auth::attemptWhen([...$credentials, 'kind' => User::PASSWORD_KINDS], fn (User $user) => ! $user->hasPasskeys(), $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'Deze combinatie van e-mailadres en wachtwoord is niet correct.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->passwordConfirmed();

        // A password login is no member login: drop whatever an earlier one left behind.
        MemberSession::forget($request->session());
        MemberSession::pullPreferredAccount($request->session());

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Before invalidate(), which forgets the previous page.
        $target = ReturnPage::afterLogout($request);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to($target);
    }
}

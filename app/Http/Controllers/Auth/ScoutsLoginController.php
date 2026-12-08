<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberAccess;
use App\Auth\MemberDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberSession;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class ScoutsLoginController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        return Socialite::driver('keycloak')->redirect();
    }

    public function callback(Request $request, MemberDirectory $directory, MemberAccess $access): RedirectResponse
    {
        if ($request->query('error')) {
            return $this->refuse('Inloggen met je scoutsaccount is niet gelukt. Probeer het opnieuw.');
        }

        try {
            $member = Socialite::driver('keycloak')->user();
        } catch (Throwable) {
            $member = null;
        }

        if (! $member instanceof SocialiteUser) {
            return $this->refuse('Inloggen met je scoutsaccount is niet gelukt. Probeer het opnieuw.');
        }

        try {
            $functions = $directory->functionsFor($member->token);
        } catch (MemberDirectoryUnavailable) {
            return $this->refuse('We konden je functies niet ophalen bij Scouts en Gidsen Vlaanderen. Probeer het later opnieuw.');
        }

        $accounts = $access->accountsFor($functions);

        if ($accounts->isEmpty()) {
            return $this->refuse('Je hebt geen functie in de gouw of een district die toegang geeft tot deze website.');
        }

        $session = $request->session();
        $session->regenerate();
        MemberSession::start($session, (string) $member->getName(), $accounts->pluck('id')->all());

        $preferred = MemberSession::pullPreferredAccount($session);
        $account = $accounts->firstWhere('id', $preferred) ?? ($accounts->count() === 1 ? $accounts->first() : null);

        if (! $account instanceof User) {
            return redirect()->route('account.choose');
        }

        Auth::login($account);

        return redirect()->intended(route('home'));
    }

    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['scouts' => $message]);
    }
}

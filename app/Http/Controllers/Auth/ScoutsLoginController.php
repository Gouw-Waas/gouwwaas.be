<?php

namespace App\Http\Controllers\Auth;

use App\Auth\MemberAccess;
use App\Auth\MemberDirectory;
use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberSession;
use App\Auth\ReturnPage;
use App\Http\Controllers\Controller;
use App\Http\Controllers\RoleSyncController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class ScoutsLoginController extends Controller
{
    private const FAILED = 'Inloggen via de Groepsadmin is niet gelukt. Probeer het opnieuw.';

    public function redirect(Request $request): SymfonyRedirect
    {
        // A login is not a sync: drop the flag of an abandoned "Bijwerken vanuit Groepsadmin".
        $request->session()->forget(RoleSyncController::FLAG);
        ReturnPage::rememberPrevious($request);

        return Socialite::driver('keycloak')->redirect();
    }

    public function callback(Request $request, MemberDirectory $directory, MemberAccess $access): RedirectResponse
    {
        // Only an admin member who is still logged in can be finishing a sync; anyone else is
        // logging in, whatever flag an abandoned round trip left behind.
        $sync = $request->session()->pull(RoleSyncController::FLAG);
        if (is_string($sync) && RoleSyncController::allowed($request)) {
            return $this->syncCallback($request, $sync);
        }

        if ($request->query('error')) {
            return $this->refuse($request, self::FAILED);
        }

        try {
            $member = Socialite::driver('keycloak')->user();
        } catch (InvalidStateException) {
            // Expired or tampered login attempt: the same as a cancelled one.
            return $this->refuse($request, self::FAILED);
        } catch (Throwable $e) {
            // Wrong secret or realm, Keycloak down, a bug: someone has to see this.
            report($e);

            return $this->refuse($request, self::FAILED);
        }

        if (! $member instanceof SocialiteUser) {
            return $this->refuse($request, self::FAILED);
        }

        try {
            $functions = $directory->functionsFor($member->token);
        } catch (MemberDirectoryUnavailable) {
            return $this->refuse($request, 'We konden je functies niet ophalen bij de Groepsadmin. Probeer het later opnieuw.');
        }

        $accounts = $access->accountsFor($functions);

        $session = $request->session();

        if ($accounts->isEmpty()) {
            // A password user who reached this by URL keeps their account.
            if (Auth::check() && ! MemberSession::isMember($session)) {
                return $this->refuse($request, 'Je hebt geen functie in de gouw of een district die toegang geeft tot deze website.');
            }

            return $this->startGuest($request, $member);
        }

        $session->regenerate();
        MemberSession::start($session, (string) $member->getName(), $accounts->pluck('id')->all(), $member->getEmail());

        $preferred = MemberSession::pullPreferredAccount($session);
        // Otherwise the first by name; the chevron next to the profile button switches.
        $account = $accounts->firstWhere('id', $preferred) ?? $accounts->first();

        Auth::login($account);

        return redirect()->intended(route('home'));
    }

    /**
     * The round trip of "Bijwerken vanuit Groepsadmin": the admin stays logged in whatever
     * happens, so a cancel or a spent state never goes through refuse().
     */
    private function syncCallback(Request $request, string $startedBy): RedirectResponse
    {
        // Built only when needed: with() flashes the message at once, even if never returned.
        $failed = fn () => redirect()->route('wie-is-wie')->with('status', RoleSyncController::FAILED);

        if ($request->query('error')) {
            Log::warning('Groepsadmin sync: Keycloak returned an error.', ['error' => $request->query('error'), 'description' => $request->query('error_description')]);

            return $failed();
        }

        try {
            $member = Socialite::driver('keycloak')->user();
        } catch (InvalidStateException) {
            // Typically a second click on the button, whose round trip replaced this one's state.
            Log::warning('Groepsadmin sync: invalid OAuth state.');

            return $failed();
        } catch (Throwable $e) {
            report($e);

            return $failed();
        }

        if (! $member instanceof SocialiteUser) {
            return $failed();
        }

        return app(RoleSyncController::class)->callback($request, $member, $startedBy);
    }

    /**
     * No team account matches: the member stays a guest, greeted by name and with the
     * registration form prefilled, but never logged in, so nothing behind `auth` opens.
     */
    private function startGuest(Request $request, SocialiteUser $member): RedirectResponse
    {
        $session = $request->session();

        if (Auth::check()) {
            Auth::logout();
        }
        $session->regenerate();
        MemberSession::start($session, (string) $member->getName(), [], $member->getEmail());
        // Back to the page they were on, unless only logged-in users can open it.
        $intended = $session->pull('url.intended');
        $target = is_string($intended) && ReturnPage::openToGuests($intended) ? $intended : route('home');

        return redirect()->to($target)->with('status', 'Je bent ingelogd als gast: je functies geven geen toegang tot het beheer van deze website.');
    }

    private function refuse(Request $request, string $message): RedirectResponse
    {
        // A refused (re-)login must leave nothing usable behind.
        if (MemberSession::isMember($request->session())) {
            Auth::logout();
        }
        MemberSession::forget($request->session());

        // /login is for guests only: someone who is still logged in (a password admin) would
        // be bounced from it and lose the message, so show it on the home page instead.
        if (Auth::check()) {
            return redirect()->route('home')->with('status', $message);
        }

        return redirect()->route('login')->withErrors(['scouts' => $message]);
    }
}

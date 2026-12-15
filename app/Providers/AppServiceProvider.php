<?php

namespace App\Providers;

use App\Auth\GroepsadminMemberDirectory;
use App\Auth\GroepsadminStaffDirectory;
use App\Auth\MemberDirectory;
use App\Auth\MemberSession;
use App\Auth\StaffDirectory;
use App\Models\User;
use App\Payments\MolliePaymentGateway;
use App\Payments\PaymentGateway;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View as ViewInstance;
use Laravel\Passkeys\Passkeys;
use SocialiteProviders\Keycloak\KeycloakExtendSocialite;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, fn () => new MolliePaymentGateway(config('services.mollie.key')));
        $this->app->bind(MemberDirectory::class, fn () => new GroepsadminMemberDirectory(config('gouw.member_api.base_url')));
        $this->app->bind(StaffDirectory::class, fn () => new GroepsadminStaffDirectory(config('gouw.member_api.base_url')));

        // Our own passkey routes (Auth\PasskeyController): only the fallback admin has passkeys.
        Passkeys::ignoreRoutes();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->is_admin);

        // /up (checked after every deploy) also needs a working database: a failure here
        // makes it answer 500 ("experiencing problems", without details).
        Event::listen(DiagnosingHealth::class, fn () => DB::select('select 1'));

        Event::listen(SocialiteWasCalled::class, [KeycloakExtendSocialite::class, 'handle']);

        // A Groepsadmin member's other team accounts, for the chevron next to the profile
        // button (and the side menu). Empty for anyone with only one account.
        View::composer('layouts.app', function (ViewInstance $view) {
            $session = session()->driver();
            $ids = auth()->check() && MemberSession::isMember($session) ? MemberSession::accountIds($session) : [];

            $view->with('otherAccounts', count($ids) > 1
                ? User::whereIn('id', $ids)->whereKeyNot(auth()->id())->orderBy('name')->get()
                : collect());
        });

        Password::defaults(fn () => Password::min(8));

        // Mails are Markdown: {{ }} escapes HTML but not Markdown, so a registrant named
        // "[Betaal hier](https://…)" would get a working link in a mail sent by us. This
        // escapes [, ], \ and < in every value echoed into a Markdown mail.
        Markdown::withSecuredEncoding();

        // Dutch day and month names in translatedFormat()
        Date::setLocale(config('app.locale'));
    }
}

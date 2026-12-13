<?php

namespace App\Providers;

use App\Auth\GroepsadminMemberDirectory;
use App\Auth\GroepsadminStaffDirectory;
use App\Auth\MemberDirectory;
use App\Auth\StaffDirectory;
use App\Models\User;
use App\Payments\MolliePaymentGateway;
use App\Payments\PaymentGateway;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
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

        Password::defaults(fn () => Password::min(8));

        // Dutch day and month names in translatedFormat()
        Date::setLocale(config('app.locale'));
    }
}

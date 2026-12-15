<?php

namespace App\Auth;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Where a login or logout sends you back to. The `auth` middleware only remembers the page it
 * bounced you from; a login started from the header button on a public page remembered
 * nothing, so everyone landed on the home page.
 */
final class ReturnPage
{
    /** Part of logging in: coming back to these would only start it over. */
    private const LOGIN_ROUTES = [
        'login', 'login.scouts', 'login.scouts.callback', 'logout',
        'password.request', 'password.email', 'password.reset', 'password.update',
    ];

    /**
     * Remember the page shown before the login started. Only the session's own previous
     * page counts (never a Referer header), so this can't send anyone off-site.
     */
    public static function rememberPrevious(Request $request): void
    {
        $url = self::previous($request);

        if ($url !== null) {
            $request->session()->put('url.intended', $url);
        }
    }

    /**
     * Where to land after logging out: the page you were on, unless it needs a login (an
     * edit page, the profile), which would only send you to /login.
     */
    public static function afterLogout(Request $request): string
    {
        $url = self::previous($request);

        return $url !== null && self::openToGuests($url) ? $url : route('home');
    }

    private static function previous(Request $request): ?string
    {
        $url = $request->session()->previousUrl();
        $route = $url === null ? null : self::route($url);

        return $route === null || in_array($route->getName(), self::LOGIN_ROUTES, true) ? null : $url;
    }

    /** A guest is never logged in, so a page behind `auth` would only send them to /login. */
    public static function openToGuests(string $url): bool
    {
        $route = self::route($url);

        return $route !== null && ! collect($route->gatherMiddleware())
            ->contains(fn ($m) => is_string($m) && ($m === 'auth' || str_starts_with($m, 'auth:')));
    }

    private static function route(string $url): ?Route
    {
        if (parse_url($url, PHP_URL_HOST) !== parse_url(url('/'), PHP_URL_HOST)) {
            return null;
        }

        try {
            return app('router')->getRoutes()->match(Request::create($url));
        } catch (HttpExceptionInterface) {
            return null;
        }
    }
}

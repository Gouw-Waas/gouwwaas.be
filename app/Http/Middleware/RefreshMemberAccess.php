<?php

namespace App\Http\Middleware;

use App\Auth\MemberSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member's functions are checked at login. Once that check is too old, the next page
 * visit goes back through Keycloak. Form submissions are left alone so nothing typed is lost.
 */
class RefreshMemberAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();

        $isPageVisit = $request->isMethod('GET') || $request->isMethod('HEAD');

        if (! $isPageVisit || ! Auth::check() || ! MemberSession::isMember($session) || ! in_array((int) Auth::id(), MemberSession::accountIds($session), true) || ! MemberSession::isStale($session)) {
            return $next($request);
        }

        // Kept across the logout (no invalidate) so the member comes back to the same account.
        MemberSession::rememberCurrentAccount($session, (int) Auth::id());
        Auth::logout();
        $session->regenerate();

        return redirect()->guest(route('login.scouts'));
    }
}

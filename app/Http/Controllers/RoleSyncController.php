<?php

namespace App\Http\Controllers;

use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberSession;
use App\Auth\StaffDirectory;
use App\Models\District;
use App\Models\Organisation;
use App\Models\Role;
use App\Support\RoleSyncProposal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * "Bijwerken vanuit Groepsadmin" on /wie-is-wie: a fresh Keycloak round trip gives the admin's
 * token, which is used at once to read the gouw and district staff and never stored. The
 * proposal (names and ids only) waits in the session until the admin applies or drops it.
 */
class RoleSyncController extends Controller
{
    /** Session key of the round trip in progress; holds the member name that started it. */
    public const FLAG = 'wie_is_wie_sync';

    public const PROPOSAL = 'wie_is_wie_sync_proposal';

    public const FAILED = 'Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.';

    private const NO_PROPOSAL = 'Er is geen voorstel meer; klik opnieuw op Bijwerken vanuit Groepsadmin.';

    /** Only an admin logged in through the Groepsadmin has a token to use. */
    public static function allowed(Request $request): bool
    {
        return Gate::allows('admin') && MemberSession::isMember($request->session());
    }

    public function start(Request $request): SymfonyRedirect
    {
        abort_unless(self::allowed($request), 403);

        $request->session()->put(self::FLAG, MemberSession::name($request->session()));

        return Socialite::driver('keycloak')->redirect();
    }

    /**
     * Called by the scouts login callback when it finds the flag (already pulled).
     */
    public function callback(Request $request, SocialiteUser $member, string $startedBy, StaffDirectory $directory): RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        if ($member->getName() !== $startedBy || MemberSession::name($request->session()) !== $startedBy) {
            return redirect()->route('wie-is-wie')->with('status', 'Je kwam terug als een ander Groepsadmin-account; er is niets bijgewerkt.');
        }

        $groups = [Organisation::current()->code, ...District::ordered()->pluck('code')->all()];

        try {
            $staff = $directory->staff($member->token, $groups);
        } catch (MemberDirectoryUnavailable) {
            return redirect()->route('wie-is-wie')->with('status', 'Groepsadmin kon niet gelezen worden, probeer opnieuw.');
        }

        $roles = Role::with(['members', 'user.functionLinks'])->orderBy('position')->orderBy('id')->get();
        $request->session()->put(self::PROPOSAL, RoleSyncProposal::build($roles, $staff, $groups));

        return redirect()->route('wie-is-wie.sync.review');
    }

    public function review(Request $request): View|RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        $proposal = $request->session()->get(self::PROPOSAL);
        if (! is_array($proposal)) {
            return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
        }

        $changes = collect($proposal['entries'])->contains(fn (array $entry) => $entry['add'] !== [] || $entry['remove'] !== []);

        return view('wie-is-wie.sync', ['proposal' => $proposal, 'changes' => $changes]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Auth\MemberDirectoryUnavailable;
use App\Auth\MemberSession;
use App\Auth\StaffDirectory;
use App\Models\District;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\RoleMember;
use App\Support\RoleSyncProposal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

        $changes = false;
        foreach ($proposal['entries'] ?? [] as $entry) {
            $changes = $changes || ($entry['add'] ?? []) !== [] || ($entry['remove'] ?? []) !== [];
        }

        return view('wie-is-wie.sync', ['proposal' => $proposal, 'changes' => $changes]);
    }

    /**
     * Applies the ticked items, but only those that are in the stored proposal: the form only
     * says which. Someone moved or a function unlinked since the fetch is left alone.
     */
    public function apply(Request $request): RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        $proposal = $request->session()->pull(self::PROPOSAL);
        if (! is_array($proposal)) {
            return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
        }

        $ticked = fn (string $field) => array_flip(array_map('strval', array_filter((array) $request->input($field, []), fn ($value) => is_string($value) || is_int($value))));
        $add = $ticked('add');
        $remove = $ticked('remove');
        $added = 0;
        $removed = 0;

        DB::transaction(function () use ($proposal, $add, $remove, &$added, &$removed) {
            foreach ($proposal['entries'] as $entry) {
                $role = Role::with('user')->find($entry['role_id']);
                if (! $role || ! $role->user?->isTeam()) {
                    continue;
                }

                foreach ($entry['remove'] as $person) {
                    $member = isset($remove[(string) $person['id']]) ? RoleMember::find($person['id']) : null;
                    if ($member && $member->role_id === $role->id) {
                        $member->delete(); // through the model, so the photo goes too
                        $removed++;
                    }
                }

                $position = (int) $role->members()->max('position');
                foreach ($entry['add'] as $index => $person) {
                    if (isset($add[$entry['role_id'].':'.$index])) {
                        $role->members()->create([...$person, 'position' => ++$position]);
                        $added++;
                    }
                }
            }
        });

        return redirect()->route('wie-is-wie')->with('status', "{$added} personen toegevoegd, {$removed} verwijderd.");
    }
}

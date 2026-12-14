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
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * "Bijwerken vanuit Groepsadmin" on /wie-is-wie: a fresh Keycloak round trip gives the admin's
 * token, which is used at once to read the gouw and district staff and never stored. The
 * proposal (names and ids only) is shown at once and travels in the form, sealed (encrypted
 * and signed) for this admin and for a limited time: nothing waits in the session.
 */
/**
 * @phpstan-import-type Proposal from RoleSyncProposal
 */
class RoleSyncController extends Controller
{
    /** Session key of the round trip in progress; holds the member name that started it. */
    public const FLAG = 'wie_is_wie_sync';

    public const FAILED = 'Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.';

    public const NO_PROPOSAL = 'Er is geen voorstel meer; klik opnieuw op Bijwerken vanuit Groepsadmin.';

    /** How long a shown proposal can still be applied. */
    public const MAX_AGE_MINUTES = 30;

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
    public function callback(Request $request, SocialiteUser $member, string $startedBy, StaffDirectory $directory): RedirectResponse|Response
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
        $proposal = RoleSyncProposal::build($roles, $staff, $groups);

        $changes = false;
        foreach ($proposal['entries'] as $entry) {
            $changes = $changes || $entry['add'] !== [] || $entry['remove'] !== [];
        }

        // Shown straight away, on the callback's URL: the page moves its address to the
        // review route, so a reload ends on wie-is-wie instead of a spent Keycloak code.
        return response()
            ->view('wie-is-wie.sync', ['proposal' => $proposal, 'changes' => $changes, 'sealed' => self::seal($proposal)])
            ->header('Cache-Control', 'no-store');
    }

    /** What a reload of the proposal page lands on: the proposal lived only in that page. */
    public function review(Request $request): RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
    }

    /**
     * Applies the ticked items, but only those that are in the sealed proposal: the form only
     * says which. Someone moved or a function unlinked since the fetch is left alone, and
     * someone already on the entry (a second submit, or added by hand) is not added again.
     */
    public function apply(Request $request): RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        $proposal = self::unseal($request->input('proposal'));
        if ($proposal === null) {
            return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
        }

        $ticked = fn (string $field) => array_map('strval', array_filter((array) $request->input($field, []), fn ($value) => is_string($value) || is_int($value)));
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
                    $member = in_array((string) $person['id'], $remove, true) ? RoleMember::find($person['id']) : null;
                    if ($member && $member->role_id === $role->id) {
                        $member->delete(); // through the model, so the photo goes too
                        $removed++;
                    }
                }

                $present = $role->members()->get()->mapWithKeys(fn (RoleMember $member) => [RoleSyncProposal::key($member->first_name, $member->last_name) => true]);
                $position = (int) $role->members()->max('position');
                foreach ($entry['add'] as $index => $person) {
                    if (in_array($entry['role_id'].':'.$index, $add, true) && ! $present->has(RoleSyncProposal::key($person['first_name'], $person['last_name']))) {
                        $role->members()->create([...$person, 'position' => ++$position]);
                        $added++;
                    }
                }
            }
        });

        return redirect()->route('wie-is-wie')->with('status', "{$added} personen toegevoegd, {$removed} verwijderd.");
    }

    /**
     * @param  Proposal  $proposal
     */
    private static function seal(array $proposal): string
    {
        return Crypt::encryptString((string) json_encode([
            'proposal' => $proposal,
            'user' => Auth::id(),
            'issued_at' => now()->timestamp,
        ]));
    }

    /**
     * The proposal sealed for this admin, or null when it is missing, tampered with, someone
     * else's or too old.
     *
     * @return Proposal|null
     */
    private static function unseal(mixed $sealed): ?array
    {
        if (! is_string($sealed)) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($sealed), true);
        } catch (DecryptException) {
            return null;
        }

        if (! is_array($data) || ! is_array($data['proposal'] ?? null) || ($data['user'] ?? null) !== Auth::id()
            || ! is_int($data['issued_at'] ?? null) || now()->timestamp - $data['issued_at'] > self::MAX_AGE_MINUTES * 60) {
            return null;
        }

        return $data['proposal'];
    }
}

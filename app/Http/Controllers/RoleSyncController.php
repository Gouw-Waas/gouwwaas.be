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
use Illuminate\Contracts\View\View;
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
 * token. The callback parks it in the (encrypted) session and opens the proposal page at once,
 * which shows a spinner while it asks for the fetch; the fetch takes the token out again, so
 * it lives there for seconds only. The proposal (names and ids only) travels in the form,
 * sealed (encrypted and signed) for this admin and for a limited time.
 */
/**
 * @phpstan-import-type Proposal from RoleSyncProposal
 */
class RoleSyncController extends Controller
{
    /** Session key of the round trip in progress; holds the member name that started it. */
    public const FLAG = 'wie_is_wie_sync';

    public const FAILED = 'Bijwerken vanuit de Groepsadmin is niet gelukt. Probeer het opnieuw.';

    /** Session key of the token between the callback and the fetch. */
    private const TOKEN = 'wie_is_wie_sync_token';

    /** How long the parked token may wait for the fetch. */
    private const TOKEN_MAX_AGE_SECONDS = 120;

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
     * Called by the scouts login callback when it finds the flag (already pulled): parks the
     * token for the fetch and opens the proposal page, which shows a spinner meanwhile.
     */
    public function callback(Request $request, SocialiteUser $member, string $startedBy): RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        if ($member->getName() !== $startedBy || MemberSession::name($request->session()) !== $startedBy) {
            return redirect()->route('wie-is-wie')->with('status', 'Je kwam terug als een ander Groepsadmin-account; er is niets bijgewerkt.');
        }

        $request->session()->put(self::TOKEN, ['token' => $member->token, 'at' => now()->timestamp]);

        return redirect()->route('wie-is-wie.sync.review');
    }

    /**
     * The proposal page while it loads: a spinner, and a form that asks for the fetch at once
     * (submitted by its script; without JavaScript, by its button). Without a parked token
     * (a reload, or a page from the history) there is nothing to fetch.
     */
    public function review(Request $request): View|RedirectResponse
    {
        abort_unless(self::allowed($request), 403);

        if (! $request->session()->has(self::TOKEN)) {
            return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
        }

        return view('wie-is-wie.sync-loading');
    }

    /**
     * Reads the gouw and district staff with the parked token (used once) and shows the proposal.
     */
    public function fetch(Request $request, StaffDirectory $directory): RedirectResponse|Response
    {
        abort_unless(self::allowed($request), 403);

        $parked = $request->session()->pull(self::TOKEN);
        if (! is_array($parked) || ! is_string($parked['token'] ?? null) || ! is_int($parked['at'] ?? null)
            || now()->timestamp - $parked['at'] > self::TOKEN_MAX_AGE_SECONDS) {
            return redirect()->route('wie-is-wie')->with('status', self::NO_PROPOSAL);
        }

        $groups = [Organisation::current()->code, ...District::ordered()->pluck('code')->all()];

        try {
            $staff = $directory->staff($parked['token'], $groups);
        } catch (MemberDirectoryUnavailable) {
            return redirect()->route('wie-is-wie')->with('status', 'Groepsadmin kon niet gelezen worden, probeer opnieuw.');
        }

        $roles = Role::with(['members', 'user.functionLinks'])->orderBy('position')->orderBy('id')->get();
        $proposal = RoleSyncProposal::build($roles, $staff, $groups);

        $changes = false;
        foreach ($proposal['entries'] as $entry) {
            $changes = $changes || $entry['add'] !== [] || $entry['remove'] !== [];
        }

        // The answer to a POST: the page moves its address to the review route, so a reload
        // ends on wie-is-wie instead of asking to send the form again.
        return response()
            ->view('wie-is-wie.sync', ['proposal' => $proposal, 'changes' => $changes, 'sealed' => self::seal($proposal)])
            ->header('Cache-Control', 'no-store');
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

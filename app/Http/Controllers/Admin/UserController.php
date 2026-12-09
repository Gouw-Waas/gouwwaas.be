<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountFunction;
use App\Models\User;
use App\Support\GroupCodes;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Organisatie → Gebruikers & teams. An account logs in either with a password (a gebruiker,
 * never admin) or through the Groepsadmin (a team: one group and its function names).
 * Switching between the two drops the old way in.
 */
class UserController extends Controller
{
    private const LOGIN_PASSWORD = 'password';

    private const LOGIN_GROEPSADMIN = 'groepsadmin';

    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        return view('organisatie.gebruikers.index', [
            // Fallback admins are managed on the server only, so they are not listed here.
            'users' => User::with('functionLinks')
                ->whereIn('kind', [User::KIND_USER, User::KIND_TEAM])
                ->orderBy('name')
                ->get(),
            'groupCodes' => GroupCodes::all(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('organisatie.gebruikers.form', ['user' => new User(['kind' => User::KIND_USER]), 'groupCodes' => GroupCodes::all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate($this->rules(), $this->messages());
        $asTeam = $validated['login'] === self::LOGIN_GROEPSADMIN;
        $links = $this->functionLinks((string) $request->input('functions'));

        $user = DB::transaction(function () use ($request, $validated, $asTeam, $links) {
            $user = new User([...Arr::only($validated, ['name', 'email']), 'password' => Str::random(64)]);

            if ($asTeam) {
                $user->group_number = strtoupper($validated['group_number']);
                $user->forceFill(['kind' => User::KIND_TEAM, 'is_admin' => $this->wantsAdmin($request)])->save();
                $user->functionLinks()->createMany($links);
            } else {
                $user->forceFill(['kind' => User::KIND_USER, 'is_admin' => false])->save();
            }

            return $user;
        });

        if (! $asTeam) {
            $user->sendPasswordInvitation();

            return redirect()->route('gebruikers.index')
                ->with('status', "{$user->name} is aangemaakt en kreeg een e-mail om een wachtwoord in te stellen.");
        }

        return redirect()->route('gebruikers.index')->with('status', "{$user->name} is aangemaakt.");
    }

    public function edit(User $gebruiker): View
    {
        Gate::authorize('update', $gebruiker);

        return view('organisatie.gebruikers.form', ['user' => $gebruiker->load('functionLinks'), 'groupCodes' => GroupCodes::all()]);
    }

    public function update(Request $request, User $gebruiker): RedirectResponse
    {
        Gate::authorize('update', $gebruiker);

        $validated = $request->validate($this->rules($gebruiker), $this->messages());
        $wasTeam = $gebruiker->isTeam();
        $toTeam = $validated['login'] === self::LOGIN_GROEPSADMIN;
        $links = $this->functionLinks((string) $request->input('functions'));

        DB::transaction(function () use ($request, $gebruiker, $validated, $wasTeam, $toTeam, $links) {
            $gebruiker->fill(Arr::only($validated, ['name', 'email']));

            if ($toTeam) {
                $gebruiker->group_number = strtoupper($validated['group_number']);
                $gebruiker->forceFill(['kind' => User::KIND_TEAM]);
                if ($request->user()->can('markAdmin', User::class)) {
                    $gebruiker->forceFill(['is_admin' => $request->boolean('is_admin')]);
                }
                $gebruiker->save();

                $gebruiker->functionLinks()->delete();
                $gebruiker->functionLinks()->createMany($links);
            } else {
                // A password account is never an admin: switching back clears the mark.
                $gebruiker->group_number = null;
                $gebruiker->forceFill(['kind' => User::KIND_USER, 'is_admin' => false])->save();
                $gebruiker->functionLinks()->delete();
            }

            if ($wasTeam !== $toTeam) {
                $gebruiker->dropPassword();
            }
        });

        if ($wasTeam && ! $toTeam) {
            $gebruiker->sendPasswordInvitation();

            return redirect()->route('gebruikers.index')
                ->with('status', "{$gebruiker->name} logt nu in met een wachtwoord en kreeg een e-mail om er een in te stellen.");
        }

        if (! $wasTeam && $toTeam) {
            return redirect()->route('gebruikers.index')
                ->with('status', "{$gebruiker->name} logt nu in via de Groepsadmin; het wachtwoord werkt niet meer.");
        }

        return redirect()->route('gebruikers.index')->with('status', "{$gebruiker->name} is bijgewerkt.");
    }

    public function destroy(Request $request, User $gebruiker): RedirectResponse
    {
        if ($gebruiker->is($request->user())) {
            return back()->withErrors(['user' => 'Je kan je eigen account niet verwijderen.']);
        }

        Gate::authorize('delete', $gebruiker);

        $gebruiker->endSessions();
        $gebruiker->delete();

        return redirect()->route('gebruikers.index')->with('status', "{$gebruiker->name} is verwijderd.");
    }

    /**
     * "Wachtwoord resetten" for a gebruiker: the current password stops working at once, the
     * account is logged out everywhere and gets an e-mail to choose a new one.
     */
    public function resetPassword(User $gebruiker): RedirectResponse
    {
        Gate::authorize('resetPassword', $gebruiker);

        $gebruiker->dropPassword();
        $gebruiker->sendPasswordResetNotification(Password::broker()->createToken($gebruiker));

        return back()->with('status', "Het wachtwoord van {$gebruiker->name} is ongeldig gemaakt en er is een e-mail gestuurd naar {$gebruiker->email} om een nieuw wachtwoord te kiezen.");
    }

    private function wantsAdmin(Request $request): bool
    {
        return $request->user()->can('markAdmin', User::class) && $request->boolean('is_admin');
    }

    /**
     * Parse the function names (separated by commas or new lines; the form's chip input sends
     * one per line) into links, tidied, keeping the first spelling of names that differ only in
     * case or spacing; null when a name is too long.
     *
     * @return list<array{function_name: string}>|null
     */
    private function functionLinks(string $text): ?array
    {
        $links = [];

        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $name) {
            $name = AccountFunction::tidy($name);
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > 100) {
                return null;
            }
            $links[AccountFunction::matchKey($name)] ??= ['function_name' => $name];
        }

        return array_values($links);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user)],
            'login' => ['required', Rule::in([self::LOGIN_PASSWORD, self::LOGIN_GROEPSADMIN])],
            'group_number' => ['exclude_unless:login,'.self::LOGIN_GROEPSADMIN, 'required', 'string', 'regex:/^[A-Za-z0-9]{6}$/'],
            'functions' => ['bail', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->functionLinks($value) === null) {
                    $fail('Een functienaam is hoogstens 100 tekens lang, bv. Groepsleiding.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'login.required' => 'Kies hoe dit account inlogt.',
            'login.in' => 'Kies hoe dit account inlogt.',
            'group_number.required' => 'Vul het groepsnummer van dit team in.',
            'group_number.regex' => 'Een groepsnummer bestaat uit 6 letters en cijfers, bv. O3100D.',
        ];
    }
}

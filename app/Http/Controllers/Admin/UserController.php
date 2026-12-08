<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        return view('organisatie.gebruikers.index', [
            // Fallback admins are managed on the server only, so they are not listed here.
            'users' => User::with('functionLinks')->where('kind', User::KIND_TEAM)->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('organisatie.gebruikers.form', ['user' => new User]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate($this->rules(), $this->messages());
        $links = $this->functionLinks((string) $request->input('functions'));

        $user = DB::transaction(function () use ($request, $validated, $links) {
            $user = User::create([...$this->accountFields($validated), 'password' => Str::random(64)]);
            $user->forceFill(['kind' => User::KIND_TEAM, 'is_admin' => $this->wantsAdmin($request)])->save();
            $user->functionLinks()->createMany($links);

            return $user;
        });

        return redirect()->route('gebruikers.index')->with('status', "{$user->name} is aangemaakt.");
    }

    public function edit(User $gebruiker): View
    {
        Gate::authorize('update', $gebruiker);

        return view('organisatie.gebruikers.form', ['user' => $gebruiker->load('functionLinks')]);
    }

    public function update(Request $request, User $gebruiker): RedirectResponse
    {
        Gate::authorize('update', $gebruiker);

        $validated = $request->validate($this->rules($gebruiker), $this->messages());
        $links = $this->functionLinks((string) $request->input('functions'));

        DB::transaction(function () use ($request, $gebruiker, $validated, $links) {
            $gebruiker->update($this->accountFields($validated));
            if ($request->user()->can('markAdmin', User::class)) {
                $gebruiker->forceFill(['is_admin' => $request->boolean('is_admin')])->save();
            }
            $gebruiker->functionLinks()->delete();
            $gebruiker->functionLinks()->createMany($links);
        });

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

    private function wantsAdmin(Request $request): bool
    {
        return $request->user()->can('markAdmin', User::class) && $request->boolean('is_admin');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function accountFields(array $validated): array
    {
        return [
            ...Arr::only($validated, ['name', 'email']),
            'group_number' => strtoupper($validated['group_number']),
        ];
    }

    /**
     * Parse the function codes (separated by spaces, commas or new lines; the form's chip input
     * sends one per line) into unique links, in capitals; null when a code is too long.
     *
     * @return list<array{function_code: string}>|null
     */
    private function functionLinks(string $text): ?array
    {
        $links = [];

        foreach (preg_split('/[\s,]+/', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $code) {
            if (mb_strlen($code) > 100) {
                return null;
            }
            $code = strtoupper($code);
            $links[$code] = ['function_code' => $code];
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
            'group_number' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6}$/'],
            'functions' => ['bail', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->functionLinks($value) === null) {
                    $fail('Een functiecode is een korte code zonder spaties, bv. GRL.');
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
            'group_number.required' => 'Vul het groepsnummer van dit team in.',
            'group_number.regex' => 'Een groepsnummer bestaat uit 6 letters en cijfers, bv. O3100D.',
        ];
    }
}

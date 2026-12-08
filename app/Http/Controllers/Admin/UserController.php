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
            'users' => User::with('functionLinks')->orderBy('name')->get(),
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

        $validated = $request->validate($this->rules());
        $links = $this->functionLinks((string) $request->input('functions'));

        $user = DB::transaction(function () use ($request, $validated, $links) {
            $user = User::create([...Arr::only($validated, ['name', 'email']), 'password' => Str::random(64)]);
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

        $validated = $request->validate($this->rules($gebruiker));
        $links = $this->functionLinks((string) $request->input('functions'));

        DB::transaction(function () use ($request, $gebruiker, $validated, $links) {
            $gebruiker->update(Arr::only($validated, ['name', 'email']));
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
     * Parse the textarea (one "GROUPNUMBER functiecode" per line) into unique links, group and
     * code in capitals;
     * null when a line is not of that form.
     *
     * @return list<array{group_number: string, function_code: string}>|null
     */
    private function functionLinks(string $text): ?array
    {
        $links = [];

        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (! preg_match('/^([A-Za-z0-9]{6})\s+(\S{1,100})$/', $line, $match)) {
                return null;
            }
            $group = strtoupper($match[1]);
            $code = strtoupper($match[2]);
            $links["{$group} {$code}"] = ['group_number' => $group, 'function_code' => $code];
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
            'functions' => ['bail', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->functionLinks($value) === null) {
                    $fail('Elke regel is een groepsnummer en een functiecode, bv. O3000P GRL.');
                }
            }],
        ];
    }
}

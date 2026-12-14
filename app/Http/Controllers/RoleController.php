<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\ScoutGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Wie is wie": everyone can view it; admins, the linked account and the district's team
 * edit a function and its people (RolePolicy).
 */
class RoleController extends Controller
{
    public function index(): View
    {
        $load = fn () => Role::with('members')->orderBy('position')->orderBy('id')->get();
        $roles = $load();

        if (Role::syncFixed($roles)) {
            $roles = $load();
        }

        // Functions without people are listed together at the bottom, under "Openstaande functies".
        [$filled, $vacant] = $roles->filter->isListed()->partition(fn (Role $role) => $role->members->isNotEmpty());
        $filled = $filled->groupBy('category');
        $categoryOrder = array_flip([Role::BUREAU, Role::ADJUNCT, Role::DISTRICT]);

        return view('wie-is-wie.index', [
            'bureau' => $filled->get(Role::BUREAU, collect()),
            'adjuncten' => $filled->get(Role::ADJUNCT, collect()),
            'districtRoles' => $filled->get(Role::DISTRICT, collect()),
            'vacant' => $vacant->sortBy(fn (Role $role) => [$categoryOrder[$role->category], $role->position, $role->id])->values(),
            'canSync' => RoleSyncController::allowed(request()),
            'districts' => ScoutGroup::districts(),
            'groupCounts' => ScoutGroup::query()->selectRaw('district, count(*) as total')->groupBy('district')->pluck('total', 'district'),
        ]);
    }

    public function create(): View
    {
        return view('wie-is-wie.form', ['role' => new Role(['category' => Role::ADJUNCT])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = new Role(['category' => Role::ADJUNCT]);
        [$attributes, $members, $photos] = $this->validated($request, $role);

        $role = DB::transaction(function () use ($attributes, $members, $photos) {
            $role = new Role(Arr::except($attributes, 'user_id') + [
                'category' => Role::ADJUNCT,
                'position' => (int) Role::where('category', Role::ADJUNCT)->max('position') + 1,
            ]);
            $role->forceFill(Arr::only($attributes, 'user_id'))->save();
            $role->syncMembers($members, $photos);

            return $role;
        });

        return $this->backToPage($role, "\"{$role->title}\" is toegevoegd.");
    }

    public function edit(Role $role): View
    {
        Gate::authorize('update', $role);

        return view('wie-is-wie.form', ['role' => $role->load('members')]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        Gate::authorize('update', $role);

        [$attributes, $members, $photos] = $this->validated($request, $role);

        DB::transaction(function () use ($role, $attributes, $members, $photos) {
            $role->forceFill(Arr::only($attributes, 'user_id'))->update(Arr::except($attributes, 'user_id'));
            $role->syncMembers($members, $photos);
        });

        return $this->backToPage($role, "\"{$role->title}\" is bijgewerkt.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_unless($role->isAdjunct(), 403, 'Alleen adjuncten kunnen verwijderd worden.');

        DB::transaction(fn () => $role->delete());

        return redirect()->route('wie-is-wie')->with('status', "\"{$role->title}\" is verwijderd.");
    }

    private function backToPage(Role $role, string $status): RedirectResponse
    {
        return redirect()->to(route('wie-is-wie').'#functie-'.$role->id)->with('status', $status);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int|string, array<string, mixed>>, 2: array<int|string, UploadedFile>}
     */
    private function validated(Request $request, Role $role): array
    {
        // "@gouw.waas" or "gouw.waas" is fine too.
        $instagram = trim((string) $request->input('instagram'));
        if ($instagram !== '' && preg_match('/^@?([A-Za-z0-9._]+)$/', $instagram, $matches)) {
            $request->merge(['instagram' => "https://www.instagram.com/{$matches[1]}/"]);
        }

        $validated = $request->validate([
            'title' => $role->isAdjunct() ? ['required', 'string', 'max:255'] : ['prohibited'],
            // The linked account: admins only. Others may not even send the field.
            'user_id' => Gate::allows('link', Role::class)
                ? ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('kind', Role::LINKABLE_KINDS)]
                : ['missing'],
            'description' => ['nullable', 'string', 'max:5000'],
            'email' => ['nullable', 'email', 'max:255'],
            'instagram' => ['nullable', 'url:http,https', 'max:255'],
            'facebook' => ['nullable', 'url:http,https', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'members' => ['nullable', 'array', 'max:30'],
            'members.*.id' => ['nullable', 'integer'],
            'members.*.first_name' => ['required', 'string', 'max:100'],
            'members.*.last_name' => ['required', 'string', 'max:100'],
            'members.*.totem' => ['nullable', 'string', 'max:100'],
            'members.*.title' => ['nullable', 'string', 'max:255'],
            'members.*.photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'members.*.remove_photo' => ['nullable', 'boolean'],
        ], [
            'members.*.first_name.required' => 'Vul een voornaam in.',
            'members.*.last_name.required' => 'Vul een achternaam in.',
            'members.*.photo.image' => 'Kies een foto (jpg, png of webp).',
            'members.*.photo.mimes' => 'Kies een foto (jpg, png of webp).',
            'members.*.photo.max' => 'De foto mag maximaal 5 MB groot zijn.',
            'members.*.photo.uploaded' => 'De foto kon niet worden opgeladen. Probeer een kleinere foto.',
            'instagram.url' => 'Vul een Instagram-link of -gebruikersnaam in.',
            'user_id.exists' => 'Kies een team of gebruiker.',
            'user_id.missing' => 'Alleen beheerders kiezen wie deze functie mag bewerken.',
        ], [
            'title' => 'naam van de functie',
            'description' => 'beschrijving',
            'email' => 'e-mailadres',
            'facebook' => 'Facebook-link',
            'website' => 'website',
        ]);

        $attributes = array_map(
            fn ($value) => filled($value) ? trim($value) : null,
            Arr::only($validated, ['description', 'email', 'instagram', 'facebook', 'website']),
        );

        if ($role->isAdjunct()) {
            $attributes['title'] = trim($validated['title']);
        }

        if (array_key_exists('user_id', $validated)) {
            $attributes['user_id'] = $validated['user_id'] === null ? null : (int) $validated['user_id'];
        }

        $members = $validated['members'] ?? [];
        $photos = [];
        foreach (array_keys($members) as $key) {
            if ($photo = $request->file("members.{$key}.photo")) {
                $photos[$key] = $photo;
            }
        }

        return [$attributes, $members, $photos];
    }
}

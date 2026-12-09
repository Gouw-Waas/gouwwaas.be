<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Organisation;
use App\Models\ScoutGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Admins, and whoever looks after a district for its own groups (ScoutGroupPolicy), add, edit
 * and remove the scouting groups shown on /districten.
 */
class ScoutGroupController extends Controller
{
    public function create(Request $request): View
    {
        Gate::authorize('create', ScoutGroup::class);

        $allowed = $this->allowedDistricts($request);
        $district = $request->query('district');
        if (! in_array($district, $allowed, true)) {
            $district = count($allowed) === 1 ? $allowed[0] : null;
        }

        return view('districten.form', [
            'group' => new ScoutGroup(['district' => $district, 'type' => 'gemengd']),
            'districtOptions' => $this->districtOptions($allowed),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', ScoutGroup::class);

        $group = new ScoutGroup($this->validated($request));
        $group->updateLogo($request->file('logo'));
        $group->save();

        return $this->backToMap($group, "\"{$group->name}\" is toegevoegd.");
    }

    public function edit(Request $request, ScoutGroup $scoutGroup): View
    {
        Gate::authorize('update', $scoutGroup);

        return view('districten.form', [
            'group' => $scoutGroup,
            'districtOptions' => $this->districtOptions($this->allowedDistricts($request, $scoutGroup)),
        ]);
    }

    public function update(Request $request, ScoutGroup $scoutGroup): RedirectResponse
    {
        Gate::authorize('update', $scoutGroup);

        $scoutGroup->fill($this->validated($request, $scoutGroup));
        $scoutGroup->updateLogo($request->file('logo'), $request->boolean('remove_logo'));
        $scoutGroup->save();

        return $this->backToMap($scoutGroup, "\"{$scoutGroup->name}\" is bijgewerkt.");
    }

    public function destroy(ScoutGroup $scoutGroup): RedirectResponse
    {
        Gate::authorize('delete', $scoutGroup);

        $scoutGroup->delete();

        return redirect()->route('districten')->with('status', "\"{$scoutGroup->name}\" is verwijderd.");
    }

    /**
     * The districts a group may be put in: every district for admins; otherwise the districts
     * the account looks after, and for an existing group only its own district (moving a group
     * is for admins).
     *
     * @return list<string>
     */
    private function allowedDistricts(Request $request, ?ScoutGroup $group = null): array
    {
        $user = $request->user();

        if ($user->is_admin) {
            return array_keys(ScoutGroup::districts());
        }

        return $group ? [(string) $group->district] : $user->districtKeys();
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, array{name: string, color: string, code: string}>
     */
    private function districtOptions(array $keys): array
    {
        return array_intersect_key(ScoutGroup::districts(), array_flip($keys));
    }

    private function backToMap(ScoutGroup $group, string $status): RedirectResponse
    {
        return redirect()->to(route('districten').'#'.$group->anchor())->with('status', $status);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ScoutGroup $group = null): array
    {
        $request->merge([
            'number' => strtoupper(trim((string) $request->input('number'))),
            'postal_code' => trim((string) $request->input('postal_code')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // Not a district's or the organisation's code: a team's group number must point at one group.
            'number' => ['required', 'regex:/^[A-Z]\d{4}[A-Z]$/', Rule::unique('scout_groups', 'number')->ignore($group), Rule::notIn([...District::pluck('code')->map(fn ($code) => strtoupper($code))->all(), strtoupper(Organisation::current()->code)])],
            'type' => ['required', Rule::in(array_keys(ScoutGroup::TYPES))],
            'akabe' => ['nullable', Rule::in(array_keys(ScoutGroup::AKABE))],
            'akabe_note' => ['nullable', 'string', 'max:255'],
            'district' => ['required', Rule::in($this->allowedDistricts($request, $group))],
            'street' => ['required', 'string', 'max:255'],
            'postal_code' => ['required', 'regex:/^\d{4}$/'],
            'city' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:49.4,51.6'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:2.5,6.5'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            // No SVG: an uploaded SVG can contain scripts.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'logo.image' => 'Kies een afbeelding (jpg, png of webp).',
            'logo.mimes' => 'Kies een afbeelding (jpg, png of webp).',
            'logo.max' => 'Het logo mag maximaal 2 MB groot zijn.',
            'number.regex' => 'Een groepsnummer ziet eruit als O3101G.',
            'number.not_in' => 'Dit groepsnummer is van een district of de organisatie.',
            'postal_code.regex' => 'Een postcode heeft 4 cijfers.',
            'latitude.between' => 'Deze locatie ligt niet in België.',
            'longitude.between' => 'Deze locatie ligt niet in België.',
        ], [
            'name' => 'naam',
            'number' => 'groepsnummer',
            'street' => 'straat en nummer',
            'postal_code' => 'postcode',
            'city' => 'gemeente',
            'akabe_note' => 'toelichting',
            'latitude' => 'locatie',
            'longitude' => 'locatie',
        ]);

        $validated['website'] = filled($validated['website'] ?? null) ? $validated['website'] : null;
        $validated['akabe'] = filled($validated['akabe'] ?? null) ? $validated['akabe'] : null;
        // A note without Akabe would show nowhere; drop it rather than keep it hidden.
        $validated['akabe_note'] = $validated['akabe'] && filled($validated['akabe_note'] ?? null) ? trim($validated['akabe_note']) : null;

        return Arr::except($validated, ['logo', 'remove_logo']);
    }
}

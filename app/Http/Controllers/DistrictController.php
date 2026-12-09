<?php

namespace App\Http\Controllers;

use App\Models\District;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\ScoutGroup;
use App\Support\DistrictBoundaries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * /districten: the map with the districts and their scouting groups.
 */
class DistrictController extends Controller
{
    public function index(): View
    {
        $groups = ScoutGroup::orderBy('name')->get()->groupBy('district');

        // The districtsploeg of each district, as on /wie-is-wie.
        $teams = Role::where('category', Role::DISTRICT)->with('members')->get()->keyBy('key');
        $records = District::all()->keyBy('key');

        $districts = collect(ScoutGroup::districts())->map(fn (array $district, string $key) => $district + [
            'key' => $key,
            'groups' => $groups->get($key, collect()),
            'team' => $teams->get($key),
            'logo' => $records->get($key)?->logoUrl(),
        ]);

        // What the map script needs; the sidebar panels themselves are rendered in the view.
        $boundaries = DistrictBoundaries::all();
        $mapData = [
            'districts' => $districts->map(fn (array $d) => [
                'key' => $d['key'],
                'name' => $d['name'],
                'color' => $d['color'],
                'boundary' => $boundaries[$d['key']] ?? null,
            ])->values(),
            'groups' => $districts->flatMap(fn (array $d) => $d['groups'])
                ->filter->hasLocation()
                ->map(fn (ScoutGroup $group) => [
                    'id' => $group->anchor(),
                    'name' => $group->name,
                    'district' => $group->district,
                    'lat' => $group->latitude,
                    'lng' => $group->longitude,
                    'akabe' => $group->hasAkabe() ? $group->akabe : null,
                ])->values(),
        ];

        return view('districten.index', [
            'districts' => $districts,
            'akabeGroups' => $districts->flatMap(fn (array $d) => $d['groups'])->filter->hasAkabe()->sortBy('name')->values(),
            'groupCount' => $groups->flatten()->count(),
            'mapData' => $mapData,
        ]);
    }

    /**
     * Admins: the district's name, colour on the map, Groepsadmin code and logo.
     */
    public function edit(string $district): View
    {
        return view('districten.district-form', ['district' => District::forKey($district)]);
    }

    public function update(Request $request, string $district): RedirectResponse
    {
        $district = District::forKey($district);

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // One code per group: not another district's, not the organisation's.
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]{6}$/', Rule::unique('districts', 'code')->ignore($district->id), Rule::notIn([Organisation::current()->code])],
            // No SVG: an uploaded SVG can contain scripts.
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Vul de naam van het district in.',
            'color.required' => 'Kies een kleur.',
            'color.regex' => 'Kies een kleur.',
            'code.required' => 'Vul het groepsnummer van het district in.',
            'code.regex' => 'Een groepsnummer bestaat uit 6 letters en cijfers, bv. O3100D.',
            'code.unique' => 'Dit groepsnummer is al in gebruik.',
            'code.not_in' => 'Dit groepsnummer is al in gebruik door de organisatie.',
            'logo.image' => 'Kies een afbeelding (jpg, png of webp).',
            'logo.mimes' => 'Kies een afbeelding (jpg, png of webp).',
            'logo.max' => 'Het logo mag maximaal 2 MB groot zijn.',
        ]);

        $district->fill([
            'name' => $validated['name'],
            'color' => strtolower($validated['color']),
            'code' => $validated['code'],
        ]);
        $district->updateLogo($request->file('logo'), $request->boolean('remove_logo'));
        $district->save();

        return redirect()->to(route('districten').'#district-'.$district->key)
            ->with('status', "District {$district->name()} is bijgewerkt.");
    }
}

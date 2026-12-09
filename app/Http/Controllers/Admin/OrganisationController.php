<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Organisation;
use App\Support\OrganisationLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Organisatie → Gegevens: the organisation's name, Groepsadmin code, address, e-mail and logo.
 */
class OrganisationController extends Controller
{
    public function edit(): View
    {
        return view('organisatie.gegevens', [
            'organisation' => Organisation::current(),
            'logo' => OrganisationLogo::dataUri(),
            'logoUploaded' => OrganisationLogo::isUploaded(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $logoMessage = 'Laad een PNG-afbeelding op van maximaal 2 MB.';
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // A district can't have the same code: a team's code must point at one group.
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]{6}$/', Rule::notIn(District::pluck('code')->all())],
            'building' => ['nullable', 'string', 'max:255'],
            'street' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png', 'max:2048'],
            'remove_logo' => ['boolean'],
        ], [
            'code.required' => 'Vul het groepsnummer van de organisatie in.',
            'code.regex' => 'Een groepsnummer bestaat uit 6 letters en cijfers, bv. O3000P.',
            'code.not_in' => 'Dit groepsnummer is al in gebruik door een district.',
            'logo.image' => $logoMessage, 'logo.mimes' => $logoMessage, 'logo.max' => $logoMessage,
        ]);

        $organisation = Organisation::current();
        $organisation->fill($validated)->save();

        if ($request->hasFile('logo')) {
            OrganisationLogo::store($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            OrganisationLogo::delete();
        }

        return redirect()->route('organisatie.edit')->with('status', 'De gegevens van de organisatie zijn opgeslagen.');
    }
}

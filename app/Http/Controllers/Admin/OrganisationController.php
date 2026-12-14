<?php

namespace App\Http\Controllers\Admin;

use App\Certificates\CertificateRenderer;
use App\Certificates\Stamp;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Support\OrganisationLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Organisatie → Gegevens: the organisation's name, Groepsadmin code, address, e-mail, and the
 * logo and stamp on the participation certificates.
 */
class OrganisationController extends Controller
{
    public function edit(CertificateRenderer $renderer): View
    {
        return view('organisatie.gegevens', [
            'organisation' => Organisation::current(),
            'logo' => OrganisationLogo::dataUri(),
            'logoUploaded' => OrganisationLogo::isUploaded(),
            'stamp' => Stamp::dataUri(),
            'problems' => $renderer->problems(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $imageMessage = 'Laad een PNG-afbeelding op van maximaal 2 MB.';
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            // Teams belong to the organisation by this code: it only changes through a migration.
            'code' => ['prohibited'],
            'building' => ['nullable', 'string', 'max:255'],
            'street' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:png', 'max:2048'],
            'remove_logo' => ['boolean'],
            'stamp' => ['nullable', 'image', 'mimes:png', 'max:2048'],
        ], [
            'code.prohibited' => 'Het groepsnummer van de organisatie kan niet gewijzigd worden.',
            'logo.image' => $imageMessage, 'logo.mimes' => $imageMessage, 'logo.max' => $imageMessage,
            'stamp.image' => $imageMessage, 'stamp.mimes' => $imageMessage, 'stamp.max' => $imageMessage,
        ]);

        $organisation = Organisation::current();
        $organisation->fill($validated)->save();

        if ($request->hasFile('logo')) {
            OrganisationLogo::store($request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            OrganisationLogo::delete();
        }

        if ($request->hasFile('stamp')) {
            Stamp::store($request->file('stamp'));
        }

        return redirect()->route('organisatie.edit')->with('status', 'De gegevens van de organisatie zijn opgeslagen.');
    }
}

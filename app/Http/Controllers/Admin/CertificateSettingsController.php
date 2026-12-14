<?php

namespace App\Http\Controllers\Admin;

use App\Certificates\CertificateRenderer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * A sample participation certificate, linked from Organisatie → Gegevens (where the logo and
 * stamp are managed).
 */
class CertificateSettingsController extends Controller
{
    public function preview(CertificateRenderer $renderer): Response|RedirectResponse
    {
        if ($problem = $renderer->problems()[0] ?? null) {
            return back()->withErrors(['certificate' => $problem]);
        }

        return response($renderer->samplePdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="attest-voorbeeld.pdf"',
        ]);
    }
}

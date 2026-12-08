<?php

namespace App\Certificates;

use App\Models\Activity;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\ScoutGroup;
use App\Support\OrganisationLogo;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Participation certificates as PDF, in the format of a "Bewijs van deelname aan vorming in het
 * jeugdwerk": issued by Scouts en Gidsen Vlaanderen (config('gouw.certificate')), with the
 * activity's responsible group and training lead, a unique ID (CertificateId), the stamp (see
 * Stamp) and room for the participant's signature.
 */
class CertificateRenderer
{
    /**
     * @throws CertificateUnavailable when this activity can't have certificates (yet)
     */
    public function ensureAvailable(Activity $activity): void
    {
        if (! $activity->hasCertificates()) {
            throw new CertificateUnavailable('Deze activiteit heeft geen vormingsuren, dus geen attesten.');
        }

        if (! $activity->hasCertificateDetails()) {
            throw new CertificateUnavailable('Kies eerst de verantwoordelijke groep en de vormingsverantwoordelijke bij deze activiteit (Bewerken).');
        }

        if ($problem = $this->problems()[0] ?? null) {
            throw new CertificateUnavailable($problem);
        }
    }

    /**
     * What's missing before any certificate can be made, for every activity.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return Stamp::exists() ? [] : ['Er is nog geen stempel opgeladen. Een beheerder kan dat doen via Organisatie → Attest.'];
    }

    /**
     * A certificate with sample data, for the admin page (nothing is saved).
     */
    public function samplePdf(): string
    {
        return $this->pdf($this->sampleRegistration());
    }

    public function sampleRegistration(): Registration
    {
        $organisation = Organisation::current();
        $activity = new Activity([
            'title' => 'Voorbeeldactiviteit',
            'location' => $organisation->building ?: $organisation->city,
            'starts_at' => now()->startOfDay()->setTime(9, 0),
            'ends_at' => now()->startOfDay()->addDays(2)->setTime(12, 0),
            'training_hours' => 4,
            'training_lead' => 'gouw',
        ]);
        $activity->slug = 'voorbeeld';
        $activity->setRelation('organiserGroup', ScoutGroup::orderBy('name')->first() ?? new ScoutGroup(['name' => 'Voorbeeldgroep', 'number' => 'X0000X']));

        $registration = new Registration(['name' => 'Voornaam Achternaam', 'email' => 'voornaam@example.com', 'amount_cents' => 1500]);
        $registration->setRelation('activity', $activity);

        return $registration;
    }

    public function pdf(Registration $registration): string
    {
        $dompdf = new Dompdf(new Options(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]));
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($this->html($registration));
        $dompdf->render();

        return (string) $dompdf->output();
    }

    public function html(Registration $registration): string
    {
        $activity = $registration->activity;
        $hours = $activity->trainingHoursLabel();

        return view('attesten.attest', [
            'activity' => $activity,
            'registration' => $registration,
            'id' => CertificateId::for($registration),
            'issuer' => config('gouw.certificate'),
            'hours' => $hours.' '.($hours === '1' ? 'uur' : 'uren'),
            'stamp' => Stamp::dataUri(),
            'logo' => OrganisationLogo::dataUri(),
            'dates' => $this->isoDates($activity),
        ])->render();
    }

    public function filename(Registration $registration): string
    {
        return 'attest-'.$registration->activity->slug.'-'.Str::slug($registration->name).'.pdf';
    }

    /**
     * "op 12 december 2026", or "van 12 december 2026 tot 13 december 2026".
     */
    public function dateText(Activity $activity): string
    {
        if (! $activity->ends_at || $activity->ends_at->isSameDay($activity->starts_at)) {
            return 'op '.$this->longDate($activity->starts_at);
        }

        return 'van '.$this->longDate($activity->starts_at).' tot '.$this->longDate($activity->ends_at);
    }

    /**
     * "2026-04-10", or "2026-04-10 tot 2026-04-12".
     */
    private function isoDates(Activity $activity): string
    {
        $starts = $activity->starts_at->toDateString();

        return $activity->ends_at && ! $activity->ends_at->isSameDay($activity->starts_at)
            ? $starts.' tot '.$activity->ends_at->toDateString()
            : $starts;
    }

    private function longDate(Carbon $date): string
    {
        return $date->copy()->locale('nl')->translatedFormat('j F Y');
    }
}

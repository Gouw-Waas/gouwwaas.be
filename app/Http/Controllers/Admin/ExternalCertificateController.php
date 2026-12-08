<?php

namespace App\Http\Controllers\Admin;

use App\Certificates\CertificateRenderer;
use App\Certificates\ParticipantList;
use App\Http\Controllers\Controller;
use App\Mail\CertificateMail;
use App\Models\Activity;
use App\Models\Registration;
use App\Models\ScoutGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Organisatie → Extern attest: participation certificates for an activity a subgroup organised.
 * The activity and its participants only exist for the length of the request: nothing is
 * stored, so there's no history and no protection against sending twice beyond the form.
 */
class ExternalCertificateController extends Controller
{
    /**
     * About 0.3 s per PDF plus SMTP: this keeps one send well within a proxy's 60 s timeout.
     * A timed-out send would leave no way to tell who got their certificate.
     */
    public const MAX_PARTICIPANTS = 100;

    private const ACTIVITY_FIELDS = ['title', 'organiser_group_id', 'training_lead', 'starts_on', 'ends_on', 'training_hours', 'price'];

    public function edit(CertificateRenderer $renderer): View
    {
        return view('organisatie.extern-attest', ['problems' => $renderer->problems(), 'groups' => ScoutGroup::byDistrict()]);
    }

    public function send(Request $request, CertificateRenderer $renderer): RedirectResponse
    {
        $hoursMessage = 'Vul een aantal uren in, bv. 3 of 7,5.';
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'organiser_group_id' => ['nullable', 'integer', Rule::exists('scout_groups', 'id')],
            'training_lead' => ['required', Rule::in(array_keys(Activity::trainingLeads()))],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'training_hours' => ['required', 'regex:/^\d{1,2}([.,][05])?$/', 'not_regex:/^0+([.,]0)?$/'],
            'price' => ['required', 'regex:/^\d{1,4}([.,]\d{1,2})?$/'],
            'participants' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'mimes:csv,txt', 'max:1024'],
        ], [
            'training_hours.regex' => $hoursMessage,
            'training_hours.not_regex' => $hoursMessage,
            'price.regex' => 'Vul een bedrag in euro in, bv. 25 of 12,50 (0 voor gratis).',
            'ends_on.after_or_equal' => 'De einddatum kan niet voor de startdatum liggen.',
        ], [
            'title' => 'titel',
            'organiser_group_id' => 'verantwoordelijke groep',
            'training_lead' => 'vormingsverantwoordelijke',
            'starts_on' => 'startdatum',
            'ends_on' => 'einddatum',
            'training_hours' => 'vormingsuren',
            'price' => 'deelnameprijs',
            'participants' => 'deelnemers',
            'file' => 'bestand',
        ]);

        // Parsed separately, so an error names the line in the file itself. The upload is only
        // read in memory, never stored.
        $typed = ParticipantList::parse($validated['participants'] ?? '');
        $file = ParticipantList::parse($request->hasFile('file') ? (string) $request->file('file')->get() : '');
        $list = $typed->with($file);

        if ($list->invalid) {
            $lines = collect($typed->invalid)->map(fn (array $invalid) => "regel {$invalid['line']}: {$invalid['text']}")
                ->merge(collect($file->invalid)->map(fn (array $invalid) => "bestand, regel {$invalid['line']}: {$invalid['text']}"))
                ->implode('; ');

            return $this->backToForm(['participants' => "Deze regels kloppen niet (naam en e-mailadres per regel): {$lines}."]);
        }

        if (! $list->participants) {
            return $this->backToForm(['participants' => 'Vul minstens één deelnemer in.']);
        }

        if (count($list->participants) > self::MAX_PARTICIPANTS) {
            return $this->backToForm(['participants' => 'Maximaal '.self::MAX_PARTICIPANTS.' deelnemers per keer: verstuur een grotere groep in delen.']);
        }

        if ($problem = $renderer->problems()[0] ?? null) {
            return $this->backToForm(['certificate' => $problem]);
        }

        $startsAt = Carbon::createFromFormat('Y-m-d', $validated['starts_on'])->startOfDay();
        if ($startsAt->isAfter(today())) {
            return $this->backToForm(['certificate' => 'Attesten kun je pas versturen vanaf de start van de activiteit.']);
        }

        $activity = new Activity([
            'title' => $validated['title'],
            'starts_at' => $startsAt,
            'ends_at' => filled($validated['ends_on'] ?? null) ? Carbon::createFromFormat('Y-m-d', $validated['ends_on'])->startOfDay() : null,
            'training_hours' => (float) str_replace(',', '.', $validated['training_hours']),
            'organiser_group_id' => filled($validated['organiser_group_id'] ?? null) ? (int) $validated['organiser_group_id'] : null,
            'training_lead' => $validated['training_lead'],
        ]);
        $activity->slug = Str::slug($activity->title) ?: 'activiteit';
        $priceCents = (int) round((float) str_replace(',', '.', $validated['price']) * 100);

        // Sent straight away (no queue worker in production): give large groups the time they need.
        set_time_limit(max(120, count($list->participants) * 2));

        $sent = 0;
        $failed = [];
        foreach ($list->participants as $participant) {
            $registration = new Registration(['name' => $participant['name'], 'email' => $participant['email'], 'amount_cents' => $priceCents]);
            $registration->setRelation('activity', $activity);

            try {
                Mail::to($participant['email'], $participant['name'])
                    ->send(new CertificateMail($registration, $renderer->pdf($registration), $renderer->filename($registration)));
                $sent++;
            } catch (Throwable $e) {
                // Only the type: the message can contain the address, and we keep nothing about participants.
                Log::warning('Extern attest niet verstuurd.', ['exception' => $e::class]);
                $failed[] = $participant;
            }
        }

        $redirect = redirect()->route('attest.extern')
            ->with('status', $sent === 1 ? '1 attest verstuurd.' : "{$sent} attesten verstuurd.");

        if ($failed) {
            $redirect
                ->withInput($request->only(self::ACTIVITY_FIELDS) + [
                    'participants' => collect($failed)->map(ParticipantList::line(...))->implode("\n"),
                ])
                ->withErrors(['participants' => 'Niet verstuurd naar: '.collect($failed)->pluck('name')->implode(', ')
                    .'. Ze staan nog in de lijst: verstuur opnieuw om enkel hen een attest te sturen.']);
        }

        return $redirect;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function backToForm(array $errors): RedirectResponse
    {
        return redirect()->route('attest.extern')->withErrors($errors)->withInput(request()->except('file'));
    }
}

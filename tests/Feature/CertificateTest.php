<?php

namespace Tests\Feature;

use App\Certificates\CertificateId;
use App\Certificates\CertificateRenderer;
use App\Certificates\Stamp;
use App\Models\Activity;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\SetsUpCertificates;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase, SetsUpCertificates;

    private Activity $activity;

    private Registration $zoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpCertificates();

        $this->activity = Activity::factory()->create([
            'title' => 'Animatorcursus',
            'location' => 'Gouwhuis Karree',
            'starts_at' => Carbon::parse('2026-12-12 09:00'),
            'ends_at' => Carbon::parse('2026-12-13 17:00'),
            'registration_deadline' => Carbon::parse('2026-12-01 00:00'),
            'training_hours' => 7.5,
        ] + $this->certificateDetails());
        $this->zoe = $this->activity->registrations()->create(['name' => 'Zoë Van Kerckhove-Ölçer', 'email' => 'zoe@example.com', 'answers' => []]);
        $this->zoe->forceFill(['present_at' => now()])->save();
    }

    private function renderer(): CertificateRenderer
    {
        return app(CertificateRenderer::class);
    }

    private function url(Registration $registration): string
    {
        return "/activiteiten/{$registration->activity->slug}/inschrijvingen/{$registration->id}/attest.pdf";
    }

    private function text(Registration $registration): string
    {
        return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $this->renderer()->html($registration))));
    }

    public function test_certificate_has_every_row_of_the_jeugdwerk_form(): void
    {
        $text = $this->text($this->zoe);

        $this->assertStringContainsString('Bewijs van deelname aan vorming in het jeugdwerk', $text);
        $this->assertMatchesRegularExpression('/Unieke ID: SG[2-9A-HJ-NP-Z]{6}V/', $text);
        foreach ([
            'Organisatie Scouts en Gidsen Vlaanderen VZW',
            'Adres Wilrijkstraat 45 – 2140 Antwerpen',
            'Naam van vormingsevenement Animatorcursus',
            'Verantwoordelijke organisator Scouts Testdorp',
            'Aantal uren vorming 7,5 uren',
            'Aantal overnachtingen 1',
            'Vormingsverantwoordelijke District Lelie',
            'Datum evenement 2026-12-12 tot 2026-12-13',
            'Naam deelnemer Zoë Van Kerckhove-Ölçer',
            'E-mailadres deelnemer zoe@example.com',
            'Kostprijs betaald door deelnemer € 0,00',
            'De organisatie en de deelnemer bevestigen',
            'Stempel organisatie',
            'Handtekening deelnemer',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        // No location and no signers anymore.
        $this->assertStringNotContainsString('Gouwhuis Karree', $text);
        $this->assertStringContainsString('data:image/png;base64,', $this->renderer()->html($this->zoe));
    }

    public function test_without_a_group_the_training_lead_is_the_organiser(): void
    {
        $this->activity->update(['organiser_group_id' => null]);

        $text = $this->text($this->zoe->fresh());
        $this->assertStringContainsString('Verantwoordelijke organisator District Lelie', $text);
        $this->assertStringContainsString('Vormingsverantwoordelijke District Lelie', $text);
    }

    public function test_gouw_as_training_lead_and_one_hour(): void
    {
        $this->activity->update(['training_lead' => 'gouw', 'training_hours' => 1]);

        $text = $this->text($this->zoe->fresh());
        $this->assertStringContainsString('Vormingsverantwoordelijke Gouw Waas', $text);
        $this->assertStringContainsString('Aantal uren vorming 1 uur', $text);
    }

    public function test_certificate_states_the_price_paid(): void
    {
        $this->zoe->forceFill(['amount_cents' => 1250])->save();
        $this->assertStringContainsString('Kostprijs betaald door deelnemer € 12,50', $this->text($this->zoe->fresh()));
    }

    public function test_single_day_has_one_date_and_no_nights(): void
    {
        $this->activity->update(['ends_at' => Carbon::parse('2026-12-12 17:00')]);
        $text = $this->text($this->zoe->fresh());
        $this->assertStringContainsString('Datum evenement 2026-12-12 Deelnemer', $text);
        $this->assertStringContainsString('Aantal overnachtingen 0', $text);

        $this->activity->update(['ends_at' => null]);
        $this->assertStringContainsString('Aantal overnachtingen 0', $this->text($this->zoe->fresh()));
    }

    public function test_id_is_the_same_when_made_again_and_changes_with_the_details(): void
    {
        $id = CertificateId::for($this->zoe);

        $this->assertSame($id, CertificateId::for($this->zoe->fresh()));
        $this->assertStringContainsString($id, $this->renderer()->html($this->zoe->fresh()));

        $other = $this->activity->registrations()->create(['name' => 'Bram', 'email' => 'bram@example.com', 'answers' => []]);
        $this->assertNotSame($id, CertificateId::for($other));

        $this->activity->update(['training_hours' => 8]);
        $this->assertNotSame($id, CertificateId::for($this->zoe->fresh()));
    }

    public function test_pdf_is_a_pdf(): void
    {
        $this->assertStringStartsWith('%PDF-', $this->renderer()->pdf($this->zoe));
    }

    public function test_organiser_downloads_a_certificate(): void
    {
        $response = $this->actingAs($this->activity->user)->get($this->url($this->zoe))->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attest-animatorcursus-zoe-van-kerckhove-olcer.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $this->actingAs(User::factory()->create())->get($this->url($this->zoe))->assertForbidden();
    }

    public function test_no_certificate_without_hours_or_for_absent_or_unconfirmed(): void
    {
        $organiser = $this->activity->user;

        $this->zoe->forceFill(['present_at' => null])->save();
        $this->actingAs($organiser)->get($this->url($this->zoe))->assertNotFound();

        $this->zoe->forceFill(['present_at' => now()])->save();
        $this->activity->update(['training_hours' => null]);
        $this->actingAs($organiser)->get($this->url($this->zoe))->assertNotFound();

        $paid = Activity::factory()->create(['user_id' => $organiser->id, 'price_cents' => 1000, 'training_hours' => 3] + $this->certificateDetails());
        $joris = $paid->registrations()->create(['name' => 'Joris', 'email' => 'joris@example.com', 'answers' => [], 'amount_cents' => 1000]);
        $joris->forceFill(['payment_status' => 'expired', 'present_at' => now()])->save();
        $this->actingAs($organiser)->get($this->url($joris))->assertNotFound();
    }

    public function test_missing_stamp_or_details_redirects_with_message(): void
    {
        $organiser = $this->activity->user;

        Stamp::delete();
        $this->actingAs($organiser)->from('/vorige')->get($this->url($this->zoe))
            ->assertRedirect('/vorige')
            ->assertSessionHasErrors(['certificate' => 'Er is nog geen stempel opgeladen. Een beheerder kan dat doen via Organisatie → Attest.']);

        Storage::disk(Stamp::DISK)->put(Stamp::PATH, base64_decode(self::PNG));
        $this->activity->update(['training_lead' => null]);
        $this->actingAs($organiser)->from('/vorige')->get($this->url($this->zoe))
            ->assertSessionHasErrors(['certificate' => 'Kies eerst de vormingsverantwoordelijke bij deze activiteit (Bewerken).']);
        $this->actingAs($organiser)->get("/activiteiten/{$this->activity->slug}/inschrijvingen")
            ->assertSee('Kies bij deze activiteit nog de vormingsverantwoordelijke');
    }
}

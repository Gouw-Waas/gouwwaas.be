<?php

namespace Tests\Feature;

use App\Certificates\CertificateRenderer;
use App\Certificates\Stamp;
use App\Mail\CertificateMail;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Concerns\SetsUpCertificates;
use Tests\TestCase;

class ExternalCertificateTest extends TestCase
{
    use RefreshDatabase, SetsUpCertificates;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->setUpCertificates();
        $this->travelTo(now()->setDate(2026, 11, 27));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    private function send(array $overrides = []): TestResponse
    {
        return $this->actingAs(User::factory()->create())->post('/activiteiten/extern-attest', $overrides + [
            'title' => 'Groepsleidingsweekend',
            'organiser_group_id' => $this->group->id,
            'training_lead' => 'lelie',
            'starts_on' => '2026-11-20',
            'ends_on' => '2026-11-22',
            'training_hours' => '7,5',
            'price' => '55',
            'participants' => "An Peeters;an@example.com\nbert@example.com,Bert Claes",
        ]);
    }

    public function test_any_logged_in_user_can_open_it_guests_cannot(): void
    {
        $this->actingAs(User::factory()->create())->get('/activiteiten/extern-attest')
            ->assertOk()->assertSee('Extern attest')->assertSee('Verantwoordelijke groep')->assertSee('Scouts Testdorp')->assertSee('District Lelie');

        $this->actingAs(User::factory()->create())->get('/activiteiten')->assertSee('href="'.route('attest.extern').'"', false);

        auth()->logout();
        $this->get('/activiteiten/extern-attest')->assertRedirect('/login');
        $this->post('/activiteiten/extern-attest')->assertRedirect('/login');
        $this->get('/activiteiten')->assertDontSee('Extern attest');
    }

    public function test_old_organisatie_link_redirects(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/organisatie/extern-attest')
            ->assertRedirect('/activiteiten/extern-attest');
    }

    public function test_sending_is_rate_limited(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 5) as $i) {
            $this->actingAs($user)->post('/activiteiten/extern-attest', ['title' => ''])->assertRedirect();
        }

        $this->actingAs($user)->post('/activiteiten/extern-attest', ['title' => ''])->assertStatus(429);
        $this->actingAs(User::factory()->create())->post('/activiteiten/extern-attest', ['title' => ''])->assertRedirect();
    }

    public function test_sends_one_mail_per_participant_and_stores_nothing(): void
    {
        $this->send()
            ->assertRedirect('/activiteiten/extern-attest')
            ->assertSessionHas('status', '2 attesten verstuurd.')
            ->assertSessionHasNoErrors();

        Mail::assertSent(CertificateMail::class, 2);
        Mail::assertSent(CertificateMail::class, fn (CertificateMail $mail) => $mail->hasTo('an@example.com')
            && $mail->filename === 'attest-groepsleidingsweekend-an-peeters.pdf'
            && str_starts_with($mail->pdf, '%PDF-'));
        Mail::assertSent(CertificateMail::class, fn (CertificateMail $mail) => $mail->hasTo('bert@example.com'));

        $this->assertDatabaseCount('activities', 0);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertNull(session()->getOldInput('participants'));
    }

    private function sentHtml(string $email = 'an@example.com'): string
    {
        $registration = null;
        Mail::assertSent(CertificateMail::class, function (CertificateMail $mail) use (&$registration, $email) {
            $registration ??= $mail->hasTo($email) ? $mail->registration : null;

            return true;
        });
        $this->assertInstanceOf(Registration::class, $registration);

        return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', app(CertificateRenderer::class)->html($registration))));
    }

    public function test_certificate_names_organiser_lead_dates_hours_and_price(): void
    {
        $this->send();

        foreach ([
            'Naam van vormingsevenement Groepsleidingsweekend',
            'Verantwoordelijke organisator Scouts Testdorp',
            'Vormingsverantwoordelijke District Lelie',
            'Aantal uren vorming 7,5 uren',
            'Aantal overnachtingen 2',
            'Datum evenement 2026-11-20 tot 2026-11-22',
            'Naam deelnemer An Peeters',
            'E-mailadres deelnemer an@example.com',
            'Kostprijs betaald door deelnemer € 55,00',
        ] as $expected) {
            $this->assertStringContainsString($expected, $this->sentHtml());
        }
    }

    public function test_sending_again_gives_the_same_id(): void
    {
        $this->send();
        preg_match('/Unieke ID: (SG\w+V)/', $this->sentHtml(), $first);

        Mail::fake();
        $this->send();
        preg_match('/Unieke ID: (SG\w+V)/', $this->sentHtml(), $second);

        $this->assertNotEmpty($first);
        $this->assertSame($first[1], $second[1]);
    }

    public function test_group_is_optional(): void
    {
        $this->send(['organiser_group_id' => ''])->assertSessionHasNoErrors();

        $this->assertStringContainsString('Verantwoordelijke organisator District Lelie', $this->sentHtml());
    }

    public function test_lead_and_price_required_and_group_must_exist(): void
    {
        $this->send(['training_lead' => 'nergens', 'price' => ''])
            ->assertSessionHasErrors(['training_lead', 'price']);
        $this->send(['organiser_group_id' => 999999])->assertSessionHasErrors('organiser_group_id');

        $this->send(['price' => 'tien euro'])->assertSessionHasErrors('price');
        Mail::assertNothingSent();

        $this->send(['price' => '0']);
        $this->assertStringContainsString('Kostprijs betaald door deelnemer € 0,00', $this->sentHtml());
    }

    public function test_mail_shows_dates_without_midnight_times(): void
    {
        $this->send(['ends_on' => '']);

        Mail::assertSent(CertificateMail::class, function (CertificateMail $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('20 november 2026', $html);
            $this->assertStringNotContainsString('00:00', $html);

            return true;
        });
    }

    public function test_csv_upload_is_used_and_not_stored(): void
    {
        $this->send([
            'participants' => '',
            'file' => UploadedFile::fake()->createWithContent('lijst.csv', "\u{FEFF}Naam;E-mail\r\nZoë;zoe@example.com\r\n"),
        ])->assertSessionHas('status', '1 attest verstuurd.');

        Mail::assertSent(CertificateMail::class, fn (CertificateMail $mail) => $mail->hasTo('zoe@example.com'));
        $this->assertSame([Stamp::PATH], Storage::disk(Stamp::DISK)->allFiles());
    }

    public function test_invalid_line_sends_nothing_and_keeps_the_form(): void
    {
        $response = $this->send(['participants' => "An;an@example.com\nBert"]);

        $response->assertSessionHasErrors('participants')->assertSessionHasInput('title', 'Groepsleidingsweekend');
        $this->assertStringContainsString('regel 2: Bert', session('errors')->first('participants'));
        Mail::assertNothingSent();
    }

    public function test_empty_list_refused(): void
    {
        $this->send(['participants' => 'Naam;E-mail'])
            ->assertSessionHasErrors(['participants' => 'Vul minstens één deelnemer in.']);
        Mail::assertNothingSent();
    }

    public function test_too_many_refused(): void
    {
        $lines = implode("\n", array_map(fn (int $i) => "P{$i};p{$i}@example.com", range(1, 101)));

        $this->send(['participants' => $lines])
            ->assertSessionHasErrors(['participants' => 'Maximaal 100 deelnemers per keer: verstuur een grotere groep in delen.']);
        Mail::assertNothingSent();
    }

    public function test_file_errors_name_the_files_own_line(): void
    {
        $this->send([
            'participants' => "An;an@example.com\nBert;bert@example.com",
            'file' => UploadedFile::fake()->createWithContent('lijst.csv', "\u{FEFF}Naam;E-mail\nCees;cees@example.com\nDries\n"),
        ])->assertSessionHasErrors('participants');

        $this->assertStringContainsString('bestand, regel 3: Dries', session('errors')->first('participants'));
        Mail::assertNothingSent();
    }

    public function test_textarea_and_file_together(): void
    {
        $this->send([
            'participants' => "An Peeters;an@example.com\nCees;cees@example.com",
            'file' => UploadedFile::fake()->createWithContent('lijst.csv', "\u{FEFF}Naam;E-mail\nCees;cees@example.com\nDries;dries@example.com\n"),
        ])->assertSessionHas('status', '3 attesten verstuurd.');
    }

    public function test_send_button_confirms_neutrally_and_only_once(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/activiteiten/extern-attest')
            ->assertSee('data-confirm-button="Versturen"', false)
            ->assertSee('data-confirm-tone="neutral"', false)
            ->assertSee('data-submit-once', false);
    }

    public function test_flashed_list_is_gone_from_the_session_once_shown(): void
    {
        $admin = User::factory()->admin()->create();
        $this->send(['participants' => "An;flash-check@example.com\nBert"]);

        $this->actingAs($admin)->get('/activiteiten/extern-attest')->assertSee('flash-check@example.com');
        $this->assertNull(session()->getOldInput('participants'));
        $this->assertFalse(session()->has('errors'));

        $this->actingAs($admin)->get('/activiteiten/extern-attest')->assertDontSee('flash-check@example.com');
    }

    public function test_activity_fields_and_hours_validated(): void
    {
        $this->send(['title' => '', 'training_hours' => '0', 'ends_on' => '2026-11-19'])
            ->assertSessionHasErrors(['title', 'training_hours' => 'Vul een aantal uren in, bv. 3 of 7,5.', 'ends_on']);
        Mail::assertNothingSent();
    }

    public function test_future_start_refused(): void
    {
        $this->send(['starts_on' => '2026-11-28', 'ends_on' => ''])
            ->assertSessionHasErrors(['certificate' => 'Attesten kun je pas versturen vanaf de start van de activiteit.']);
        Mail::assertNothingSent();
    }

    public function test_missing_stamp_refused(): void
    {
        Stamp::delete();

        $this->send()->assertSessionHasErrors('certificate');
        Mail::assertNothingSent();
    }

    public function test_failed_mail_goes_back_into_the_list(): void
    {
        $this->app->bind(CertificateRenderer::class, fn () => new class extends CertificateRenderer
        {
            public function pdf(Registration $registration): string
            {
                if ($registration->email === 'bert@example.com') {
                    throw new RuntimeException('Mail server says no to bert@example.com');
                }

                return parent::pdf($registration);
            }
        });
        $log = Log::spy();

        $this->send()
            ->assertSessionHas('status', '1 attest verstuurd.')
            ->assertSessionHasInput('participants', 'Bert Claes;bert@example.com')
            ->assertSessionHasInput('title', 'Groepsleidingsweekend');
        $this->assertStringContainsString('Bert Claes', session('errors')->first('participants'));

        Mail::assertSent(CertificateMail::class, 1);
        $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => ! str_contains($message.json_encode($context), 'bert@example.com'));
    }
}

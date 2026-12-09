<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\ScoutGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MinimalActivityPageTest extends TestCase
{
    use RefreshDatabase;

    /** @param  array<string, mixed>  $overrides */
    private function group(array $overrides = []): ScoutGroup
    {
        return ScoutGroup::create([
            'district' => 'durme', 'number' => 'T9902X', 'name' => 'Scouts Testdorp', 'type' => 'gemengd',
            'street' => 'Markt 1', 'postal_code' => '9160', 'city' => 'Testdorp',
            ...$overrides,
        ]);
    }

    public function test_the_minimal_page_shows_the_activity_without_the_site(): void
    {
        $activity = Activity::factory()->create(['title' => 'Groepsfeest']);

        $this->get("/activiteiten/{$activity->slug}/minimal")
            ->assertOk()
            ->assertSee('Groepsfeest')
            ->assertSee('name="email"', false)
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<link rel="canonical" href="'.route('activiteiten.show', $activity).'">', false)
            ->assertDontSee('data-site-header', false)
            ->assertDontSee('Alle activiteiten')
            ->assertDontSee('Inloggen')
            ->assertSee('Georganiseerd door');

        // The full page still has the site around it.
        $this->get("/activiteiten/{$activity->slug}")
            ->assertSee('data-site-header', false)
            ->assertDontSee('noindex');
    }

    public function test_the_organising_group_shows_its_name_logo_and_website(): void
    {
        Storage::fake(ScoutGroup::LOGO_DISK);
        Storage::disk(ScoutGroup::LOGO_DISK)->put('logos/groepen/testdorp.png', 'png');
        $group = $this->group(['website' => 'https://www.scoutstestdorp.be/']);
        $group->forceFill(['logo_path' => 'logos/groepen/testdorp.png'])->save();
        $activity = Activity::factory()->create(['organiser_group_id' => $group->id]);

        $this->get("/activiteiten/{$activity->slug}/minimal")
            ->assertSeeInOrder(['Georganiseerd door', 'Scouts Testdorp'])
            ->assertSee('href="https://www.scoutstestdorp.be/"', false)
            ->assertSee('scoutstestdorp.be</a>', false)
            ->assertSee('logos/groepen/testdorp.png', false)
            ->assertDontSee('images/logo-200.webp', false);
    }

    public function test_without_a_group_the_training_lead_or_the_organisation_organises(): void
    {
        $withLead = Activity::factory()->create(['training_lead' => 'durme']);
        $this->get("/activiteiten/{$withLead->slug}/minimal")
            ->assertSeeInOrder(['Georganiseerd door', 'District Durme'])
            ->assertSee('images/logo-200.webp', false);

        $plain = Activity::factory()->create();
        $this->get("/activiteiten/{$plain->slug}/minimal")
            ->assertSeeInOrder(['Georganiseerd door', Organisation::current()->name]);
    }

    public function test_the_registration_page_stays_minimal_after_coming_in_through_it(): void
    {
        Mail::fake();
        $activity = Activity::factory()->create();

        $this->get("/activiteiten/{$activity->slug}/minimal");
        $this->post("/activiteiten/{$activity->slug}/inschrijven", ['name' => 'Ann', 'email' => 'ann@example.com'])
            ->assertRedirect();

        $registration = Registration::firstOrFail();
        $this->get("/inschrijvingen/{$registration->token}")
            ->assertOk()
            ->assertSee('Je bent ingeschreven!')
            ->assertSee('Georganiseerd door')
            ->assertDontSee('data-site-header', false)
            ->assertSee('href="'.route('activiteiten.minimal', $activity).'"', false);

        // Opening the full page of the activity brings the full site back.
        $this->get("/activiteiten/{$activity->slug}");
        $this->get("/inschrijvingen/{$registration->token}")
            ->assertSee('data-site-header', false)
            ->assertDontSee('Georganiseerd door');
    }

    public function test_registrations_from_the_full_page_show_the_full_site(): void
    {
        Mail::fake();
        $activity = Activity::factory()->create();
        $other = Activity::factory()->create();

        // Minimal for another activity doesn't count for this one.
        $this->get("/activiteiten/{$other->slug}/minimal");
        $this->post("/activiteiten/{$activity->slug}/inschrijven", ['name' => 'Ann', 'email' => 'ann@example.com']);

        $this->get('/inschrijvingen/'.Registration::firstOrFail()->token)
            ->assertSee('data-site-header', false);
    }

    public function test_only_the_organiser_sees_the_link_to_share(): void
    {
        $activity = Activity::factory()->create();
        $link = route('activiteiten.minimal', $activity);

        $this->get("/activiteiten/{$activity->slug}")->assertDontSee($link, false);

        $this->actingAs($activity->user)->get("/activiteiten/{$activity->slug}")
            ->assertSee('Link om te delen')
            ->assertSee('value="'.$link.'"', false);

        // Not on the minimal page itself, not even for the organiser.
        $this->actingAs($activity->user)->get("/activiteiten/{$activity->slug}/minimal")
            ->assertDontSee('Link om te delen')
            ->assertDontSee('Bewerken');
    }
}

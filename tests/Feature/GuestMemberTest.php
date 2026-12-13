<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A Groepsadmin member whose functions match no team account: greeted, never logged in.
 */
class GuestMemberTest extends TestCase
{
    use RefreshDatabase;

    private function beGuest(string $name = 'Sam Scout'): void
    {
        $this->withSession(['member' => [
            'name' => $name,
            'email' => 'sam@example.com',
            'accounts' => [],
            'checked_at' => now()->timestamp,
        ]]);
    }

    public function test_a_guest_is_greeted_with_the_gast_suffix(): void
    {
        $this->beGuest();

        $this->get('/')
            ->assertOk()
            ->assertSee('Sam (Gast)')
            ->assertSee('Uitloggen')
            ->assertDontSee('>Inloggen<', false);
    }

    public function test_a_guest_without_a_name_is_greeted_as_gast(): void
    {
        $this->beGuest('');

        $this->get('/')->assertSee('Gast')->assertDontSee('(Gast)');
    }

    public function test_a_guest_can_log_out(): void
    {
        $this->beGuest();

        $this->post('/logout')->assertRedirect(route('home'));

        $this->assertNull(session('member'));
        $this->get('/')->assertSee('>Inloggen<', false)->assertDontSee('(Gast)');
    }

    public function test_a_guest_cannot_reach_certificates_or_admin_pages(): void
    {
        $activity = Activity::factory()->create();
        $registration = $activity->registrations()->create(['name' => 'Zoë', 'email' => 'zoe@example.com', 'answers' => []]);
        $this->beGuest();

        $this->get('/activiteiten/extern-attest')->assertRedirect('/login');
        $this->post('/activiteiten/extern-attest')->assertRedirect('/login');
        $this->get("/activiteiten/{$activity->slug}/inschrijvingen/{$registration->id}/attest.pdf")->assertRedirect('/login');
        $this->post("/activiteiten/{$activity->slug}/attesten")->assertRedirect('/login');
        $this->get('/activiteiten/nieuw')->assertRedirect('/login');
        $this->get(route('organisatie.edit'))->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_a_guest_does_not_see_the_extern_attest_button(): void
    {
        $this->beGuest();

        $this->get('/activiteiten')->assertOk()->assertDontSee('Extern attest');
    }

    public function test_a_guest_is_sent_home_from_the_account_choice(): void
    {
        $team = User::factory()->create(['group_number' => 'O3000P']);
        $this->beGuest();

        $this->get('/account-kiezen')->assertRedirect(route('home'));
        $this->post('/account-kiezen', ['account' => $team->id])->assertRedirect(route('home'));

        $this->assertGuest();
    }
}

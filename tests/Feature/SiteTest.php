<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\ScoutGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_are_reachable(): void
    {
        $this->get('/')->assertOk()->assertSee('Inloggen');
        $this->get('/districten')->assertOk()->assertSee('District Klaas');
        $this->get('/wie-is-wie')->assertOk()->assertSee('Gouwvoorzitter');
        $this->get('/activiteiten')->assertOk()->assertSee('Activiteiten');
        $this->get('/login')->assertOk();
    }

    public function test_districten_lists_every_group_with_its_website(): void
    {
        $response = $this->get('/districten')->assertOk();

        foreach (District::ordered() as $district) {
            $response->assertSee('District '.$district->name);
        }

        foreach (ScoutGroup::all() as $group) {
            $response->assertSee($group->name);

            if ($group->website) {
                $response->assertSee('href="'.$group->website.'"', false);
            }
        }
    }

    public function test_user_can_log_in_and_sees_their_name_on_the_profile_button(): void
    {
        $user = User::factory()->local()->create(['name' => 'Robin']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->get('/')
            ->assertSee('<span class="account-name">Robin</span>', false)
            ->assertDontSeeText('Welkom Robin!');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->local()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_can_log_out(): void
    {
        $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_logging_out_stays_on_a_public_page(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/districten')->assertOk();

        $this->post('/logout')->assertRedirect(url('/districten'));
        $this->assertGuest();
    }

    public function test_logging_out_from_a_page_behind_login_goes_home(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/profiel')->assertOk();

        $this->post('/logout')->assertRedirect(route('home'));
        $this->assertGuest();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabs_and_side_menu_have_the_same_items_and_mark_the_current_page(): void
    {
        $html = $this->get('/districten')->assertOk()
            ->assertSee('data-sidenav-open', false)
            ->assertSee('id="sidenav"', false)
            ->assertSee('js/nav.js', false)
            ->getContent();

        foreach (['Home', 'Districten', 'Wie is wie', 'Activiteiten'] as $label) {
            $this->assertSame(2, substr_count($html, ">{$label}</a>"), "{$label} in the tabs and in the side menu");
        }

        $this->assertSame(2, preg_match_all('/aria-current="page"\s*>Districten</', $html));
        $this->assertSame(0, preg_match_all('/aria-current="page"\s*>Home</', $html));
    }

    /**
     * @return array{member: array{name: string, accounts: list<int>, checked_at: int}}
     */
    private function memberSession(User ...$accounts): array
    {
        return ['member' => ['name' => 'Jan Janssens', 'accounts' => array_values(array_map(fn (User $u) => $u->id, $accounts)), 'checked_at' => now()->timestamp]];
    }

    public function test_the_header_shows_the_member_and_the_account(): void
    {
        $team = User::factory()->create(['name' => 'District Klaas']);

        $this->actingAs($team)->withSession($this->memberSession($team))->get('/districten')->assertOk()
            ->assertSee('Jan · District Klaas')
            ->assertDontSee('Ander account');
    }

    public function test_a_member_without_a_name_just_sees_the_account(): void
    {
        $team = User::factory()->create(['name' => 'District Klaas']);
        $session = ['member' => ['name' => '', 'accounts' => [$team->id], 'checked_at' => now()->timestamp]];

        $this->actingAs($team)->withSession($session)->get('/districten')->assertOk()
            ->assertSee('District Klaas')
            ->assertDontSee('· District Klaas');
    }

    public function test_a_member_with_two_accounts_can_switch(): void
    {
        $a = User::factory()->create(['name' => 'District Klaas']);
        $b = User::factory()->create(['name' => 'Groep Lelie']);

        $this->actingAs($a)->withSession($this->memberSession($a, $b))->get('/districten')->assertOk()
            ->assertSee('Ander account')
            ->assertSee('Wisselen naar')
            ->assertSee('Groep Lelie')
            ->assertSee('action="'.route('account.switch').'"', false)
            ->assertSee('name="account" value="'.$b->id.'"', false)
            ->assertDontSee('name="account" value="'.$a->id.'"', false);
    }

    public function test_a_member_with_one_account_gets_no_switcher(): void
    {
        $a = User::factory()->create(['name' => 'District Klaas']);

        $this->actingAs($a)->withSession($this->memberSession($a))->get('/districten')->assertOk()
            ->assertDontSee('Ander account')
            ->assertDontSee(route('account.switch'), false);
    }

    public function test_a_password_user_sees_just_their_name(): void
    {
        $user = User::factory()->local()->create(['name' => 'Robin']);

        $this->actingAs($user)->get('/districten')->assertOk()
            ->assertSee('Robin')
            ->assertDontSee('Ander account')
            ->assertDontSee('Robin ·');
    }

    public function test_the_guest_login_button_goes_to_keycloak_and_the_arrow_to_the_login_page(): void
    {
        $html = $this->get('/districten')->assertOk()
            ->assertSee('Andere manieren om in te loggen')
            ->assertSee('Naar inlogscherm')
            ->getContent();

        $this->assertStringContainsString('href="'.route('login.scouts').'"', $html);
        $this->assertStringContainsString('href="'.route('login').'"', $html);
    }

    public function test_subpages_mark_their_section(): void
    {
        $activity = Activity::factory()->create();

        $this->assertMatchesRegularExpression('/aria-current="page"\s*>Activiteiten</', $this->get("/activiteiten/{$activity->slug}")->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/aria-current="page"\s*>Home</', $this->get('/')->getContent());
    }

    public function test_side_menu_has_the_login_state(): void
    {
        $sidenav = fn () => (string) str($this->get('/')->getContent())->between('id="sidenav"', '</dialog>');

        $this->assertStringContainsString('Inloggen', $sidenav());
        $this->assertStringNotContainsString('Organisatie', $sidenav());

        $this->actingAs(User::factory()->create(['name' => 'Akela', 'is_admin' => true]));
        $this->assertStringContainsString('Akela', $sidenav());
        $this->assertStringContainsString('Organisatie', $sidenav());
        $this->assertStringContainsString('Uitloggen', $sidenav());
    }

    public function test_error_pages_have_the_burger_too(): void
    {
        $this->get('/bestaat-niet')->assertNotFound()
            ->assertSee('data-sidenav-open', false)
            ->assertSee('aria-labelledby="sidenav-title"', false)
            ->assertDontSee('Inloggen');
    }
}

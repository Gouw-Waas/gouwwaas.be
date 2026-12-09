<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Role;
use App\Models\ScoutGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamAccessTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $category, ?string $key = null, ?string $title = null): Role
    {
        $this->get('/wie-is-wie'); // creates the fixed functions

        return Role::where('category', $category)
            ->when($key, fn ($q) => $q->where('key', $key))
            ->when($title, fn ($q) => $q->where('title', $title))
            ->firstOrFail();
    }

    private function team(string $groupNumber): User
    {
        return User::factory()->create(['group_number' => $groupNumber]);
    }

    private function link(Role $role, User $user): Role
    {
        $role->forceFill(['user_id' => $user->id])->save();

        return $role;
    }

    public function test_a_team_with_a_district_code_looks_after_that_district(): void
    {
        $team = $this->team('O3100D');

        $this->assertSame(['klaas'], $team->districtKeys());
        $this->assertTrue($team->managesDistrict('klaas'));
        $this->assertFalse($team->managesDistrict('durme'));
    }

    public function test_the_group_number_is_compared_case_insensitively(): void
    {
        $team = $this->team('O3100D');
        $team->forceFill(['group_number' => 'o3100d'])->save();

        $this->assertSame(['klaas'], $team->fresh()->districtKeys());
    }

    public function test_a_password_account_linked_to_a_district_entry_looks_after_it(): void
    {
        $account = User::factory()->passwordUser()->create();
        $role = $this->link($this->role(Role::DISTRICT, 'durme'), $account);

        $this->assertSame(['durme'], $account->districtKeys());
        $this->assertTrue($account->isLinkedTo($role));
    }

    public function test_a_local_account_gets_nothing_from_a_link(): void
    {
        $account = User::factory()->local()->create();
        $account->forceFill(['is_admin' => false])->save();
        $role = $this->link($this->role(Role::DISTRICT, 'durme'), $account);

        $this->assertSame([], $account->districtKeys());
        $this->assertFalse($account->isLinkedTo($role));
    }

    public function test_deleting_an_account_unlinks_its_entries(): void
    {
        $team = $this->team('O3000P');
        $role = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);

        $team->delete();

        $this->assertNull($role->fresh()->user_id);
    }

    public function test_a_gouw_team_looks_after_no_district(): void
    {
        $this->assertSame([], $this->team('O3000P')->districtKeys());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function roleUpdate(array $overrides = []): array
    {
        return ['description' => 'Nieuwe beschrijving', 'members' => [], ...$overrides];
    }

    public function test_a_linked_team_edits_its_adjunct_including_the_title(): void
    {
        $team = $this->team('O3000P');
        $role = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);
        $this->actingAs($team);

        $this->get("/wie-is-wie/{$role->id}/bewerken")->assertOk()->assertDontSee('Adjunct verwijderen');
        $this->put("/wie-is-wie/{$role->id}", $this->roleUpdate(['title' => 'Technieken & pionieren']))
            ->assertRedirect(route('wie-is-wie').'#functie-'.$role->id);

        $this->assertSame(['Technieken & pionieren', 'Nieuwe beschrijving'], [$role->fresh()->title, $role->fresh()->description]);
    }

    public function test_a_linked_password_account_edits_its_entry(): void
    {
        $account = User::factory()->passwordUser()->create();
        $role = $this->link($this->role(Role::BUREAU, 'voorzitter'), $account);

        $this->actingAs($account)->put("/wie-is-wie/{$role->id}", $this->roleUpdate())->assertSessionHasNoErrors();

        $this->assertSame('Nieuwe beschrijving', $role->fresh()->description);
    }

    public function test_an_unlinked_team_is_refused(): void
    {
        $this->link($role = $this->role(Role::ADJUNCT, title: 'Technieken'), $this->team('O3000P'));
        $this->actingAs($this->team('O3000P'));

        $this->get("/wie-is-wie/{$role->id}/bewerken")->assertForbidden();
        $this->put("/wie-is-wie/{$role->id}", $this->roleUpdate(['title' => 'Weg']))->assertForbidden();
        $this->assertSame('Technieken', $role->fresh()->title);
    }

    public function test_a_district_team_edits_its_district_entry_but_not_another(): void
    {
        $this->actingAs($this->team('O3100D'));

        $this->get('/wie-is-wie/'.$this->role(Role::DISTRICT, 'klaas')->id.'/bewerken')->assertOk();
        $this->put('/wie-is-wie/'.$this->role(Role::DISTRICT, 'klaas')->id, $this->roleUpdate())->assertSessionHasNoErrors();
        $this->get('/wie-is-wie/'.$this->role(Role::DISTRICT, 'durme')->id.'/bewerken')->assertForbidden();
        $this->put('/wie-is-wie/'.$this->role(Role::DISTRICT, 'durme')->id, $this->roleUpdate())->assertForbidden();
    }

    public function test_only_admins_link_accounts(): void
    {
        $team = $this->team('O3000P');
        $role = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);
        $other = $this->role(Role::ADJUNCT, title: 'Integriteit');

        $this->actingAs($team);
        $this->put("/wie-is-wie/{$role->id}", $this->roleUpdate(['title' => 'Technieken', 'user_id' => '']))->assertSessionHasErrors('user_id');
        $this->put("/wie-is-wie/{$role->id}", $this->roleUpdate(['title' => 'Technieken', 'user_id' => $team->id]))->assertSessionHasErrors('user_id');
        $this->assertSame($team->id, $role->fresh()->user_id);
        $this->put("/wie-is-wie/{$other->id}", $this->roleUpdate(['title' => 'Integriteit', 'user_id' => $team->id]))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->put("/wie-is-wie/{$other->id}", $this->roleUpdate(['title' => 'Integriteit', 'user_id' => $team->id]))->assertSessionHasNoErrors();
        $this->assertSame($team->id, $other->fresh()->user_id);
        $this->put("/wie-is-wie/{$other->id}", $this->roleUpdate(['title' => 'Integriteit', 'user_id' => '']))->assertSessionHasNoErrors();
        $this->assertNull($other->fresh()->user_id);
        $this->put("/wie-is-wie/{$other->id}", $this->roleUpdate(['title' => 'Integriteit', 'user_id' => User::factory()->local()->create()->id]))->assertSessionHasErrors('user_id');
        $this->assertNull($other->fresh()->user_id);
    }

    public function test_teams_cannot_create_or_delete_adjuncten(): void
    {
        $team = $this->team('O3000P');
        $role = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);
        $this->actingAs($team);

        $this->get('/wie-is-wie/adjuncten/nieuw')->assertForbidden();
        $this->post('/wie-is-wie', $this->roleUpdate(['title' => 'Nieuw']))->assertForbidden();
        $this->delete("/wie-is-wie/{$role->id}")->assertForbidden();
        $this->assertNotNull($role->fresh());
    }

    public function test_the_edit_button_shows_only_for_entries_the_account_may_edit(): void
    {
        $team = $this->team('O3000P');
        $mine = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);
        $mine->members()->create(['first_name' => 'An', 'last_name' => 'Peeters']);
        $this->role(Role::ADJUNCT, title: 'Integriteit')->members()->create(['first_name' => 'Bert', 'last_name' => 'Maes']);

        $this->actingAs($team)->get('/wie-is-wie')
            ->assertSee('aria-label="Technieken bewerken"', false)
            ->assertDontSee('aria-label="Integriteit bewerken"', false)
            ->assertDontSee('Adjunct toevoegen');
    }

    public function test_the_account_field_is_only_for_admins(): void
    {
        $team = $this->team('O3000P');
        $role = $this->link($this->role(Role::ADJUNCT, title: 'Technieken'), $team);

        $this->actingAs(User::factory()->admin()->create())->get("/wie-is-wie/{$role->id}/bewerken")
            ->assertSee('name="user_id"', false)
            ->assertSee('<option value="'.$team->id.'" selected', false);
        $this->actingAs($team)->get("/wie-is-wie/{$role->id}/bewerken")->assertDontSee('name="user_id"', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function group(array $overrides = []): array
    {
        return [
            'name' => 'Sint-Test',
            'number' => 'O3199G',
            'type' => 'gemengd',
            'district' => 'klaas',
            'street' => 'Teststraat 1',
            'postal_code' => '9100',
            'city' => 'Sint-Niklaas',
            ...$overrides,
        ];
    }

    private function groupIn(string $district): ScoutGroup
    {
        return ScoutGroup::where('district', $district)->firstOrFail();
    }

    public function test_a_district_team_edits_its_district_but_not_another(): void
    {
        $this->actingAs($this->team('O3100D'));

        $this->get('/districten/klaas/bewerken')->assertOk();
        $this->put('/districten/klaas', ['name' => 'Klaasland', 'color' => '#123456'])->assertSessionHasNoErrors();
        $this->assertSame('Klaasland', District::where('key', 'klaas')->value('name'));

        $this->get('/districten/durme/bewerken')->assertForbidden();
        $this->put('/districten/durme', ['name' => 'Weg', 'color' => '#123456'])->assertForbidden();
    }

    public function test_a_district_team_adds_edits_and_deletes_groups_in_its_district(): void
    {
        $this->actingAs($this->team('O3100D'));

        $this->get('/districten/groepen/nieuw?district=klaas')->assertOk();
        $this->post('/districten/groepen', $this->group())->assertSessionHasNoErrors();
        $group = ScoutGroup::where('number', 'O3199G')->firstOrFail();

        $this->get("/districten/groepen/{$group->id}/bewerken")->assertOk();
        $this->put("/districten/groepen/{$group->id}", $this->group(['name' => 'Sint-Ander', 'number' => 'O3198G']))->assertSessionHasNoErrors();
        $this->assertSame(['Sint-Ander', 'O3198G'], [$group->fresh()->name, $group->fresh()->number]);

        $this->delete("/districten/groepen/{$group->id}")->assertRedirect();
        $this->assertNull($group->fresh());
    }

    public function test_a_district_team_cannot_touch_other_districts_groups(): void
    {
        $this->actingAs($this->team('O3100D'));
        $theirs = $this->groupIn('durme');
        $mine = $this->groupIn('klaas');

        $this->post('/districten/groepen', $this->group(['district' => 'durme']))->assertSessionHasErrors('district');
        $this->assertNull(ScoutGroup::where('number', 'O3199G')->first());

        $this->get("/districten/groepen/{$theirs->id}/bewerken")->assertForbidden();
        $this->put("/districten/groepen/{$theirs->id}", $this->group(['district' => 'durme']))->assertForbidden();
        $this->delete("/districten/groepen/{$theirs->id}")->assertForbidden();

        $this->put("/districten/groepen/{$mine->id}", $this->group(['number' => $mine->number, 'district' => 'durme']))->assertSessionHasErrors('district');
        $this->assertSame('klaas', $mine->fresh()->district);
    }

    public function test_an_admin_still_moves_groups_between_districts(): void
    {
        $group = $this->groupIn('klaas');

        $this->actingAs(User::factory()->admin()->create())
            ->put("/districten/groepen/{$group->id}", $this->group(['number' => $group->number, 'district' => 'durme']))
            ->assertSessionHasNoErrors();

        $this->assertSame('durme', $group->fresh()->district);
    }

    public function test_an_account_linked_to_a_district_entry_manages_that_district(): void
    {
        $account = User::factory()->passwordUser()->create();
        $this->link($this->role(Role::DISTRICT, 'lelie'), $account);
        $this->actingAs($account);

        $this->put('/districten/lelie', ['name' => 'Lelie', 'color' => '#123456'])->assertSessionHasNoErrors();
        $this->post('/districten/groepen', $this->group(['district' => 'lelie']))->assertSessionHasNoErrors();
        $this->put('/districten/klaas', ['name' => 'Weg', 'color' => '#123456'])->assertForbidden();
    }

    public function test_district_buttons_follow_access(): void
    {
        $this->actingAs($this->team('O3100D'))->get('/districten')
            ->assertSee('Groep toevoegen')
            ->assertSee(route('districten.edit', 'klaas'), false)
            ->assertDontSee(route('districten.edit', 'durme'), false)
            ->assertSee(route('groepen.edit', $this->groupIn('klaas')), false)
            ->assertDontSee(route('groepen.edit', $this->groupIn('durme')), false);

        $this->actingAs($this->team('O3000P'))->get('/districten')
            ->assertDontSee('Groep toevoegen')
            ->assertDontSee(route('districten.edit', 'klaas'), false);
    }

    public function test_the_group_form_offers_only_the_teams_district(): void
    {
        $this->actingAs($this->team('O3100D'))->get('/districten/groepen/nieuw')
            ->assertOk()
            ->assertSee('<option value="klaas"', false)
            ->assertDontSee('<option value="durme"', false);

        $this->actingAs($this->team('O3000P'))->get('/districten/groepen/nieuw')->assertForbidden();
    }
}

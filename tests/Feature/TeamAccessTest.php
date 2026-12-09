<?php

namespace Tests\Feature;

use App\Models\Role;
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
}

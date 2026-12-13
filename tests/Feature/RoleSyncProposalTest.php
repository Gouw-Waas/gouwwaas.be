<?php

namespace Tests\Feature;

use App\Auth\MemberFunction;
use App\Auth\StaffMember;
use App\Models\Role;
use App\Models\User;
use App\Support\RoleSyncProposal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleSyncProposalTest extends TestCase
{
    use RefreshDatabase;

    private const FETCHED = ['O3000P', 'O3100D', 'O3200D'];

    protected function setUp(): void
    {
        parent::setUp();

        Role::query()->delete(); // the migrations seed some adjuncten
    }

    private function team(string $name, ?string $group, string $function): User
    {
        $team = User::factory()->create(['name' => $name, 'kind' => User::KIND_TEAM, 'group_number' => $group]);
        $team->functionLinks()->create(['function_name' => $function]);

        return $team;
    }

    /** @param list<string> $people */
    private function role(string $title, ?User $account, array $people = []): Role
    {
        $role = Role::create(['category' => Role::ADJUNCT, 'key' => str($title)->slug(), 'title' => $title, 'position' => Role::count()]);
        $role->forceFill(['user_id' => $account?->id])->save();
        foreach ($people as $position => $name) {
            [$first, $last] = explode(' ', $name, 2);
            $role->members()->create(['first_name' => $first, 'last_name' => $last, 'position' => $position]);
        }

        return $role;
    }

    private function staffer(string $first, string $last, string $group, string $function): StaffMember
    {
        return new StaffMember($first, $last, [new MemberFunction($group, $function)]);
    }

    /**
     * @param  list<StaffMember>  $staff
     * @return array{entries: list<array<string, mixed>>, skipped: list<array{title: string, reason: string}>}
     */
    private function build(array $staff): array
    {
        $roles = Role::with(['members', 'user.functionLinks'])->orderBy('position')->orderBy('id')->get();

        return RoleSyncProposal::build($roles, $staff, self::FETCHED);
    }

    public function test_adds_and_removes_by_function_and_name(): void
    {
        $role = $this->role('District Noord', $this->team('DC Noord', 'O3100D', 'Districtscommissaris'), ['An Janssens', 'Piet Peeters']);
        $an = $role->members->firstWhere('first_name', 'An');

        $proposal = $this->build([
            $this->staffer('Jan', 'Peeters', 'O3100D', 'Districtscommissaris'),
            $this->staffer('piet ', ' peeters', 'O3100D', 'districtscommissaris'),
            $this->staffer('Mia', 'Maes', 'O3200D', 'Districtscommissaris'),
        ]);

        $this->assertSame([[
            'role_id' => $role->id,
            'title' => 'District Noord',
            'team' => 'DC Noord',
            'add' => [['first_name' => 'Jan', 'last_name' => 'Peeters']],
            'remove' => [['id' => $an->id, 'name' => 'An Janssens']],
            'unchanged' => 1,
        ]], $proposal['entries']);
        $this->assertSame([], $proposal['skipped']);
    }

    public function test_person_with_two_entries_functions_is_on_both(): void
    {
        $this->role('Jin', $this->team('Jin', 'O3000P', 'Adjunct jin'));
        $this->role('Vorming', $this->team('Vorming', 'O3000P', 'Adjunct vorming'));

        $proposal = $this->build([new StaffMember('Jan', 'Peeters', [
            new MemberFunction('O3000P', 'Adjunct jin'),
            new MemberFunction('O3000P', 'Adjunct vorming'),
        ])]);

        $this->assertSame([['first_name' => 'Jan', 'last_name' => 'Peeters']], $proposal['entries'][0]['add']);
        $this->assertSame([['first_name' => 'Jan', 'last_name' => 'Peeters']], $proposal['entries'][1]['add']);
    }

    public function test_a_wanted_person_is_added_once_even_if_listed_twice(): void
    {
        $this->role('Jin', $this->team('Jin', 'O3000P', 'Adjunct jin'));
        $jan = $this->staffer('Jan', 'Peeters', 'O3000P', 'Adjunct jin');

        $this->assertCount(1, $this->build([$jan, $jan])['entries'][0]['add']);
    }

    public function test_duplicate_existing_name_is_unchanged_not_replaced(): void
    {
        $this->role('Jin', $this->team('Jin', 'O3000P', 'Adjunct jin'), ['Jan Peeters', 'Jan Peeters']);

        $entry = $this->build([$this->staffer('Jan', 'Peeters', 'O3000P', 'Adjunct jin')])['entries'][0];

        $this->assertSame([], $entry['add']);
        $this->assertSame([], $entry['remove']);
        $this->assertSame(2, $entry['unchanged']);
    }

    public function test_skips_with_reason(): void
    {
        $this->role('Gouwcommissaris', User::factory()->create(['kind' => User::KIND_USER]), ['An Janssens']);
        $this->role('Website', null, ['Piet Peeters']);
        $this->role('Elders', $this->team('Elders', 'O3999G', 'Groepsleiding'), ['Mia Maes']);
        $this->role('Zonder groep', $this->team('Zonder groep', null, 'Groepsleiding'));

        $proposal = $this->build([]);

        $this->assertSame([], $proposal['entries']);
        $this->assertSame([
            ['title' => 'Gouwcommissaris', 'reason' => 'gekoppeld aan een gebruiker'],
            ['title' => 'Website', 'reason' => 'niet gekoppeld'],
            ['title' => 'Elders', 'reason' => 'groep niet opgehaald'],
            ['title' => 'Zonder groep', 'reason' => 'groep niet opgehaald'],
        ], $proposal['skipped']);
    }

    public function test_a_group_that_came_back_empty_is_skipped_not_emptied(): void
    {
        $this->role('District Zuid', $this->team('DC Zuid', 'O3200D', 'Districtscommissaris'), ['Mia Maes']);

        $proposal = $this->build([$this->staffer('Jan', 'Peeters', 'O3100D', 'Districtscommissaris')]);

        $this->assertSame([], $proposal['entries']);
        $this->assertSame([['title' => 'District Zuid', 'reason' => 'niemand gevonden in deze groep']], $proposal['skipped']);
    }
}

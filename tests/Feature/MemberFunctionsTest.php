<?php

namespace Tests\Feature;

use App\Auth\MemberFunction;
use App\Auth\MemberFunctions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberFunctionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_keeps_only_current_named_functions(): void
    {
        $functions = MemberFunctions::active([
            ['groep' => 'O3100D', 'omschrijving' => 'Districtscommissaris', 'begin' => now()->subYear()->toIso8601String()],
            ['groep' => 'O3100D', 'omschrijving' => 'Ended', 'begin' => now()->subYear()->toIso8601String(), 'einde' => now()->subDay()->toIso8601String()],
            ['groep' => 'O3100D', 'omschrijving' => 'Future', 'begin' => now()->addDay()->toIso8601String()],
            ['groep' => 'O3100D', 'omschrijving' => '  ', 'begin' => now()->subYear()->toIso8601String()],
            ['groep' => 'O3100D', 'omschrijving' => 'Unreadable', 'begin' => 'not a date'],
            'not an entry',
        ]);

        $this->assertEquals([new MemberFunction('O3100D', 'Districtscommissaris')], $functions);
        $this->assertSame([], MemberFunctions::active(null));
    }

    public function test_holds_team_function_matches_group_and_name_loosely(): void
    {
        $team = User::factory()->create(['kind' => User::KIND_TEAM, 'group_number' => 'o3100d']);
        $team->functionLinks()->create(['function_name' => '  districtscommissaris ']);
        $team->load('functionLinks');

        $this->assertTrue(MemberFunctions::holdsTeamFunction([new MemberFunction('O3100D', 'Districtscommissaris')], $team));
        $this->assertFalse(MemberFunctions::holdsTeamFunction([new MemberFunction('O3200D', 'Districtscommissaris')], $team));
        $this->assertFalse(MemberFunctions::holdsTeamFunction([new MemberFunction('O3100D', 'Groepsleiding')], $team));
    }
}

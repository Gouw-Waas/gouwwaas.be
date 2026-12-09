<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\District;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DistrictRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_four_districts_are_seeded_with_name_colour_code_and_order(): void
    {
        $this->assertSame([
            ['key' => 'klaas', 'name' => 'Klaas', 'color' => '#e0761a', 'code' => 'O3100D'],
            ['key' => 'lelie', 'name' => 'Lelie', 'color' => '#5c6a12', 'code' => 'O3300D'],
            ['key' => 'durme', 'name' => 'Durme', 'color' => '#1f7a8c', 'code' => 'O3200D'],
            ['key' => 'land-van-aymon', 'name' => 'Land van Aymon', 'color' => '#b23a48', 'code' => 'O3400D'],
        ], District::ordered()->map->only(['key', 'name', 'color', 'code'])->all());
    }

    public function test_renaming_a_district_renames_its_function_and_training_lead(): void
    {
        District::where('key', 'klaas')->update(['name' => 'Klaasland']);

        $this->get('/wie-is-wie')->assertOk()->assertSee('District Klaasland');

        $this->assertSame('District Klaasland', Role::where('category', Role::DISTRICT)->where('key', 'klaas')->value('title'));
        $this->assertSame('District Klaasland', Activity::trainingLeads()['klaas']);
    }

    public function test_an_unknown_district_key_is_404(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/districten/nergens/bewerken')
            ->assertNotFound();
    }
}

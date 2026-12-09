<?php

namespace Tests\Feature;

use App\Models\ScoutGroup;
use App\Support\GroupCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupCodesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_the_organisation_districts_and_groups(): void
    {
        $codes = GroupCodes::all();

        $this->assertSame(['O3000P', 'O3100D', 'O3300D'], array_slice(array_keys($codes), 0, 3));
        $this->assertSame('Gouw Waas', $codes['O3000P']);
        $this->assertSame('District Klaas', $codes['O3100D']);
        $this->assertSame('Kristus Koning', $codes['O3101G']);
        $this->assertCount(1 + 4 + ScoutGroup::count(), $codes);
    }

    public function test_label_is_case_insensitive_and_null_when_unknown(): void
    {
        $this->assertSame('District Klaas', GroupCodes::label('o3100d'));
        $this->assertNull(GroupCodes::label('X1234Y'));
        $this->assertNull(GroupCodes::label(null));
    }
}

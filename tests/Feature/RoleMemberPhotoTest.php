<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\RoleMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RoleMemberPhotoTest extends TestCase
{
    use RefreshDatabase;

    private RoleMember $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(RoleMember::PHOTO_DISK);
        Storage::disk(RoleMember::PHOTO_DISK)->put('wie-is-wie/an.png', 'x');
        $this->member = Role::firstOrFail()->members()->create(['first_name' => 'An', 'last_name' => 'Janssens', 'position' => 0, 'photo_path' => 'wie-is-wie/an.png']);
    }

    public function test_deleting_a_member_removes_the_photo(): void
    {
        $this->member->delete();

        Storage::disk(RoleMember::PHOTO_DISK)->assertMissing('wie-is-wie/an.png');
    }

    public function test_the_photo_survives_a_rolled_back_delete(): void
    {
        try {
            DB::transaction(function () {
                $this->member->delete();

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
        }

        $this->assertNotNull(RoleMember::find($this->member->id));
        Storage::disk(RoleMember::PHOTO_DISK)->assertExists('wie-is-wie/an.png');
    }

    public function test_the_photo_goes_once_the_delete_is_committed(): void
    {
        DB::transaction(function () {
            $this->member->delete();

            Storage::disk(RoleMember::PHOTO_DISK)->assertExists('wie-is-wie/an.png');
        });

        Storage::disk(RoleMember::PHOTO_DISK)->assertMissing('wie-is-wie/an.png');
    }
}

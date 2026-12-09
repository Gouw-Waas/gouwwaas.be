<?php

namespace Tests\Feature;

use App\Models\AccountFunction;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountKindsTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_makes_admins_local_and_keeps_everyone_else_on_their_password(): void
    {
        $admin = User::factory()->admin()->create(['kind' => 'team']);
        $other = User::factory()->create(['kind' => 'local']);
        $token = $other->remember_token;

        $migration = require database_path('migrations/2026_12_08_130000_add_kind_and_account_functions.php');
        $migration::convertExistingUsers();

        $this->assertSame(User::KIND_LOCAL, $admin->refresh()->kind);
        $this->assertTrue($admin->isLocal());
        $this->assertSame(User::KIND_USER, $other->refresh()->kind);
        $this->assertTrue($other->usesPassword());
        $this->assertTrue(Hash::check('password', $other->password), 'nobody is locked out at deploy');
        $this->assertSame($token, $other->remember_token);
    }

    public function test_function_links_are_unique_per_account(): void
    {
        $user = User::factory()->create();
        $user->functionLinks()->create(['function_name' => 'GV']);

        $this->expectException(QueryException::class);
        $user->functionLinks()->create(['function_name' => 'GV']);
    }

    public function test_deleting_an_account_deletes_its_links(): void
    {
        $user = User::factory()->create();
        $user->functionLinks()->create(['function_name' => 'GV']);

        $user->delete();

        $this->assertSame(0, AccountFunction::count());
    }
}

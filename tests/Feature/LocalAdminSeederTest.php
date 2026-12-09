<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LocalAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_creates_the_single_local_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // safe to run twice

        $this->assertSame(1, User::count());
        $admin = User::sole();
        $this->assertSame('admin@gouwwaas.be', $admin->email);
        $this->assertTrue($admin->is_admin);
        $this->assertSame(User::KIND_LOCAL, $admin->kind);
        $this->assertTrue(Hash::check('password', $admin->password));
    }

    public function test_user_create_makes_a_local_fallback_admin(): void
    {
        $this->artisan('user:create', ['name' => 'Nood Admin', 'email' => 'nood@example.com'])
            ->expectsQuestion('Password', 'a-long-secret-1')
            ->expectsOutputToContain('Fallback admin nood@example.com created.')
            ->assertSuccessful();

        $user = User::where('email', 'nood@example.com')->firstOrFail();
        $this->assertSame(User::KIND_LOCAL, $user->kind);
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check('a-long-secret-1', $user->password));
    }
}

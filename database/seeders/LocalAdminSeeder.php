<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The only account in a local database: admin@gouwwaas.be / password (without passkeys,
 * so the password works).
 */
class LocalAdminSeeder extends Seeder
{
    public const EMAIL = 'admin@gouwwaas.be';

    public const PASSWORD = 'password';

    public function run(): void
    {
        $admin = User::firstOrNew(['email' => self::EMAIL]);

        // is_admin and kind can't be mass-assigned on purpose.
        $admin->forceFill([
            'name' => 'Beheerder',
            'password' => self::PASSWORD,
            'is_admin' => true,
            'kind' => User::KIND_LOCAL,
            'email_verified_at' => now(),
        ])->save();

        // A passkey would switch the password off: locally the password always works.
        $admin->passkeys()->delete();
    }
}

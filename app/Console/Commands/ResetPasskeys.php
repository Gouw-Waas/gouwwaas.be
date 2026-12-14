<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

/**
 * The way back in when every passkey of the fallback admin is lost: run over SSH, it deletes
 * the account's passkeys and prints a one-time link to choose a new password (not e-mailed).
 */
class ResetPasskeys extends Command
{
    protected $signature = 'passkeys:reset {email : E-mail address of the fallback admin}';

    protected $description = 'Delete the passkeys of a fallback admin and print a link to choose a new password';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->where('kind', User::KIND_LOCAL)->first();

        if (! $user) {
            $this->error('No fallback admin with that e-mail address.');

            return self::FAILURE;
        }

        $count = $user->passkeys()->count();
        $user->passkeys()->delete();
        $user->endSessions();

        $token = Password::broker()->createToken($user);
        $url = route('password.reset', ['token' => $token, 'email' => $user->email]);

        $this->info("Deleted {$count} passkey(s) of {$user->email} and logged the account out everywhere.");
        $this->line('Choose a new password here (the link works once and expires in '.config('auth.passwords.users.expire').' minutes):');
        $this->line($url);
        $this->line('Then add a new passkey on the profile page.');

        return self::SUCCESS;
    }
}

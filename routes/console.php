<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;

Artisan::command('user:create {name} {email}', function (string $name, string $email) {
    $password = $this->secret('Password');

    $user = new User([
        'name' => $name,
        'email' => $email,
        'password' => $password,
    ]);
    // Kind and admin flag are never mass-assigned: this is the only way to make a fallback admin.
    $user->forceFill(['kind' => User::KIND_LOCAL, 'is_admin' => true])->save();

    $this->info("Fallback admin {$user->email} created.");
})->purpose('Create a fallback admin (logs in with a password, not via the Groepsadmin)');

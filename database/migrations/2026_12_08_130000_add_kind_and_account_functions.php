<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Accounts are either "local" (a fallback admin with a password) or "team" (a shared account
     * that members reach through Keycloak). A team account is linked to the group/function
     * combinations whose holders may use it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('kind', 10)->default('team')->after('is_admin');
        });

        Schema::create('account_functions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('group_number', 10);
            $table->string('function_code', 100);
            $table->timestamps();

            $table->unique(['user_id', 'group_number', 'function_code']);
        });

        self::convertExistingUsers();
    }

    /**
     * Existing admins stay local accounts; everyone else becomes a team account with an
     * unusable password and no sessions, since members log in through Keycloak from now on.
     */
    public static function convertExistingUsers(): void
    {
        User::query()->where('is_admin', true)->update(['kind' => User::KIND_LOCAL]);

        User::query()->where('is_admin', false)->each(function (User $user) {
            $user->forceFill([
                'kind' => User::KIND_TEAM,
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
            ])->save();

            $user->endSessions();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_functions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

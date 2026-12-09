<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Accounts are "local" (a fallback admin with a password, managed on the server), "user"
     * (a password account managed on the website, never admin) or "team" (members reach it
     * through the Groepsadmin). A team belongs to one group and lists the function codes
     * within that group whose holders may use it.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('kind', 10)->default('user')->after('is_admin');
            $table->string('group_number', 10)->nullable()->after('kind');
        });

        Schema::create('account_functions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('function_code', 100);
            $table->timestamps();

            $table->unique(['user_id', 'function_code']);
        });

        self::convertExistingUsers();
    }

    /**
     * Existing admins become fallback admins; everyone else stays a password account
     * ("user") with the password they have, so nobody is locked out. An admin converts
     * each of them to a team when ready.
     */
    public static function convertExistingUsers(): void
    {
        User::query()->where('is_admin', true)->update(['kind' => User::KIND_LOCAL]);
        User::query()->where('is_admin', false)->update(['kind' => User::KIND_USER]);
    }

    public function down(): void
    {
        Schema::dropIfExists('account_functions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['kind', 'group_number']);
        });
    }
};

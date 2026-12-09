<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The organisation's code in the Groepsadmin (O3000P for Gouw Waas): a team can belong to it.
     */
    public function up(): void
    {
        Schema::table('organisation', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->after('name');
        });

        DB::table('organisation')->update(['code' => 'O3000P']);

        Schema::table('organisation', function (Blueprint $table) {
            $table->string('code', 10)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('organisation', function (Blueprint $table) {
            $table->dropColumn('code');
        });
    }
};

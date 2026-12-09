<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The districts' name, colour, Groepsadmin code and order move from config/gouw.php into
     * the districts table, so admins edit them on /districten. The set of districts stays fixed:
     * these four, keyed as before (scout_groups.district and the outlines use the key).
     */
    public function up(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->string('name')->nullable()->after('key');
            $table->string('color', 7)->nullable()->after('name');
            $table->string('code', 10)->nullable()->after('color');
            $table->unsignedInteger('position')->default(0)->after('code');
        });

        $now = now();
        foreach ([
            ['key' => 'klaas', 'name' => 'Klaas', 'color' => '#e0761a', 'code' => 'O3100D'],
            ['key' => 'lelie', 'name' => 'Lelie', 'color' => '#5c6a12', 'code' => 'O3300D'],
            ['key' => 'durme', 'name' => 'Durme', 'color' => '#1f7a8c', 'code' => 'O3200D'],
            ['key' => 'land-van-aymon', 'name' => 'Land van Aymon', 'color' => '#b23a48', 'code' => 'O3400D'],
        ] as $position => $district) {
            $exists = DB::table('districts')->where('key', $district['key'])->exists();

            DB::table('districts')->updateOrInsert(
                ['key' => $district['key']],
                $district + ['position' => $position, 'updated_at' => $now] + ($exists ? [] : ['created_at' => $now]),
            );
        }

        Schema::table('districts', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->string('color', 7)->nullable(false)->change();
            $table->string('code', 10)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('districts', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['name', 'color', 'code', 'position']);
        });
    }
};

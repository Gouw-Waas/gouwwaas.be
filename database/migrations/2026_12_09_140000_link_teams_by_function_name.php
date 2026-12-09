<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Teams link to functions by name (the Groepsadmin's omschrijving, e.g. "Groepsleiding")
     * instead of by code. Existing links keep their text: a code no longer matches anyone,
     * so an admin replaces it with the function's name on the team form.
     */
    public function up(): void
    {
        Schema::table('account_functions', function (Blueprint $table) {
            $table->renameColumn('function_code', 'function_name');
        });
    }

    public function down(): void
    {
        Schema::table('account_functions', function (Blueprint $table) {
            $table->renameColumn('function_name', 'function_code');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * On the participation certificate ("Bewijs van deelname aan vorming in het jeugdwerk"):
     * the group responsible for the activity and who is responsible for the training (the gouw
     * or one of its districts). Both needed for an activity with vormingsuren.
     */
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('organiser_group_id')->nullable()->after('training_hours')->constrained('scout_groups')->nullOnDelete();
            // 'gouw' or a district key from config/gouw.php.
            $table->string('training_lead', 50)->nullable()->after('organiser_group_id');
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organiser_group_id');
            $table->dropColumn('training_lead');
        });
    }
};

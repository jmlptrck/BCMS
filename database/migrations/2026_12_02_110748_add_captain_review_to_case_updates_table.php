<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('case_updates', function (Blueprint $table) {
            $table->boolean('requires_captain_review')->default(false);
            $table->unsignedBigInteger('reviewed_through_update_id')->nullable()->unique();
            $table->index(['case_id', 'requires_captain_review', 'id'], 'case_updates_captain_review_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('case_updates', function (Blueprint $table) {
            $table->dropUnique(['reviewed_through_update_id']);
            $table->dropIndex('case_updates_captain_review_index');
            $table->dropColumn(['requires_captain_review', 'reviewed_through_update_id']);
        });
    }
};

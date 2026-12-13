<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mediation_sessions', function (Blueprint $table): void {
            $table->dropColumn('location');
        });
    }

    /** Restore the column; original values require the pre-migration backup. */
    public function down(): void
    {
        Schema::table('mediation_sessions', function (Blueprint $table): void {
            $table->string('location')->nullable();
        });
    }
};

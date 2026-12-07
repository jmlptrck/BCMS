<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mediation_sessions', function (Blueprint $table) {
            $table->string('hearing_type')->default('Mediation');
        });
        DB::table('mediation_sessions')->whereIn('status', ['Pending Conciliation', 'Under Conciliation', 'For Documentation'])
            ->update(['hearing_type' => 'Conciliation']);
    }

    public function down(): void
    {
        // Keep the recorded hearing type for historical records.
    }
};

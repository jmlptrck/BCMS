<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->date('incident_date')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('cases')->whereNull('incident_date')->update([
            'incident_date' => DB::raw('complaint_date'),
        ]);

        Schema::table('cases', function (Blueprint $table) {
            $table->date('incident_date')->nullable(false)->change();
        });
    }
};

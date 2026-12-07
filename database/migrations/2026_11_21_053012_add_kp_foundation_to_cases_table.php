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
            $table->string('case_outcome')->default('Pending')->after('status');
            $table->dateTime('received_at')->nullable()->after('complaint_date');
            $table->dateTime('archived_at')->nullable()->after('resolution_required');
            $table->softDeletes();
        });

        DB::table('cases')
            ->where('status', 'Pending')
            ->update(['status' => 'Received', 'received_at' => DB::raw('complaint_date')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'case_outcome',
                'received_at',
                'archived_at',
            ]);
        });

        DB::table('cases')
            ->where('status', 'Received')
            ->update(['status' => 'Pending']);
    }
};

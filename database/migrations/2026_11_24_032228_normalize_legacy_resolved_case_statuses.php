<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('cases')
            ->where('status', 'Resolved')
            ->orderBy('id')
            ->chunkById(500, function ($cases): void {
                foreach ($cases as $case) {
                    DB::table('cases')->where('id', $case->id)->update([
                        'status' => 'Settled',
                        'case_outcome' => $case->case_outcome === 'Resolved' ? 'Settled' : $case->case_outcome,
                    ]);

                    DB::table('case_updates')->insert([
                        'case_id' => $case->id,
                        'user_id' => null,
                        'type' => 'status',
                        'message' => 'Legacy case status normalized from Resolved to Settled.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

        DB::table('cases')->where('case_outcome', 'Resolved')->update(['case_outcome' => 'Settled']);
        DB::table('mediation_sessions')->where('status', 'Resolved')->update(['status' => 'Settled']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Legacy status normalization cannot be reversed without restoring the database backup.');
    }
};

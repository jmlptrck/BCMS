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
        Schema::create('case_parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignId('resident_id')->constrained('residents')->cascadeOnDelete();
            $table->string('role');
            $table->boolean('is_primary')->default(false);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['case_id', 'resident_id', 'role']);
            $table->index(['case_id', 'role']);
        });

        $now = now();
        $complainants = DB::table('cases')
            ->select(['id as case_id', 'complainant_id as resident_id', 'created_by as added_by'])
            ->get();

        foreach ($complainants as $complainant) {
            DB::table('case_parties')->insert([
                'case_id' => $complainant->case_id,
                'resident_id' => $complainant->resident_id,
                'role' => 'complainant',
                'is_primary' => true,
                'added_by' => $complainant->added_by,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $respondents = DB::table('case_respondents')
            ->select(['case_id', 'resident_id'])
            ->get();

        foreach ($respondents as $respondent) {
            DB::table('case_parties')->insert([
                'case_id' => $respondent->case_id,
                'resident_id' => $respondent->resident_id,
                'role' => 'respondent',
                'is_primary' => false,
                'added_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('case_parties');
    }
};

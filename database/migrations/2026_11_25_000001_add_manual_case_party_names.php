<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->string('complainant_name')->nullable();
            $table->string('respondent_name')->nullable();
            $table->string('complainant_contact', 50)->nullable();
            $table->string('respondent_contact', 50)->nullable();
        });

        DB::table('cases')->orderBy('id')->each(function ($case) {
            $complainant = DB::table('residents')->find($case->complainant_id);
            $names = DB::table('case_respondents')->join('residents', 'residents.id', '=', 'case_respondents.resident_id')
                ->where('case_id', $case->id)->pluck('full_name')->implode(', ');
            DB::table('cases')->where('id', $case->id)->update([
                'complainant_name' => $complainant?->full_name,
                'complainant_contact' => $complainant?->contact_number,
                'respondent_name' => $names ?: null,
            ]);
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->unsignedBigInteger('complainant_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Preserve entered names and nullable resident links when rolling back.
    }
};

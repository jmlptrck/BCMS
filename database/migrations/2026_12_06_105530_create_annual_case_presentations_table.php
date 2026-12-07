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
        Schema::create('annual_case_presentations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('assessment_year')->index();
            $table->string('title');
            $table->text('performance_highlights')->nullable();
            $table->json('snapshot');
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Saved annual presentation packets must be preserved. Use a forward migration to change this table.');
    }
};

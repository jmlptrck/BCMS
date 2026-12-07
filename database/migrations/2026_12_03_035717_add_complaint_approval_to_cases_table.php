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
        Schema::table('cases', function (Blueprint $table) {
            $table->string('approval_status')->nullable()->index();
            $table->unsignedBigInteger('approval_reviewed_by')->nullable();
            $table->timestamp('approval_reviewed_at')->nullable();
            $table->text('approval_remarks')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('recommended_action')->nullable();
            $table->json('approval_checklist')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Complaint approval records must be preserved. Use a forward migration.');
    }
};

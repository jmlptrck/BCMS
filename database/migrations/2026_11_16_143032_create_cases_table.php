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
        Schema::create('cases', function (Blueprint $table) {
            $table->id();
            $table->string('case_number')->unique();
            $table->string('title');
            $table->foreignId('complainant_id')->constrained('residents')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('case_categories')->cascadeOnDelete();
            $table->string('status')->default('Pending');
            $table->date('incident_date');
            $table->date('complaint_date');
            $table->string('incident_location');
            $table->longText('complaint_description');
            $table->longText('initial_actions')->nullable();
            $table->string('supporting_document_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('resolution_required')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cases');
    }
};

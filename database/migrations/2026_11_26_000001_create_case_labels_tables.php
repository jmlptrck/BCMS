<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('labels', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('color', 7)->default('#800000');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('name');
        });

        Schema::create('case_labels', function (Blueprint $table) {
            $table->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
            $table->foreignId('label_id')->constrained('labels')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->primary(['case_id', 'label_id']);
        });

        Schema::create('label_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('label_id')->nullable()->constrained('labels')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action');
            $table->string('label_name');
            $table->string('label_color', 7)->nullable();
            $table->timestamps();
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropForeign(['archived_by']);
            $table->dropColumn('archived_by');
        });
        Schema::dropIfExists('label_audits');
        Schema::dropIfExists('case_labels');
        Schema::dropIfExists('labels');
    }
};

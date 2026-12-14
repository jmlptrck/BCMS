<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_case_presentations', function (Blueprint $table): void {
            $table->softDeletes()->index();
            $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('deleted_by_name')->nullable();
            $table->text('deletion_reason')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('annual_case_presentations')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Restore deleted LTIA packets before rolling back deletion support.');
        }
        Schema::table('annual_case_presentations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('deleted_by');
            $table->dropIndex(['deleted_at']);
            $table->dropColumn(['deleted_at', 'deleted_by_name', 'deletion_reason']);
        });
    }
};

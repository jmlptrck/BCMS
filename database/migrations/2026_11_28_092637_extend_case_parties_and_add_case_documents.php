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
            $table->longText('requested_relief')->nullable();
        });
        Schema::table('case_parties', function (Blueprint $table) {
            $table->unsignedBigInteger('resident_id')->nullable()->change();
            $table->string('full_name')->nullable();
            $table->text('address')->nullable();
            $table->string('contact_number', 50)->nullable();
            $table->string('capacity')->nullable();
            $table->boolean('active')->default(true);
        });
        DB::table('case_parties')->orderBy('id')->each(function ($party) {
            $resident = DB::table('residents')->find($party->resident_id);
            DB::table('case_parties')->where('id', $party->id)->update([
                'full_name' => $resident?->full_name, 'address' => $resident?->address,
                'contact_number' => $resident?->contact_number,
            ]);
        });
        DB::table('cases')->orderBy('id')->each(function ($case) {
            foreach (['complainant', 'respondent'] as $role) {
                $name = $case->{$role.'_name'};
                $parties = DB::table('case_parties')->where('case_id', $case->id)->where('role', $role)->orderBy('id')->get();
                if (filled($name) && $name !== $parties->pluck('full_name')->implode(', ')) {
                    DB::table('case_parties')->whereIn('id', $parties->pluck('id'))->update(['active' => false]);
                    $parties = collect();
                }
                if ($parties->isEmpty() && filled($name)) {
                    DB::table('case_parties')->insert([
                        'case_id' => $case->id, 'role' => $role, 'full_name' => $name,
                        'contact_number' => $case->{$role.'_contact'}, 'is_primary' => true,
                        'active' => true, 'added_by' => $case->created_by,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                } elseif ($parties->isNotEmpty()) {
                    DB::table('case_parties')->where('id', $parties->first()->id)->update(['is_primary' => true]);
                }
            }
        });
        Schema::create('case_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();
            $table->foreignId('hearing_id')->nullable()->constrained('mediation_sessions')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('case_parties')->restrictOnDelete();
            $table->string('type');
            $table->unsignedInteger('revision');
            $table->string('status')->default('Prepared');
            $table->json('snapshot');
            $table->longText('html');
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['case_id', 'type', 'revision']);
        });
        Schema::create('document_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_document_id')->constrained('case_documents')->cascadeOnDelete();
            $table->string('kind');
            $table->json('details');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('summons_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_document_id')->constrained('case_documents')->restrictOnDelete();
            $table->foreignId('case_id')->constrained('cases')->restrictOnDelete();
            $table->foreignId('hearing_id')->constrained('mediation_sessions')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('case_parties')->restrictOnDelete();
            $table->string('status');
            $table->dateTime('attempted_at')->nullable();
            $table->string('method')->nullable();
            $table->string('recipient')->nullable();
            $table->string('officer')->nullable();
            $table->text('remarks')->nullable();
            $table->text('acknowledgment')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Official records must be preserved. Use a forward migration to change this schema.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $captainAccounts = DB::table('users')
                ->where('role', 'Barangay Captain')
                ->get(['id', 'email']);

            if ($captainAccounts->isEmpty()) {
                return;
            }

            $userIds = $captainAccounts->pluck('id')->all();
            $emails = $captainAccounts->pluck('email')->all();

            if (Schema::hasColumn('cases', 'approval_reviewed_by')) {
                DB::table('cases')->whereIn('approval_reviewed_by', $userIds)->update(['approval_reviewed_by' => null]);
            }

            DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            DB::table('password_reset_tokens')->whereIn('email', $emails)->delete();
            DB::table('users')->whereIn('id', $userIds)->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Removed Captain accounts must not be recreated automatically.');
    }
};

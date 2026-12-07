<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class SqliteMigrationBackup
{
    public function backup(): ?string
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return null;
        }

        return app(DatabaseBackupService::class)->create('Pre-update')['path'];
    }
}

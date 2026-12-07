<?php

namespace App\Console\Commands;

use App\Services\SqliteMigrationBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Native\Desktop\NativeServiceProvider;
use RuntimeException;
use Throwable;

class UpgradeDocuments extends Command
{
    protected $signature = 'app:upgrade-documents
        {--native : Upgrade the existing NativePHP development database}
        {--database-path= : Absolute path of an existing SQLite runtime database}';

    protected $description = 'Back up, migrate and verify complaint document tables without clearing records';

    public function handle(SqliteMigrationBackup $backup): int
    {
        try {
            if ($path = $this->option('database-path')) {
                if ($this->option('native')) {
                    throw new RuntimeException('Use either --native or --database-path, not both.');
                }
                $path = realpath($path);
                if (! $path || ! is_file($path)) {
                    throw new RuntimeException('The specified SQLite database must already exist.');
                }
                config(['database.connections.document_upgrade' => [
                    'driver' => 'sqlite', 'database' => $path, 'foreign_key_constraints' => true,
                ], 'database.default' => 'document_upgrade']);
                DB::purge('document_upgrade');
            } elseif ($this->option('native')) {
                if (config('app.debug') && ! is_file(database_path('nativephp.sqlite'))) {
                    throw new RuntimeException('No existing NativePHP development database was found.');
                }
                (new NativeServiceProvider($this->laravel))->rewriteDatabase();
            }
            $db = DB::connection();
            $schema = $db->getSchemaBuilder();
            $before = $schema->hasTable('cases') ? $db->table('cases')->orderBy('id')->get() : collect();
            $usersBefore = $db->table('users')->orderBy('id')->get();
            $this->line('Active database: '.collect($db->select('PRAGMA database_list'))->firstWhere('name', 'main')->file);
            $this->line('Verified backup: '.($backup->backup() ?? 'in-memory database'));
            if ($this->call('migrate', ['--force' => true, '--no-interaction' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            foreach ($before as $row) {
                $after = $db->table('cases')->find($row->id);
                foreach ((array) $row as $column => $value) {
                    if (! $after || $after->{$column} !== $value) {
                        throw new RuntimeException('Case preservation verification failed. Retain the backup and review before continuing.');
                    }
                }
            }
            if ($db->table('users')->orderBy('id')->get()->toJson() !== $usersBefore->toJson()) {
                throw new RuntimeException('User preservation verification failed. Retain the backup and review before continuing.');
            }
            foreach (['case_documents', 'document_events', 'summons_services', 'case_parties'] as $table) {
                if (! $schema->hasTable($table)) {
                    throw new RuntimeException('Required document table missing: '.$table);
                }
            }
            if ($db->select('PRAGMA foreign_key_check') !== []) {
                throw new RuntimeException('Foreign key verification failed.');
            }
            if ($db->selectOne('PRAGMA integrity_check')->integrity_check !== 'ok') {
                throw new RuntimeException('Database integrity verification failed.');
            }
            $this->info('Document schema verified. All '.count($before).' existing case rows preserved.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}

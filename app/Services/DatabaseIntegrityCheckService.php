<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

class DatabaseIntegrityCheckService
{
    public function __construct(private readonly DatabaseBackupService $backups) {}

    /** @return array{completed_at:string,status:string,checks:list<array{name:string,status:string,findings:list<array{status:string,record_id:?string,issue:string,recommendation:string}>}>} */
    public function run(?int $userId): array
    {
        $checks = [];
        $databaseFindings = [];

        try {
            $integrityRows = DB::select('PRAGMA integrity_check');
            foreach ($integrityRows as $row) {
                $message = (string) array_values((array) $row)[0];
                if ($message !== 'ok') {
                    $databaseFindings[] = $this->finding('Failed', null, $message, 'Stop database writes and restore from a verified backup or request technical support.');
                }
            }
            if ($databaseFindings === []) {
                $databaseFindings[] = $this->finding('Passed', null, 'SQLite integrity_check returned ok.', 'No action required.');
            }
        } catch (Throwable $exception) {
            $databaseFindings[] = $this->finding('Failed', null, 'SQLite integrity check could not complete.', 'Check the database file and available storage, then retry.');
        }
        $checks[] = $this->check('Database integrity', $databaseFindings);

        $quickCheckFindings = [];
        try {
            $quickCheckRows = DB::select('PRAGMA quick_check');
            foreach ($quickCheckRows as $row) {
                $message = (string) array_values((array) $row)[0];
                if ($message !== 'ok') {
                    $quickCheckFindings[] = $this->finding('Failed', null, $message, 'Stop database writes and restore from a verified backup or request technical support.');
                }
            }
            if ($quickCheckFindings === []) {
                $quickCheckFindings[] = $this->finding('Passed', null, 'SQLite quick_check returned ok.', 'No action required.');
            }
        } catch (Throwable $exception) {
            $quickCheckFindings[] = $this->finding('Not Checked', null, 'SQLite quick check could not complete.', 'Check the database file and available storage, then retry.');
        }
        $checks[] = $this->check('Database quick check', $quickCheckFindings);

        $schemaFindings = [];
        $requiredTables = [
            'users' => ['id', 'email', 'password', 'role', 'status'],
            'cases' => ['id', 'case_number', 'title', 'category_id', 'complaint_date', 'complainant_name', 'respondent_name', 'status'],
            'case_categories' => ['id', 'name'],
            'case_parties' => ['id', 'case_id', 'role', 'full_name'],
            'case_labels' => ['case_id', 'label_id'],
            'mediation_sessions' => ['id', 'case_id', 'scheduled_at', 'status'],
            'resolutions' => ['id', 'case_id'],
            'case_documents' => ['id', 'case_id', 'type', 'revision', 'html', 'snapshot'],
            'annual_case_presentations' => ['id', 'assessment_year', 'snapshot'],
            'migrations' => ['migration'],
        ];
        foreach ($requiredTables as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $schemaFindings[] = $this->finding('Failed', null, "Required table {$table} is missing.", 'Use the matching BCMS release migration after creating a verified backup.');

                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $schemaFindings[] = $this->finding('Failed', null, "Required column {$table}.{$column} is missing.", 'Use the matching BCMS release migration after creating a verified backup.');
                }
            }
        }
        if ($this->hasColumns('migrations', ['migration'])) {
            $appliedMigrations = DB::table('migrations')->pluck('migration')->all();
            $availableMigrations = collect(glob(database_path('migrations').'/*.php') ?: [])->map(fn (string $path): string => pathinfo($path, PATHINFO_FILENAME))->all();
            foreach (array_diff($availableMigrations, $appliedMigrations) as $migration) {
                $schemaFindings[] = $this->finding('Warning', null, "Migration {$migration} has not been applied.", 'Review the release notes and take a verified backup before applying migrations.');
            }
        }
        if ($schemaFindings === []) {
            $schemaFindings[] = $this->finding('Passed', null, 'Required BCMS tables are present.', 'No action required.');
        }
        $checks[] = $this->check('Required schema', $schemaFindings);

        $foreignKeyFindings = [];
        try {
            $violations = DB::select('PRAGMA foreign_key_check');
            foreach ($violations as $violation) {
                $foreignKeyFindings[] = $this->finding('Failed', (string) $violation->rowid, "Foreign key violation in {$violation->table} referencing {$violation->parent}.", 'Review the identified relationship; do not remove records automatically.');
            }
            if ($foreignKeyFindings === []) {
                $foreignKeyFindings[] = $this->finding('Passed', null, 'No foreign key violations were found.', 'No action required.');
            }
        } catch (Throwable $exception) {
            $foreignKeyFindings[] = $this->finding('Not Checked', null, 'Foreign key integrity could not be checked.', 'Confirm that the migrations table and SQLite connection are available.');
        }
        $foreignKeyEnabled = (int) (DB::selectOne('PRAGMA foreign_keys')->foreign_keys ?? 0) === 1;
        if (! $foreignKeyEnabled) {
            $foreignKeyFindings[] = $this->finding('Warning', null, 'Foreign key enforcement is disabled on the active connection.', 'Enable SQLite foreign key enforcement for application connections.');
        }
        $checks[] = $this->check('Foreign key integrity', $foreignKeyFindings);

        $caseFindings = [];
        $catalogFindings = [];
        $documentFindings = [];
        $packetFindings = [];
        if ($this->hasColumns('cases', ['id', 'case_number', 'title', 'complainant_name', 'respondent_name', 'category_id'])) {
            $this->appendDuplicateFindings($caseFindings, 'cases', 'case_number', 'Duplicate case numbers', 'Review case numbers and preserve the official register sequence.');
            foreach (DB::table('cases')->where(fn ($query) => $query->whereNull('title')->orWhereRaw("trim(title) = ''"))->limit(100)->get(['id']) as $row) {
                $caseFindings[] = $this->finding('Warning', (string) $row->id, 'Case title is empty.', 'Review the case record and enter the correct title.');
            }
            foreach (DB::table('cases')->where(fn ($query) => $query->whereNull('complainant_name')->orWhereRaw("trim(complainant_name) = ''")
                ->orWhereNull('respondent_name')->orWhereRaw("trim(respondent_name) = ''"))->limit(100)->get(['id']) as $row) {
                $caseFindings[] = $this->finding('Warning', (string) $row->id, 'Case is missing complainant or respondent name data.', 'Review the case party information and update only after confirming the source record.');
            }
            foreach (DB::table('cases')->leftJoin('case_categories', 'cases.category_id', '=', 'case_categories.id')
                ->whereNull('case_categories.id')->limit(100)->get(['cases.id']) as $row) {
                $caseFindings[] = $this->finding('Warning', (string) $row->id, 'Case category reference is missing or invalid.', 'Review the case category and preserve the current case history.');
            }
        }
        if ($this->hasColumns('case_categories', ['id', 'name'])) {
            $this->appendDuplicateFindings($catalogFindings, 'case_categories', 'name', 'Duplicate category names', 'Review category names and merge only after confirming affected case references.');
        }
        if ($this->hasColumns('labels', ['id', 'name'])) {
            $this->appendDuplicateFindings($catalogFindings, 'labels', 'name', 'Duplicate label names', 'Review label names and case assignments before making changes.');
        }
        if ($this->hasColumns('case_labels', ['case_id', 'label_id'])) {
            foreach (DB::table('case_labels')->select('case_id', 'label_id')->groupBy('case_id', 'label_id')->havingRaw('COUNT(*) > 1')->limit(100)->get() as $row) {
                $catalogFindings[] = $this->finding('Warning', "case:{$row->case_id},label:{$row->label_id}", 'Duplicate case-label relationship.', 'Review the relationship; do not remove records automatically.');
            }
        }
        if ($this->hasColumns('case_documents', ['id', 'html', 'snapshot'])) {
            foreach (DB::table('case_documents')->whereNull('html')->whereNull('snapshot')->limit(100)->get(['id']) as $row) {
                $documentFindings[] = $this->finding('Warning', (string) $row->id, 'Document has no saved HTML or snapshot content.', 'Check the historical document record and any associated revision before repair.');
            }
        }
        if ($this->hasColumns('document_events', ['case_document_id', 'kind', 'details']) && $this->hasColumns('case_documents', ['id'])) {
            foreach (DB::table('document_events')->join('case_documents', 'case_documents.id', '=', 'document_events.case_document_id')
                ->where('document_events.kind', 'Attachment')->limit(500)->get(['case_documents.id', 'document_events.details']) as $row) {
                $attachment = json_decode((string) $row->details, true);
                $attachmentPath = is_array($attachment) ? ($attachment['path'] ?? null) : null;
                if (is_string($attachmentPath) && $attachmentPath !== '' && ! Storage::disk('local')->exists($attachmentPath)) {
                    $documentFindings[] = $this->finding('Warning', (string) $row->id, 'A saved document attachment file is missing.', 'Check the approved file backup or source scan before attempting recovery.');
                }
            }
        }
        foreach ([
            'cases' => 'supporting_document_path',
            'case_assessments' => 'supporting_document_path',
            'resolutions' => 'signed_document_path',
        ] as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull($column)->limit(1000)->get(['id', $column]) as $row) {
                $path = (string) $row->{$column};
                if ($path !== '' && ! Storage::disk('local')->exists($path)) {
                    $documentFindings[] = $this->finding('Warning', (string) $row->id, 'A supporting or signed document file is missing.', 'Check the protected file backup or source document before attempting recovery.');
                }
            }
        }
        if ($this->hasColumns('annual_case_presentations', ['id', 'snapshot'])) {
            foreach (DB::table('annual_case_presentations')->get(['id', 'snapshot']) as $row) {
                try {
                    if (! is_array(json_decode((string) $row->snapshot, true, 512, JSON_THROW_ON_ERROR))) {
                        throw new RuntimeException('Invalid snapshot shape.');
                    }
                } catch (JsonException|RuntimeException $exception) {
                    $packetFindings[] = $this->finding('Warning', (string) $row->id, 'Saved LTIA snapshot is not valid JSON data.', 'Preserve the historical packet and investigate a copy before attempting recovery.');
                }
            }
        }
        foreach ([
            'Case records' => $caseFindings,
            'Categories and labels' => $catalogFindings,
            'Documents and attachments' => $documentFindings,
            'LTIA snapshots' => $packetFindings,
        ] as $name => $findings) {
            if ($findings === []) {
                $findings[] = $this->finding('Passed', null, "No issues were found in {$name}.", 'No action required.');
            }
            $checks[] = $this->check($name, $findings);
        }

        $backupHistory = $this->backups->history();
        $latestBackup = collect($backupHistory)->first(fn (array $entry): bool => ($entry['destination'] ?? '') === 'Local');
        $backupFinding = ! $latestBackup
            ? $this->finding('Not Checked', null, 'No local backup is recorded.', 'Create and verify an encrypted backup.')
            : (($latestBackup['result'] ?? '') === 'Successful' && ($latestBackup['verified'] ?? false)
                ? $this->finding('Passed', null, 'The latest local backup is recorded as verified.', 'No action required.')
                : $this->finding('Warning', null, 'The latest local backup is not recorded as verified and successful.', 'Verify the backup or create a new encrypted backup.'));
        $checks[] = $this->check('Latest backup verification', [$backupFinding]);

        $status = collect($checks)->contains(fn (array $check): bool => $check['status'] === 'Failed')
            ? 'Failed'
            : (collect($checks)->contains(fn (array $check): bool => $check['status'] === 'Warning' || $check['status'] === 'Not Checked') ? 'Warning' : 'Passed');
        $report = ['completed_at' => now()->toIso8601String(), 'status' => $status, 'checks' => $checks];
        $this->storeReport($report);
        if (Schema::hasTable('maintenance_activities')) {
            DB::table('maintenance_activities')->insert([
                'user_id' => $userId,
                'event' => 'Database integrity check',
                'description' => "Read-only integrity check completed: {$status}.",
                'created_at' => now(),
            ]);
        }

        return $report;
    }

    /** @return array<string, mixed>|null */
    public function latest(): ?array
    {
        $path = $this->reportPath();
        if (! is_file($path)) {
            return null;
        }
        $report = json_decode((string) file_get_contents($path), true);

        return is_array($report) ? $report : null;
    }

    /** @param list<array{status:string,record_id:?string,issue:string,recommendation:string}> $findings
     * @return array{name:string,status:string,findings:list<array{status:string,record_id:?string,issue:string,recommendation:string}>}
     */
    private function check(string $name, array $findings): array
    {
        $status = collect($findings)->contains(fn (array $finding): bool => $finding['status'] === 'Failed')
            ? 'Failed'
            : (collect($findings)->contains(fn (array $finding): bool => $finding['status'] === 'Warning' || $finding['status'] === 'Not Checked') ? 'Warning' : 'Passed');

        return compact('name', 'status', 'findings');
    }

    /** @return array{status:string,record_id:?string,issue:string,recommendation:string} */
    private function finding(string $status, ?string $recordId, string $issue, string $recommendation): array
    {
        return ['status' => $status, 'record_id' => $recordId, 'issue' => $issue, 'recommendation' => $recommendation];
    }

    /** @param list<array{status:string,record_id:?string,issue:string,recommendation:string}> $findings */
    private function appendDuplicateFindings(array &$findings, string $table, string $column, string $description, string $recommendation): void
    {
        foreach (DB::table($table)->selectRaw("MIN(id) AS record_id, LOWER(TRIM({$column})) AS normalized_value")
            ->groupByRaw("LOWER(TRIM({$column}))")
            ->havingRaw("LOWER(TRIM({$column})) <> '' AND COUNT(*) > 1")
            ->limit(100)->get() as $row) {
            $findings[] = $this->finding('Warning', (string) $row->record_id, $description.'.', $recommendation);
        }
    }

    /** @param array<string, mixed> $report */
    private function storeReport(array $report): void
    {
        $path = $this->reportPath();
        if (file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('The integrity report could not be saved.');
        }
        @chmod($path, 0600);
    }

    private function reportPath(): string
    {
        return $this->backups->backupDirectory().DIRECTORY_SEPARATOR.'latest-integrity-report.json';
    }

    /** @param list<string> $columns */
    private function hasColumns(string $table, array $columns): bool
    {
        return Schema::hasTable($table) && collect($columns)->every(fn (string $column): bool => Schema::hasColumn($table, $column));
    }
}

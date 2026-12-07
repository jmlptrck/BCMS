# Deployment database cleanup

## Files added or changed

- [CleanDatabase command](app/Console/Commands/CleanDatabase.php): automatically discovered by Laravel as `app:clean-database`.
- [Command tests](tests/Feature/CleanDatabaseCommandTest.php): isolated, temporary, file-backed SQLite databases and fake attachment storage. No test uses the application databases for cleanup.
- [.gitignore](.gitignore): ignores `cleanup-backups` directories.
- This guide.

No migrations, application features, interface designs, credentials, seeders or workflow were changed. No actual cleanup was run on an application database.

## Scope

There is no dummy/test flag in the existing schema. This is an explicit **deployment reset of all transactional data**, not a classifier that distinguishes real cases from dummy cases. Review the preview before confirming. Every user other than `admin@barangay.gov` is removed, including accounts that might otherwise be legitimate personnel.

The command requires exactly one matching administrator with the Administrator role, Active status and a recognized password hash. It preserves that entire database row, including ID, existing password hash, certificate authorization, permissions-related attributes and timestamps. It does not reseed or reset the password.

Cleared tables, in dependency order, if present:

1. `session_members`
2. `case_certificates`
3. `case_referrals`
4. `case_outcomes`
5. `case_assessments`
6. `case_updates`
7. `resolutions`
8. `case_parties`
9. `case_respondents`
10. `mediation_sessions`
11. `cases`, including soft-deleted cases
12. `residents`
13. `notifications` (optional; no notification table currently exists in the project migrations)
14. `jobs`, `job_batches`, `failed_jobs`
15. `sessions`, `password_reset_tokens`
16. `users`, except the original administrator

Preserved: `case_categories`, `system_settings`, `migrations`, role/permission definitions in configuration, and other reference tables. The user sequence and reference-table sequences are preserved. SQLite sequences are reset only for fully cleared tables. Clearing all cases lets the existing case-number generator restart at `BRJ-<current year>-0001`.

Unrecognized populated tables with foreign keys into the cleanup tables cause the command to stop for review, preventing accidental cascade deletion of new reference data.

## Database and NativePHP locations

The command interrogates `PRAGMA database_list` on Laravel's actual default connection. It does not select a database based on which files happen to exist. Non-SQLite connections, in-memory databases and existing transactions are rejected.

Inspection found these distinct locations:

- Current ordinary CLI connection: `D:/Code/Systems/barangay-justice/database/database.sqlite`.
- NativePHP debug/development provider: `database/nativephp.sqlite` under the project. The installed NativePHP provider explicitly uses this file in debug mode.
- Existing Electron user-data database: `C:/Users/patri/AppData/Roaming/barangay-complaint-tracking-dev/database/database.sqlite`. Its matching user-data storage directory also exists. The packaged production application can use another user-data directory according to its final application name and Windows user.

The application SQLite configuration respects `NATIVEPHP_DATABASE_PATH`; the NativePHP runtime can also replace the default connection. Packaged NativePHP uses the Electron user-data database and rewrites storage paths. **Never assume cleaning the ordinary CLI database also cleans either NativePHP database.** Always review the printed active database and attachment root.

## Manual use

Close the desktop application and stop web servers, queue workers and other processes using the target database/files. Run from the Laravel project root in an interactive PowerShell terminal.

Preview the current application connection:

```powershell
php artisan app:clean-database --dry-run
```

Only after reviewing its database path, attachment root and deletion counts:

```powershell
php artisan app:clean-database
```

Answer `yes` to the explicit confirmation to proceed. The default is cancellation. `--no-interaction` refuses the actual cleanup; there is no force option. Dry run creates neither backups nor cleanup changes.

For an offline NativePHP database, set the database path in a fresh ordinary CLI shell and explicitly supply its corresponding **attachment disk root**, not merely its storage directory. For the observed development user-data directory, the default local disk root is `storage/app/private`:

```powershell
$env:NATIVEPHP_DATABASE_PATH = 'C:/Users/patri/AppData/Roaming/barangay-complaint-tracking-dev/database/database.sqlite'
php artisan app:clean-database --dry-run --attachment-root='C:/Users/patri/AppData/Roaming/barangay-complaint-tracking-dev/storage/app/private'
```

Confirm those paths belong to the intended installation. Then manually run the same command without `--dry-run` and answer its confirmation. An explicit attachment root must already exist; the command will not create it. Substitute the actual production user's paths for an installed release. Cached Laravel configuration or an active NativePHP runtime may override environment settings, so the command's printed database path is authoritative. Do not proceed if it differs from the intended target.

When finished, remove the temporary override from that PowerShell shell:

```powershell
Remove-Item Env:NATIVEPHP_DATABASE_PATH
```

Do not rerun the seeder afterward: the existing seeder updates the administrator password and recreates the secretary account.

## Backups, attachments and rollback

After confirmation, the command reserves the SQLite writer with `BEGIN IMMEDIATE` and checks that the preview's counts, administrator and attachment associations have not changed. It creates:

```text
<active database directory>/cleanup-backups/<timestamp>-<UUID>/
    database.sqlite
    manifest.json
    attachments/
        cases/...
        assessments/...
        resolutions/...
```

The backup directory must be writable. A separate SQLite reader uses `VACUUM INTO`, so committed WAL data is included. The backup must pass integrity verification before deletion begins. Linked files are copied and hash-verified first.

Only files referenced by `cases.supporting_document_path`, `case_assessments.supporting_document_path` and `resolutions.signed_document_path` are eligible. Paths must stay inside the selected local disk root and match their expected upload directory. Missing files are skipped; unsafe paths stop the command. Unrelated or orphan files are not guessed at or deleted.

CFA text is stored in `case_certificates` and is cleared there. The export controller does not retain a persistent path for user-selected exported PDFs, so arbitrary exported PDFs and temporary/unassociated files are intentionally left alone. File-based sessions, logs and caches are also not broadly erased.

All row deletions and sequence resets are transactional with foreign-key enforcement enabled. Before commit, the command verifies that all intended records are gone, the administrator row is identical, and `foreign_key_check` is clean. Attachment deletion occurs after database checks, with verified copies retained. On an error, database changes roll back and already-removed files are restored from those copies; any restoration failure is reported with its backup path.

Keep backups outside the release package before building the EXE. Git ignore rules do not control NativePHP packaging, and backups contain the original data. For recovery after a completed cleanup, stop the application and restore the verified database and attachment copies to their manifest locations using an SQLite-aware restore procedure; do not overwrite a live database or leave old WAL/SHM sidecars beside a restored file.

## Verification

- **93 tests passed, 690 assertions**, including 13 dedicated cleanup tests and all 80 existing application tests.
- Tested actual SQLite file resolution, byte-unchanged dry run, no-backup cancellation, noninteractive refusal, missing/inactive administrator rejection, unknown dependents, unsafe attachment paths, backup failure, rollback on a simulated SQL error, WAL backup of soft-deleted cases, sequence reset, preserved password login, unchanged reference data, attachment backups, unassociated-file preservation and explicit offline NativePHP storage targeting.
- After test cleanup, administrator login succeeds, dashboard renders its empty state, hearing calendar receives an empty event collection, and there are no foreign-key violations.
- Laravel Pint and editor diagnostics pass for the new PHP files.
- A real **dry run only** verified the ordinary CLI database and original administrator (ID 1). It previewed zero cases, one resident, one other user and two database sessions. It created no real backup and deleted no application records.
- The installed Windows EXE was not launched or rebuilt as part of this task.

To rerun only the isolated cleanup tests:

```powershell
php artisan test --compact --filter=CleanDatabaseCommandTest
```

# Barangay complaint documents implementation and usage

The complaint workflow now supports multiple directly entered parties, separate requested relief, five printable barangay forms, document revisions, notice receipts, summons service attempts, and private signed scans. Existing CFA eligibility, approval, issuance, case resolution, closure, labels, and archive workflows remain in place.

## Using the document workflow

1. Open Settings. Confirm the barangay name, province, city, current authorized official name and title, and document paper size. Official names are required before preparing the new forms. No sample official name is supplied automatically.
2. Register a complaint. Enter at least one complainant and respondent. Use Add Complainant or Add Respondent for more parties; remove additional rows before saving when needed. Enter addresses or puroks, optional contacts and representative capacities, complaint details, and separate requested relief. The case number is assigned on save.
3. Open the case and select Documents. Prepare Reklamo and open its preview.
4. Schedule a hearing through the existing hearing workflow. In Documents, select the hearing to prepare Pahibalo sa Husay. Select both a hearing and an individual respondent to prepare each summons.
5. Use Preview, Print, or Save as PDF. Native print and local save dialogs require the desktop app. Browser print is also available for the individual preview. Select a related document in “Print together with” to export a packet, such as summons and Reklamo.
6. Record issuance explicitly in the document preview. For a notice, record the actual receipt date, time, recipient, and details after issuance. Receipt creates a new printable revision and retains the earlier notice content.
7. For an issued summons, record each service attempt separately. Choose Pending, Unsuccessful, or Completed. An actual attempt requires its date, time and serving officer; unsuccessful service requires remarks. Completed service requires a method, with the recipient required for dwelling or office service. Enter acknowledgment information only when actually recorded.
8. In Documents, select a recorded service attempt to prepare Officer’s Return. Pending and unsuccessful attempts print their recorded state without asserting completed service.
9. Record the actual agreement through the existing authorized resolution workflow. A successful settlement with entered agreement terms enables Malinawong Kasabutan. Generation itself never settles or closes a case.
10. Attach signed PDF, JPG, or PNG scans to the relevant revision, up to 20 MB each. Attaching a scan does not mark the document signed. Record signing separately when confirmed.
11. Use the existing Referral & CFA and Case Closure tabs for their authorized actions. Archived or closed cases retain document previews, exports, revisions, activity, and scans; new document activity is blocked.

Prepared documents retain their HTML and data snapshots. Preparing another revision does not replace earlier content when case details, hearing dates, party names, or settings change. Removing a party from the active complaint retains the historical party row. Legacy combined name text is preserved as recorded rather than guessed or split at commas.

## Database migration and backup

The additive [migration](../database/migrations/2026_11_28_092637_extend_case_parties_and_add_case_documents.php) adds requested relief, extends the existing case parties table, backfills recorded names and resident information, and creates case documents, document events, and summons service tables. Existing settlement and CFA tables are reused.

Both local databases were backed up with SQLite VACUUM INTO and integrity-checked before migration on November 28, 2026:

- [Laravel development database](../database/database.sqlite)
- [NativePHP development database](../database/nativephp.sqlite)
- [Verified migration backups](../database/migration-backups/)

Both databases contained zero case rows at upgrade time. No cleanup command was run against either database. A separate populated SQLite test verifies preservation of every original case field, manual names, comma-containing names, resident links, and the pre-migration backup.

For another checkout, run these commands from the application root:

```sh
php artisan app:upgrade-documents --no-interaction
php artisan app:upgrade-documents --native --no-interaction
```

The native option targets the existing NativePHP development database. The command reports its actual connection path, verifies the backup, runs pending migrations, compares existing case contents, and checks required tables and foreign keys. Migration rollback deliberately refuses to discard official data; use a forward migration for later schema changes.

The app version default is now 1.0.2 so packaged updates can run NativePHP migrations. If a release overrides the version through its environment, increase that version too. The application also backs up the active SQLite connection before actual upward migrations outside tests. A packaged installation and its machine-specific runtime database still require a deployment check; the local NativePHP development database was verified directly.

Migration backups are ignored by source control. Signed scans stay on the private local filesystem. The existing destructive test-data cleanup command recognizes the new dependent tables and scan attachments; its interactive confirmation and backup protections remain in place. It must only be used on a reviewed disposable dataset.

## Verification results

- Full isolated PHPUnit suite: 112 tests passed, 967 assertions.
- Added coverage: single and multiple parties, validation, long complaint text, requested relief, all five forms, hearing snapshots, individual summons, all four service methods, repeated attempts, pending and unsuccessful returns, actual settlement terms, immutable earlier content, receipt revisions, private scans, escaping, authorization, cross-case references, and document access after closure or archiving.
- Populated SQLite upgrade: existing case values and resident links preserved; pre-upgrade backup integrity verified.
- Native printing and PDF saving: mocked NativePHP HTTP integration verifies PDF bytes, local saving, combined packets, and unchanged workflow states. A physical printer and a real Electron PDF export remain to be checked on the target Windows machine.
- Browser layout inspection: all five fictional sample previews loaded without horizontal overflow. Long text can continue onto additional pages; signature and attestation blocks avoid splitting internally.
- Production Vite build, Blade compilation, route registration, PHP formatting, and editor diagnostics passed. Pint was run on the changed files because this folder has no Git metadata for its dirty-file option.

## Barangay verification before deployment

Confirm the actual paper size. A4 is the fallback; Letter, Legal at 8.5 by 14 inches, and Folio at 8.5 by 13 inches are configurable. Check margins and signature space using a physical print at the selected size. Custom PDF dimensions use the units in the [Electron printToPDF API](https://www.electronjs.org/docs/latest/api/web-contents#contentsprinttopdfoptions).

Verify the small-text settlement opening phrase “sa hinigala ug malinawong nga pamaagi” and the spelling in its Pagmatuod paragraph against the original paper. Review the transcribed forms with the barangay before official use. The forms preserve the supplied Cebuano or English text, their signature sections, and the KP #8 marking. Sample private names, agreement terms, signatures, and case details were not installed as template data or seed data. Printed names identify signatories; the system does not insert signatures or the sample’s signed markings.

## Application file inventory

| Area | Added or modified files |
| --- | --- |
| Schema | [Document and party migration](../database/migrations/2026_11_28_092637_extend_case_parties_and_add_case_documents.php) |
| Models | [CaseModel](../app/Models/CaseModel.php), [CaseParty](../app/Models/CaseParty.php), [CaseDocument](../app/Models/CaseDocument.php) |
| Controllers | [CaseController](../app/Http/Controllers/CaseController.php), [CaseDocumentController](../app/Http/Controllers/CaseDocumentController.php), [CaseCertificateController](../app/Http/Controllers/CaseCertificateController.php), [SettingController](../app/Http/Controllers/SettingController.php) |
| Services and upgrade | [CaseDocumentService](../app/Services/CaseDocumentService.php), [SqliteMigrationBackup](../app/Services/SqliteMigrationBackup.php), [UpgradeDocuments](../app/Console/Commands/UpgradeDocuments.php), [AppServiceProvider](../app/Providers/AppServiceProvider.php) |
| Cleanup | [CleanDatabase](../app/Console/Commands/CleanDatabase.php) |
| Case registration | [Create](../resources/views/cases/create.blade.php), [Edit](../resources/views/cases/edit.blade.php), [Party fields](../resources/views/cases/_party-fields.blade.php), [Complaint fields](../resources/views/cases/_complaint-details.blade.php) |
| Case workspace and forms | [Case details](../resources/views/cases/show.blade.php), [Documents tab](../resources/views/cases/documents/index.blade.php), [Document preview](../resources/views/cases/documents/show.blade.php), [Printable forms](../resources/views/cases/documents/paper.blade.php), [Combined packet](../resources/views/cases/documents/bundle.blade.php) |
| Workflow links and settings | [Hearing edit](../resources/views/hearings/edit.blade.php), [Resolution details](../resources/views/resolutions/show.blade.php), [Settings](../resources/views/settings/index.blade.php) |
| Routing and configuration | [Routes](../routes/web.php), [NativePHP configuration](../config/nativephp.php), [Ignore rules](../.gitignore) |
| Tests | [ComplaintDocumentsTest](../tests/Feature/ComplaintDocumentsTest.php), [DocumentMigrationTest](../tests/Feature/DocumentMigrationTest.php) |

The mandatory Laravel Boost setup was completed before these application changes. The production asset build also refreshed the ignored local build output.

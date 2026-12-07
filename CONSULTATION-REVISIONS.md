# Consultation revisions — November 25, 2026

Implemented against the existing Laravel 13, SQLite, Blade, Chart.js and NativePHP architecture. Existing activity-driven transitions and certificate/closure eligibility services remain in use.

## Features and interface changes

- Dashboard year selector defaults to the current year, discovers years from complaint registration dates (`complaint_date`), supports All Years and empty years, and applies the same case cohort to totals, monthly charts, categories, outcomes, recent registrations, hearing summaries and activity summaries. For All Years, the monthly chart aggregates each calendar month across years.
- Dashboard charts have fixed-height containers and dispose of existing Chart.js instances before initialization.
- Calendar colors derive from the current associated case status. Detailed processing statuses map to Received, Scheduled, Ongoing, Settled, Unresolved, Referred or Closed colors. A compact legend explains the colors. Hearing states are displayed separately.
- Hearing titles display the current case category, including when a category is renamed. Forms show a read-only generated title; the server ignores submitted manual titles. Events include category, reference number and time and link to hearing details, parties and the full case.
- Hearing type, date, time, venue, remarks and Lupon assignment remain available. Mediation/Conciliation is stored explicitly. Date changes mark an otherwise Scheduled hearing Rescheduled. Completed, Cancelled and Rescheduled states do not replace the case processing status. Cancellation retains the hearing and its history. Additional eligible hearings remain possible.
- Complaint registration and editing require complainant/respondent names, with optional contact numbers, length limits, whitespace validation, inline errors and retained valid input. Creation/editing require the existing manage_cases permission.
- Resident navigation and all resident endpoints are inactive. Resident models, controllers, views, tables and records remain available for future reactivation.
- Initial Actions inputs and details are hidden; historical values remain stored. They are not required to schedule hearings.
- Main case filters are All Cases, Active Cases and Completed Cases. Only officially closed cases count as completed. Settled, unresolved and referred cases remain active until closure. Search supports direct party names, legacy resident names and case references; pagination preserves filters.
- The existing stage indicator, procedure history, next-action guidance, outcome recording, referrals, CFA review/approval/issuance and explicit closure remain in place. Recording authorized activities drives transitions. Final outcomes remain separate from processing status. No certificate is automatically issued and no case is automatically closed.
- The maroon theme and top navigation remain in place.

## Database changes and backups

Applied to both local databases:

1. [Manual party migration](database/migrations/2026_11_25_000001_add_manual_case_party_names.php): nullable complainant/respondent name and contact columns; backfills existing complainant names/contact and respondent names before allowing nullable complainant resident IDs. Existing resident links and party tables remain intact. New complaints store names directly on cases.
2. [Hearing type migration](database/migrations/2026_11_25_000002_add_hearing_type.php): adds hearing_type, defaults to Mediation, and identifies existing conciliation proceedings.

Rollback deliberately retains these fields and their data. Do not use database reset/fresh commands. NativePHP also applied the previously pending legacy Resolved-status normalization migration.

SQLite-consistent backups were created with VACUUM INTO before schema changes:

- [Application backup](database/database-pre-consultation-20261125-144506.sqlite)
- [NativePHP backup](database/nativephp-pre-consultation-20261125-144506.sqlite)

Both databases pass integrity_check and foreign_key_check. Counts of cases, residents, party links, hearings, updates, resolutions, outcomes, referrals and certificates match the backups. Both local databases had zero cases before implementation, so populated legacy backfill behavior was additionally tested using an isolated SQLite fixture.

## Modified application files

- Controllers: [CaseController](app/Http/Controllers/CaseController.php), [DashboardController](app/Http/Controllers/DashboardController.php), [HearingController](app/Http/Controllers/HearingController.php), [CaseCertificateController](app/Http/Controllers/CaseCertificateController.php).
- Models: [CaseModel](app/Models/CaseModel.php), [MediationSession](app/Models/MediationSession.php).
- Routing and assets: [web routes](routes/web.php), [JavaScript](resources/js/app.js), [backup ignore patterns](.gitignore), rebuilt frontend assets under public/build.
- Case views: [create](resources/views/cases/create.blade.php), [edit](resources/views/cases/edit.blade.php), [party fields](resources/views/cases/_party-fields.blade.php), [index](resources/views/cases/index.blade.php), [show](resources/views/cases/show.blade.php).
- Hearing views: [create](resources/views/hearings/create.blade.php), [edit](resources/views/hearings/edit.blade.php), [calendar](resources/views/hearings/index.blade.php), [details](resources/views/hearings/show.blade.php).
- Other views: [dashboard](resources/views/dashboard.blade.php), [navigation](resources/views/layouts/app.blade.php), [resolution form](resources/views/resolutions/_form.blade.php), [resolution details](resources/views/resolutions/show.blade.php). Certificate generation substitutes the direct party names into new drafts; existing certificate snapshots remain unchanged.
- Setup: ran the required Composer Boost installation and boost:install; Boost was already a development dependency. Its installer refreshed agent configuration and NativePHP setup metadata.

## Validation results

- Full PHPUnit suite: **80 passed, 588 assertions**, using isolated SQLite test databases.
- Coverage includes manual registration/editing and invalid names; legacy-link preservation/backfill; hidden resident access; every dashboard dataset and empty/all/current years; active/completed/search filters; generated and renamed category titles; case-driven calendar colors; hearing state separation, rescheduling and additional hearings; permissions; CFA names and documents; existing settlement, non-settlement, referral, certificate and closure safeguards.
- Laravel Pint passes for changed PHP files.
- Production frontend build succeeds. Vite reports an optional fontaine dependency warning for optimized font fallbacks.
- Blade compilation succeeds; route listing succeeds; editor diagnostics report no errors.
- NativePHP print/PDF behavior is covered with mocked native APIs. A physical printer, packaged desktop launch and interactive visual/browser checks were not exercised.

Existing approved/issued certificate text is intentionally preserved as a historical snapshot. Newly prepared drafts use current complaint names. The resident module can be restored later by re-enabling its resource routes and navigation.

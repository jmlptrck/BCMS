# Barangay Complaint Management System ERD

This ERD follows the current Laravel migrations and model relationships. It excludes Laravel infrastructure tables and obsolete sample names such as `arbitrations`, `case_history`, `hearings`, and `service_records`.

## Simplified ERD for Presentation

This role-focused overview shows the records used most often in the Secretary workflow. `USERS.role` defines access; the Secretary is a user role, not a separate table. The detailed ERDs with additional attributes are below.

```mermaid
erDiagram
    USERS {
        int id PK
        string name
        string email UK
        string role
        string status
    }
    CASE_CATEGORIES {
        int id PK
        string name UK
    }
    CASES {
        int id PK
        string case_number UK
        int category_id FK
        int created_by FK
        string approval_status "pending migration"
        string status
        datetime received_at
        string title
    }
    CASE_PARTIES {
        int id PK
        int case_id FK
        string role
        string full_name
        text address
    }
    MEDIATION_SESSIONS {
        int id PK
        int case_id FK
        string hearing_type
        datetime scheduled_at
        string location
        string status
    }
    RESOLUTIONS {
        int id PK
        int case_id FK
        date settlement_date
        bool successful_settlement
        text final_resolution
    }
    CASE_DOCUMENTS {
        int id PK
        int case_id FK
        int hearing_id FK
        int party_id FK
        string type
        int revision
        string status
    }
    CASE_UPDATES {
        int id PK
        int case_id FK
        int user_id FK
        string type
        text message
    }
    CASE_OUTCOMES {
        int id PK
        int case_id FK
        date outcome_date
        text reason
    }
    CASE_CERTIFICATES {
        int id PK
        int case_id FK
        string status
        text rendered_text
        datetime issued_at
    }
    CASE_REFERRALS {
        int id PK
        int case_id FK
        string receiving_office
        date referral_date
        string status
    }
    LABELS {
        int id PK
        string name UK
        string color
    }
    CASE_LABELS {
        int case_id PK, FK
        int label_id PK, FK
    }
    CASE_NOTIFICATIONS {
        int id PK
        int user_id FK
        int case_id FK
        string event
        datetime read_at
    }
    ANNUAL_CASE_PRESENTATIONS {
        int id PK
        int prepared_by FK
        int assessment_year
        json snapshot
    }

    CASE_CATEGORIES ||--o{ CASES : categorizes
    USERS o|--o{ CASES : registers
    CASES ||--o{ CASE_PARTIES : records_parties
    CASES ||--o{ MEDIATION_SESSIONS : schedules
    CASES ||--o| RESOLUTIONS : resolves
    CASES ||--o| CASE_OUTCOMES : records_non_settlement
    CASES ||--o{ CASE_DOCUMENTS : stores
    MEDIATION_SESSIONS o|--o{ CASE_DOCUMENTS : hearing_for
    CASE_PARTIES o|--o{ CASE_DOCUMENTS : document_for_party
    CASES ||--o{ CASE_UPDATES : tracks
    USERS o|--o{ CASE_UPDATES : records
    CASES ||--o{ CASE_REFERRALS : may_have
    CASES ||--o{ CASE_CERTIFICATES : may_have
    CASES ||--o{ CASE_LABELS : tagged
    LABELS ||--o{ CASE_LABELS : applied
    USERS ||--o{ CASE_NOTIFICATIONS : receives
    CASES ||--o{ CASE_NOTIFICATIONS : notifies_about
    USERS o|--o{ ANNUAL_CASE_PRESENTATIONS : prepares
```

## Main Case Records

```mermaid
erDiagram
    USERS {
        int id PK
        string name
        string email UK
        string password
        string role
        string status
        string phone
        bool can_manage_certificates
    }

    CASE_CATEGORIES {
        int id PK
        string name UK
        text description
        bool is_active
        int sort_order
    }

    RESIDENTS {
        int id PK
        string full_name
        string address
        string barangay
        string contact_number
        date birth_date
        string gender
        text remarks
        string status
        string purok
    }

    CASES {
        int id PK
        string case_number UK
        string title
        int complainant_id FK
        int category_id FK
        int created_by FK
        int assigned_to FK
        string status
        string approval_status "pending migration"
        int approval_reviewed_by "logical user reference; no FK constraint"
        datetime approval_reviewed_at "pending migration"
        text approval_remarks "pending migration"
        text rejection_reason "pending migration"
        text recommended_action "pending migration"
        json approval_checklist "pending migration"
        date incident_date
        date complaint_date
        datetime received_at
        string incident_location
        text complaint_description
        text requested_relief
        text initial_actions
        string supporting_document_path
        bool resolution_required
        string case_outcome
        datetime archived_at
        int archived_by FK
        datetime closed_at
        int closed_by FK
        text closure_reason
        string complainant_name
        string respondent_name
        string complainant_contact
        string respondent_contact
        datetime deleted_at
    }

    CASE_PARTIES {
        int id PK
        int case_id FK
        int resident_id FK "nullable"
        int added_by FK "nullable"
        string role
        bool is_primary
        string full_name
        text address
        string contact_number
        string capacity
        bool active
    }

    CASE_RESPONDENTS {
        int case_id PK, FK
        int resident_id PK, FK
    }

    MEDIATION_SESSIONS {
        int id PK
        int case_id FK
        int created_by FK
        string hearing_type
        string title
        datetime scheduled_at
        string location
        text notes
        string status
    }

    SESSION_MEMBERS {
        int id PK
        int mediation_session_id FK
        int user_id FK
        string attendance_status
        string role_name
    }

    RESOLUTIONS {
        int id PK
        int case_id FK, UK
        int recorded_by FK "nullable"
        text settlement_agreement
        text final_resolution
        string signed_document_path
        date settlement_date
        bool successful_settlement
        text referral_details
        text unresolved_reason
        text remarks
    }

    CASE_OUTCOMES {
        int id PK
        int case_id FK, UK
        int recorded_by FK "nullable"
        text reason
        date outcome_date
    }

    CASE_ASSESSMENTS {
        int id PK
        int case_id FK
        int assessed_by FK "nullable"
        bool eligible_for_kp
        bool proper_venue
        string assessment_result
        date assessment_date
        text remarks
        text referral_reason
        string supporting_document_path
    }

    CASE_REFERRALS {
        int id PK
        int case_id FK
        int recorded_by FK "nullable"
        int completed_by FK "nullable"
        string receiving_office
        date referral_date
        string reference_number
        text remarks
        string status
        datetime completed_at
    }

    CASE_CERTIFICATES {
        int id PK
        int case_id FK
        int eligibility_verified_by FK "nullable"
        int prepared_by FK "nullable"
        int approved_by FK "nullable"
        int issued_by FK "nullable"
        text template_snapshot
        text rendered_text
        string status
        bool eligibility_verified
        datetime eligibility_verified_at
        datetime prepared_at
        datetime approved_at
        datetime issued_at
    }

    CASE_UPDATES {
        int id PK
        int case_id FK
        int user_id FK "nullable"
        string type
        text message
        bool requires_captain_review "pending migration"
        int reviewed_through_update_id UK "pending migration; no FK constraint"
    }

    CASE_CATEGORIES ||--o{ CASES : categorizes
    RESIDENTS o|--o{ CASES : complainant
    USERS o|--o{ CASES : creates_or_assigns
    USERS o|--o{ CASES : closes_or_archives
    CASES ||--o{ CASE_PARTIES : has_parties
    RESIDENTS o|--o{ CASE_PARTIES : identifies
    USERS o|--o{ CASE_PARTIES : adds
    CASES ||--o{ CASE_RESPONDENTS : respondent_links
    RESIDENTS ||--o{ CASE_RESPONDENTS : linked_resident
    CASES ||--o{ MEDIATION_SESSIONS : schedules
    USERS o|--o{ MEDIATION_SESSIONS : creates
    MEDIATION_SESSIONS ||--o{ SESSION_MEMBERS : assigns
    USERS ||--o{ SESSION_MEMBERS : participates
    CASES ||--o| RESOLUTIONS : has_resolution
    USERS o|--o{ RESOLUTIONS : records
    CASES ||--o| CASE_OUTCOMES : has_outcome
    USERS o|--o{ CASE_OUTCOMES : records
    CASES ||--o{ CASE_ASSESSMENTS : has_assessment
    USERS o|--o{ CASE_ASSESSMENTS : assesses
    CASES ||--o{ CASE_REFERRALS : has_referral
    USERS o|--o{ CASE_REFERRALS : records_or_completes
    CASES ||--o{ CASE_CERTIFICATES : has_certificate
    USERS o|--o{ CASE_CERTIFICATES : reviews_prepares_approves_issues
    CASES ||--o{ CASE_UPDATES : has_history
    USERS o|--o{ CASE_UPDATES : records
```

## Documents, Labels, Notifications, and System Records

```mermaid
erDiagram
    CASE_DOCUMENTS {
        int id PK
        int case_id FK
        int hearing_id FK "nullable"
        int party_id FK "nullable"
        int prepared_by FK "nullable"
        string type
        int revision
        string status
        json snapshot
        text html
    }

    DOCUMENT_EVENTS {
        int id PK
        int case_document_id FK
        int recorded_by FK "nullable"
        string kind
        json details
    }

    SUMMONS_SERVICES {
        int id PK
        int case_document_id FK
        int case_id FK
        int hearing_id FK
        int party_id FK
        int recorded_by FK "nullable"
        string status
        datetime attempted_at
        string method
        string recipient
        string officer
        text remarks
        text acknowledgment
    }

    LABELS {
        int id PK
        int created_by FK "nullable"
        string name UK
        string color
    }

    CASE_LABELS {
        int case_id PK, FK
        int label_id PK, FK
        int assigned_by FK "nullable"
    }

    LABEL_AUDITS {
        int id PK
        int label_id FK "nullable"
        int user_id FK "nullable"
        string action
        string label_name
        string label_color
    }

    CASE_NOTIFICATIONS {
        int id PK
        int user_id FK
        int case_id FK
        string event
        datetime created_at
        datetime read_at
    }

    CASE_REVIEW_VIEWS {
        int case_id PK, FK
        int user_id PK, FK
        datetime viewed_at
    }

    ANNUAL_CASE_PRESENTATIONS {
        int id PK
        int prepared_by FK "nullable"
        int assessment_year
        string title
        text performance_highlights
        json snapshot
    }

    MAINTENANCE_ACTIVITIES {
        int id PK
        int user_id FK "nullable"
        string event
        string description
        datetime created_at
    }

    SYSTEM_SETTINGS {
        int id PK
        string group
        string key UK
        text value
    }

    CASES ||--o{ CASE_DOCUMENTS : stores
    MEDIATION_SESSIONS o|--o{ CASE_DOCUMENTS : relates_to
    CASE_PARTIES o|--o{ CASE_DOCUMENTS : relates_to
    USERS o|--o{ CASE_DOCUMENTS : prepares
    CASE_DOCUMENTS ||--o{ DOCUMENT_EVENTS : has_events
    USERS o|--o{ DOCUMENT_EVENTS : records
    CASE_DOCUMENTS ||--o{ SUMMONS_SERVICES : service_attempts
    CASES ||--o{ SUMMONS_SERVICES : service_case
    MEDIATION_SESSIONS ||--o{ SUMMONS_SERVICES : service_hearing
    CASE_PARTIES ||--o{ SUMMONS_SERVICES : serves_party
    USERS o|--o{ SUMMONS_SERVICES : records
    CASES ||--o{ CASE_LABELS : tagged
    LABELS ||--o{ CASE_LABELS : applied
    USERS o|--o{ LABELS : creates
    USERS o|--o{ CASE_LABELS : assigns
    LABELS o|--o{ LABEL_AUDITS : audited
    USERS o|--o{ LABEL_AUDITS : performs
    CASES ||--o{ CASE_NOTIFICATIONS : notifies_about
    USERS ||--o{ CASE_NOTIFICATIONS : receives
    CASES ||--o{ CASE_REVIEW_VIEWS : viewed
    USERS ||--o{ CASE_REVIEW_VIEWS : views
    USERS o|--o{ ANNUAL_CASE_PRESENTATIONS : prepares
    USERS o|--o{ MAINTENANCE_ACTIVITIES : performs
```

## Schema Notes

- The local SQLite database currently has five migrations pending. Fields and tables labeled `pending migration` are part of the current migration source, but are not yet present in `database/database.sqlite`.
- The pending migrations add complaint approval fields, Captain review tracking, `case_notifications`, `case_review_views`, `maintenance_activities`, and `annual_case_presentations`.
- The Secretary's hidden initial-assessment action is now blocked on the backend. The `case_assessments` table and model remain so existing assessment records are preserved; it is not part of the Secretary workflow.
- The inactive Residents screens and controller have been removed. The `residents` table and model remain because existing complaint records and optional party links may reference them.
- Direct case status changes are not supported. The unused status endpoint was removed; case status changes continue through the hearing, outcome, referral, and closure workflows.
- `case_outcomes.case_id` has a unique constraint (one outcome per case), while `CaseModel::outcomes()` is defined as `HasMany`. The database constraint and Eloquent relationship should be reconciled.
- Laravel infrastructure tables (`cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `password_reset_tokens`, and `sessions`) are intentionally omitted from the application ERD.

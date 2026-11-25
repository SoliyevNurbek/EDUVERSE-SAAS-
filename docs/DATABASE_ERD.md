# EDUVERSE — Database ERD

> **Scope:** Logical entity-relationship diagrams for the complete proposed schema
> **Status:** Phase 3 draft for review; not migration-ready until approved
> **Authority:** Table columns, constraints, indexes, tenancy rules, and migration order are specified in [DATABASE_DESIGN.md](./DATABASE_DESIGN.md). These diagrams show the relationships; framework-managed Laravel tables are intentionally omitted.

The diagrams are split by domain for readability. Repeated `users` and `tenants` entities are the same global tables in each view. Tenant-owned relationships must use composite foreign keys on `(tenant_id, id)` where the schema defines them; a plain FK to a tenant-owned numeric ID is not a substitute for the tenant boundary. `scope_key=0` denotes platform scope for the explicitly shared ledger/idempotency/aggregation records.

## Identity and access control

```mermaid
erDiagram
    users ||--o{ phone_verifications : requests
    users ||--o{ webauthn_challenges : authenticates
    users ||--o{ webauthn_credentials : registers
    users ||--o{ user_devices : uses
    users ||--o{ login_sessions : opens
    user_devices o|--o{ login_sessions : identifies
    tenants o|--o{ login_sessions : context
    users ||--o{ user_tenant_roles : receives
    tenants ||--o{ user_tenant_roles : contains
    roles ||--o{ user_tenant_roles : grants
    users ||--o{ user_platform_roles : receives
    roles ||--o{ user_platform_roles : grants
    users ||--o{ user_platform_roles : assigned_by
    users ||--o{ user_tenant_roles : assigned_by
    roles ||--o{ role_permissions : includes
    permissions ||--o{ role_permissions : assigned_to

    users {
        bigint id PK
        char uuid UK
        varchar phone_e164 UK
        varchar email UK
    }
    phone_verifications {
        bigint id PK
        bigint user_id FK
        binary code_digest
        datetime expires_at
        datetime consumed_at
    }
    webauthn_challenges {
        bigint id PK
        bigint user_id FK
        binary challenge_digest
        datetime expires_at
        datetime consumed_at
    }
    webauthn_credentials {
        bigint id PK
        bigint user_id FK
        binary credential_id_hash UK
        blob public_key
        datetime revoked_at
    }
    user_devices {
        bigint id PK
        bigint user_id FK
        datetime revoked_at
    }
    login_sessions {
        bigint id PK
        bigint user_id FK
        bigint device_id FK
        bigint tenant_id FK
        binary session_token_hash UK
        datetime expires_at
    }
    roles {
        bigint id PK
        varchar code
        varchar scope
    }
    permissions {
        bigint id PK
        varchar code UK
    }
    role_permissions {
        bigint role_id PK, FK
        bigint permission_id PK, FK
    }
    user_tenant_roles {
        bigint id PK
        bigint tenant_id FK
        bigint user_id FK
        bigint role_id FK
    }
    user_platform_roles {
        bigint user_id PK, FK
        bigint role_id PK, FK
    }
```

## Tenancy, plans, configuration, and files

```mermaid
erDiagram
    users ||--o{ tenants : owns
    tenants ||--o{ tenant_domains : maps
    tenants ||--o{ tenant_path_routes : routes
    tenants ||--o{ tenant_verifications : verifies
    users ||--o{ tenant_verifications : requests
    file_assets o|--o{ tenant_verifications : evidence
    tenants ||--o| tenant_branding : configures
    file_assets o|--o{ tenant_branding : logo_or_icon
    users ||--o{ tenant_branding : updates
    tenants ||--o{ tenant_settings : configures
    users ||--o{ tenant_settings : updates
    plans ||--o{ plan_prices : prices
    currencies ||--o{ plan_prices : denominates
    plans ||--o{ plan_features : defines
    tenants ||--o{ tenant_subscriptions : subscribes
    plans ||--o{ tenant_subscriptions : selected
    currencies ||--o{ tenant_subscriptions : denominates
    tenants ||--o{ tenant_feature_flags : overrides
    feature_flags ||--o{ tenant_feature_flags : configured_by
    users ||--o{ tenant_feature_flags : updates
    users ||--o{ system_configs : updates
    tenants o|--o{ file_assets : owns
    users ||--o{ file_assets : uploads

    tenants {
        bigint id PK
        char uuid UK
        varchar slug UK
        varchar type
        varchar status
    }
    tenant_domains {
        bigint id PK
        bigint tenant_id FK
        varchar hostname UK
        varchar domain_type
        varchar verification_status
    }
    tenant_path_routes {
        bigint id PK
        bigint tenant_id FK
        varchar platform_hostname
        varchar path_slug
    }
    tenant_verifications {
        bigint id PK
        bigint tenant_id FK
        bigint evidence_file_id FK
        varchar status
    }
    tenant_branding {
        bigint id PK
        bigint tenant_id FK
        bigint logo_file_id FK
        bigint favicon_file_id FK
    }
    tenant_settings {
        bigint id PK
        bigint tenant_id FK
        varchar setting_key
    }
    plans {
        bigint id PK
        varchar code UK
        varchar status
    }
    currencies {
        char code PK
        tinyint minor_unit
    }
    plan_prices {
        bigint id PK
        bigint plan_id FK
        char currency_code FK
        bigint amount_minor
    }
    plan_features {
        bigint id PK
        bigint plan_id FK
        varchar feature_key
    }
    tenant_subscriptions {
        bigint id PK
        bigint tenant_id FK
        bigint plan_id FK
        char currency_code FK
        varchar status
    }
    feature_flags {
        bigint id PK
        varchar flag_key UK
    }
    tenant_feature_flags {
        bigint id PK
        bigint tenant_id FK
        varchar flag_key FK
    }
    system_configs {
        bigint id PK
        varchar config_key UK
    }
    file_assets {
        bigint id PK
        bigint tenant_id FK
        bigint uploaded_by_user_id FK
        varchar storage_key
        varchar status
    }
```

## Marketplace, courses, video, and learning

```mermaid
erDiagram
    tenants ||--o{ instructors : engages
    users ||--o{ instructors : teaches
    instructors ||--o| instructor_profiles : describes
    instructors ||--o{ instructor_verifications : verifies
    file_assets o|--o{ instructor_verifications : evidence
    subjects o|--o{ subjects : parent
    categories o|--o{ categories : parent
    instructors ||--o{ courses : authors
    categories ||--o{ courses : categorizes
    subjects o|--o{ courses : classifies
    currencies ||--o{ courses : prices
    courses ||--o{ course_tags : tagged
    tags ||--o{ course_tags : applied
    courses ||--o{ course_sections : organizes
    course_sections ||--o{ lessons : contains
    video_assets o|--o{ lessons : delivers
    file_assets ||--o{ video_assets : source
    video_assets ||--o{ video_playback_sessions : authorizes
    lessons ||--o{ video_playback_sessions : plays
    users ||--o{ video_playback_sessions : requests
    video_assets ||--o{ video_access_logs : records
    lessons ||--o{ video_access_logs : records
    video_playback_sessions o|--o{ video_access_logs : observed
    users o|--o{ video_access_logs : views
    lessons ||--o{ lesson_resources : provides
    file_assets ||--o{ lesson_resources : attaches
    courses ||--o{ course_enrollments : grants
    users ||--o{ course_enrollments : enrolls
    payment_intents o|--o{ course_enrollments : pays
    courses ||--o{ course_ratings : receives
    users ||--o{ course_ratings : rates
    course_ratings ||--o| course_reviews : details
    users o|--o{ course_reviews : moderates
    lessons ||--o{ lesson_progress : tracks
    users ||--o{ lesson_progress : completes
    lessons ||--o{ learning_sessions : activity
    users ||--o{ learning_sessions : learns
    courses ||--o{ course_certificates : certifies
    users ||--o{ course_certificates : earns
    file_assets o|--o{ course_certificates : renders

    instructors {
        bigint id PK
        bigint tenant_id FK
        bigint user_id FK
        varchar status
    }
    instructor_profiles {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
    }
    instructor_verifications {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
        bigint evidence_file_id FK
    }
    subjects {
        bigint id PK
        varchar code UK
        bigint parent_id FK
    }
    categories {
        bigint id PK
        varchar slug UK
        bigint parent_id FK
    }
    tags {
        bigint id PK
        varchar slug UK
    }
    courses {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
        bigint category_id FK
        bigint subject_id FK
        varchar slug
        bigint price_minor
    }
    course_tags {
        bigint tenant_id PK, FK
        bigint course_id PK, FK
        bigint tag_id PK, FK
    }
    course_sections {
        bigint id PK
        bigint tenant_id FK
        bigint course_id FK
    }
    lessons {
        bigint id PK
        bigint tenant_id FK
        bigint section_id FK
        bigint video_asset_id FK
    }
    lesson_resources {
        bigint id PK
        bigint tenant_id FK
        bigint lesson_id FK
        bigint file_asset_id FK
    }
    video_assets {
        bigint id PK
        bigint tenant_id FK
        bigint source_file_id FK
        varchar provider
        varchar status
    }
    video_playback_sessions {
        bigint id PK
        bigint tenant_id FK
        bigint video_asset_id FK
        bigint lesson_id FK
        bigint user_id FK
        binary session_token_hash UK
    }
    video_access_logs {
        bigint id PK
        bigint tenant_id FK
        bigint video_asset_id FK
        bigint lesson_id FK
        bigint playback_session_id FK
        datetime occurred_at
    }
    course_enrollments {
        bigint id PK
        bigint tenant_id FK
        bigint course_id FK
        bigint user_id FK
        bigint payment_intent_id FK
    }
    course_ratings {
        bigint id PK
        bigint tenant_id FK
        bigint course_id FK
        bigint user_id FK
        tinyint rating
    }
    course_reviews {
        bigint id PK
        bigint tenant_id FK
        bigint rating_id FK
        varchar moderation_status
    }
    lesson_progress {
        bigint id PK
        bigint tenant_id FK
        bigint lesson_id FK
        bigint user_id FK
        boolean is_completed
    }
    learning_sessions {
        bigint id PK
        bigint tenant_id FK
        bigint lesson_id FK
        bigint user_id FK
        datetime started_at
    }
    course_certificates {
        bigint id PK
        bigint tenant_id FK
        bigint course_id FK
        bigint user_id FK
        bigint file_asset_id FK
    }
```

## Assessment, homework, scheduling, attendance, and guardians

```mermaid
erDiagram
    lessons ||--o{ assessments : tests
    assessments ||--o{ assessment_questions : asks
    assessments ||--o{ assessment_submissions : receives
    users ||--o{ assessment_submissions : attempts
    assessment_submissions ||--o{ submission_answers : contains
    assessment_questions ||--o{ submission_answers : answered
    lessons ||--o{ homeworks : assigns
    homeworks ||--o{ homework_submissions : receives
    users ||--o{ homework_submissions : submits
    homework_submissions ||--o{ homework_submission_files : attaches
    file_assets ||--o{ homework_submission_files : referenced
    courses o|--o{ schedules : scheduled
    schedules ||--o{ schedule_sessions : creates
    schedule_sessions ||--o| attendance_sessions : records
    attendance_sessions ||--o{ attendance_records : marks
    users ||--o{ attendance_records : student
    users ||--o| parent_profiles : profile
    users ||--o{ parent_child_links : guardian
    users ||--o{ parent_child_links : child
    parent_child_links o|--o{ parent_link_tokens : verifies
    users ||--o{ parent_link_tokens : requests

    assessments {
        bigint id PK
        bigint tenant_id FK
        bigint lesson_id FK
        varchar status
    }
    assessment_questions {
        bigint id PK
        bigint tenant_id FK
        bigint assessment_id FK
        json answer_key_json
    }
    assessment_submissions {
        bigint id PK
        bigint tenant_id FK
        bigint assessment_id FK
        bigint user_id FK
        decimal score
    }
    submission_answers {
        bigint id PK
        bigint tenant_id FK
        bigint submission_id FK
        bigint question_id FK
        json answer_json
    }
    homeworks {
        bigint id PK
        bigint tenant_id FK
        bigint lesson_id FK
        datetime due_at
    }
    homework_submissions {
        bigint id PK
        bigint tenant_id FK
        bigint homework_id FK
        bigint user_id FK
        decimal score
    }
    homework_submission_files {
        bigint tenant_id PK, FK
        bigint homework_submission_id PK, FK
        bigint file_asset_id PK, FK
    }
    schedules {
        bigint id PK
        bigint tenant_id FK
        bigint course_id FK
        varchar timezone
    }
    schedule_sessions {
        bigint id PK
        bigint tenant_id FK
        bigint schedule_id FK
        datetime starts_at
        datetime ends_at
    }
    attendance_sessions {
        bigint id PK
        bigint tenant_id FK
        bigint schedule_session_id FK
    }
    attendance_records {
        bigint id PK
        bigint tenant_id FK
        bigint attendance_session_id FK
        bigint student_user_id FK
    }
    parent_profiles {
        bigint id PK
        bigint user_id FK
    }
    parent_child_links {
        bigint id PK
        bigint tenant_id FK
        bigint parent_user_id FK
        bigint child_user_id FK
        varchar status
    }
    parent_link_tokens {
        bigint id PK
        bigint tenant_id FK
        bigint parent_child_link_id FK
        binary token_digest UK
    }
```

## Payments, subscriptions, instructor payouts, and ledger

```mermaid
erDiagram
    tenants ||--o{ payment_intents : scopes
    users ||--o{ payment_intents : pays
    courses o|--o{ payment_intents : purchase
    plans o|--o{ payment_intents : starts
    tenant_subscriptions o|--o{ payment_intents : renews
    currencies ||--o{ payment_intents : denominates
    payment_intents ||--o{ payments : attempts
    payments ||--o{ payment_transactions : records
    payments ||--o{ refunds : refunds
    payment_intents ||--o{ manual_payment_proofs : documents
    file_assets ||--o{ manual_payment_proofs : evidence
    payment_intents o|--o{ subscription_renewals : renews
    tenant_subscriptions ||--o{ subscription_renewals : periods
    tenants o|--o{ commission_rules : sets
    instructors ||--o{ instructor_payout_accounts : receives
    instructors ||--o{ instructor_earnings : earns
    payments ||--o{ instructor_earnings : generates
    payout_batches ||--o{ payout_batch_items : contains
    instructor_earnings ||--o| payout_batch_items : settles
    users ||--o{ payout_batches : requests
    ledger_transactions ||--o{ ledger_entries : posts
    ledger_transactions o|--o{ ledger_transactions : reverses
    ledger_accounts ||--o{ ledger_entries : books
    currencies ||--o{ ledger_entries : denominates
    tenants o|--o{ ledger_transactions : scopes
    tenants o|--o{ ledger_entries : attributes

    payment_intents {
        bigint id PK
        bigint tenant_id FK
        bigint payer_user_id FK
        bigint course_id FK
        bigint plan_id FK
        bigint subscription_id FK
        bigint amount_minor
        varchar status
    }
    payments {
        bigint id PK
        bigint tenant_id FK
        bigint payment_intent_id FK
        varchar provider
        bigint amount_minor
        varchar status
    }
    payment_transactions {
        bigint id PK
        bigint tenant_id FK
        bigint payment_id FK
        varchar event_type
    }
    payment_webhook_logs {
        bigint id PK
        bigint tenant_id FK
        varchar provider
        varchar provider_event_id
        binary payload_digest
    }
    refunds {
        bigint id PK
        bigint tenant_id FK
        bigint payment_id FK
        bigint amount_minor
        varchar status
    }
    manual_payment_proofs {
        bigint id PK
        bigint tenant_id FK
        bigint payment_intent_id FK
        bigint file_asset_id FK
        varchar review_status
    }
    subscription_renewals {
        bigint id PK
        bigint tenant_id FK
        bigint subscription_id FK
        bigint payment_intent_id FK
    }
    commission_rules {
        bigint id PK
        bigint tenant_id FK
        bigint scope_key
        smallint rate_basis_points
    }
    instructor_payout_accounts {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
        varchar verification_status
    }
    instructor_earnings {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
        bigint payment_id FK
        bigint net_minor
    }
    payout_batches {
        bigint id PK
        bigint tenant_id FK
        bigint total_minor
        varchar status
    }
    payout_batch_items {
        bigint tenant_id PK, FK
        bigint payout_batch_id PK, FK
        bigint instructor_earning_id UK, FK
        bigint amount_minor
    }
    ledger_accounts {
        bigint id PK
        varchar account_code UK
        char currency_code FK
    }
    ledger_transactions {
        bigint id PK
        bigint tenant_id FK
        bigint scope_key
        varchar source_type
        varchar source_uuid
        bigint reversal_of_id FK
    }
    ledger_entries {
        bigint id PK
        bigint scope_key FK
        bigint ledger_transaction_id FK
        bigint account_id FK
        bigint amount_minor
    }
```

## Telegram, notifications, analytics, audit, and idempotency

```mermaid
erDiagram
    users ||--o{ telegram_accounts : links
    users ||--o{ telegram_link_tokens : requests
    telegram_accounts ||--o{ telegram_messages : receives
    tenants o|--o{ telegram_messages : attributes
    users ||--o{ notifications : receives
    tenants o|--o{ notifications : attributes
    notifications o|--o{ notification_logs : delivers
    users ||--o{ notification_logs : recipient
    tenants o|--o{ notification_logs : attributes
    users ||--o{ notification_preferences : configures
    tenants o|--o{ notification_preferences : scopes
    users o|--o{ analytics_events : acts
    tenants o|--o{ analytics_events : scopes
    tenants o|--o{ daily_metric_snapshots : aggregates
    users o|--o{ audit_logs : acts
    tenants o|--o{ audit_logs : scopes
    tenants o|--o{ outbox_messages : publishes
    tenants o|--o{ idempotency_records : scopes

    telegram_accounts {
        bigint id PK
        bigint user_id FK
        bigint active_user_key UK
        varchar telegram_user_id UK
        varbinary chat_id_encrypted
    }
    telegram_link_tokens {
        bigint id PK
        bigint user_id FK
        binary token_digest UK
        datetime expires_at
    }
    telegram_messages {
        bigint id PK
        bigint tenant_id FK
        bigint telegram_account_id FK
        varchar idempotency_key UK
        varchar status
    }
    notifications {
        bigint id PK
        bigint tenant_id FK
        bigint user_id FK
        datetime scheduled_for
        datetime read_at
    }
    notification_preferences {
        bigint id PK
        bigint tenant_id FK
        bigint scope_key
        bigint user_id FK
        varchar event_key
    }
    notification_logs {
        bigint id PK
        bigint tenant_id FK
        bigint notification_id FK
        varchar idempotency_key UK
        varchar status
    }
    analytics_events {
        bigint id PK
        bigint tenant_id FK
        bigint actor_user_id FK
        varchar event_key
        datetime occurred_at
    }
    daily_metric_snapshots {
        bigint id PK
        bigint tenant_id FK
        bigint scope_key
        varchar metric_key
        date metric_date
    }
    audit_logs {
        bigint id PK
        bigint tenant_id FK
        bigint actor_user_id FK
        varchar action
        datetime created_at
    }
    outbox_messages {
        bigint id PK
        bigint tenant_id FK
        char event_uuid UK
        varchar event_type
        datetime published_at
    }
    idempotency_records {
        bigint id PK
        bigint tenant_id FK
        bigint scope_key
        binary actor_key
        varchar idempotency_key
        binary request_digest
    }
```

`jobs`, `job_batches`, `failed_jobs`, `sessions`, `cache`, `cache_locks`, Sanctum `personal_access_tokens`, and Laravel's `migrations` table are conditional framework/driver tables. Generate their exact structures from the selected Laravel release and driver rather than treating this ERD as a replacement.

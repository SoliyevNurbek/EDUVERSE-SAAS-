# EDUVERSE — Database ERD

> **Scope:** Initial conceptual ERD sketches | **Status:** Draft for review; not a complete schema or migration-ready contract

These diagrams communicate major entities only. They omit many columns, constraints, indexes, ownership rules, and module tables; validate every relationship against [DATABASE_DESIGN.md](./DATABASE_DESIGN.md) during the dedicated schema phase.

---

## ERD — Identity & Access

```mermaid
erDiagram
    users {
        bigint id PK
        char uuid
        varchar name
        varchar phone
        varchar email
        varchar password
        enum status
        timestamp phone_verified_at
        timestamp created_at
        timestamp deleted_at
    }
    webauthn_credentials {
        bigint id PK
        bigint user_id FK
        text credential_id
        text credential_public_key
        bigint counter
        json transports
        varchar device_name
        timestamp last_used_at
    }
    user_devices {
        bigint id PK
        bigint user_id FK
        varchar device_name
        varchar platform
        varchar fingerprint
        timestamp last_seen_at
        timestamp revoked_at
    }
    login_sessions {
        bigint id PK
        bigint user_id FK
        bigint tenant_id FK
        varchar token_hash
        varchar ip_address
        text user_agent
        timestamp expires_at
        timestamp created_at
    }
    phone_verifications {
        bigint id PK
        bigint user_id FK
        varchar phone
        varchar otp_hash
        tinyint attempts
        timestamp expires_at
        timestamp verified_at
    }
    roles {
        bigint id PK
        varchar name
        varchar guard_name
        varchar description
    }
    permissions {
        bigint id PK
        varchar name
        varchar group
    }
    role_permissions {
        bigint role_id FK
        bigint permission_id FK
    }
    user_tenant_roles {
        bigint id PK
        bigint user_id FK
        bigint tenant_id FK
        bigint role_id FK
        timestamp created_at
    }

    users ||--o{ webauthn_credentials : "has"
    users ||--o{ user_devices : "has"
    users ||--o{ login_sessions : "has"
    users ||--o{ phone_verifications : "has"
    users ||--o{ user_tenant_roles : "has"
    roles ||--o{ user_tenant_roles : "assigned via"
    roles ||--o{ role_permissions : "has"
    permissions ||--o{ role_permissions : "in"
```

---

## ERD — Tenancy & Domains

```mermaid
erDiagram
    tenants {
        bigint id PK
        char uuid
        varchar name
        varchar slug
        enum type
        enum status
        bigint owner_user_id FK
        timestamp created_at
        timestamp deleted_at
    }
    tenant_domains {
        bigint id PK
        bigint tenant_id FK
        enum type
        varchar domain
        tinyint is_primary
        tinyint is_verified
        timestamp verified_at
    }
    tenant_branding {
        bigint id PK
        bigint tenant_id FK
        varchar logo_url
        varchar favicon_url
        varchar primary_color
        varchar secondary_color
        json custom_css
    }
    tenant_settings {
        bigint id PK
        bigint tenant_id FK
        varchar key
        text value
        varchar type
    }
    plans {
        bigint id PK
        varchar name
        varchar slug
        decimal price_monthly
        decimal price_yearly
        tinyint is_active
    }
    plan_features {
        bigint id PK
        bigint plan_id FK
        varchar feature_key
        varchar feature_value
    }
    tenant_subscriptions {
        bigint id PK
        bigint tenant_id FK
        bigint plan_id FK
        enum status
        timestamp starts_at
        timestamp expires_at
        timestamp cancelled_at
    }

    tenants ||--o{ tenant_domains : "owns"
    tenants ||--|| tenant_branding : "has"
    tenants ||--o{ tenant_settings : "has"
    tenants ||--o{ tenant_subscriptions : "subscribes"
    plans ||--o{ plan_features : "includes"
    plans ||--o{ tenant_subscriptions : "used in"
```

---

## ERD — Courses & Learning

```mermaid
erDiagram
    courses {
        bigint id PK
        char uuid
        bigint tenant_id FK
        bigint instructor_id FK
        bigint category_id FK
        varchar title
        varchar slug
        decimal price
        enum status
        timestamp published_at
    }
    course_sections {
        bigint id PK
        bigint course_id FK
        bigint tenant_id FK
        varchar title
        int sort_order
    }
    lessons {
        bigint id PK
        bigint section_id FK
        bigint tenant_id FK
        varchar title
        enum type
        int sort_order
        tinyint is_free_preview
        int duration_seconds
    }
    video_assets {
        bigint id PK
        char uuid
        bigint tenant_id FK
        enum provider
        varchar external_id
        varchar hls_playlist_url
        enum status
        int duration_seconds
    }
    lesson_resources {
        bigint id PK
        bigint lesson_id FK
        bigint tenant_id FK
        bigint file_asset_id FK
        varchar title
        enum type
    }
    course_enrollments {
        bigint id PK
        bigint course_id FK
        bigint user_id FK
        bigint tenant_id FK
        enum status
        bigint payment_id FK
        timestamp enrolled_at
        timestamp expires_at
    }
    lesson_progress {
        bigint id PK
        bigint user_id FK
        bigint lesson_id FK
        bigint tenant_id FK
        tinyint is_completed
        int watch_seconds
        timestamp completed_at
    }
    course_certificates {
        bigint id PK
        char uuid
        bigint user_id FK
        bigint course_id FK
        bigint tenant_id FK
        varchar certificate_url
        timestamp issued_at
    }

    courses ||--o{ course_sections : "has"
    course_sections ||--o{ lessons : "contains"
    lessons ||--o| video_assets : "may have"
    lessons ||--o{ lesson_resources : "has"
    courses ||--o{ course_enrollments : "has"
    lessons ||--o{ lesson_progress : "tracked in"
    courses ||--o{ course_certificates : "generates"
```

---

## ERD — Payments & Finance

```mermaid
erDiagram
    payment_intents {
        bigint id PK
        char uuid
        bigint tenant_id FK
        bigint user_id FK
        varchar payable_type
        bigint payable_id
        decimal amount
        varchar currency
        enum status
        varchar idempotency_key
        timestamp expires_at
    }
    payments {
        bigint id PK
        char uuid
        bigint tenant_id FK
        bigint user_id FK
        bigint intent_id FK
        enum provider
        varchar provider_transaction_id
        decimal amount
        enum status
        varchar idempotency_key
        timestamp paid_at
    }
    payment_webhook_logs {
        bigint id PK
        bigint tenant_id FK
        enum provider
        varchar event_type
        json payload
        varchar signature
        tinyint is_valid
        tinyint is_processed
        timestamp created_at
    }
    refunds {
        bigint id PK
        bigint payment_id FK
        bigint tenant_id FK
        decimal amount
        varchar reason
        enum status
        timestamp processed_at
    }
    commission_rules {
        bigint id PK
        bigint tenant_id FK
        decimal platform_rate
        decimal instructor_rate
        timestamp valid_from
    }
    instructor_earnings {
        bigint id PK
        bigint instructor_id FK
        bigint payment_id FK
        bigint tenant_id FK
        decimal gross_amount
        decimal commission_amount
        decimal net_amount
        enum status
    }
    payout_batches {
        bigint id PK
        bigint tenant_id FK
        bigint instructor_id FK
        decimal total_amount
        enum status
        timestamp processed_at
    }
    financial_ledger {
        bigint id PK
        bigint tenant_id FK
        varchar entry_type
        decimal amount
        varchar currency
        json reference
        timestamp created_at
    }

    payment_intents ||--o{ payments : "fulfilled by"
    payments ||--o{ refunds : "may have"
    payments ||--o{ payment_webhook_logs : "logged in"
    payments ||--o{ instructor_earnings : "generates"
    instructor_earnings ||--o{ payout_batches : "included in"
    payments ||--o{ financial_ledger : "records in"
```

---

## ERD — Assessment & Attendance

```mermaid
erDiagram
    assessments {
        bigint id PK
        bigint lesson_id FK
        bigint tenant_id FK
        varchar title
        enum type
        int time_limit_minutes
        tinyint allow_retakes
        timestamp due_at
    }
    assessment_questions {
        bigint id PK
        bigint assessment_id FK
        text question_text
        enum question_type
        json options
        json correct_answers
        int points
        int sort_order
    }
    assessment_submissions {
        bigint id PK
        bigint assessment_id FK
        bigint user_id FK
        bigint tenant_id FK
        int total_score
        int max_score
        enum status
        timestamp submitted_at
        timestamp graded_at
    }
    homeworks {
        bigint id PK
        bigint lesson_id FK
        bigint tenant_id FK
        text instructions
        timestamp due_at
    }
    homework_submissions {
        bigint id PK
        bigint homework_id FK
        bigint user_id FK
        bigint tenant_id FK
        text response_text
        json file_ids
        int score
        text feedback
        enum status
        timestamp submitted_at
    }
    schedule_sessions {
        bigint id PK
        bigint schedule_id FK
        bigint tenant_id FK
        timestamp starts_at
        timestamp ends_at
        varchar location
        enum status
    }
    attendance_records {
        bigint id PK
        bigint session_id FK
        bigint user_id FK
        bigint tenant_id FK
        enum status
        timestamp marked_at
        bigint marked_by FK
    }

    assessments ||--o{ assessment_questions : "has"
    assessments ||--o{ assessment_submissions : "receives"
    homeworks ||--o{ homework_submissions : "receives"
    schedule_sessions ||--o{ attendance_records : "has"
```

---

## ERD — Parent & Telegram

```mermaid
erDiagram
    parent_profiles {
        bigint id PK
        bigint user_id FK
        varchar emergency_contact
        json notification_preferences
    }
    parent_child_links {
        bigint id PK
        bigint parent_user_id FK
        bigint child_user_id FK
        bigint tenant_id FK
        enum relationship
        enum status
        timestamp verified_at
    }
    telegram_accounts {
        bigint id PK
        bigint user_id FK
        bigint chat_id
        varchar username
        tinyint is_active
        json notification_preferences
        timestamp linked_at
    }
    telegram_link_tokens {
        bigint id PK
        bigint user_id FK
        varchar token
        tinyint is_used
        timestamp expires_at
        timestamp used_at
    }
    telegram_messages {
        bigint id PK
        bigint telegram_account_id FK
        bigint chat_id
        text message_text
        enum status
        varchar idempotency_key
        tinyint attempts
        timestamp sent_at
        timestamp failed_at
    }
    notification_logs {
        bigint id PK
        bigint user_id FK
        bigint tenant_id FK
        varchar channel
        varchar event_type
        enum status
        json payload
        tinyint attempts
        timestamp created_at
    }

    parent_profiles ||--o{ parent_child_links : "links via"
    telegram_accounts ||--o{ telegram_messages : "receives"
    telegram_link_tokens }o--|| telegram_accounts : "creates"
```

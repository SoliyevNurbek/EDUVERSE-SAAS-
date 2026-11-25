# EDUVERSE — Database Design

> **Scope:** Phase 3 relational schema proposal
> **Status:** Complete schema draft for review; not approved for migrations

---

## Design Principles

| Principle | Implementation |
|---|---|
| **Tenant isolation** | `tenant_id` on every tenant-owned table, FK to `tenants.id`, indexed |
| **Soft deletes** | `deleted_at` on mutable business records |
| **Audit timestamps** | `created_at`, `updated_at` on all tables |
| **Charset** | `utf8mb4` / `utf8mb4_unicode_ci` throughout |
| **UUIDs** | Public-facing IDs use UUID; internal FKs use BIGINT UNSIGNED |
| **Foreign keys** | Enforced at database level, not only application level |
| **Indexing strategy** | All FK columns indexed; composite indexes on frequent query patterns |
| **Monetary values** | Exact decimal/integer representation with currency recorded; final precision and minor-unit rules depend on supported currencies and provider contracts |

The authoritative proposal is the **Complete Proposed Schema** section below. Earlier `Core Table Definitions` are retained as initial sketches only and are superseded where they differ. This document is a design deliverable, not approval to create or alter a database.

---

## Dependency-safe Migration Order (Proposed)

```
1.  users
2.  phone_verifications, webauthn_challenges, webauthn_credentials, user_devices, login_sessions
3.  roles, permissions, role_permissions, user_platform_roles
4.  tenants, user_tenant_roles, tenant_domains, tenant_path_routes
5.  file_assets, tenant_verifications, tenant_branding, tenant_settings, plans, currencies, plan_features, plan_prices, feature_flags, tenant_feature_flags, system_configs
6.  tenant_subscriptions, instructors, instructor_profiles, instructor_verifications
7.  subjects, categories, tags, courses, course_tags, course_sections, lessons
8.  video_assets, video_playback_sessions, video_access_logs, lesson_resources
9.  payment_intents, payments, payment_transactions, payment_webhook_logs, refunds, manual_payment_proofs
10. course_enrollments, course_ratings, course_reviews, lesson_progress, learning_sessions, course_certificates
11. assessments, assessment_questions, assessment_submissions, submission_answers, homeworks, homework_submissions, homework_submission_files
12. schedules, schedule_sessions, attendance_sessions, attendance_records
13. parent_profiles, parent_child_links, parent_link_tokens
14. subscription_renewals, commission_rules, instructor_payout_accounts, instructor_earnings, payout_batches, payout_batch_items
15. ledger_accounts, ledger_transactions, ledger_entries
16. telegram_accounts, telegram_link_tokens, telegram_messages
17. notifications, notification_preferences, notification_logs
18. analytics_events, daily_metric_snapshots, audit_logs
19. outbox_messages, idempotency_records
20. Laravel infrastructure tables: migrations, jobs, job_batches, failed_jobs, sessions, cache, cache_locks, personal_access_tokens (only if selected drivers/features require them)
```

Within each group, create referenced parent tables before child tables. `file_assets` is created before tenant/instructor verification and branding tables so their file FKs are available. Add delayed foreign keys in a later migration only to resolve a genuine dependency cycle; do not omit a tenant-consistency constraint to preserve this ordering.

---

## Core Table Definitions — Superseded Illustrations

> [!CAUTION]
> The following legacy excerpts are retained only to show the evolution of the design. They are **not authoritative**: several fields, types, and relationships differ from the current proposal. Use only **Complete Proposed Schema** and the matching [DATABASE_ERD.md](./DATABASE_ERD.md) for review; do not generate migrations from these excerpts.

### `tenants`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT |
| `uuid` | CHAR(36) | UNIQUE, NOT NULL |
| `name` | VARCHAR(255) | NOT NULL |
| `slug` | VARCHAR(100) | UNIQUE, NOT NULL |
| `type` | ENUM('center','independent') | NOT NULL |
| `status` | ENUM('active','suspended','pending') | NOT NULL, DEFAULT 'pending' |
| `owner_user_id` | BIGINT UNSIGNED | FK → users.id |
| `created_at` | TIMESTAMP | NOT NULL |
| `updated_at` | TIMESTAMP | NOT NULL |
| `deleted_at` | TIMESTAMP | NULL |

**Indexes:** `slug`, `uuid`, `status`, `owner_user_id`

---

### `tenant_domains`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `tenant_id` | BIGINT UNSIGNED | FK → tenants.id, NOT NULL |
| `type` | ENUM('subdomain','custom','path') | NOT NULL |
| `domain` | VARCHAR(255) | NOT NULL |
| `is_primary` | TINYINT(1) | DEFAULT 0 |
| `is_verified` | TINYINT(1) | DEFAULT 0 |
| `verified_at` | TIMESTAMP | NULL |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |

**Indexes:** `domain` (UNIQUE), `tenant_id`

---

### `users`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `uuid` | CHAR(36) | UNIQUE, NOT NULL |
| `name` | VARCHAR(255) | NOT NULL |
| `phone` | VARCHAR(20) | UNIQUE, NOT NULL |
| `phone_verified_at` | TIMESTAMP | NULL |
| `email` | VARCHAR(255) | UNIQUE, NULL |
| `email_verified_at` | TIMESTAMP | NULL |
| `password` | VARCHAR(255) | NULL (nullable — passkey users may have no password) |
| `avatar` | VARCHAR(500) | NULL |
| `status` | ENUM('active','suspended','pending') | DEFAULT 'pending' |
| `locale` | VARCHAR(10) | DEFAULT 'uz' |
| `timezone` | VARCHAR(50) | DEFAULT 'Asia/Tashkent' |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |
| `deleted_at` | TIMESTAMP | NULL |

**Indexes:** `phone`, `email`, `uuid`, `status`

---

### `webauthn_credentials`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | FK → users.id |
| `credential_id` | TEXT | NOT NULL |
| `credential_public_key` | TEXT | NOT NULL |
| `counter` | BIGINT UNSIGNED | DEFAULT 0 |
| `transports` | JSON | NULL |
| `aaguid` | VARCHAR(100) | NULL |
| `device_name` | VARCHAR(255) | NULL |
| `last_used_at` | TIMESTAMP | NULL |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |

**Indexes:** `user_id`

---

### `user_tenant_roles`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `user_id` | BIGINT UNSIGNED | FK → users.id |
| `tenant_id` | BIGINT UNSIGNED | FK → tenants.id |
| `role_id` | BIGINT UNSIGNED | FK → roles.id |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |

**Indexes:** UNIQUE(`user_id`, `tenant_id`, `role_id`), `tenant_id`, `role_id`

> This table is the core of multi-tenant role management. A user can be a `student` in Tenant A and a `teacher` in Tenant B simultaneously.

---

### `courses`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `uuid` | CHAR(36) | UNIQUE |
| `tenant_id` | BIGINT UNSIGNED | FK → tenants.id |
| `instructor_id` | BIGINT UNSIGNED | FK → instructors.id |
| `category_id` | BIGINT UNSIGNED | FK → categories.id |
| `subject_id` | BIGINT UNSIGNED | FK → subjects.id, NULL |
| `title` | VARCHAR(500) | NOT NULL |
| `slug` | VARCHAR(255) | NOT NULL |
| `description` | LONGTEXT | NULL |
| `thumbnail` | VARCHAR(500) | NULL |
| `price` | DECIMAL(15,2) | DEFAULT 0.00 |
| `currency` | VARCHAR(3) | DEFAULT 'UZS' |
| `is_free` | TINYINT(1) | DEFAULT 0 |
| `status` | ENUM('draft','review','published','archived') | DEFAULT 'draft' |
| `level` | ENUM('beginner','intermediate','advanced') | DEFAULT 'beginner' |
| `language` | VARCHAR(10) | DEFAULT 'uz' |
| `published_at` | TIMESTAMP | NULL |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |
| `deleted_at` | TIMESTAMP | NULL |

**Indexes:** `tenant_id`, `instructor_id`, `status`, `slug`, UNIQUE(`tenant_id`, `slug`)

---

### `video_assets`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `uuid` | CHAR(36) | UNIQUE |
| `tenant_id` | BIGINT UNSIGNED | FK → tenants.id |
| `provider` | ENUM('youtube','private','hls') | NOT NULL |
| `external_id` | VARCHAR(255) | NULL (YouTube video ID) |
| `storage_path` | VARCHAR(1000) | NULL (private uploads) |
| `hls_playlist_url` | VARCHAR(1000) | NULL |
| `cdn_url` | VARCHAR(1000) | NULL |
| `status` | ENUM('pending','processing','ready','failed') | DEFAULT 'pending' |
| `duration_seconds` | INT UNSIGNED | NULL |
| `file_size_bytes` | BIGINT UNSIGNED | NULL |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |

**Indexes:** `tenant_id`, `provider`, `status`

---

### `payments`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `uuid` | CHAR(36) | UNIQUE |
| `tenant_id` | BIGINT UNSIGNED | FK → tenants.id |
| `user_id` | BIGINT UNSIGNED | FK → users.id |
| `intent_id` | BIGINT UNSIGNED | FK → payment_intents.id |
| `provider` | ENUM('click','payme','manual') | NOT NULL |
| `provider_transaction_id` | VARCHAR(255) | NULL |
| `amount` | DECIMAL(15,2) | NOT NULL |
| `currency` | VARCHAR(3) | DEFAULT 'UZS' |
| `status` | ENUM('pending','completed','failed','refunded') | DEFAULT 'pending' |
| `idempotency_key` | VARCHAR(255) | UNIQUE, NOT NULL |
| `metadata` | JSON | NULL |
| `paid_at` | TIMESTAMP | NULL |
| `created_at` | TIMESTAMP | — |
| `updated_at` | TIMESTAMP | — |

**Indexes:** `tenant_id`, `user_id`, `status`, `idempotency_key`, `provider_transaction_id`

---

### `audit_logs`
| Column | Type | Constraints |
|---|---|---|
| `id` | BIGINT UNSIGNED | PK |
| `tenant_id` | BIGINT UNSIGNED | NULL (platform-level actions have no tenant) |
| `user_id` | BIGINT UNSIGNED | NULL |
| `action` | VARCHAR(255) | NOT NULL |
| `model_type` | VARCHAR(255) | NULL |
| `model_id` | BIGINT UNSIGNED | NULL |
| `old_values` | JSON | NULL |
| `new_values` | JSON | NULL |
| `ip_address` | VARCHAR(45) | NULL |
| `user_agent` | TEXT | NULL |
| `created_at` | TIMESTAMP | NOT NULL |

> [!CAUTION]
> `audit_logs` has NO `updated_at`, NO `deleted_at`, and NO soft delete. Records are **append-only** and must never be modified or deleted by application code.

**Indexes:** `tenant_id`, `user_id`, `action`, `created_at`, `model_type`+`model_id` (composite)

---

## Complete Proposed Schema

This section is the Phase 3 schema baseline and supersedes the earlier illustrative table excerpts. It is a logical MySQL schema proposal, not executable migration code. Resolve the open choices at the end of this document before implementation.

### Common storage conventions

- Engine: InnoDB; character set `utf8mb4`; use one MySQL 8.x target line in CI/staging/production.
- Most row entities use `id BIGINT UNSIGNED AUTO_INCREMENT`; lookup and join tables use their declared natural/composite key.
- Publicly addressable entity: `uuid CHAR(36) NOT NULL UNIQUE`, generated by the application. Do not expose internal numeric IDs through the API.
- Mutable records: `created_at DATETIME(6) NOT NULL`, `updated_at DATETIME(6) NOT NULL`; add `deleted_at DATETIME(6) NULL` only where reversible soft deletion is appropriate.
- Tenant-owned entities: `tenant_id BIGINT UNSIGNED NOT NULL`, indexed and FK-referenced to `tenants.id ON DELETE RESTRICT`; also define `UNIQUE (tenant_id, id)` to support same-tenant composite foreign keys.
- Global lookup tables and join tables use their declared natural/composite keys; they do not get unused UUID or soft-delete columns.
- Append-only event, finance, and audit records use `created_at` only and have no update/delete path.
- Store instants in UTC `DATETIME(6)`; store user/tenant time zones separately as IANA names.
- Currency amounts use integer minor units with an explicit ISO currency code. `currencies.minor_unit` defines conversion/formatting. Do not perform arithmetic with floats.
- Foreign keys use `ON DELETE RESTRICT` for financial, identity, enrollment, and audit history. Use `CASCADE` only for disposable dependent rows after a reviewed deletion policy.
- All foreign-key columns are indexed. Add listed composite unique/index keys for tenant scoping, idempotency, and common access paths.

### Identity and access control

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `users` (global) | `name VARCHAR(255)`, `phone_e164 VARCHAR(16) NOT NULL`, `phone_verified_at DATETIME(6) NULL`, `email VARCHAR(254) NULL`, `email_verified_at DATETIME(6) NULL`, `password_hash VARCHAR(255) NULL`, `status VARCHAR(24)`, `locale VARCHAR(16)`, `timezone VARCHAR(64)` | `UNIQUE(phone_e164)`, `UNIQUE(email)`; status index. Phone is normalized before insert. |
| `phone_verifications` (global) | `uuid`, `user_id BIGINT UNSIGNED NULL`, `phone_e164 VARCHAR(16)`, `purpose VARCHAR(32)`, `code_digest BINARY(32)`, `attempt_count SMALLINT UNSIGNED`, `expires_at DATETIME(6)`, `consumed_at DATETIME(6) NULL`, `requested_ip VARBINARY(16) NULL` | FK user; index `(phone_e164, purpose, expires_at)`; challenge is single-use, plaintext code is never stored. |
| `webauthn_challenges` (global) | `uuid`, `user_id BIGINT UNSIGNED NULL`, `ceremony VARCHAR(24)`, `challenge_digest BINARY(32)`, `rp_id VARCHAR(253)`, `origin VARCHAR(512)`, `expires_at DATETIME(6)`, `consumed_at DATETIME(6) NULL` | FK user; index `(user_id, ceremony, expires_at)`; consume atomically. |
| `webauthn_credentials` (global) | `user_id BIGINT UNSIGNED`, `credential_id VARBINARY(1024)`, `credential_id_hash BINARY(32)`, `public_key MEDIUMBLOB`, `sign_count BIGINT UNSIGNED`, `transports JSON NULL`, `aaguid BINARY(16) NULL`, `device_name VARCHAR(120) NULL`, `backup_eligible BOOLEAN`, `backup_state BOOLEAN`, `last_used_at DATETIME(6) NULL`, `revoked_at DATETIME(6) NULL` | FK user; unique credential hash; index `(user_id, revoked_at)`. A zero/non-incrementing counter is not alone treated as proof of replay. |
| `user_devices` (global) | `user_id BIGINT UNSIGNED`, `device_name VARCHAR(120)`, `platform VARCHAR(32) NULL`, `created_from_ip VARBINARY(16) NULL`, `last_seen_at DATETIME(6) NULL`, `revoked_at DATETIME(6) NULL` | FK user; index `(user_id, revoked_at)`; no invasive device fingerprint. |
| `login_sessions` (global) | `uuid`, `user_id BIGINT UNSIGNED`, `device_id BIGINT UNSIGNED NULL`, `tenant_id BIGINT UNSIGNED NULL`, `session_token_hash BINARY(32)`, `ip_address VARBINARY(16) NULL`, `user_agent_hash BINARY(32) NULL`, `last_seen_at DATETIME(6)`, `expires_at DATETIME(6)`, `revoked_at DATETIME(6) NULL` | Unique token hash; FKs user/device/optional tenant; indexes `(user_id, revoked_at, expires_at)` and `(tenant_id, user_id)`. Never store a bearer token in plaintext. |
| `roles` (global) | `code VARCHAR(80)`, `name VARCHAR(120)`, `scope VARCHAR(16)`, `description VARCHAR(500) NULL`, `is_system BOOLEAN` | Unique `(scope, code)`; scope is `platform` or `tenant`. |
| `permissions` (global) | `code VARCHAR(120)`, `group_name VARCHAR(80)`, `description VARCHAR(500) NULL` | Unique permission code. |
| `role_permissions` (global join) | `role_id BIGINT UNSIGNED`, `permission_id BIGINT UNSIGNED` | Composite PK `(role_id, permission_id)`; FKs to roles/permissions. |
| `user_tenant_roles` (tenant-owned) | `user_id BIGINT UNSIGNED`, `role_id BIGINT UNSIGNED`, `assigned_by_user_id BIGINT UNSIGNED NULL`, `status VARCHAR(20)`, `revoked_at DATETIME(6) NULL` | Unique `(tenant_id, user_id, role_id)`; FKs to users, tenant-scope roles and assigning user; membership is tenant-scoped and must be checked by policy. |
| `user_platform_roles` (global join) | `user_id BIGINT UNSIGNED`, `role_id BIGINT UNSIGNED`, `assigned_by_user_id BIGINT UNSIGNED NULL` | Composite PK `(user_id, role_id)`; FKs to users/roles; only platform-scope roles. |

### Tenancy, domains, plans, and configuration

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `tenants` (global root) | `name VARCHAR(255)`, `slug VARCHAR(100)`, `type VARCHAR(24)`, `status VARCHAR(24)`, `owner_user_id BIGINT UNSIGNED NULL`, `verified_at DATETIME(6) NULL`, `suspended_at DATETIME(6) NULL` | Unique slug and UUID; FK owner user; status/type indexes. |
| `tenant_domains` (tenant-owned) | `hostname VARCHAR(253)`, `domain_type VARCHAR(16)`, `verification_status VARCHAR(20)`, `verification_token_hash BINARY(32) NULL`, `verified_at DATETIME(6) NULL`, `is_primary BOOLEAN` | Unique normalized hostname globally; FK tenant; index `(tenant_id, is_primary)`. Stores only host mappings (subdomain/custom), not path routes. |
| `tenant_path_routes` (tenant-owned) | `platform_hostname VARCHAR(253)`, `path_slug VARCHAR(100)`, `is_active BOOLEAN` | Unique `(platform_hostname, path_slug)`; FK tenant; platform hostname must be allowlisted configuration. |
| `tenant_verifications` (tenant-owned) | `requested_by_user_id BIGINT UNSIGNED`, `verification_type VARCHAR(32)`, `status VARCHAR(24)`, `evidence_file_id BIGINT UNSIGNED NULL`, `reviewed_by_user_id BIGINT UNSIGNED NULL`, `reviewed_at DATETIME(6) NULL`, `decision_note VARCHAR(1000) NULL` | FKs to users/files; index `(tenant_id, status, created_at)`. Restrict access to evidence. |
| `tenant_branding` (tenant-owned, one-to-one) | `logo_file_id BIGINT UNSIGNED NULL`, `favicon_file_id BIGINT UNSIGNED NULL`, `primary_color CHAR(7) NULL`, `secondary_color CHAR(7) NULL`, `updated_by_user_id BIGINT UNSIGNED` | Unique tenant ID; FKs to files/user. Arbitrary executable CSS is not stored. |
| `tenant_settings` (tenant-owned) | `setting_key VARCHAR(120)`, `value_json JSON`, `updated_by_user_id BIGINT UNSIGNED` | Unique `(tenant_id, setting_key)`; allowlisted keys and value schemas. Never use for plaintext secrets. |
| `plans` (global) | `code VARCHAR(80)`, `name VARCHAR(160)`, `description TEXT NULL`, `status VARCHAR(20)`, `sort_order SMALLINT UNSIGNED` | Unique plan code; status index. |
| `currencies` (global) | `code CHAR(3)`, `name VARCHAR(80)`, `minor_unit TINYINT UNSIGNED`, `is_active BOOLEAN` | ISO code PK/unique; exponent is validated before money conversion. |
| `plan_prices` (global) | `plan_id BIGINT UNSIGNED`, `currency_code CHAR(3)`, `billing_period VARCHAR(16)`, `amount_minor BIGINT UNSIGNED`, `valid_from DATETIME(6)`, `valid_until DATETIME(6) NULL` | FKs plans/currencies; unique `(plan_id, currency_code, billing_period, valid_from)`. |
| `plan_features` (global) | `plan_id BIGINT UNSIGNED`, `feature_key VARCHAR(100)`, `value_json JSON` | Unique `(plan_id, feature_key)`; FK plan. |
| `tenant_subscriptions` (tenant-owned) | `plan_id BIGINT UNSIGNED`, `status VARCHAR(24)`, `billing_period VARCHAR(16)`, `currency_code CHAR(3)`, `amount_minor BIGINT UNSIGNED`, `starts_at DATETIME(6)`, `current_period_ends_at DATETIME(6)`, `cancelled_at DATETIME(6) NULL`, `ended_at DATETIME(6) NULL` | FKs plan/currency; indexes `(tenant_id, status, current_period_ends_at)` and `(plan_id, status)`. Enforce at most one effective subscription per tenant in a serialized domain transaction; do not store card credentials. |
| `subscription_renewals` (tenant-owned) | `subscription_id BIGINT UNSIGNED`, `payment_intent_id BIGINT UNSIGNED NULL`, `period_start DATETIME(6)`, `period_end DATETIME(6)`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `status VARCHAR(24)`, `paid_at DATETIME(6) NULL` | FKs subscription/payment intent/currency; unique `(tenant_id, subscription_id, period_start)`; status index. |
| `feature_flags` (global) | `flag_key VARCHAR(100)`, `description VARCHAR(500) NULL`, `enabled_globally BOOLEAN`, `rollout_percent TINYINT UNSIGNED` | Unique key; check rollout `<=100`. |
| `tenant_feature_flags` (tenant-owned) | `flag_key VARCHAR(100)`, `enabled BOOLEAN`, `value_json JSON NULL`, `updated_by_user_id BIGINT UNSIGNED` | Unique `(tenant_id, flag_key)`; FK actor; only override global flag definitions. |
| `system_configs` (global) | `config_key VARCHAR(120)`, `value_json JSON`, `is_public BOOLEAN`, `updated_by_user_id BIGINT UNSIGNED` | Unique config key; FK actor; secret material is stored in a secret manager, not this table/API. |

### Instructor, marketplace, courses, files, video, and learning

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `instructors` (tenant-owned) | `user_id BIGINT UNSIGNED`, `status VARCHAR(24)`, `approved_at DATETIME(6) NULL`, `suspended_at DATETIME(6) NULL` | Unique `(tenant_id, user_id)`; FK to global user; tenant membership/role checked by policy; supports the same user teaching in multiple tenants. |
| `instructor_profiles` (tenant-owned) | `instructor_id BIGINT UNSIGNED`, `display_name VARCHAR(160)`, `bio TEXT NULL`, `headline VARCHAR(255) NULL`, `public_profile BOOLEAN` | Unique `(tenant_id, instructor_id)`; composite instructor FK. |
| `instructor_verifications` (tenant-owned) | `instructor_id BIGINT UNSIGNED`, `status VARCHAR(24)`, `evidence_file_id BIGINT UNSIGNED NULL`, `reviewed_by_user_id BIGINT UNSIGNED NULL`, `reviewed_at DATETIME(6) NULL` | FKs instructor/file/reviewer; index `(tenant_id, instructor_id, status)`. |
| `subjects` (global taxonomy) | `code VARCHAR(80)`, `name VARCHAR(160)`, `parent_id BIGINT UNSIGNED NULL`, `status VARCHAR(20)` | Unique code; FK parent; index status. |
| `categories` (global taxonomy) | `slug VARCHAR(120)`, `name VARCHAR(160)`, `parent_id BIGINT UNSIGNED NULL`, `sort_order SMALLINT UNSIGNED`, `status VARCHAR(20)` | Unique slug; FK parent; index `(status, sort_order)`. |
| `tags` (global taxonomy) | `slug VARCHAR(100)`, `name VARCHAR(120)` | Unique slug. |
| `courses` (tenant-owned) | `instructor_id BIGINT UNSIGNED`, `category_id BIGINT UNSIGNED`, `subject_id BIGINT UNSIGNED NULL`, `title VARCHAR(255)`, `slug VARCHAR(180)`, `description MEDIUMTEXT NULL`, `price_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `level VARCHAR(24)`, `language VARCHAR(16)`, `status VARCHAR(24)`, `published_at DATETIME(6) NULL` | Unique `(tenant_id, id)` and `(tenant_id, slug)`; same-tenant instructor FK; FKs global category/subject/currency; indexes `(tenant_id, status, published_at)` and `(category_id, subject_id)`. |
| `course_tags` (tenant-owned join) | `course_id BIGINT UNSIGNED`, `tag_id BIGINT UNSIGNED` | Composite PK `(tenant_id, course_id, tag_id)`; same-tenant course FK; global tag FK. |
| `course_sections` (tenant-owned) | `course_id BIGINT UNSIGNED`, `title VARCHAR(255)`, `sort_order INT UNSIGNED`, `status VARCHAR(20)` | Unique `(tenant_id, id)` and `(tenant_id, course_id, sort_order)`; same-tenant course FK. |
| `file_assets` (tenant-owned or explicitly platform-owned) | `tenant_id BIGINT UNSIGNED NULL`, `owner_scope VARCHAR(16)`, `uploaded_by_user_id BIGINT UNSIGNED`, `storage_driver VARCHAR(40)`, `storage_key VARCHAR(1024)`, `original_name VARCHAR(255)`, `mime_type VARCHAR(127)`, `size_bytes BIGINT UNSIGNED`, `sha256 BINARY(32)`, `scan_status VARCHAR(20)`, `status VARCHAR(20)` | Check `owner_scope='platform'` iff tenant is null; unique `(storage_driver, storage_key)`; FK uploader; indexes `(tenant_id, status, created_at)` and `(tenant_id, sha256)`. Never store filesystem paths or public URLs as authorization. |
| `video_assets` (tenant-owned) | `provider VARCHAR(24)`, `external_id VARCHAR(255) NULL`, `source_file_id BIGINT UNSIGNED NULL`, `manifest_storage_key VARCHAR(1024) NULL`, `status VARCHAR(24)`, `duration_seconds INT UNSIGNED NULL`, `source_size_bytes BIGINT UNSIGNED NULL`, `processed_at DATETIME(6) NULL`, `failure_code VARCHAR(80) NULL` | Unique `(tenant_id, id)`; same-tenant file FK; indexes `(tenant_id, status, created_at)` and `(provider, external_id)`. Keep private URLs/credentials out of client-visible records. |
| `video_playback_sessions` (tenant-owned) | `video_asset_id BIGINT UNSIGNED`, `lesson_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `session_token_hash BINARY(32)`, `issued_at DATETIME(6)`, `expires_at DATETIME(6)`, `revoked_at DATETIME(6) NULL`, `last_seen_at DATETIME(6) NULL` | Same-tenant asset/lesson FKs and user FK; unique token hash; indexes `(tenant_id, user_id, expires_at)` and `(tenant_id, video_asset_id, expires_at)`. Store no bearer token. |
| `video_access_logs` (append-only) | `tenant_id BIGINT UNSIGNED`, `video_asset_id BIGINT UNSIGNED`, `lesson_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED NULL`, `playback_session_id BIGINT UNSIGNED NULL`, `event_type VARCHAR(32)`, `occurred_at DATETIME(6)`, `ip_address VARBINARY(16) NULL`, `user_agent_hash BINARY(32) NULL` | Same-tenant asset/lesson/session FKs; user FK; indexes `(tenant_id, video_asset_id, occurred_at)` and `(tenant_id, user_id, occurred_at)`. Never log playback tokens. |
| `lessons` (tenant-owned) | `section_id BIGINT UNSIGNED`, `video_asset_id BIGINT UNSIGNED NULL`, `title VARCHAR(255)`, `lesson_type VARCHAR(24)`, `content MEDIUMTEXT NULL`, `sort_order INT UNSIGNED`, `is_free_preview BOOLEAN`, `duration_seconds INT UNSIGNED NULL`, `status VARCHAR(20)` | Unique `(tenant_id, id)` and `(tenant_id, section_id, sort_order)`; composite section/video FKs. |
| `lesson_resources` (tenant-owned) | `lesson_id BIGINT UNSIGNED`, `file_asset_id BIGINT UNSIGNED`, `title VARCHAR(255)`, `resource_type VARCHAR(24)`, `sort_order INT UNSIGNED` | Same-tenant lesson/file FKs; index `(tenant_id, lesson_id, sort_order)`. |
| `course_enrollments` (tenant-owned) | `course_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `payment_intent_id BIGINT UNSIGNED NULL`, `status VARCHAR(24)`, `enrolled_at DATETIME(6)`, `expires_at DATETIME(6) NULL`, `completed_at DATETIME(6) NULL` | Unique `(tenant_id, course_id, user_id)`; composite course/payment intent FKs; user FK; index `(tenant_id, user_id, status)`. |
| `course_ratings` (tenant-owned) | `course_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `rating TINYINT UNSIGNED` | Unique `(tenant_id, course_id, user_id)`; check `rating BETWEEN 1 AND 5`; course/user FKs. |
| `course_reviews` (tenant-owned) | `rating_id BIGINT UNSIGNED`, `body TEXT NULL`, `moderation_status VARCHAR(20)`, `moderated_by_user_id BIGINT UNSIGNED NULL`, `moderated_at DATETIME(6) NULL` | Unique `(tenant_id, rating_id)`; rating/reviewer FKs; index `(tenant_id, moderation_status, created_at)`. |
| `lesson_progress` (tenant-owned) | `lesson_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `watched_seconds INT UNSIGNED`, `is_completed BOOLEAN`, `last_position_seconds INT UNSIGNED`, `completed_at DATETIME(6) NULL` | Unique `(tenant_id, lesson_id, user_id)`; same-tenant lesson FK and user FK; index `(tenant_id, user_id, is_completed)`. Completion is server-validated. |
| `learning_sessions` (tenant-owned, append-only events) | `lesson_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `started_at DATETIME(6)`, `ended_at DATETIME(6) NULL`, `watch_seconds INT UNSIGNED`, `source VARCHAR(24)` | Same-tenant lesson FK and user FK; indexes `(tenant_id, user_id, started_at)` and `(tenant_id, lesson_id, started_at)`. |
| `course_certificates` (tenant-owned) | `course_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `certificate_number VARCHAR(80)`, `file_asset_id BIGINT UNSIGNED NULL`, `issued_at DATETIME(6)`, `revoked_at DATETIME(6) NULL` | Unique certificate UUID/number; unique `(tenant_id, course_id, user_id)`; same-tenant course/file FKs and user FK. Public verification reveals minimal fields only. |

### Assessment, homework, scheduling, attendance, and parent records

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `assessments` (tenant-owned) | `lesson_id BIGINT UNSIGNED`, `title VARCHAR(255)`, `assessment_type VARCHAR(24)`, `time_limit_seconds INT UNSIGNED NULL`, `max_attempts SMALLINT UNSIGNED NULL`, `available_from DATETIME(6) NULL`, `due_at DATETIME(6) NULL`, `status VARCHAR(20)` | Same-tenant lesson FK; index `(tenant_id, lesson_id, status)`. |
| `assessment_questions` (tenant-owned) | `assessment_id BIGINT UNSIGNED`, `question_type VARCHAR(24)`, `prompt MEDIUMTEXT`, `options_json JSON NULL`, `answer_key_json JSON NULL`, `points DECIMAL(9,2)`, `sort_order INT UNSIGNED` | Same-tenant assessment FK; unique `(tenant_id, assessment_id, sort_order)`. Answer keys are never returned to learners before permitted. |
| `assessment_submissions` (tenant-owned) | `assessment_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `attempt_number SMALLINT UNSIGNED`, `status VARCHAR(24)`, `score DECIMAL(9,2) NULL`, `max_score DECIMAL(9,2)`, `submitted_at DATETIME(6) NULL`, `graded_by_user_id BIGINT UNSIGNED NULL`, `graded_at DATETIME(6) NULL` | Unique `(tenant_id, assessment_id, user_id, attempt_number)`; same-tenant assessment FK and user/grader FKs; index `(tenant_id, user_id, status)`. |
| `submission_answers` (tenant-owned) | `submission_id BIGINT UNSIGNED`, `question_id BIGINT UNSIGNED`, `answer_json JSON`, `score DECIMAL(9,2) NULL`, `feedback TEXT NULL` | Unique `(tenant_id, submission_id, question_id)`; composite submission/question FKs. |
| `homeworks` (tenant-owned) | `lesson_id BIGINT UNSIGNED`, `title VARCHAR(255)`, `instructions MEDIUMTEXT`, `due_at DATETIME(6) NULL`, `max_score DECIMAL(9,2) NULL`, `status VARCHAR(20)` | Same-tenant lesson FK; index `(tenant_id, lesson_id, due_at)`. |
| `homework_submissions` (tenant-owned) | `homework_id BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `attempt_number SMALLINT UNSIGNED`, `response_text MEDIUMTEXT NULL`, `status VARCHAR(24)`, `score DECIMAL(9,2) NULL`, `feedback TEXT NULL`, `submitted_at DATETIME(6) NULL`, `graded_by_user_id BIGINT UNSIGNED NULL`, `graded_at DATETIME(6) NULL` | Unique `(tenant_id, homework_id, user_id, attempt_number)`; same-tenant homework FK; user/grader FKs. Submission files use a separate relation to `file_assets`, not JSON file IDs. |
| `homework_submission_files` (tenant-owned join) | `homework_submission_id BIGINT UNSIGNED`, `file_asset_id BIGINT UNSIGNED`, `sort_order SMALLINT UNSIGNED` | Composite PK `(tenant_id, homework_submission_id, file_asset_id)`; same-tenant submission and file FKs. |
| `schedules` (tenant-owned) | `course_id BIGINT UNSIGNED NULL`, `title VARCHAR(255)`, `timezone VARCHAR(64)`, `recurrence_rule VARCHAR(512) NULL`, `location VARCHAR(255) NULL`, `status VARCHAR(20)` | Same-tenant course FK; index `(tenant_id, status)`. |
| `schedule_sessions` (tenant-owned) | `schedule_id BIGINT UNSIGNED`, `starts_at DATETIME(6)`, `ends_at DATETIME(6)`, `location VARCHAR(255) NULL`, `status VARCHAR(20)` | Same-tenant schedule FK; check `ends_at > starts_at`; indexes `(tenant_id, starts_at, ends_at)` and `(tenant_id, schedule_id, starts_at)`. |
| `attendance_sessions` (tenant-owned) | `schedule_session_id BIGINT UNSIGNED`, `status VARCHAR(20)`, `opened_by_user_id BIGINT UNSIGNED`, `finalized_at DATETIME(6) NULL` | Unique `(tenant_id, schedule_session_id)`; same-tenant schedule session FK; actor FK. |
| `attendance_records` (tenant-owned) | `attendance_session_id BIGINT UNSIGNED`, `student_user_id BIGINT UNSIGNED`, `status VARCHAR(20)`, `marked_by_user_id BIGINT UNSIGNED`, `marked_at DATETIME(6)`, `note VARCHAR(500) NULL` | Unique `(tenant_id, attendance_session_id, student_user_id)`; same-tenant attendance session FK; user/actor FKs. |
| `parent_profiles` (global) | `user_id BIGINT UNSIGNED`, `preferred_locale VARCHAR(16) NULL` | Unique user FK; avoid collecting unrelated emergency/identity data until requirements justify it. |
| `parent_child_links` (tenant-owned) | `parent_user_id BIGINT UNSIGNED`, `child_user_id BIGINT UNSIGNED`, `relationship VARCHAR(24)`, `status VARCHAR(20)`, `verified_by_user_id BIGINT UNSIGNED NULL`, `verified_at DATETIME(6) NULL`, `revoked_at DATETIME(6) NULL` | Unique `(tenant_id, parent_user_id, child_user_id)`; FKs to users/optional verifier; index `(tenant_id, child_user_id, status)`. A link is not active until approved verification completes. |
| `parent_link_tokens` (tenant-owned) | `parent_child_link_id BIGINT UNSIGNED NULL`, `requested_by_user_id BIGINT UNSIGNED`, `token_digest BINARY(32)`, `purpose VARCHAR(24)`, `expires_at DATETIME(6)`, `consumed_at DATETIME(6) NULL` | Unique digest; same-tenant link FK; requester FK; short-lived and one-time. |

### Payments, SaaS billing, marketplace finance, and ledger

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `payment_intents` (tenant-owned) | `payer_user_id BIGINT UNSIGNED`, `purpose VARCHAR(24)`, `course_id BIGINT UNSIGNED NULL`, `plan_id BIGINT UNSIGNED NULL`, `subscription_id BIGINT UNSIGNED NULL`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `status VARCHAR(24)`, `idempotency_key VARCHAR(128)`, `expires_at DATETIME(6)`, `completed_at DATETIME(6) NULL` | Unique `(tenant_id, payer_user_id, idempotency_key)`; FKs to users/courses/plans/subscriptions/currency; check exactly one target is populated and matches purpose; index `(tenant_id, status, expires_at)`. Amount/target are computed server-side and immutable after creation. |
| `payments` (tenant-owned) | `payment_intent_id BIGINT UNSIGNED`, `provider VARCHAR(24)`, `status VARCHAR(24)`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `provider_transaction_id VARCHAR(191) NULL`, `paid_at DATETIME(6) NULL`, `failure_code VARCHAR(80) NULL` | Same-tenant payment-intent FK; unique `(provider, provider_transaction_id)` when non-null; index `(tenant_id, payment_intent_id, status)`. |
| `payment_transactions` (tenant-owned, append-only) | `payment_id BIGINT UNSIGNED`, `provider VARCHAR(24)`, `provider_transaction_id VARCHAR(191) NULL`, `event_type VARCHAR(40)`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `status VARCHAR(24)`, `provider_occurred_at DATETIME(6) NULL` | Same-tenant payment FK; unique provider transaction/event reference where available; index `(tenant_id, payment_id, created_at)`. |
| `payment_webhook_logs` (global/tenant-attributed, append-only) | `tenant_id BIGINT UNSIGNED NULL`, `provider VARCHAR(24)`, `provider_event_id VARCHAR(191)`, `payload_digest BINARY(32)`, `sanitized_payload JSON NULL`, `signature_valid BOOLEAN`, `processing_status VARCHAR(24)`, `received_at DATETIME(6)`, `processed_at DATETIME(6) NULL`, `error_code VARCHAR(80) NULL` | Unique `(provider, provider_event_id)`; optional tenant FK; index `(provider, processing_status, received_at)`. Do not store secrets, card data, or unrestricted raw payloads. |
| `refunds` (tenant-owned) | `payment_id BIGINT UNSIGNED`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `reason_code VARCHAR(40)`, `status VARCHAR(24)`, `provider_refund_id VARCHAR(191) NULL`, `requested_by_user_id BIGINT UNSIGNED`, `processed_at DATETIME(6) NULL` | Same-tenant payment FK; unique provider refund ID when present; FKs currency/user; index `(tenant_id, payment_id, status)`. |
| `manual_payment_proofs` (tenant-owned) | `payment_intent_id BIGINT UNSIGNED`, `file_asset_id BIGINT UNSIGNED`, `submitted_by_user_id BIGINT UNSIGNED`, `review_status VARCHAR(20)`, `reviewed_by_user_id BIGINT UNSIGNED NULL`, `reviewed_at DATETIME(6) NULL`, `review_note VARCHAR(1000) NULL` | Same-tenant intent/file FKs; user/reviewer FKs; index `(tenant_id, review_status, created_at)`. |
| `commission_rules` (global/tenant-attributed) | `tenant_id BIGINT UNSIGNED NULL`, `scope_key BIGINT UNSIGNED`, `rate_basis_points SMALLINT UNSIGNED`, `effective_from DATETIME(6)`, `effective_until DATETIME(6) NULL`, `status VARCHAR(20)` | Unique `(scope_key, effective_from)`; check `scope_key=0` iff tenant is null, otherwise scope key equals tenant ID; check rate `<=10000`; tenant FK when non-null. |
| `instructor_earnings` (tenant-owned) | `instructor_id BIGINT UNSIGNED`, `payment_id BIGINT UNSIGNED`, `gross_minor BIGINT UNSIGNED`, `commission_minor BIGINT UNSIGNED`, `net_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `status VARCHAR(24)`, `available_at DATETIME(6) NULL` | Unique `(tenant_id, payment_id, instructor_id)`; same-tenant instructor/payment FKs; check gross = commission + net; index `(tenant_id, instructor_id, status, available_at)`. |
| `instructor_payout_accounts` (tenant-owned) | `instructor_id BIGINT UNSIGNED`, `provider VARCHAR(40)`, `provider_account_token_encrypted VARBINARY(1024)`, `masked_account VARCHAR(64) NULL`, `currency_code CHAR(3)`, `verification_status VARCHAR(24)`, `verified_at DATETIME(6) NULL`, `revoked_at DATETIME(6) NULL` | Same-tenant instructor FK; index `(tenant_id, instructor_id, revoked_at)`; store provider tokens encrypted, never raw card/bank credentials; legal/KYC requirements remain open. |
| `payout_batches` (tenant-owned) | `status VARCHAR(24)`, `currency_code CHAR(3)`, `total_minor BIGINT UNSIGNED`, `requested_by_user_id BIGINT UNSIGNED`, `approved_by_user_id BIGINT UNSIGNED NULL`, `processed_at DATETIME(6) NULL`, `provider_reference VARCHAR(191) NULL` | FKs users/currency; index `(tenant_id, status, created_at)`. |
| `payout_batch_items` (tenant-owned join) | `payout_batch_id BIGINT UNSIGNED`, `instructor_earning_id BIGINT UNSIGNED`, `amount_minor BIGINT UNSIGNED` | Unique `(tenant_id, instructor_earning_id)` to prevent double payout; same-tenant FKs. |
| `ledger_accounts` (global chart) | `account_code VARCHAR(40)`, `name VARCHAR(120)`, `normal_side VARCHAR(8)`, `currency_code CHAR(3) NULL`, `is_active BOOLEAN` | Unique account code; FK currency when fixed-currency account. |
| `ledger_transactions` (tenant-owned or platform-level) | `tenant_id BIGINT UNSIGNED NULL`, `scope_key BIGINT UNSIGNED`, `source_type VARCHAR(40)`, `source_uuid CHAR(36)`, `status VARCHAR(20)`, `posted_at DATETIME(6) NULL`, `reversal_of_id BIGINT UNSIGNED NULL` | Unique `(scope_key, id)` and `(scope_key, source_type, source_uuid)`; check `scope_key=0` iff tenant is null, otherwise scope key equals tenant ID; self-FK for reversal; posted rows are immutable. |
| `ledger_entries` (append-only) | `ledger_transaction_id BIGINT UNSIGNED`, `scope_key BIGINT UNSIGNED`, `account_id BIGINT UNSIGNED`, `side VARCHAR(6)`, `amount_minor BIGINT UNSIGNED`, `currency_code CHAR(3)`, `tenant_id BIGINT UNSIGNED NULL`, `instructor_id BIGINT UNSIGNED NULL` | Composite FK `(scope_key, ledger_transaction_id)` to ledger transaction `(scope_key, id)`; check scope/tenant consistency; FKs account/currency/optional instructor/tenant; indexes `(tenant_id, account_id, created_at)` and `(instructor_id, created_at)`. A transaction must balance per currency before posting; enforce in one service transaction. Corrections append reversals. |

### Telegram, notifications, analytics, audit, and infrastructure

| Table | Columns beyond common fields | Constraints and indexes |
|---|---|---|
| `telegram_accounts` (global) | `user_id BIGINT UNSIGNED`, `active_user_key BIGINT UNSIGNED NULL`, `telegram_user_id VARCHAR(32)`, `chat_id_encrypted VARBINARY(512)`, `username VARCHAR(64) NULL`, `linked_at DATETIME(6)`, `revoked_at DATETIME(6) NULL` | Unique Telegram user ID and unique nullable `active_user_key` (set to user ID only while active); FK user; never expose encrypted chat ID. |
| `telegram_link_tokens` (global) | `user_id BIGINT UNSIGNED`, `token_digest BINARY(32)`, `expires_at DATETIME(6)`, `consumed_at DATETIME(6) NULL` | Unique digest; FK user; short-lived and one-time. |
| `telegram_messages` (global/tenant-attributed) | `tenant_id BIGINT UNSIGNED NULL`, `telegram_account_id BIGINT UNSIGNED`, `idempotency_key VARCHAR(128)`, `body TEXT`, `status VARCHAR(24)`, `attempt_count SMALLINT UNSIGNED`, `provider_message_id VARCHAR(64) NULL`, `sent_at DATETIME(6) NULL`, `failed_at DATETIME(6) NULL` | Unique idempotency key; FK account/optional tenant; indexes `(status, created_at)` and `(telegram_account_id, created_at)`. |
| `notifications` (global/tenant-attributed) | `tenant_id BIGINT UNSIGNED NULL`, `user_id BIGINT UNSIGNED`, `event_key VARCHAR(100)`, `payload_json JSON`, `status VARCHAR(24)`, `scheduled_for DATETIME(6) NULL`, `sent_at DATETIME(6) NULL`, `read_at DATETIME(6) NULL` | FK user/optional tenant; indexes `(status, scheduled_for)`, `(user_id, read_at, created_at)` and `(tenant_id, user_id, created_at)`. Dispatch and retries happen asynchronously. |
| `notification_preferences` (global/tenant-attributed) | `tenant_id BIGINT UNSIGNED NULL`, `scope_key BIGINT UNSIGNED`, `user_id BIGINT UNSIGNED`, `event_key VARCHAR(100)`, `channel VARCHAR(24)`, `enabled BOOLEAN` | Unique `(scope_key, user_id, event_key, channel)`; `scope_key=0` for global preference, otherwise equals tenant ID; FK user/tenant; supported channel/event allowlists. |
| `notification_logs` (append-only delivery attempts) | `tenant_id BIGINT UNSIGNED NULL`, `notification_id BIGINT UNSIGNED NULL`, `user_id BIGINT UNSIGNED`, `channel VARCHAR(24)`, `provider VARCHAR(40) NULL`, `idempotency_key VARCHAR(128)`, `status VARCHAR(24)`, `attempt_count SMALLINT UNSIGNED`, `provider_message_id VARCHAR(191) NULL`, `delivered_at DATETIME(6) NULL`, `error_code VARCHAR(80) NULL` | Unique idempotency key; FKs user/notification/tenant; indexes `(status, created_at)` and `(user_id, created_at)`. |
| `analytics_events` (append-only) | `tenant_id BIGINT UNSIGNED NULL`, `event_key VARCHAR(100)`, `actor_user_id BIGINT UNSIGNED NULL`, `subject_uuid CHAR(36) NULL`, `occurred_at DATETIME(6)`, `dimensions_json JSON NULL` | FKs tenant/actor; indexes `(tenant_id, event_key, occurred_at)` and `(occurred_at)`; prohibit secrets and unnecessary direct identifiers. |
| `daily_metric_snapshots` (tenant/global aggregate) | `tenant_id BIGINT UNSIGNED NULL`, `scope_key BIGINT UNSIGNED`, `metric_key VARCHAR(100)`, `metric_date DATE`, `dimensions_hash BINARY(32)`, `value_decimal DECIMAL(20,4)`, `currency_code CHAR(3) NULL` | Unique `(scope_key, metric_key, metric_date, dimensions_hash)`; `scope_key=0` for platform aggregate, otherwise equals tenant ID; index `(metric_key, metric_date)`. |
| `audit_logs` (append-only) | `tenant_id BIGINT UNSIGNED NULL`, `actor_user_id BIGINT UNSIGNED NULL`, `action VARCHAR(100)`, `resource_type VARCHAR(100) NULL`, `resource_uuid CHAR(36) NULL`, `request_id VARCHAR(64) NULL`, `ip_address VARBINARY(16) NULL`, `user_agent_hash BINARY(32) NULL`, `changes_json JSON NULL`, `created_at DATETIME(6)` | No `updated_at`/`deleted_at`; indexes `(tenant_id, created_at)`, `(actor_user_id, created_at)`, `(action, created_at)`, `(resource_type, resource_uuid)`. Redact secrets and minimize PII. |
| `outbox_messages` (append-only lifecycle) | `tenant_id BIGINT UNSIGNED NULL`, `event_uuid CHAR(36)`, `event_type VARCHAR(120)`, `aggregate_type VARCHAR(100)`, `aggregate_uuid CHAR(36)`, `payload_json JSON`, `occurred_at DATETIME(6)`, `published_at DATETIME(6) NULL`, `attempt_count SMALLINT UNSIGNED`, `last_error_code VARCHAR(80) NULL` | Unique event UUID; indexes `(published_at, occurred_at)` and `(tenant_id, aggregate_type, aggregate_uuid)`. Persist in same transaction as the domain state change. |
| `idempotency_records` (global/tenant-attributed) | `tenant_id BIGINT UNSIGNED NULL`, `scope_key BIGINT UNSIGNED`, `actor_key BINARY(32)`, `operation VARCHAR(100)`, `idempotency_key VARCHAR(128)`, `request_digest BINARY(32)`, `response_status SMALLINT UNSIGNED NULL`, `response_reference_uuid CHAR(36) NULL`, `expires_at DATETIME(6)` | Unique `(scope_key, actor_key, operation, idempotency_key)`; check `scope_key=0` iff tenant is null, otherwise scope key equals tenant ID; `actor_key` is a keyed digest of the authenticated principal or approved anonymous client scope; indexes `(expires_at)`; same key with a different request digest is a conflict. |

### Laravel and queue-support tables

Use framework migrations for `migrations`; add `jobs`, `job_batches`, `failed_jobs`, `sessions`, `cache`, `cache_locks`, and Sanctum `personal_access_tokens` only for the selected database-backed drivers/features. Use the exact table shape required by the approved Laravel version rather than hand-maintaining framework internals here. Retention and access controls must be configured for session/cache/job payloads; do not place secrets or full payment payloads in queued jobs.

### Tenant-safe foreign keys and indexes

1. Every tenant-owned parent defines `UNIQUE (tenant_id, id)`.
2. A child referencing a tenant-owned parent defines a composite FK `(tenant_id, parent_id) REFERENCES parent(tenant_id, id)`. Examples: `lessons → course_sections`, `course_sections → courses`, `course_enrollments → courses`, `attendance_records → attendance_sessions`.
3. Global users are referenced by `user_id`; tenant membership is checked through `user_tenant_roles` and application policies.
4. Domain hostnames, normalized phone numbers, credential digests, provider event IDs, idempotency keys, and resource slugs have the unique indexes described above.
5. Add covering indexes only from measured query patterns. Avoid indexing long JSON/text values or sensitive raw data.

### Decisions that still affect the schema

- Course discovery ownership and whether categories/subjects may be tenant-managed.
- Account age/guardian-consent collection requirements and legal data-retention periods.
- Supported payment currencies and per-currency minor-unit rules.
- Refund/chargeback policy, payout schedule, KYC/tax obligations, and whether balances are held or settled externally.
- Whether a tenant may define custom roles/permissions or only assign platform-defined tenant roles.
- Whether schedules require recurring-series exceptions, enrollment rosters, or resource/room booking.

These are called out instead of silently hard-coding assumptions. This proposed schema can be refined after the business decisions are confirmed.

---

## Data Retention — Provisional

The retention periods below are **not approved** and must be replaced with a policy reviewed against applicable Uzbek and other relevant education, consumer, payment, privacy, and accounting obligations. Until then, do not implement automatic hard-delete jobs for production records.

| Data Type | Retention | Action |
|---|---|---|
| Audit / payment / ledger records | To be decided with legal/accounting review | Preserve append-only history; use approved archival/deletion policy |
| Notification and analytics events | To be decided | Minimize personal data; aggregate only where approved |
| Sessions, challenges, OTP verifiers | Short operational TTL to be selected | Expire/revoke promptly; never log raw tokens/codes |
| Soft-deleted business records | To be decided | No generic purge until legal hold and relationship handling are defined |
| Video access logs | To be decided | Define security value, privacy impact, and archive controls |
| Student, guardian, and minor-related records | To be decided with privacy/legal review | Minimize fields and access; define guardian rights, legal holds, and deletion/export process |
| Uploaded files, verification evidence, and generated certificates | To be decided | Retain only while referenced/required; securely delete storage objects after approved policy and hold checks |

---

## Tenant Ownership Rules

Every tenant-owned table must have:

1. `tenant_id BIGINT UNSIGNED NOT NULL` column
2. `FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
3. An index on `tenant_id`
4. Tenant context enforced by application services, authorization policies, and fail-closed query constraints; a global scope may provide defense in depth

For relationships that must stay within one tenant, add composite uniqueness and foreign-key constraints such as `(tenant_id, course_id)` and reference those same composite keys from child rows. A `tenant_id` FK alone does not prevent a row in tenant A from referencing a resource in tenant B. Do not permit request-level code to bypass tenant scoping by omitting context or casually removing global scopes.

Platform-global tables have no `tenant_id`: `users`, `roles`, `permissions`, `user_platform_roles`, `plans`, `currencies`, `plan_features`, `plan_prices`, `subjects`, `categories`, `tags`, `feature_flags`, `system_configs`, and `parent_profiles`. `file_assets` is intentionally tenant-owned or platform-owned and uses a nullable tenant FK plus an owner-scope check. Some append-only/shared tables (`audit_logs`, `analytics_events`, `payment_webhook_logs`, `outbox_messages`, `ledger_transactions`, `ledger_entries`) permit nullable tenant attribution for platform-level records; scoped rows use an explicit `scope_key` where needed, and privileged access paths must be separately authorized.

> [!WARNING]
> `users` has no `tenant_id` because one user may belong to multiple tenants. The `user_tenant_roles` pivot table establishes the relationship.

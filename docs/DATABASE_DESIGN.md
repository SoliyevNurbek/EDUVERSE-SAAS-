# EDUVERSE — Database Design

> **Scope:** Initial database architecture and illustrative table inventory
> **Status:** Draft only; this is not a complete ERD or migration-ready schema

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

The table excerpts below are illustrative. Nullability, lifecycle states, tenant ownership, composite constraints, retention periods, and provider-specific transaction fields must be reviewed before migrations are written. Do not treat this draft as approval to create or alter a database.

---

## Migration Order (Dependency-safe)

```
1.  users (global identity; no tenant FK)
2.  phone_verifications
3.  webauthn_credentials
4.  user_devices
5.  roles
6.  permissions
7.  tenants (owner_user_id references users)
8.  tenant_domains
9.  tenant_branding
10. tenant_settings
11. tenant_feature_flags
12. login_sessions
13. role_permissions
14. user_tenant_roles
15. plans
16. plan_features
17. tenant_subscriptions
18. subscription_renewals
19. instructors
20. instructor_profiles
21. instructor_verifications
22. subjects
23. categories
24. tags
25. courses
26. course_tags
27. course_sections
28. lessons
29. file_assets
30. video_assets
31. lesson_resources
32. course_enrollments
33. course_reviews
34. course_ratings
35. lesson_progress
36. learning_sessions
37. course_certificates
38. assessments
39. assessment_questions
40. assessment_submissions
41. submission_answers
42. homeworks
43. homework_submissions
44. schedules
45. schedule_sessions
46. attendance_sessions
47. attendance_records
48. parent_profiles
49. parent_child_links
50. payment_intents
51. payments
52. payment_transactions
53. refunds
54. payment_webhook_logs
55. commission_rules
56. instructor_earnings
57. payout_batches
58. financial_ledger
59. telegram_accounts
60. telegram_link_tokens
61. telegram_messages
62. notifications
63. notification_preferences
64. notification_logs
65. analytics_events
66. daily_metric_snapshots
67. audit_logs
68. system_configs
69. feature_flags
70. video_playback_sessions
71. video_access_logs
```

---

## Core Table Definitions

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

## Data Retention — Provisional

The durations below are planning placeholders, not legal advice or approved retention periods. Confirm applicable Uzbek and other relevant education, consumer, payment, privacy, and accounting obligations before setting retention/deletion jobs. Preserve legal holds and avoid deleting financial/audit evidence through generic soft-delete cleanup.

| Data Type | Retention | Action |
|---|---|---|
| Audit logs | 7 years | Archive to cold storage after 2 years |
| Payment records | 7 years | Legal/fiscal requirement |
| Notification logs | 90 days | Auto-purge |
| Analytics events | 2 years | Aggregate → purge raw events |
| Session records | 90 days | Auto-purge expired sessions |
| Soft-deleted records | 30 days | Hard-delete via scheduled job |
| OTP codes | 10 minutes | Auto-expire + purge |
| Video access logs | 1 year | Archive after 3 months |

---

## Tenant Ownership Rules

Every table that contains tenant-specific data is expected to have:

1. `tenant_id BIGINT UNSIGNED NOT NULL` column
2. `FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT`
3. An index on `tenant_id`
4. Tenant context enforced by application services, authorization policies, and fail-closed query constraints; a global scope may provide defense in depth

For relationships that must stay within one tenant, add composite uniqueness and foreign-key constraints such as `(tenant_id, course_id)` and reference those same composite keys from child rows. A `tenant_id` FK alone does not prevent a row in tenant A from referencing a resource in tenant B. Do not permit request-level code to bypass tenant scoping by omitting context or casually removing global scopes.

**Tables WITHOUT tenant_id** (platform-global):
`users`, `roles`, `permissions`, `plans`, `audit_logs`, `system_configs`, `feature_flags`

> [!WARNING]
> `users` has no `tenant_id` because one user may belong to multiple tenants. The `user_tenant_roles` pivot table establishes the relationship.

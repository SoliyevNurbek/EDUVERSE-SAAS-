# EDUVERSE — Architecture Decisions (ADR)

> This document records approved constraints and proposed decisions for architecture review.
> A **Proposed** decision must not be treated as implementation approval. Only user-approved requirements are marked **Accepted**.

---

## ADR-001: Modular Monolith over Microservices

**Status:** Accepted

**Context:** EDUVERSE is a new platform. The team is small. Infrastructure complexity must be minimized.

**Decision:** Use a Modular Monolith with hard module boundaries. Microservices are explicitly excluded unless a specific measurable technical reason emerges.

**Rationale:**
- Single deployment unit reduces DevOps complexity
- ACID transactions across modules without distributed saga patterns
- Developer experience: one backend deployment unit and one backend test suite; the frontend is separately built from its own directory in the same repository
- Module boundaries can be extracted to microservices later if needed (e.g., Video Processing)

**Consequences:** Must enforce module boundaries through conventions and code review, not runtime isolation.

---

## ADR-008: Keep frontend, backend, and documentation in the existing monorepo

**Status:** Accepted

**Context:** The user directed that the frontend and backend scaffolds be pushed to the already-cloned `SoliyevNurbek/EDUVERSE-SAAS-` repository instead of creating additional GitHub repositories.

**Decision:** Keep `docs/`, `eduverse-frontend/`, and `eduverse-backend/` in the existing repository. Preserve API, runtime, and domain boundaries between the applications; do not merge frontend business code into Laravel or backend domain logic into React.

**Rationale:**
- Matches the user's explicit repository and push instruction
- Keeps architecture, API contracts, and both application scaffolds versioned together
- Avoids creating unrequested GitHub repositories

**Consequences:** Frontend/backend releases and CI must remain independently buildable within the monorepo. The GitHub repository must be made private before source files are pushed. This repository decision does not approve the pending database schema, authentication decisions, or production business logic.

---

## ADR-002: Shared Database with tenant_id Isolation

**Status:** Accepted

**Context:** Multi-tenancy requires data isolation. Options: separate databases, separate schemas, or shared database.

**Decision:** Use a shared MySQL database with `tenant_id` on tenant-owned data, enforced through validated tenant context, authorization, tenant-aware queries, database constraints, and automated isolation tests.

**Rationale:**
- Simple to operate (one DB, one backup, one connection pool)
- Shared schema fits the requested initial operating model
- Composite constraints and fail-closed application checks provide defense in depth; a global scope alone is insufficient
- Automated cross-tenant isolation tests provide confidence

**Risk:** A missing or bypassed tenant check could expose cross-tenant data. Mitigate with database constraints, fail-closed request context, policy checks, and automated read/write isolation tests.

---

## ADR-003: PHP 8.3 as Primary Development Version

**Status:** Proposed

**Context:** PHP 8.3.30 and 8.4.19 CLI binaries are available locally; Composer is not currently usable and no Laravel project exists.

**Decision:** PHP 8.3 is the initial local-development candidate; 8.4 is also available. Select the implementation/production version only after validating the supported Laravel release, Composer dependencies, and deployment packages.

**Rationale:** Both PHP CLI binaries run locally, but Composer is currently not usable and no Laravel project exists. The audit cannot verify framework/package compatibility or production support.

---

## ADR-004: MySQL 8.0 as Primary Database

**Status:** Proposed

**Context:** OpenServer provides MySQL 5.7, 8.0, 8.4, and MariaDB variants.

**Decision:** Use one supported MySQL release line in local, CI, staging, and production; decide between locally available 8.0 and 8.4 only after checking vendor support and validating server behavior.

**Rationale:**
- MySQL 8.0.45 and 8.4.8 clients are available locally
- Full JSON column support
- Window functions for analytics queries
- MySQL 5.7 is EOL
- No MySQL server was running during the audit, so migrations and server compatibility are unverified
- MariaDB introduces compatibility divergences with some Laravel packages

---

## ADR-005: Laravel Sanctum for API Authentication

**Status:** Proposed

**Context:** Need token-based API authentication. Options: Sanctum, Passport (OAuth2), JWT.

**Decision:** Use Laravel Sanctum where appropriate. Prefer a protected first-party browser session/CSRF flow for the SPA when feasible; use personal access tokens only for clients that need them.

**Rationale:**
- Sanctum supports first-party SPA authentication and personal access tokens
- No need for OAuth2 server complexity (Passport) in v1
- JWT would require custom expiry/rotation logic Sanctum handles natively
- Sanctum integrates cleanly with WebAuthn — issue token after passkey verification

**Consequences:** Cookie/session behavior across unrelated tenant custom domains and passkey relying-party origins must be resolved before implementation. OAuth2 for third-party clients is out of the initial scope unless a business need is approved.

---

## ADR-006: WebAuthn Library Selection

**Status:** Accepted (2026-11-26)

**Context:** PHP WebAuthn implementation needed. Options: `web-auth/webauthn-lib`, `lbuchs/webauthn`, `laragear/webauthn`, custom.

**Decision:** `web-auth/webauthn-lib` ^5.3 (+ `symfony/serializer` — options/credential JSON uchun).

**Rationale:**
- WebAuthn L3 ceremony qadamlari to'liq (origin allowlist, rpId xeshi, UP/UV, backup bitlari, counter), faol qo'llab-quvvatlanadi, MIT.
- Laravel'ga bog'liq emas — Sanctum token oqimi va stateless challenge (cache) bizning nazoratimizda.
- O'z kriptografiyamizni yozmaymiz; testlar haqiqiy ES256 imzo bilan kutubxonaning o'zini tekshiradi.

**Consequences:** Symfony komponentlari (serializer, property-info, uid, clock) qo'shildi; `symfony/serializer` 8.x PHP 8.4 talab qiladi — production PHP 8.4.

---

## ADR-007: Queue Driver — Start with the simplest validated driver

**Status:** Proposed

**Context:** Queue driver selection. Options: database, Redis, Beanstalkd, SQS.

**Decision:** A database queue is the simplest initial local option. Add Redis only if measured queue, cache, or session requirements justify the operational dependency.

**Rationale:**
- Zero extra queue service for local development once the selected database server is available
- The PHP Redis extension is present, but a Redis server was not verified as running
- Production driver selection should follow throughput, reliability, and operations requirements
- SQS: overkill for current scale

---

## ADR-008: No Docker Mandate

**Status:** Accepted

**Context:** Docker adds complexity. OpenServer provides all required services natively on Windows.

**Decision:** Docker is not mandatory. OpenServer is the intended local environment and standard packages are a production option, subject to runtime validation.

**Rationale:**
- The requested local environment is Windows + OpenServer; service configuration/state was not confirmed during the audit
- Production is Ubuntu with standard package management
- Docker would add: Dockerfile maintenance, volume management, networking config
- Can add Docker Compose later if team grows and onboarding friction becomes a concern

---

## ADR-009: Video Provider Abstraction via Interface

**Status:** Accepted

**Context:** YouTube and private video have fundamentally different workflows. Future providers likely.

**Decision:** `VideoProviderInterface` with `VideoProviderFactory`. Lesson references `VideoAsset`, not provider directly.

**Rationale:**
- Adding a new video provider (Cloudflare Stream, Mux) requires a new class only
- No lesson model changes when switching providers
- Testable via mock provider in tests

---

## ADR-010: Idempotency Keys for All Payments

**Status:** Accepted

**Context:** Payment webhooks can be delivered multiple times by Click/Payme.

**Decision:** Every retryable payment operation has a provider-scoped idempotency key and unique event/transaction constraints. Process state transitions and their ledger/outbox records transactionally.

**Rationale:**
- Provider delivery is at-least-once; idempotent database transactions prevent duplicate business effects
- Click and Payme both document retry behavior in their specs
- Simple key lookup in DB (indexed) is sufficient — no distributed lock needed at current scale

---

## ADR-011: API Versioning at /api/v1/

**Status:** Accepted

**Context:** API will evolve. Frontend and backend are separate repos.

**Decision:** All API routes prefixed with `/api/v1/`. Breaking changes require `/api/v2/`.

**Rationale:**
- Frontend can pin to v1 while v2 is developed
- Clear deprecation path
- Standard industry practice

---

## ADR-012: Soft Deletes on Business Records

**Status:** Proposed

**Context:** Courses, users, enrollments are legally/financially significant.

**Decision:** Use soft deletion selectively for recoverable mutable records. Financial ledger and audit records are append-only; retention/deletion rules depend on legal review.

**Rationale:**
- Retention durations have not been legally validated
- Accidental deletion recoverable
- Audit trail maintained

---

## ADR-013: Resolve Tenant Context from a Validated Host/Path

**Status:** Proposed

**Decision:** The backend resolves a tenant from a normalized, registered domain or approved path. Client-supplied tenant IDs/headers do not confer authority. Any trusted proxy metadata must be stripped/replaced at the proxy and cannot be bypassed.

**Rationale:** Prevents tenant selection from being controlled by an untrusted request field and keeps tenant resolution consistent across browser and API clients.

---

## ADR-014: Authentication Origin for Custom Domains

**Status:** Open

**Context:** WebAuthn relying-party IDs and browser cookies are bound by origin/domain rules; unrelated custom domains do not automatically share passkeys or first-party session cookies.

**Decision:** Pending business and security review. Options include a central EDUVERSE authentication origin with redirects, per-domain re-authentication, or a more constrained custom-domain scope. Do not promise seamless SSO across unrelated domains until this is decided and tested.

## ADR-016: Per-Tenant Telegram Bots

**Status:** Accepted (2026-11-26)

**Context:** Centers want notifications to students and parents to come from their own branded bot, configured by the center admin without platform intervention. The database stays shared (single multi-tenant DB); only integrations are delegated.

**Decision:**
- `tenant_telegram_bots` (one per tenant, `bot_telegram_id` unique so one bot cannot serve two centers). Token and webhook secret use Laravel `encrypted` casts and are never returned by the API. The token is validated with `getMe` before saving.
- `telegram_accounts` is keyed by `(user_id, bot_key)` where `bot_key` is `platform` or `tenant:{id}`; link tokens carry `tenant_id`, and a token is accepted only by the bot it was issued for.
- Users may link a center bot only if related to that tenant (membership, enrollment, group roster, or an approved child who is).
- `TelegramNotifier::notify(..., $tenant)` routes via the tenant bot when it is active and the user is linked to it, otherwise falls back to the platform bot. Parent-link requests stay on the platform bot.
- Delivery: webhook `/api/v1/webhooks/telegram/bots/{uuid}` (per-bot secret header) when `APP_URL` is HTTPS; otherwise polling via `php artisan telegram:poll`.
- Disconnecting or replacing a bot deletes that bot's chat links (they are invalid for another bot).

**Consequences:** Center admins self-serve; the platform bot remains a fallback. Bot API rate limits now apply per center bot.

## ADR-015: Scheduling Model — Explicit Group Rosters and Materialized Weekly Sessions

**Status:** Accepted (2026-11-26)

**Context:** `DATABASE_DESIGN.md` left open whether schedules need rosters and how recurrence is stored. Offline centers split one course into several groups with different times.

**Decision:**
- A schedule is a *group* with an explicit roster (`schedule_students`), optionally linked to a course ("add all enrolled students" is a shortcut, not the source of truth).
- Recurrence is weekly only: `weekdays` (ISO 1–7) + `start_time`/`end_time` + `starts_on`/`ends_on` in the group's timezone (default `Asia/Tashkent`). No RRULE.
- Sessions are materialized `SCHEDULE_HORIZON_WEEKS` (8) ahead, stored in UTC; `eduverse:schedules-extend` runs daily. Regeneration never touches past sessions, manual/rescheduled/cancelled sessions, or sessions with attendance.
- Attendance records reference `schedule_sessions` directly (no separate `attendance_sessions` table); `schedule_sessions.attendance_taken_at/by` records who took it.
- Statuses: present, late, absent, excused. Attendance rate = (present + late) / (present + late + absent); excused is excluded.
- Notifications are event-driven (`AttendanceMarked`, `SessionCancelled`) → `SchedulingNotifications` listener → idempotent queued Telegram. Absent/late alerts go to linked parents; reminders go to students and parents `LESSON_REMINDER_MINUTES` before start (`eduverse:lesson-reminders`, every 5 min, `reminded_at` guard).

**Consequences:** Simple to reason about and test; holiday calendars, biweekly patterns and room-conflict checks are not supported yet and can be added later as exceptions on top of materialized sessions.

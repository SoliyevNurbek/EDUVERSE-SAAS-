# EDUVERSE — Development Roadmap

> **Scope:** Design approval and provisional delivery roadmap | **Status:** Phases 0–2 approved to proceed; Phase 3 schema/ERD and Phases 4–5 remain drafts; application scaffolds exist

---

## Phase Gates

Each implementation workstream requires:
1. ✅ Implementation complete
2. ✅ Unit tests passing
3. ✅ Integration tests passing
4. ✅ Security tests (where applicable)
5. ✅ Documentation updated
6. ✅ Git commit with changelog
7. ✅ **Explicit approval** before the next workstream begins

Design phases 0-6 are governed by the approved specification. Initial framework/UI scaffolding exists, but production business logic and EDUVERSE database migrations remain gated on approval of the relevant designs and business decisions. Timings and implementation tasks below are planning estimates, not commitments.

---

## PHASE 0 — Read-only Environment Audit ✅

- [x] Record available PHP, MySQL, Nginx, Node.js, npm, and Git versions
- [x] Record PATH/runtime status, PHP CLI extensions, workspace and repository state
- [x] Identify environment limitations and unverified compatibility

## PHASE 1 — Requirements Analysis ✅

- [x] Analyze stated business and technology requirements
- [x] Identify open business decisions, risks, and environment blockers
- [x] User approved the initial requirements/findings on 2026-11-25; listed business decisions remain open

## PHASE 2 — Component Architecture and Module Boundaries

- [x] Preliminary component architecture and 22-module dependency proposal drafted
- [x] Backend/frontend boundaries and module dependency directions documented
- [x] Frontend feature responsibilities and trust boundaries documented
- [x] User approved proceeding with the full architecture/design work

## PHASE 3 — Complete Database ERD and Schema

- [x] Initial entity groups and conceptual ERD sketches supplied
- [x] Define proposed tables, columns, types, ownership, keys, constraints, and indexes
- [x] Document proposed migration order, retention caveats, privacy, and tenant-consistency rules
- [ ] Obtain explicit schema approval

## PHASE 4 — Security and Authentication Design

- [x] Initial tenant, identity, payment, and video security boundaries documented
- [x] Add threat model, required controls, a recommended custom-domain/passkey strategy, and release security tests
- [ ] Approve the browser session/custom-domain/passkey origin strategy and account recovery policy
- [ ] Confirm OTP, WebAuthn, provider webhook, guardian-consent, and data-retention decisions
- [ ] Obtain explicit security-design approval

## PHASE 5 — API Contracts and OpenAPI

- [x] Initial endpoint catalog and frontend contract approach drafted
- [x] Create and structurally validate a versioned OpenAPI 3.1 draft
- [ ] Resolve request/response, validation, permission, and provider-specific contracts
- [ ] Validate the approved OpenAPI contract against provider protocols and implementation
- [ ] Obtain explicit API-contract approval

## PHASE 6 — Implementation Roadmap

- [x] Provisional delivery workstreams and acceptance areas outlined below
- [ ] Confirm priority, staffing, external providers, budget, and launch scope
- [ ] Approve the delivery roadmap and proceed one workstream at a time

**→ The initial backend and frontend scaffolds now exist in the monorepo. The schema and remaining security/API decisions are not yet approved for domain implementation; no EDUVERSE migrations or production business workflows have been created.**

## Implementation Workstreams (domain implementation starts only after design approval)

---

## DELIVERY M1 — Backend Foundation
*Estimated: 3-5 days*

- [x] Create `eduverse-backend/` Laravel 13 scaffold
- [x] Add the modular-monolith module boundary placeholder
- [x] Commit the initial backend scaffold in the monorepo
- [ ] Set up base module service provider
- [ ] Select and test a supported MySQL server version against CI and production
- [ ] Set up Laravel Sanctum
- [ ] Select and test a queue driver; database is an initial candidate after MySQL is available
- [ ] Add Redis only if measured queue/cache/session requirements justify it
- [ ] Base models (TenantModel, AuditableModel)
- [ ] TenantResolutionMiddleware
- [ ] TenantScope (Eloquent global scope)
- [ ] Cross-tenant isolation test suite base
- [ ] GitHub CI pipeline (basic)
- [ ] `.env.example` with all required keys documented
- [ ] Git commit: `feat: initial backend scaffold`

**Acceptance criteria:** Targeted tests pass; tenant context is resolved from verified host/path; requests fail closed without context; tenant-owned reads/writes and cross-tenant references are constrained and covered by tests.

---

## DELIVERY M2 — Identity & Access
*Estimated: 4-6 days*

- [ ] `users` table migration
- [ ] `phone_verifications` table
- [ ] `webauthn_credentials` table
- [ ] `user_devices` + `login_sessions` tables
- [ ] `roles`, `permissions`, `role_permissions`, `user_tenant_roles` tables
- [ ] OTP service (send + verify)
- [ ] SMS provider adapter (interface + stub + production)
- [ ] WebAuthn/Passkey service (using `web-auth/webauthn-lib` package)
- [ ] Sanctum token issuance per device
- [ ] Auth controllers + routes
- [ ] AuthController tests (OTP flow, passkey flow, logout, session management)
- [ ] Rate limiting on auth endpoints
- [ ] Audit logging of all auth events
- [ ] Git commit: `feat: identity and access module`

**Acceptance criteria:** Full OTP registration + login; passkey registration + authentication; device list and revocation; cross-tenant role isolation verified.

---

## DELIVERY M3 — Tenancy & Domain
*Estimated: 3-4 days*

- [ ] `tenants`, `tenant_domains`, `tenant_branding`, `tenant_settings` migrations
- [ ] `plans`, `plan_features`, `tenant_subscriptions` migrations
- [ ] TenantService, TenantProvisioningService
- [ ] DomainResolutionService
- [ ] FeatureFlagService + EntitlementService
- [ ] Platform admin tenant management API
- [ ] Tenant settings API
- [ ] Cross-tenant isolation automated test suite (10+ test cases)
- [ ] Feature flag middleware
- [ ] Git commit: `feat: tenancy and domain module`

**Acceptance criteria:** Tenant resolved from subdomain and custom domain; cross-tenant isolation tests all passing; feature flags block/allow correctly.

---

## DELIVERY M4 — Course & Learning
*Estimated: 5-7 days*

- [ ] All course-related migrations (courses, sections, lessons, resources, enrollments)
- [ ] `subjects`, `categories`, `tags` migrations
- [ ] CourseService, LessonService, EnrollmentService, PublishingService
- [ ] Course CRUD API (teacher-facing)
- [ ] Course public API (marketplace-facing)
- [ ] Enrollment API (student-facing)
- [ ] Lesson access control (enrolled only)
- [ ] Learning progress tracking
- [ ] Certificate generation (PDF via Laravel-DomPDF)
- [ ] Course reviews and ratings
- [ ] Course + Lesson policies
- [ ] Full test coverage for access control scenarios
- [ ] Git commit: `feat: course and learning module`

**Acceptance criteria:** Teacher creates/publishes course; student enrolls (free course); lesson access gated by enrollment; progress tracked; certificate issued on 100% completion.

---

## DELIVERY M5 — Video
*Estimated: 4-5 days*

- [ ] `video_assets`, `video_playback_sessions`, `video_access_logs` migrations
- [ ] VideoProviderInterface + factory
- [ ] YouTubeVideoService
- [ ] PrivateVideoService + upload endpoint
- [ ] PlaybackTokenService (signed JWT)
- [ ] Video processing jobs (stub for local, real for production)
- [ ] Progress tracking API endpoint
- [ ] Video access log
- [ ] Token expiry + replay prevention (Redis)
- [ ] Provider-switching test
- [ ] Git commit: `feat: video management module`

**Acceptance criteria:** YouTube embed URL stored and served; private video uploaded; signed token generated and validated; expired token rejected; access logged.

---

## DELIVERY M6 — Assessment & Attendance
*Estimated: 4-5 days*

- [ ] All assessment migrations
- [ ] Assessment CRUD (teacher)
- [ ] Quiz submission + auto-grading (multiple choice)
- [ ] Manual grading (essay/homework)
- [ ] Homework module
- [ ] Scheduling module (schedules + sessions)
- [ ] Attendance marking
- [ ] Absence alert events
- [ ] Git commit: `feat: assessment and attendance modules`

---

## DELIVERY M7 — Parent & Telegram
*Estimated: 4-5 days*

- [ ] `parent_profiles`, `parent_child_links` migrations
- [ ] Parent-child linking flow + verification
- [ ] Parent dashboard data APIs
- [ ] Weekly report job
- [ ] `telegram_accounts`, `telegram_link_tokens`, `telegram_messages` migrations
- [ ] Telegram bot webhook
- [ ] Account linking flow
- [ ] Notification dispatch (queued + retried)
- [ ] Scheduled lesson reminders
- [ ] Idempotency for Telegram messages
- [ ] Git commit: `feat: parent portal and telegram module`

---

## DELIVERY M8 — Payments & Billing
*Estimated: 6-8 days*

- [ ] All payment migrations
- [ ] PaymentProviderInterface
- [ ] Click provider (PREPARE + COMPLETE webhook)
- [ ] Payme provider (JSON-RPC methods)
- [ ] Manual payment flow
- [ ] WebhookVerificationService
- [ ] Idempotency layer
- [ ] CommissionService + LedgerService
- [ ] InstructorEarning calculation
- [ ] Payout batch management
- [ ] Refund flow
- [ ] SaaS subscription service
- [ ] Subscription renewal job
- [ ] Payment integration tests (mocked providers)
- [ ] Git commit: `feat: payments and billing modules`

---

## DELIVERY M9 — Frontend Scaffolding
*Estimated: 3-4 days*

- [x] Create `eduverse-frontend/` Vite + React + TypeScript scaffold
- [x] Configure Tailwind CSS + shadcn/ui
- [x] Add React Router workspace routes and feature placeholders
- [x] Add TanStack Query provider
- [x] Commit the initial frontend scaffold in the monorepo
- [ ] Typed API client using the approved session/CSRF model; no client-supplied tenant authority header
- [ ] Auth context (login/logout/session)
- [ ] WebAuthn client utilities
- [ ] Error boundary + global error handling
- [ ] Type definitions matching backend API contracts
- [ ] Design system base components (Button, Input, Card, Modal)
- [ ] Git commit: `feat: frontend scaffold`

---

## DELIVERY M10 — Frontend Modules
*Estimated: 10-15 days*

- [ ] Public website + marketplace pages
- [ ] Authentication pages (OTP flow + passkey)
- [ ] Student dashboard
- [ ] Course viewer + video player
- [ ] Teacher Studio (course builder)
- [ ] Parent portal
- [ ] Center Admin panel
- [ ] Platform Admin panel
- [ ] Payment pages (Click/Payme redirect, manual upload)
- [ ] Responsive design (mobile/tablet/desktop)
- [ ] Git commit: `feat: frontend modules complete`

---

## DELIVERY M11 — Testing & Security Hardening
*Estimated: 5-7 days*

- [ ] PHPUnit: full unit + integration test suite
- [ ] Cross-tenant isolation test automation
- [ ] Payment webhook security tests
- [ ] WebAuthn replay attack tests
- [ ] Video token expiry tests
- [ ] Rate limiting tests
- [ ] SQL injection protection verification
- [ ] OWASP top-10 checklist review
- [ ] Load testing (basic)
- [ ] Git commit: `test: comprehensive security and integration tests`

---

## DELIVERY M12 — Production Deployment
*Estimated: 2-3 days*

- [ ] Server provisioning
- [ ] Nginx + PHP-FPM + MySQL setup
- [ ] SSL certificates
- [ ] Supervisor for queue workers
- [ ] Cron for scheduler
- [ ] Deployment script
- [ ] Rollback script
- [ ] Backup automation
- [ ] Basic monitoring
- [ ] DNS configuration
- [ ] Git commit: `ops: production deployment configuration`

---

## Total Estimated Timeline

| Phase | Duration |
|---|---|
| Design phases 0-6 | Findings/drafts supplied; approvals and several decisions pending |
| Delivery M1 (Backend foundation) | 3-5 days |
| Delivery M2 (Identity) | 4-6 days |
| Delivery M3 (Tenancy) | 3-4 days |
| Delivery M4 (Courses) | 5-7 days |
| Delivery M5 (Video) | 4-5 days |
| Delivery M6 (Assessment/Attendance) | 4-5 days |
| Delivery M7 (Parent/Telegram) | 4-5 days |
| Delivery M8 (Payments) | 6-8 days |
| Delivery M9-M10 (Frontend) | 13-19 days |
| Delivery M11 (Testing/Security) | 5-7 days |
| Delivery M12 (Production) | 2-3 days |
| **Indicative implementation subtotal** | **~55-74 working days** |

> [!NOTE]
> [!NOTE]
> The subtotal is a rough one-developer estimate only. It excludes architecture approval, provider onboarding, legal/compliance work, repository setup, and unknown integration delays. Parallel work may reduce calendar time but increases coordination needs.

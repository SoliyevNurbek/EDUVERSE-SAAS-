# EDUVERSE — API Specification (Initial Contract Draft)

> **Base path:** `/api/v1/`
> **Status:** Contract catalog draft; request/response details, provider protocols, and OpenAPI validation remain to be finalized.
> **Contract owner:** `eduverse-backend/`; the frontend consumes the approved contract from the same monorepo.

This document defines common API rules and the initial endpoint surface. Request/response shapes and policies below are proposed contract behavior, not deployed routes. Exact validation messages, role names, provider payload schemas, and unresolved business rules must be confirmed before generating the versioned OpenAPI document.

## 1. Contract conventions

| Concern | Convention |
|---|---|
| Transport | HTTPS in deployed environments; JSON unless an endpoint explicitly accepts multipart upload |
| Versioning | `/api/v1/`; incompatible changes require a new version or an explicitly approved migration |
| Identifiers | Public resource identifiers use opaque UUIDs; internal numeric database keys are not exposed |
| Dates | RFC 3339 / ISO-8601 timestamps with timezone offset; persisted instants normalized to UTC |
| Money | Canonical decimal string plus ISO currency code; persistence uses integer minor units from the currency definition, and over-precision is rejected; never use floating-point JSON numbers |
| Pagination | Cursor pagination for large/changing datasets; stable documented page metadata |
| Tenant context | Resolved from validated host/domain or approved `/t/{slug}` route on the backend; never trusted from a body, query parameter, or client-supplied tenant header |
| Idempotency | Required for retryable payment-intent creation and other explicitly designated mutations; uniqueness and replay behavior documented per operation |
| Content negotiation | `application/json`; `multipart/form-data` only where specified |

### Success envelope

```json
{
  "data": {
    "id": "8b5a5031-1b4a-4dab-a1d3-262c7ab2e2da"
  },
  "meta": {}
}
```

The `meta` property may be omitted when it has no applicable pagination or operation metadata. Collection endpoints return a documented pagination object and never silently truncate results.

### Error envelope

Use a stable problem response with a machine-readable application code. Do not expose stack traces, SQL, provider secrets, or sensitive account-existence details.

```json
{
  "type": "about:blank",
  "title": "Validation failed",
  "status": 422,
  "code": "VALIDATION_FAILED",
  "errors": {
    "phone": ["The phone number is invalid."]
  },
  "request_id": "01J..."
}
```

Common statuses: `400` malformed request, `401` unauthenticated, `403` authenticated but not allowed, `404` resource absent or intentionally concealed by policy, `409` state/idempotency conflict, `422` validation failure, `429` rate limit, and `5xx` unexpected server failure. Error status and code are stable contract fields; localized text is not a programmatic identifier.

## 2. Authentication and tenant requirements

- Public catalog/read endpoints may be unauthenticated, subject to publication state and abuse controls.
- Private endpoints require a valid authenticated session/token and server-side policy authorization.
- Tenant-scoped operations require a tenant resolved from a registered domain or the approved tenant path. No `tenant_id` body field grants or selects authority.
- A user's role is evaluated for the resolved tenant. A role in one tenant does not grant access in another.
- Global platform operations require a platform-level permission and must not inherit tenant authority from a user-controlled header.
- Webhook endpoints authenticate the provider using its documented protocol, validate signatures/credentials before state changes, and use idempotent processing.
- Browser authentication mode (Sanctum stateful cookie versus other client credentials) and cross-domain custom-domain behavior remain approval decisions; do not finalize cookie/CORS settings from this draft.

## 3. Initial endpoint catalog

All paths below are relative to `/api/v1`. `{id}` denotes a public UUID unless stated otherwise. `Tenant` means server-resolved context, not a request parameter. Requests marked `body` use JSON; uploads use multipart data.

### Identity and access control

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /auth/otp/send` | `{ "phone": "+998..." }` | `{ "data": { "challenge_id": "...", "expires_at": "..." } }` | Public, rate-limited | Normalize phone; apply per-phone/IP limits; do not disclose whether an account exists |
| `POST /auth/otp/verify` | `{ "challenge_id": "...", "code": "..." }` | Authenticated session summary; credential transport defined after auth decision | Public challenge; one-time OTP | Challenge expiry, attempt limit, one-time consumption; never accept tenant role from input |
| `POST /passkeys/options` | None | `{ "data": { "challenge_id", "options" } }` | Authenticated; own credential | Fresh single-use challenge bound to the user; server-configured RP ID/origin; max 10 per user |
| `POST /passkeys` | `{ "challenge_id", "credential": PublicKeyCredential JSON, "name"? }` | `201` credential summary | Authenticated; same user/challenge | Verify challenge, origin, RP ID, UP/UV; reject duplicate credential; notify the owner |
| `POST /auth/passkey/options` | None (discoverable credential) | `{ "data": { "challenge_id", "options" } }` | Public, `passkey-login` limit | No account lookup → no enumeration; 5-minute single-use challenge |
| `POST /auth/passkey/login` | `{ "challenge_id", "credential" }` | `{ "data": { "token", "user" } }` | Public challenge | Verify signature, origin, RP ID, challenge, user handle, counter; suspended → 403 |
| `POST /lessons/{id}/playback` | None | `{ "data": { "path", "expires_at", "poster", "duration_seconds" } }` | Optional auth (preview lessons for guests), 30/min | `canViewLesson`; video must be private and ready; ≤ 3 active sessions per user |
| `GET /video/{token}/master.m3u8`, `/{rendition}/index.m3u8`, `/{rendition}/seg-NNNNN.ts`, `/key` | None | HLS playlist / MPEG-TS / 16-byte key | Token in path (48 chars, 4 h), 300/min per token | Strict route regex; key re-checks lesson access; segments via nginx X-Accel in production |
| `GET/POST /t/{tenant}/studio/videos` | `{ title, filename, size }` | Upload state `{ video, chunk_size, total_chunks, uploaded_chunks }` | Center admin (all) / teacher (own) | Allowed extensions, ≤ VIDEO_MAX_UPLOAD_MB, ≤ 5 unfinished uploads per user |
| `POST /t/{tenant}/studio/videos/{id}/chunks/{i}` | multipart `chunk` | `{ index, uploaded }` | Same | Exact chunk size; only while `uploading` |
| `POST /t/{tenant}/studio/videos/{id}/complete` · `/retry` · `DELETE …/{id}` | None | Video summary | Same | Complete is single-shot (409 on repeat); delete detaches lessons and removes files |
| `GET /auth/sessions` | None | Current user's session/device list | Authenticated | Only the current account's sessions |
| `DELETE /auth/sessions/{id}` | None | `204` | Authenticated; owns session | Revoke only the identified session |
| `DELETE /auth/sessions` | None | `204` | Authenticated | Revoke all sessions for the current account |
| `GET /passkeys` | None | `[{ id, name, synced, created_at, last_used_at }]` | Authenticated | Only own credentials; no credential ID / public key in response |
| `PATCH /passkeys/{id}` | `{ "name" }` | Credential summary | Authenticated; owner (else 404) | Name ≤ 80 chars |
| `DELETE /passkeys/{id}` | None | `200` | Authenticated; owner (else 404) | Revoke only the identified credential |
| `POST /auth/recovery/begin` | `{ "phone": "+998..." }` | Generic accepted response | Public, rate-limited | Same response regardless of account existence |
| `POST /auth/recovery/verify` | Challenge UUID and code | Short-lived recovery capability | Public challenge; one-time OTP | Bounded attempts and expiry; never return a reusable session token in an unsafe channel |
| `POST /auth/recovery/complete` | Recovery capability and approved credential changes | Session summary | Recovery capability | Consume once; revoke sessions per recovery policy |
| `GET /access/roles` | Optional filters | Role list | Tenant admin or platform permission | Scope role visibility to resolved tenant |
| `POST /tenant/members/{id}/roles` | Role UUID and optional assignment context | Membership role assignment | Tenant administrator with member-management permission | Resolve target user and role server-side; never accept tenant ID as authority |
| `DELETE /tenant/members/{id}/roles/{role_id}` | None | `204` | Tenant administrator with member-management permission | Revoke only a role in the resolved tenant; prevent removal of the final required administrator |

### Tenancy and domains

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /platform/tenants` | `{ "name": "...", "type": "center", "owner_phone": "+998..." }` | Tenant summary (`pending`) | Platform permission | Validate type/name/phone; owner association is verified server-side |
| `GET /platform/tenants/{id}` | None | Tenant summary | Platform permission | UUID only |
| `GET /tenant` | None | Current tenant public/settings summary | Tenant context; public fields may be anonymous | Resolve tenant from host/path |
| `GET /tenant/branding` | None | Branding payload | Public within resolved tenant | Return allowlisted presentation fields only |
| `GET /tenant/settings` | None | Current tenant's non-secret settings | Tenant administrator | Allowlist keys; never return secrets |
| `PUT /tenant/settings` | Typed allowlisted settings | Updated settings | Tenant administrator | Validate per-key schema and tenant feature entitlements |
| `GET /tenant/domains` | None | Domain list | Tenant administrator | Current tenant only |
| `POST /tenant/domains` | `{ "domain": "academy.example" }` | Domain verification state | Tenant administrator | Normalize domain; enforce uniqueness; verification required before routing |
| `POST /tenant/domains/{id}/verify` | Verification proof/reference | Updated verification state | Tenant administrator | Verify ownership via approved DNS/HTTP challenge; no client-supplied verification flag |
| `DELETE /tenant/domains/{id}` | None | `204` | Tenant administrator | Revoke routing only after safe domain/session handling; audit change |
| `POST /tenant/path-routes` | `{ "platform_hostname": "...", "path_slug": "..." }` | Route state | Tenant administrator | Host must be allowlisted; slug normalized and globally unique for that host |
| `DELETE /tenant/path-routes/{id}` | None | `204` | Tenant administrator | Current tenant only; routing change audited |
| `POST /tenant/verifications` | Verification type and evidence file UUIDs | Pending verification | Tenant administrator | Evidence is private and belongs to the tenant |
| `POST /platform/tenant-verifications/{id}/approve` | Decision note/reference | Updated tenant verification and status | Platform verification permission | Record reviewer and decision; audit event |
| `POST /platform/tenant-verifications/{id}/reject` | Reason code/text | Updated verification state | Platform verification permission | Validate reason; notify tenant asynchronously |

### Marketplace, instructors, and courses

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `GET /marketplace/courses` | Cursor, search, category/subject filters | Published course summaries + page metadata | Public | Only discoverable/published courses; tenant filter is a public discovery filter, never authorization |
| `GET /marketplace/courses/{id}` | None | Published course detail | Public | Do not reveal drafts or private tenant records |
| `GET /marketplace/categories` | Optional filters | Public categories | Public | Apply publication/locale rules once decided |
| `GET /instructor/profile` | None | Current instructor profile | Authenticated instructor | Own profile in resolved context |
| `PUT /instructor/profile` | Editable profile fields | Updated profile | Authenticated instructor; own record | Allowlist fields and validate file references |
| `GET /instructor/payout-account` | None | Masked payout account summary | Authenticated instructor | Own instructor record; never return provider credentials |
| `PUT /instructor/payout-account` | Provider-issued account token and currency | Verification state | Authenticated instructor | Validate provider token and currency; never accept raw card/bank credentials |
| `POST /courses` | Title, description, category/subject, price, currency | Draft course | Instructor with course-create permission | Tenant/instructor ownership derived server-side; validate price and plan entitlements |
| `PATCH /courses/{id}` | Editable course fields | Updated course | Course owner or authorized tenant admin | Same resolved tenant; immutable/system fields rejected |
| `GET /courses/{id}/sections` | Cursor/order options | Authorized course sections | Course owner/admin or enrolled learner | Draft sections hidden from learners |
| `POST /courses/{id}/sections` | Section title and order | Created section | Course owner/admin | Course must belong to resolved tenant |
| `PATCH /sections/{id}` | Editable section fields | Updated section | Course owner/admin | Same tenant and course ownership |
| `POST /sections/{id}/lessons` | Lesson metadata/content/video asset UUID | Created lesson | Course owner/admin | Validate asset tenant and section ownership |
| `PATCH /lessons/{id}` | Editable lesson fields | Updated lesson | Course owner/admin | Same tenant; validate video/file references |
| `POST /courses/{id}/publish` | Optional publication metadata | Course publication state | Course owner/admin with permission | Validate required sections/content and tenant subscription entitlements |
| `POST /courses/{id}/archive` | Optional reason | Archived course | Course owner/admin | Preserve enrollment and financial history |
| `POST /courses/{id}/enrollments` | Optional checkout reference | Enrollment/pending-payment state | Authenticated student | Enrollment target and price revalidated server-side; paid access waits for verified payment |
| `GET /student/courses` | Cursor/status filters | Current user's enrollments | Authenticated student | Own enrollments in resolved tenant |
| `POST /lessons/{id}/progress` | `{ "watched_seconds": 120, "completed": false }` | Updated progress | Authenticated learner with lesson access | Clamp/validate values; completion is recalculated by server policy |
| `GET /student/certificates` | Cursor | Certificate summaries | Authenticated student | Own certificates only |
| `GET /certificates/{id}/verify` | None | Minimal public verification result | Public | Return only fields approved for public verification |
| `POST /courses/{id}/reviews` | Rating and review text | Review state | Authenticated eligible student | Enrollment/eligibility, rating range, moderation and duplicate policy |

### Assessment, attendance, scheduling, and parent portal

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `GET /lessons/{id}/assessments` | None | Available assessment summaries | Learner with lesson access or authorized teacher | Scope to course/tenant; do not expose answer keys |
| `POST /lessons/{id}/assessments` | Assessment definition and questions | Draft assessment | Authorized instructor | Validate question types, score totals, and lesson ownership |
| `PATCH /assessments/{id}` | Editable assessment fields/questions | Updated assessment | Assessment owner or tenant admin | Reject edits to immutable submitted-attempt history |
| `POST /assessments/{id}/submissions` | Answers and attempt token | Submission status/result visibility | Enrolled learner | Deadline/attempt limits; grade server-side; do not accept client-computed score |
| `GET /submissions/{id}` | None | Submission with authorized result fields | Owner, grading instructor, or linked guardian for allowed summary | Enforce record-level policy |
| `POST /submissions/{id}/grade` | Per-answer scores/feedback | Graded result | Authorized instructor/grader | Validate score against question maximum; audit grading changes |
| `POST /homeworks` | Lesson, title, instructions, due date, score rules | Homework definition | Authorized instructor | Validate lesson ownership and score bounds |
| `POST /homeworks/{id}/submissions` | Text and authorized file IDs | Submission receipt | Enrolled learner | File ownership/type/size and deadline checks |
| `POST /homework-submissions/{id}/grade` | Score and feedback | Graded homework | Authorized instructor/grader | Validate score and retain grading history |
| `POST /homework-submissions/{id}/grade` | Score and feedback | Graded homework | Authorized instructor/grader | Validate score and retain grading history |
| `GET /parent/children` | None | Verified linked-child summaries | Authenticated verified guardian | Only active verified links |
| `POST /parent/children/link-requests` | Child identifier and relationship | Pending link request | Authenticated guardian | Verification/consent process remains a business and legal decision |
| `GET /parent/children/{id}/progress` | Date/course filters | Progress summary | Guardian with active link | Check link and tenant for every request |
| `GET /parent/children/{id}/attendance` | Date filters | Attendance summary | Guardian with active link | Check link and tenant for every request |
| `GET /parent/children/{id}/results` | Date/course filters | Permitted assessment summaries | Guardian with active link | Apply minor/guardian disclosure policy |
| `GET /parent/children/{id}/timetable` | Date range | Upcoming sessions | Guardian with active link | Tenant timezone and privacy rules |
| `POST /schedules` | Course/group, time, location | Schedule summary | Authorized tenant scheduler | Timezone, conflict, membership, and tenant checks |
| `GET /schedules` | Date range/course filters | Tenant schedule summaries | Authorized tenant scheduler | Tenant scope and role-specific visibility |
| `GET /student/timetable` | Date range | Current student's upcoming sessions | Authenticated student | Return only sessions the student may attend |
| `GET /teacher/timetable` | Date range | Current instructor's sessions | Authenticated instructor | Own instructor records in resolved tenant |
| `POST /schedule-sessions/{id}/attendance` | Student status records | Marked attendance summary | Authorized instructor/tenant staff | Prevent duplicate or unauthorized marking |
| `GET /students/{id}/attendance` | Date range | Attendance records | Self, authorized staff, or linked guardian | Record-level access control |

### Video and files

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /videos` | Provider metadata or upload-initiation data | Video asset in `pending` state | Authorized course instructor | Provider-specific validation; private media upload constraints |
| `GET /videos/{id}` | None | Processing status/metadata | Owner or course-authorized learner | Hide storage origin and private provider credentials |
| `POST /videos/{id}/playback-sessions` | Lesson context | Short-lived playback session/manifest authorization | Authenticated user with current lesson access | Recheck enrollment, tenant and asset state; session tokens must permit required HLS segment requests |
| `POST /files/upload` | Multipart file | File asset metadata | Authenticated user with upload permission | Server-side MIME/content, size, ownership and malware policy |
| `GET /files/{id}` | None | Authorized download/temporary URL | Resource policy | Short-lived URL or streamed response; never public-by-default |
| `DELETE /files/{id}` | None | `204` or pending deletion state | File owner/resource policy | Reject deletion while referenced; follow approved retention/hold policy |

### Payments, SaaS billing, and marketplace finance

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /payment-intents` | `{ "purpose": "...", "resource_id": "...", "provider": "click" }` + idempotency key | Intent UUID, amount/currency snapshot, pending state, provider checkout instructions | Authenticated payer | Recalculate price and entitlement server-side; do not accept amount/commission as authority |
| `GET /payments/{id}` | None | Payer-visible payment state | Payer or finance permission | Tenant and ownership policy |
| `GET /payments` | Cursor/status/date filters | Payer or authorized finance history | Authenticated | Scope to payer/tenant permission |
| `POST /webhooks/click` | Provider-defined request | Provider-defined acknowledgement | Click signature/protocol authentication | Validate documented provider signature, amount, order and state; idempotent |
| `POST /webhooks/payme` | Provider JSON-RPC request | Provider JSON-RPC response | Payme documented authentication | Validate method, amount units, transaction state and idempotency |
| `POST /manual-payment-proofs` | Intent UUID + multipart receipt | Pending review state | Authenticated payer | Proof tied to own pending intent |
| `POST /platform/manual-payment-proofs/{id}/confirm` | Decision/reference | Updated payment state | Authorized finance reviewer | Separation of duties, audit, amount reconciliation |
| `POST /platform/manual-payment-proofs/{id}/reject` | Reason code/text | Updated proof/payment state | Authorized finance reviewer | Validate reason; notify payer asynchronously |
| `POST /payments/{id}/refunds` | Amount and reason | Pending/processed refund record | Finance permission and policy | Refund limits, provider support and ledger reversal rules |
| `GET /tenant/plans` | None | Public/tenant-visible plans and limits | Public or tenant context | Expose no internal feature configuration |
| `POST /tenant/subscription-intents` | Plan UUID and billing period | Subscription payment intent | Tenant administrator | Recompute plan price, tenant eligibility and entitlement changes server-side |
| `GET /tenant/subscription` | None | Current subscription/entitlements | Tenant administrator | Current tenant only |
| `GET /instructor/earnings` | Cursor/date filters | Instructor balances/earnings | Authenticated instructor | Own instructor account and tenant |
| `GET /finance/payouts` | Cursor/status filters | Payout batches | Finance permission | Finance scope and audit |
| `POST /finance/payouts/{id}/process` | Approved payout reference | Payout state | Authorized finance reviewer | Idempotent state transition and reconciliation |

### Telegram, notifications, analytics, audit, and configuration

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /telegram/link-tokens` | None | One-time token and expiry | Authenticated user | Store token hashed; short expiry and single-use |
| `GET /telegram/account` | None | Current user's link status | Authenticated user | Own account only |
| `DELETE /telegram/account` | None | `204` | Authenticated user | Revoke own link |
| `POST /webhooks/telegram` | Telegram update payload | Acknowledgement | Telegram secret-token verification | Validate secret, update shape, token use and replay behavior |
| `GET /notifications` | Cursor/read filters | Notification list | Authenticated user | Own notifications |
| `PATCH /notifications/{id}` | `{ "read": true }` | Updated notification | Notification owner | Only permitted mutable fields |
| `GET /notification-preferences` | None | Current preferences | Authenticated user | Own preferences |
| `PUT /notification-preferences` | Allowlisted event/channel preferences | Updated preferences | Authenticated user | Validate supported channels/events |
| `GET /analytics/overview` | Period/filter options | Scoped aggregate metrics | Tenant analytics permission or platform role | Tenant isolation and approved metric definitions |
| `GET /platform/audit-logs` | Cursor/date/actor/action filters | Audit records | Platform audit permission | Append-only records; redact secrets/PII by policy |
| `GET /tenant/audit-logs` | Cursor/date/action filters | Tenant audit records | Tenant audit permission | Tenant-only records |
| `GET /platform/configuration` | None | Allowlisted configuration | Platform permission | Never return secrets |
| `PATCH /platform/configuration/{key}` | Typed value | Updated non-secret setting | Platform permission | Key allowlist, type/range validation, audit |

## 4. Representative payloads

### Course list

```http
GET /api/v1/marketplace/courses?limit=20&cursor=...
Accept: application/json
```

```json
{
  "data": [
    {
      "id": "8b5a5031-1b4a-4dab-a1d3-262c7ab2e2da",
      "title": "Mathematics: foundations",
      "price": "250000.00",
      "currency": "UZS",
      "tenant": { "slug": "example-center", "name": "Example Center" }
    }
  ],
  "meta": { "next_cursor": "opaque-cursor", "has_more": true }
}
```

Only public fields are returned. The example currency and price representation illustrate the contract shape; supported currencies and price rules remain open business decisions.

### Payment intent

```http
POST /api/v1/payment-intents
Idempotency-Key: 3fe6a983-4bd3-4f4b-9a7a-fd8908ce9ee7
Content-Type: application/json
```

```json
{
  "purpose": "course_enrollment",
  "resource_id": "8b5a5031-1b4a-4dab-a1d3-262c7ab2e2da",
  "provider": "click"
}
```

The `provider` selects a payment attempt; the durable payment target and calculated amount/currency are stored in the intent, while provider-specific state is stored in its payment attempt. The response contains the server-calculated amount/currency and `pending` status. It does not activate enrollment. Enrollment/access changes only after the backend verifies and processes the provider event or an authorized manual confirmation.

## 5. Contract lifecycle and OpenAPI

After architecture approval:

1. Confirm the open business decisions that affect request/response schemas.
2. Review and approve the current OpenAPI 3.1 draft at [eduverse-v1.yaml](./openapi/eduverse-v1.yaml) as the canonical contract with the backend API.
3. Validate endpoint schemas, auth requirements, error responses, pagination, and webhook protocols in CI.
4. Generate or validate frontend TypeScript types from the versioned contract.
5. Require compatibility review and an ADR/API-version decision for breaking changes.

The YAML is a draft and still uses generic response envelopes for several resources. Provider-specific webhook request/response contracts, final session security schemes, and all outstanding business-dependent constraints must be resolved before treating it as a production frontend/backend contract. No credentials, real webhook examples, or production secrets belong in the contract.

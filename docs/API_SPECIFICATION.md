# EDUVERSE — API Specification (Initial Contract Draft)

> **Base path:** `/api/v1/`
> **Status:** Draft for architecture review; not a complete, generated OpenAPI contract.
> **Contract owner:** Backend repository; frontend consumes the approved contract.

This document defines common API rules and the initial endpoint surface. Request/response shapes and policies below are proposed contract behavior, not deployed routes. Exact validation messages, role names, provider payload schemas, and unresolved business rules must be confirmed before generating the versioned OpenAPI document.

## 1. Contract conventions

| Concern | Convention |
|---|---|
| Transport | HTTPS in deployed environments; JSON unless an endpoint explicitly accepts multipart upload |
| Versioning | `/api/v1/`; incompatible changes require a new version or an explicitly approved migration |
| Identifiers | Public resource identifiers use opaque UUIDs; internal numeric database keys are not exposed |
| Dates | RFC 3339 / ISO-8601 timestamps with timezone offset; persisted instants normalized to UTC |
| Money | Decimal string plus ISO currency code; never use floating-point JSON numbers for money |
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
| `POST /auth/passkeys/registration/options` | Empty or current user context | WebAuthn creation options | Authenticated; user registering own credential | Fresh single-use challenge; server-configured RP ID/origin |
| `POST /auth/passkeys/registration/verify` | WebAuthn attestation response | Credential summary | Authenticated; same user/challenge | Verify challenge, origin, RP ID, attestation/credential ownership |
| `POST /auth/passkeys/authentication/options` | `{ "phone": "+998..." }` or discoverable-credential flow | WebAuthn request options | Public, rate-limited | Avoid account enumeration; challenge is short-lived and single-use |
| `POST /auth/passkeys/authentication/verify` | WebAuthn assertion response | Authenticated session summary | Public challenge | Verify signature, origin, RP ID, challenge and credential; counters are not a universal replay control for synced passkeys |
| `GET /auth/sessions` | None | Current user's session/device list | Authenticated | Only the current account's sessions |
| `DELETE /auth/sessions/{id}` | None | `204` | Authenticated; owns session or platform support policy | Revoke only the identified session |
| `GET /access/roles` | Optional filters | Role list | Tenant admin or platform permission | Scope role visibility to resolved tenant |

### Tenancy and domains

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /platform/tenants` | `{ "name": "...", "type": "center", "owner_phone": "+998..." }` | Tenant summary (`pending`) | Platform permission | Validate type/name/phone; owner association is verified server-side |
| `GET /platform/tenants/{id}` | None | Tenant summary | Platform permission | UUID only |
| `GET /tenant` | None | Current tenant public/settings summary | Tenant context; public fields may be anonymous | Resolve tenant from host/path |
| `GET /tenant/branding` | None | Branding payload | Public within resolved tenant | Return allowlisted presentation fields only |
| `GET /tenant/domains` | None | Domain list | Tenant administrator | Current tenant only |
| `POST /tenant/domains` | `{ "domain": "academy.example" }` | Domain verification state | Tenant administrator | Normalize domain; enforce uniqueness; verification required before routing |
| `POST /tenant/domains/{id}/verify` | Verification proof/reference | Updated verification state | Tenant administrator | Verify ownership via approved DNS/HTTP challenge; no client-supplied verification flag |

### Marketplace, instructors, and courses

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `GET /marketplace/courses` | Cursor, search, category/subject filters | Published course summaries + page metadata | Public | Only discoverable/published courses; tenant filter is a public discovery filter, never authorization |
| `GET /marketplace/courses/{id}` | None | Published course detail | Public | Do not reveal drafts or private tenant records |
| `GET /marketplace/categories` | Optional filters | Public categories | Public | Apply publication/locale rules once decided |
| `GET /instructor/profile` | None | Current instructor profile | Authenticated instructor | Own profile in resolved context |
| `PUT /instructor/profile` | Editable profile fields | Updated profile | Authenticated instructor; own record | Allowlist fields and validate file references |
| `POST /courses` | Title, description, category/subject, price, currency | Draft course | Instructor with course-create permission | Tenant/instructor ownership derived server-side; validate price and plan entitlements |
| `PATCH /courses/{id}` | Editable course fields | Updated course | Course owner or authorized tenant admin | Same resolved tenant; immutable/system fields rejected |
| `POST /courses/{id}/publish` | Optional publication metadata | Course publication state | Course owner/admin with permission | Validate required sections/content and tenant subscription entitlements |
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
| `POST /assessments/{id}/submissions` | Answers and attempt token | Submission status/result visibility | Enrolled learner | Deadline/attempt limits; grade server-side; do not accept client-computed score |
| `GET /submissions/{id}` | None | Submission with authorized result fields | Owner, grading instructor, or linked guardian for allowed summary | Enforce record-level policy |
| `POST /homeworks/{id}/submissions` | Text and authorized file IDs | Submission receipt | Enrolled learner | File ownership/type/size and deadline checks |
| `GET /parent/children` | None | Verified linked-child summaries | Authenticated verified guardian | Only active verified links |
| `POST /parent/children/link-requests` | Child identifier and relationship | Pending link request | Authenticated guardian | Verification/consent process remains a business and legal decision |
| `GET /parent/children/{id}/progress` | Date/course filters | Progress summary | Guardian with active link | Check link and tenant for every request |
| `GET /parent/children/{id}/attendance` | Date filters | Attendance summary | Guardian with active link | Check link and tenant for every request |
| `GET /parent/children/{id}/results` | Date/course filters | Permitted assessment summaries | Guardian with active link | Apply minor/guardian disclosure policy |
| `GET /parent/children/{id}/timetable` | Date range | Upcoming sessions | Guardian with active link | Tenant timezone and privacy rules |
| `POST /schedules` | Course/group, time, location | Schedule summary | Authorized tenant scheduler | Timezone, conflict, membership, and tenant checks |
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

### Payments, SaaS billing, and marketplace finance

| Method and path | Request | Response | Authentication / authorization | Validation and tenant rules |
|---|---|---|---|---|
| `POST /payment-intents` | `{ "purpose": "...", "resource_id": "...", "provider": "click" }` + idempotency key | Intent UUID, amount/currency snapshot, pending state, provider checkout instructions | Authenticated payer | Recalculate price and entitlement server-side; do not accept amount/commission as authority |
| `GET /payments/{id}` | None | Payer-visible payment state | Payer or finance permission | Tenant and ownership policy |
| `GET /payments` | Cursor/status/date filters | Payer or authorized finance history | Authenticated | Scope to payer/tenant permission |
| `POST /webhooks/click` | Provider-defined request | Provider-defined acknowledgement | Click signature/protocol authentication | Validate documented provider signature, amount, order and state; idempotent |
| `POST /webhooks/payme` | Provider JSON-RPC request | Provider JSON-RPC response | Payme documented authentication | Validate method, amount units, transaction state and idempotency |
| `POST /manual-payment-proofs` | Intent UUID + multipart receipt | Pending review state | Authenticated payer | Proof tied to own pending intent |
| `POST /platform/manual-payments/{id}/confirm` | Decision/reference | Updated payment state | Authorized finance reviewer | Separation of duties, audit, amount reconciliation |
| `POST /platform/manual-payments/{id}/reject` | Reason code/text | Updated payment state | Authorized finance reviewer | Validate reason; notify payer asynchronously |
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
| `PATCH /notifications/{id}` | `{ "read_at": "..." }` | Updated notification | Notification owner | Only permitted mutable fields |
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

The response contains the server-calculated amount/currency and `pending` status. It does not activate enrollment. Enrollment/access changes only after the backend verifies and processes the provider event or an authorized manual confirmation.

## 5. Contract lifecycle and OpenAPI

After architecture approval:

1. Confirm the open business decisions that affect request/response schemas.
2. Publish the canonical OpenAPI 3.x description with the backend API, for example `docs/openapi/eduverse-v1.yaml`.
3. Validate endpoint schemas, auth requirements, error responses, pagination, and webhook protocols in CI.
4. Generate or validate frontend TypeScript types from the versioned contract.
5. Require compatibility review and an ADR/API-version decision for breaking changes.

This Markdown catalog is not a substitute for provider protocol specifications or the generated OpenAPI artifact. No credentials, real webhook examples, or production secrets belong in the contract.

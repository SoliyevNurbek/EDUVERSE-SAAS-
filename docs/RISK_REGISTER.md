# EDUVERSE — Risk Register

> **Scope:** Initial risk and decision register | **Date:** 2026-11-25
> **Status:** Draft; risk owners and mitigations require review

Risk ratings: **P** = Probability (H/M/L), **I** = Impact (H/M/L), **Score** = P×I

---

## Technical Risks

| ID | Risk | P | I | Score | Mitigation |
|---|---|---|---|---|---|
| T-01 | Cross-tenant data leakage via missing tenant_id scope | M | H | 🔴 High | Mandatory automated isolation tests in CI; global Eloquent scope; code review |
| T-02 | Payment webhook replay attack | M | H | 🔴 High | Idempotency keys on all payment records; signature validation before state change |
| T-03 | WebAuthn assertion replay or weak challenge/origin validation | L | H | 🟡 Medium | Enforce fresh one-time challenges, origin/RP ID/signature validation; handle synced-passkey counters according to WebAuthn behavior |
| T-04 | Unauthorized HLS manifest/segment access or playback-session reuse | M | H | 🔴 High | Authorize each playback session, use short-lived CDN controls compatible with segment requests, rotate keys, log access; do not rely on a one-use token for every segment |
| T-05 | Queue job failure (payment/notification lost) | M | H | 🔴 High | Failed job logging; retry policy; dead letter queue; manual review dashboard |
| T-06 | FFmpeg not available on local dev | H | L | 🟡 Medium | Stub encoding service for dev; skip to "ready" status; production FFmpeg via apt |
| T-07 | MySQL 8.0 strict mode breaking legacy queries | L | M | 🟢 Low | Laravel/Eloquent uses strict-compatible queries; tested on MySQL 8.0 |
| T-08 | Redis not running (queue/cache failure) | M | M | 🟡 Medium | Fallback to database queue driver; health check endpoint |
| T-09 | PHP extension missing on production | M | H | 🔴 High | Extension checklist in deployment docs; `php -m` verified in deploy script |
| T-10 | OTP SMS delivery failure or abuse | M | M | 🟡 Medium | Provider adapter, bounded retries, delivery monitoring, layered rate limits, and an approved recovery channel |

---

## Business / Product Risks

| ID | Risk | P | I | Score | Mitigation |
|---|---|---|---|---|---|
| B-01 | Click/Payme API changes breaking webhooks | M | H | 🔴 High | Provider interface isolates blast radius; monitor provider changelogs |
| B-02 | YouTube removing unlisted video access | L | M | 🟡 Medium | Documented limitation; private video pipeline is the primary secure path |
| B-03 | Instructor payout calculation error | L | H | 🟡 Medium | Commission calculation unit tests; manual payout review by admin before processing |
| B-04 | Tenant exceeds plan limits causing bad UX | M | M | 🟡 Medium | PlanLimitService checked at creation time; graceful error messages; upgrade prompts |
| B-05 | Telegram bot rate limit (30 messages/sec) | L | M | 🟢 Low | Queued dispatch with delays; batch similar notifications |
| B-06 | Parent-child link abuse (unauthorized access) | M | H | 🔴 High | Link requires child-side verification; audit log; admin can revoke links |
| B-07 | Multi-tenant role confusion (user in wrong context) | M | H | 🔴 High | Role resolved from server-side tenant only; never from client-supplied tenant_id |

---

## Infrastructure Risks

| ID | Risk | P | I | Score | Mitigation |
|---|---|---|---|---|---|
| I-01 | MySQL disk full (video storage) | M | H | 🔴 High | Video stored on CDN/object storage, not MySQL; disk monitoring; alerts |
| I-02 | Queue worker process crash | M | M | 🟡 Medium | Supervisor auto-restarts workers; alert on repeated restarts |
| I-03 | Nginx custom domain config not reloaded | M | M | 🟡 Medium | Deployment script verifies `nginx -t` before reload; log on failure |
| I-04 | SSL certificate expiry | L | H | 🟡 Medium | Certbot auto-renewal timer; monitoring for cert expiry < 14 days |
| I-05 | Database backup failure | L | H | 🟡 Medium | Daily backup with verified cron; weekly backup-restore test |
| I-06 | Local Windows dev environment vs production Ubuntu drift | H | M | 🟡 Medium | `.env.example` documents all variables; deployment checklist; staging env |
| I-07 | PHP/MySQL/Composer are not on PATH or fully runnable in the current workspace | H | M | 🟡 Medium | Repair Composer setup, test the chosen server/runtime combination, and document reproducible local/CI prerequisites before implementation |
| I-08 | Development storage is constrained (about 9.1 GiB free on C: and 22.1 GiB on D: at audit time) | M | M | 🟡 Medium | Keep large media and generated artifacts off local disks; recheck available space before dependency installation |

---

## Open Business Decisions Required

> [!IMPORTANT]
> The following decisions have NOT been made yet and must be resolved before the relevant implementation phases.

| # | Question | Affects | Priority |
|---|---|---|---|
| OBQ-01 | What SMS provider will be used for OTP delivery? (Eskiz.uz, PlayMobile, etc.) | Design 4 / Delivery M2 | **High** |
| OBQ-02 | Will Click and Payme be integrated from day one, or phased? | Design 5 / Delivery M8 | **High** |
| OBQ-03 | What is the platform commission rate? Is it configurable per tenant? | Design 3, 5 / Delivery M8 | **High** |
| OBQ-04 | What currency will the platform operate in? UZS only, or multi-currency? | Design 3, 5 / Delivery M4, M8 | **High** |
| OBQ-05 | Will a free plan exist for tenants? What are its limits? | Design 3 / Delivery M3 | **High** |
| OBQ-06 | What language(s) must the platform support at launch? (Uzbek, Russian, English?) | Design 2, 5 / Delivery M9-M10 | **Medium** |
| OBQ-07 | What CDN provider will be used for private video? (BunnyCDN, Cloudflare, AWS?) | Design 5 / Delivery M5 | **Medium** |
| OBQ-08 | Is live streaming in scope for v1 or future? | Design 2, 6 / Delivery M5 | **Medium** |
| OBQ-09 | What is the minimum age for student accounts? Is parental consent required for minors? | Design 4 / Delivery M2, M7 | **High** |
| OBQ-10 | Will the Telegram bot have its own branded name, or use a generic EDUVERSE bot? | Design 5 / Delivery M7 | **Low** |
| OBQ-11 | What is the payout schedule for instructors? (Weekly, bi-weekly, on-demand?) | Design 3, 5 / Delivery M8 | **Medium** |
| OBQ-12 | Should certificates have a public verification page (by UUID)? | Design 5 / Delivery M4 | **Low** |
| OBQ-13 | Is offline class attendance QR-code-based or manual teacher entry? | Design 2, 5 / Delivery M6 | **Medium** |
| OBQ-14 | What is the video upload size limit per instructor? | Design 3, 5 / Delivery M5 | **Medium** |
| OBQ-15 | Will course prices be in UZS only or support foreign currency for international students? | Design 3, 5 / Delivery M4, M8 | **Medium** |
| OBQ-16 | Is the public marketplace platform-wide, tenant-specific, or both, and who owns/publishes a course in each case? | Phase 2, 5 | **High** |
| OBQ-17 | What is the primary authentication origin for users on unrelated custom domains, given passkey RP-ID and browser-cookie boundaries? | Phase 4, 5 | **High** |
| OBQ-18 | What is the minimum launch age, guardian-consent policy, and process for verifying parent-child links? | Phase 4 | **High** |
| OBQ-19 | What legal, tax, KYC, settlement, and payout obligations apply to marketplace commissions and teacher balances in each operating region? | Phase 3, 4, 6 | **High** |
| OBQ-20 | What is the refund/cancellation window, and how are partial refunds, chargebacks, and already-paid instructor earnings handled? | Phase 3, 5 | **High** |
| OBQ-21 | Which system is authoritative for tenant roles, platform roles, and independent-teacher ownership, and may a user act in multiple roles in one tenant? | Phase 2, 3, 4 | **High** |
| OBQ-22 | What privacy/data-residency, deletion, retention, and audit-log obligations apply to students, guardians, payment records, and uploaded files? | Phase 3, 4, 6 | **High** |
| OBQ-23 | Which browser/session model is required for the SPA, and what are the acceptable re-authentication/SSO behaviors across tenant custom domains? | Phase 4, 5 | **High** |
| OBQ-24 | What API contract artifact and compatibility policy will both GitHub repositories use, and who approves breaking changes? | Phase 5, 6 | **Medium** |
| OBQ-25 | What launch languages and localization/RTL requirements are mandatory? | Phase 2, 5 | **Medium** |

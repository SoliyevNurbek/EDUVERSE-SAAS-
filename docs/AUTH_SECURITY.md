# EDUVERSE — Authentication & Security Architecture

> **Scope:** Security and authentication design baseline | **Status:** Phase 4 draft; origin/session, consent, retention, and provider decisions remain for approval

---

## 1. Authentication Stack

| Method | Mechanism | Priority |
|---|---|---|
| Primary | Phone + OTP | Required for registration/verification; login channel policy remains to be finalized |
| Modern | WebAuthn / Passkeys | Preferred post-registration |
| Biometric | Device-local (Face ID, Windows Hello, Android Biometric) | Via WebAuthn platform authenticator |
| Session | Sanctum-compatible session/token layer | Exact browser and non-browser modes remain approval decisions |
| Fallback | OTP re-verification | When passkey not available |

> [!IMPORTANT]
> EDUVERSE **never stores biometric templates, facial images, or fingerprint data**. Biometric authentication is performed entirely on the user's device by the OS/browser. Only the resulting WebAuthn assertion is verified server-side.

---

## 2. Registration Flow

```
1. User enters phone number
2. POST /api/v1/auth/otp/send → OtpService generates a short-lived code (length is not yet selected)
   - Store only a one-way/keyed verifier (algorithm and secret management to be selected)
   - Use a short expiry, bounded attempts, layered rate limits, and one-time consumption
3. User enters OTP → POST /api/v1/auth/otp/verify
   - Verify hash, check TTL + attempt count
   - Create/verify User record according to the approved account lifecycle
   - Establish the approved browser session or non-browser credential
4. Optional: POST /api/v1/auth/passkeys/registration/options
   - Server generates WebAuthn registration challenge
   - Browser calls navigator.credentials.create()
5. POST /api/v1/auth/passkeys/registration/verify
   - Verify the attestation and store the credential in webauthn_credentials
   - Future logins use passkey (no OTP needed)
```

---

## 3. WebAuthn / Passkey Flow

> Amalga oshirilgan (2026-11-26): `web-auth/webauthn-lib` 5.3, `App\Modules\Identity\Services\PasskeyService`.

```
Qo'shish (tizimga kirgan foydalanuvchi, Kabinet → Passkeylar):
  POST /api/v1/passkeys/options   → { challenge_id, options }   (PublicKeyCredentialCreationOptions, JSON/base64url)
    rp.id = RP ID, user.id = user UUID, residentKey=required, userVerification=required,
    attestation=none, ES256/RS256, excludeCredentials = mavjud kalitlar
  navigator.credentials.create() → qurilma barmoq izi / Face ID / PIN so'raydi
  POST /api/v1/passkeys { challenge_id, credential, name? }
    → challenge (bir martalik, shu foydalanuvchiga tegishli), origin, rpId xeshi, UP+UV, imzo algoritmi tekshiriladi
    → passkeys jadvaliga CredentialRecord (ochiq kalit, counter, backup bitlari) yoziladi
    → foydalanuvchiga xabar: "yangi passkey qo'shildi" (token o'g'irlangan bo'lsa egasi biladi)

Kirish (username'siz, discoverable credential):
  POST /api/v1/auth/passkey/options → { challenge_id, options } (allowCredentials bo'sh, userVerification=required)
  navigator.credentials.get()
  POST /api/v1/auth/passkey/login { challenge_id, credential }
    → credential_id bo'yicha kalit topiladi (lockForUpdate), userHandle egasi bilan solishtiriladi,
      imzo, challenge, origin, rpId, UV, sign counter tekshiriladi → counter yangilanadi
    → Sanctum token (parol/Google kirish bilan bir xil javob); bloklangan hisob — 403
```

Qoidalar:
- **Challenge** sessiyada emas (API stateless), cache'da: `webauthn:{challenge_id}` → options, `PASSKEY_CHALLENGE_TTL` (300 s),
  `Cache::pull` bilan bir martalik; maqsad (register/login) va foydalanuvchi ID bilan bog'langan.
- **RP ID** = `PASSKEY_RP_ID` yoki `FRONTEND_URL` hosti. **Keyin o'zgartirilsa, barcha passkeylar ishlamay qoladi.**
  Ruxsat etilgan originlar — `FRONTEND_URL` (+ `PASSKEY_ORIGINS`), aniq moslik; subdomenlar ruxsat etilmaydi.
- **Counter**: kamaysa (klonlangan kalit) rad etiladi. Sinxronlanadigan passkeylar (iCloud/Google) counter'ni 0 da ushlaydi — bu ruxsat.
- **Xato sababi** foydalanuvchiga aytilmaydi (umumiy xabar), `laravel.log` ga yoziladi.
- **Limit**: kirish — IP bo'yicha daqiqasiga 30 (`passkey-login`); qo'shish — daqiqasiga 20; har foydalanuvchiga 10 ta passkey.
- Brauzer: `http://localhost` dan tashqari faqat HTTPS. Testlar: `tests/Feature/PasskeyTest.php` (haqiqiy ES256 imzoli
  dasturiy authenticator), brauzer E2E: `npm run e2e:passkey` (CDP virtual authenticator).

---

## 4. OTP Security Rules

| Rule | Draft policy; finalize during security/API design |
|---|---|
| Code length | Short numeric code; exact length must match provider and usability requirements |
| Storage | Never persist plaintext; select a one-way or keyed verifier with its secret kept outside the database |
| TTL / attempts | Short expiry, bounded attempts, one-time consumption, and a documented lockout policy |
| Rate limit | Layer per-account/phone, IP, and provider limits without enabling account enumeration |
| Channel | SMS provider adapter; provider selection remains open |

Phone numbers and OTP activity are sensitive personal data. Do not log OTPs or return different public responses that reveal whether a phone number has an account.

---

## 5. Session & Token Management

| Property | Value |
|---|---|
| Client | Browser SPA should use a protected first-party session/CSRF design where feasible; exact Sanctum mode and cookie settings are pending |
| Non-browser clients | Sanctum personal access tokens may be used if required; keep tokens out of browser web storage |
| Scope | Per session/device where supported |
| Expiry / revocation | Documented expiry and explicit revocation policy; values are not yet approved |
| Multi-device | Supported, subject to the selected session model |
| Custom domains | Cross-domain cookies and passkey relying-party IDs are origin-bound; define a primary auth origin or re-authentication strategy before implementation |

---

## 6. Multi-Tenant Authorization Matrix

| Role | Scope | Capabilities |
|---|---|---|
| `platform_admin` | Global | Explicitly permissioned platform operations; elevated access is audited and does not imply tenant membership |
| `tenant_admin` | Tenant | Manage own tenant, users, courses, billing |
| `instructor` | Tenant | Create/manage own courses, view own students |
| `student` | Tenant | Enroll, view enrolled courses, submit assessments |
| `parent` | Tenant | View linked children's data only |
| `independent_teacher` | Tenant | Manage own independent-teacher tenant and its courses |

A user can hold **different roles in different tenants simultaneously**.

---

## 7. Tenant Security Enforcement

```php
// Middleware stack for authenticated API requests:
1. TenantResolutionMiddleware       — resolves tenant from validated host/path
2. AuthenticateSanctumSession/Token — validates the approved session or client token
3. EnforceTenantMembership          — checks user has role in resolved tenant
4. CheckFeatureFlag                 — checks required feature is enabled for tenant
5. PolicyAuthorization              — Laravel Policy per resource action
```

> [!CAUTION]
> Never trust a `tenant_id` or tenant-selection header from a client for security decisions. Resolve the tenant server-side from a normalized, validated Host/path mapping. Trust proxy metadata only when the proxy is explicitly configured, strips caller-supplied copies, and cannot be bypassed.

---

## 8. Device Revocation

Users can list all active devices and revoke any session:

```
GET    /api/v1/auth/sessions       — list the current user's sessions/devices
DELETE /api/v1/auth/sessions/{id}  — revoke one owned session
DELETE /api/v1/auth/sessions       — revoke all current-user sessions
```

Revoked WebAuthn credentials can also be listed and removed:
```
GET    /api/v1/auth/passkeys       — list registered passkeys
DELETE /api/v1/auth/passkeys/{id}  — remove a passkey credential
```

---

## 9. Account Recovery Flow

```
1. User initiates recovery: POST /api/v1/auth/recovery/begin
   - Provide registered phone number
2. OTP sent to phone
3. OTP verified: POST /api/v1/auth/recovery/verify
   - Returns a short-lived, single-use recovery token
4. User sets new credentials: POST /api/v1/auth/recovery/complete
   - Apply the approved recovery credential policy
   - Revoke active sessions and apply the documented passkey-recovery policy
5. Audit log entry created for recovery event
```

---

## 10. Payment Security Rules

| Rule | Detail |
|---|---|
| Webhook origin | Use provider-published source controls where reliable, in addition to protocol authentication |
| Webhook authentication | Verify the exact scheme in the current provider specification; do not assume one common HMAC scheme |
| Idempotency | Every payment has a unique `idempotency_key`; duplicate webhook delivery is safe |
| Access activation | Paid access is activated only after verified provider settlement or an explicitly authorized manual-payment confirmation |
| Frontend response | Never trust a frontend "payment success" redirect to activate access |
| Refund authorization | A finance permission and approved refund policy are required; the tenant/platform boundary depends on the final marketplace ownership model |

---

## 11. Video Access Security

```
Signed Playback Token Flow:
1. Student requests video → POST /api/v1/videos/{id}/playback-sessions
   - Server checks enrollment + subscription + lesson access
   - Creates a signed/opaque capability using an approved key and CDN/session design
   - Capability binds the video asset, user/session, audience, expiry, and a unique identifier
   - Use a short-lived playback session compatible with HLS playlist and segment requests
2. Frontend passes playback capability to video player
3. HLS manifest and segment requests use the same compatible playback session
4. CDN or backend edge validates the playback session for the manifest and its segments
5. Access is logged in video_access_logs without exposing the token
```

> [!NOTE]
> Signed tokens do not prevent screen recording. This is a known limitation of web video delivery. DRM (Widevine/FairPlay) is not in scope for v1 but can be added as a provider adapter later.

---

## 12. API Security Headers (Nginx)

```nginx
add_header X-Frame-Options "SAMEORIGIN";
add_header X-Content-Type-Options "nosniff";
add_header Referrer-Policy "strict-origin-when-cross-origin";
add_header Content-Security-Policy "<policy tailored to the approved SPA, YouTube embeds, and payment redirects>";
add_header Strict-Transport-Security "max-age=31536000";
```

Apply HSTS per controlled host only. Do not set `includeSubDomains` or preload on a tenant custom domain unless the platform controls the full domain tree and has explicitly reviewed the consequence. CSP must use the minimum approved YouTube/payment sources; never use a permissive wildcard as a shortcut.

---

## 13. Rate Limiting Strategy

The figures below are **initial test values only**, not approved production limits. Confirm them against SMS/provider quotas, abuse monitoring, user experience, and load tests. Enforce layered account/phone, IP, tenant, and provider limits without exposing account existence.

| Endpoint | Limit |
|---|---|
| OTP send | Illustrative: 1 per 60s per phone, 5 per hour |
| OTP verify | Illustrative: 3 attempts per challenge |
| Password login | Not in v1 requirement; do not enable without approved policy |
| Passkey authenticate | Illustrative: 20 per minute per IP plus account/challenge limits |
| Payment webhook | Provider-specific; do not reject legitimate retries with a fixed global IP rate |
| General API | Endpoint-specific, user/session-aware limits |
| Public search | Illustrative: 30 per minute per IP, tuned to abuse and load signals |

---

## 14. Threat Model and Security Boundaries

### Protected assets

- Student, guardian, and instructor personal data, including information about minors.
- Tenant-owned courses, progress, assessments, attendance, files, and reports.
- Payment state, provider references, marketplace balances, and payout credentials.
- Passkey public credentials, challenge state, sessions, domain verification tokens, and service secrets.
- Private video sources, playback capabilities, and access history.

### Threat actors and trust boundaries

- Unauthenticated internet clients and automated OTP/search abuse.
- A malicious or compromised tenant administrator attempting cross-tenant access or privilege escalation.
- A learner attempting to access another learner's records, answer keys, unpaid content, or private files.
- Forged/replayed payment or Telegram webhook deliveries and compromised third-party integrations.
- Malicious uploads, compromised dependencies, leaked credentials, and queue/job replay.

The browser, request body, query string, forwarded headers, uploaded files, provider callbacks, and queue payloads are untrusted inputs. Tenant and user authority must be derived and verified server-side on every operation.

### Required controls

1. **Tenant boundaries:** Resolve tenant from an exact verified host/path mapping; fail closed on unknown or ambiguous context. Enforce authorization in policies/services and same-tenant composite foreign keys. Add cross-tenant negative tests for reads, writes, nested relations, exports, jobs, and background processing.
2. **Identity and sessions:** Consume OTP/WebAuthn challenges atomically and once; use bounded expiry/attempts; store only OTP/token verifiers or hashes; rotate/revoke sessions; require re-authentication for sensitive recovery, payout, and account-security actions.
3. **Authorization:** Use deny-by-default policies and permission checks at the resource/action level. Do not accept client role, tenant, user, price, score, payout, or payment status as authority. Audit privileged access and role changes.
4. **Payments:** Validate provider-specific authentication and full state transitions before committing; persist provider-event deduplication and business effect in one transaction; emit access activation through an outbox after verified settlement or authorized manual review.
5. **Files and video:** Quarantine uploads until content/type/size checks and malware policy complete. Keep storage private by default. Authorize download and every playback session; never expose storage credentials or bearer tokens in logs.
6. **Application and infrastructure:** HTTPS only in production; CSRF protection for cookie-authenticated state changes; exact allowed origins; secure, HttpOnly, SameSite cookies; output encoding; parameterized queries; secret rotation; least-privilege DB/service accounts; monitored backups and tested restore.
7. **Privacy:** Minimize stored identity and telemetry data, redact secrets and sensitive payloads, apply approved retention/legal holds, and restrict audit/log access. Do not store biometric templates or facial images.

---

## 15. Custom-Domain Passkey and Session Strategy

> Hozirgi holat: bitta domen (RP ID = FRONTEND_URL hosti). Markazlarning o'z domenlari paydo bo'lganda quyidagi tavsiya bo'yicha qaror qilinadi.

Passkeys are origin- and relying-party-bound; browser cookies are host/domain-bound. A passkey registered on `auth.eduverse.uz` is not automatically usable as a passkey for unrelated tenant custom domains, and a cookie set for the platform domain cannot authenticate a custom domain.

**Recommended option for evaluation:** use one canonical authentication origin under platform control. Tenant sites redirect to that origin for OTP/passkey authentication. Return only a short-lived, single-use, audience-bound authorization code to an exact previously verified redirect URI; redeem it server-to-server or through a same-origin backend endpoint, then establish a host-only secure session for the tenant host. Bind the exchange to state/nonce and PKCE or an equivalent proof, prevent open redirects, remove the code from browser history immediately, and never put a long-lived access token in a URL.

An alternative is tenant-domain-local authentication, which requires separate WebAuthn origins/RP-ID decisions and passkey registration behavior per custom domain. Do not implement either model until custom-domain routing, API hosting/BFF, cookie, CORS, and recovery behavior are approved and threat-reviewed.

---

## 16. Recovery, Guardian Consent, and Retention Gates

- Recovery must use a separate short-lived capability after verified OTP, be single-use, revoke or rotate affected sessions, notify the account owner, and produce an audit event. Recovery must not silently remove all passkeys without the approved recovery policy.
- Parent-child links remain pending until an approved guardian/child/center verification process succeeds. Do not expose a child's progress, attendance, homework, or assessment results to an unverified requester.
- Minimum account age, guardian consent, proof/verification requirements, privacy notice, and regional data obligations are unresolved business/legal decisions. Collect only the fields needed for the approved process.
- Retention and deletion periods for OTP challenges, sessions, video logs, minors' records, audit, payment, and payout data must be approved before automatic purge/archive jobs are enabled. Financial and audit history must follow legal/accounting retention and hold requirements.

---

## 17. Security Verification Before Release

- Unit and integration tests for OTP attempt/expiry/replay, WebAuthn origin/RP-ID/challenge verification, session revocation, and recovery.
- Automated cross-tenant authorization tests for API, exports, files, queued jobs, parent links, and provider callbacks.
- Payment-provider contract tests for invalid signature/authentication, amount mismatch, duplicate/out-of-order callbacks, concurrent updates, refunds, and rollback.
- Upload tests for MIME/content mismatch, oversize files, quarantined files, unauthorized download, and path/key manipulation.
- Video tests for expired/revoked playback sessions, unauthorized lessons, and manifest/segment policy.
- Static analysis, dependency review, secret scanning, CSRF/CORS/security-header checks, and backup-restore drills in the release pipeline.

Security review of a design document is not a substitute for testing the implemented application and deployed configuration.

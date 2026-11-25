# EDUVERSE — Authentication & Security Architecture

> **Scope:** Initial identity/security design | **Status:** Draft for review; unresolved origin/session decisions remain

---

## 1. Authentication Stack

| Method | Mechanism | Priority |
|---|---|---|
| Primary | Phone + OTP | Required for all users |
| Modern | WebAuthn / Passkeys | Preferred post-registration |
| Biometric | Device-local (Face ID, Windows Hello, Android Biometric) | Via WebAuthn platform authenticator |
| Session | Laravel Sanctum tokens | API token per device/session |
| Fallback | OTP re-verification | When passkey not available |

> [!IMPORTANT]
> EDUVERSE **never stores biometric templates, facial images, or fingerprint data**. Biometric authentication is performed entirely on the user's device by the OS/browser. Only the resulting WebAuthn assertion is verified server-side.

---

## 2. Registration Flow

```
1. User enters phone number
2. POST /api/v1/auth/otp/send → OtpService generates 6-digit code
   - Store only a one-way/keyed verifier (algorithm and secret management to be selected)
   - Use a short expiry, bounded attempts, layered rate limits, and one-time consumption
3. User enters OTP → POST /api/v1/auth/otp/verify
   - Verify hash, check TTL + attempt count
   - Create/verify User record according to the approved account lifecycle
   - Establish the approved browser session or non-browser credential
4. Optional: POST /api/v1/auth/passkey/register
   - Server generates WebAuthn registration challenge
   - Browser calls navigator.credentials.create()
   - Credential stored in webauthn_credentials table
   - Future logins use passkey (no OTP needed)
```

---

## 3. WebAuthn / Passkey Flow

```
Registration:
  POST /auth/passkey/register/begin
    → Server returns PublicKeyCredentialCreationOptions
    → Browser calls navigator.credentials.create({publicKey: options})
    → Device prompts biometric / PIN
    → Credential created (device-local private key, server gets public key)
  POST /auth/passkey/register/complete
    → Server verifies attestation
    → Stores credential_id + public_key + counter in webauthn_credentials

Authentication:
  POST /auth/passkey/authenticate/begin
    → Server returns PublicKeyCredentialRequestOptions (challenge)
  POST /auth/passkey/authenticate/complete
    → Server verifies assertion signature using stored public key
    → Verifies challenge, origin, RP ID, signature, credential ownership, and applicable authenticator data
    → Applies the approved session/token issuance policy
    → Logs login event in login_sessions + audit_logs
```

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
| `platform_admin` | Global | Full access to all tenants, users, plans, audit |
| `tenant_admin` | Tenant | Manage own tenant, users, courses, billing |
| `instructor` | Tenant | Create/manage own courses, view own students |
| `student` | Tenant | Enroll, view enrolled courses, submit assessments |
| `parent` | Tenant | View linked children's data only |
| `independent_teacher` | Self/Global | Manage own independent courses |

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
GET  /api/v1/auth/devices          — list all active sessions
DELETE /api/v1/auth/devices/{id}   — revoke specific device token
DELETE /api/v1/auth/devices        — revoke all devices (logout everywhere)
```

Revoked WebAuthn credentials can also be listed and removed:
```
GET    /api/v1/auth/passkeys       — list registered passkeys
DELETE /api/v1/auth/passkeys/{id}  — remove a passkey credential
```

---

## 9. Account Recovery Flow

```
1. User initiates recovery: POST /auth/recovery/begin
   - Provide registered phone number
2. OTP sent to phone
3. OTP verified: POST /auth/recovery/verify
   - Returns a short-lived, single-use recovery token
4. User sets new credentials: POST /auth/recovery/complete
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
| Refund authorization | Only platform admin or tenant admin can process refunds |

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
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains";
```

---

## 13. Rate Limiting Strategy

| Endpoint | Limit |
|---|---|
| OTP send | 1 per 60s per phone, 5 per hour |
| OTP verify | 3 attempts per code |
| Login (password) | 10 per minute per IP |
| Passkey authenticate | 20 per minute per IP |
| Payment webhook | 100 per minute per provider IP |
| General API | 60 per minute per token |
| Public search | 30 per minute per IP |

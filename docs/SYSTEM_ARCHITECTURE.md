# EDUVERSE — System Architecture

> **Scope:** Initial component architecture | **Status:** Draft for review; not approved or implementation-ready

---

## 1. Architectural Style: Modular Monolith

EDUVERSE uses a **Modular Monolith** architecture, NOT microservices. This decision is deliberate and appropriate for the current scale.

### Why Modular Monolith?

| Concern | Microservices | Modular Monolith (chosen) |
|---|---|---|
| Operational complexity | Very high | Low |
| Developer experience | Complex | Simple |
| Deployment | Multiple services | Single deployment unit |
| Data consistency | Distributed transactions | ACID via MySQL |
| Team size fit | Large teams | Small/medium teams |
| Refactoring to micro later | — | Possible via boundary extraction |
| Performance overhead | Network calls | In-process calls |

Modules have hard dependency boundaries enforced by conventions. Future extraction to microservices is possible if a specific module requires independent scaling (e.g., Video Processing).

---

## 2. High-Level Architecture Diagram

```
┌─────────────────────────────────────────────────────────────┐
│                        CLIENTS                              │
│  Browser SPA (React)   Mobile Browser   Telegram Bot        │
└──────────────┬──────────────────────────────────────────────┘
               │ HTTPS
┌──────────────▼──────────────────────────────────────────────┐
│                   Nginx (Reverse Proxy)                     │
│   TLS Termination · Rate Limiting · Static File Serving     │
│   Tenant Domain Resolution (main/subdomain/path/custom)     │
└──────────────┬──────────────────────────────────────────────┘
               │ FastCGI (PHP-FPM)
┌──────────────▼──────────────────────────────────────────────┐
│              Laravel Modular Monolith API                   │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────────┐  │
│  │ Identity │ │ Tenancy  │ │ Courses  │ │  Payments    │  │
│  │  & Auth  │ │ & Domain │ │  & LMS   │ │  & Billing   │  │
│  └──────────┘ └──────────┘ └──────────┘ └──────────────┘  │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────────┐  │
│  │  Video   │ │ Assess.  │ │  Parent  │ │  Telegram    │  │
│  │  Engine  │ │  Engine  │ │  Portal  │ │     Bot      │  │
│  └──────────┘ └──────────┘ └──────────┘ └──────────────┘  │
│  ┌──────────┐ ┌──────────┐ ┌──────────┐ ┌──────────────┐  │
│  │Analytics │ │  Audit   │ │   File   │ │  Notify.     │  │
│  │          │ │          │ │  Mgmt    │ │  Engine      │  │
│  └──────────┘ └──────────┘ └──────────┘ └──────────────┘  │
│                                                             │
│  ┌─────────────────────────────────────────────────────┐   │
│  │          Shared Infrastructure Layer                 │   │
│  │  Events · Jobs · Cache · Queue · Config              │   │
│  └─────────────────────────────────────────────────────┘   │
└──────────────┬──────────────┬────────────────┬─────────────┘
               │              │                │
        ┌──────▼─────┐  ┌────▼────┐   ┌───────▼──────┐
        │   MySQL    │  │  Redis  │   │ Object store │
        │ (primary)  │  │ optional│   │ / CDN        │
        └────────────┘  └─────────┘   └───────────────┘
```

---

## 3. Request Lifecycle

```
1. Browser/provider → HTTPS → Nginx
2. Laravel receives the request Host and path through a configured trusted-proxy boundary.
3. TenantResolutionMiddleware validates the normalized host against registered domains, or resolves an approved `/t/{slug}` route.
4. Laravel rejects unknown/unverified tenant domains and establishes an immutable request-scoped tenant context.
5. Authentication middleware validates the approved session/token; policies check tenant membership and resource ownership.
6. Route → Form Request validation → application service/use case → domain persistence.
7. Domain events are dispatched after the relevant transaction; durable/outbound effects use a transactional outbox where delivery must not be lost.
8. A versioned JSON response is returned from `/api/v1/`.
```

> [!IMPORTANT]
> Tenant identity is resolved on the backend from a validated Host/path. Do not use a client-supplied tenant header as an authority source. If a reverse proxy supplies internal metadata, it must strip inbound copies, set its own value, and be the only trusted proxy; the application must still validate the resolved domain mapping. A client-supplied `tenant_id` is never trusted for authorization.

The browser authentication transport, trusted proxy list, and custom-domain/passkey strategy are open decisions and must be documented before configuration is deployed.

---

## 4. Frontend Architecture (React SPA)

The detailed feature boundaries, API-client rules, routing, accessibility, and testing proposal are in [FRONTEND_ARCHITECTURE.md](./FRONTEND_ARCHITECTURE.md).

```
eduverse-frontend/
├── src/
│   ├── app/                  # App shell, routing, providers
│   ├── modules/
│   │   ├── public/           # Public website & marketplace
│   │   ├── student/          # Student dashboard
│   │   ├── teacher/          # Teacher studio
│   │   ├── parent/           # Parent portal
│   │   ├── center-admin/     # Education center admin
│   │   └── platform-admin/   # Super admin
│   ├── shared/
│   │   ├── api/              # Axios client + TanStack Query
│   │   ├── components/       # Design system components
│   │   ├── hooks/            # Reusable hooks
│   │   ├── types/            # TypeScript interfaces
│   │   ├── auth/             # Auth context & WebAuthn
│   │   └── utils/            # Helpers
│   └── assets/
├── index.html
├── vite.config.ts
├── tailwind.config.ts
└── tsconfig.json
```

---

## 5. Backend Module Structure (Laravel)

```
app/
├── Modules/
│   ├── Identity/
│   │   ├── Models/
│   │   ├── Services/
│   │   ├── Controllers/
│   │   ├── Policies/
│   │   ├── Events/
│   │   ├── Listeners/
│   │   ├── Jobs/
│   │   ├── Requests/
│   │   ├── Resources/
│   │   └── routes.php
│   ├── Tenancy/
│   ├── Courses/
│   ├── Video/
│   ├── Payments/
│   ├── ... (22 modules total)
│   └── Shared/
│       ├── Contracts/        # Interfaces
│       ├── Traits/
│       └── Exceptions/
├── Http/
│   └── Middleware/
│       ├── TenantResolutionMiddleware.php
│       ├── EnforceTenantIsolation.php
│       └── ...
└── Providers/
    ├── ModuleServiceProvider.php
    └── ...
```

---

## 6. Data Flow: Tenant Isolation

```
Request arrives at a tenant-owned resource
         │
         ▼
Resolve validated domain/path → request-scoped tenant context
         │
         ▼
Authorization policy + tenant-aware query constraints
         │
         ▼
tenant_id = resolved from request context (NOT from input)
```

Tenant-owned tables carry `tenant_id`, an FK/index, and tenant-aware unique constraints. Where two related records must belong to the same tenant, use composite keys/constraints in addition to application checks. Global scopes are defense-in-depth, not a complete isolation boundary: request paths must fail closed when tenant context is missing, unscoped queries must be narrowly controlled, and automated cross-tenant tests must exercise reads and writes for every module. Platform-global records use explicit platform authorization rather than a tenant scope.

---

## 7. Event-Driven Communication

Modules depend on small published contracts for required synchronous operations; events are for decoupled reactions and asynchronous work. Avoid both unrestricted cross-module service calls and events used as an implicit substitute for request/response behavior.

```
PaymentVerified Event (persisted atomically with an outbox record)
    ├── Consumer: ActivateCourseEnrollment
    ├── Consumer: SendEnrollmentNotification (queued, retryable)
    └── Consumer: RecordAuditEvent

LessonCompleted Event
    ├── Consumer: CheckCertificateEligibility
    └── Consumer: NotifyParentIfLinked (queued)
```

The Learning Engine owns progress writes; it publishes `LessonCompleted` after its own state transition rather than calling itself through a listener.

---

## 8. Queue Architecture

| Queue | Driver | Purpose |
|---|---|---|
| `default` | Database | General async jobs |
| `notifications` | Database | Email/SMS/Telegram sends |
| `video-processing` | Database | Video encoding jobs |
| `payments` | Database | Payment webhook processing |
| `reports` | Database | Analytics/report generation |

Production can migrate to Redis queues without code changes (driver swap in config).

---

## 9. Security Layers

| Layer | Mechanism |
|---|---|
| Transport | TLS 1.2+ enforced at Nginx |
| Authentication | Sanctum tokens + WebAuthn assertions |
| Authorization | Laravel Policies + Role-based gates |
| Tenant isolation | Automatic Eloquent global scope |
| Input validation | Laravel Form Requests (all endpoints) |
| CSRF | Stateful routes use CSRF; API uses token auth |
| SQL injection | Eloquent ORM (parameterized) |
| Rate limiting | Nginx + Laravel throttle middleware |
| Payment webhooks | Signature verification (Click/Payme specs) |
| Video access | Signed time-limited tokens, server-side validation |
| Audit | Immutable audit log, every sensitive action |

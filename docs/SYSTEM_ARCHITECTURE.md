# EDUVERSE — System Architecture

> **Scope:** Phase 2 system architecture and module boundaries | **Status:** Architecture draft ready for review; implementation approval is separate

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

```mermaid
flowchart LR
    Browser[Browser clients]
    Frontend[eduverse-frontend SPA / static hosting]
    Edge[Nginx trusted ingress / TLS]
    API[Laravel Modular Monolith /api/v1]
    Modules[22 domain modules]
    DB[(MySQL)]
    Queue[Queue workers and scheduler]
    Cache[(Optional Redis)]
    Storage[Private object storage / CDN]
    Payments[Click, Payme, manual review]
    Messaging[SMS and Telegram]
    YouTube[YouTube embed]

    Browser --> Frontend
    Browser --> Edge
    Edge --> API
    API --> Modules
    Modules --> DB
    Modules --> Queue
    Queue --> Messaging
    Modules --> Cache
    Modules --> Storage
    Browser -. YouTube iframe .-> YouTube
    Browser -->|authorized playback session| Storage
    Modules --> Payments
    Browser -->|provider checkout redirect| Payments
    Payments -->|verified webhook| Edge
    Messaging -->|Telegram webhook| Edge
```

The frontend is independently versioned and deployed; requests to protected API resources still pass through backend authentication, tenant resolution, and policy checks. Provider callbacks enter through dedicated verified webhook endpoints. A Redis service is optional and is added only when selected queue/cache/session requirements justify it.

```
┌─────────────────────────────────────────────────────────────┐
│                        CLIENTS                              │
│  Browser SPA (React)   Mobile Browser   Telegram Bot        │
└──────────────┬──────────────────────────────────────────────┘
               │ HTTPS
┌──────────────▼──────────────────────────────────────────────┐
│                   Nginx (Reverse Proxy)                     │
│   TLS Termination · Rate Limiting · Host/Path Forwarding    │
│   Tenant authority is validated by the Laravel backend       │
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

## 4. Frontend boundary

The frontend is a separately versioned React SPA and is not embedded in the backend deployment unit. Feature responsibilities, route groups, API client, caching, authentication UX, accessibility, and testing boundaries are defined in [FRONTEND_ARCHITECTURE.md](./FRONTEND_ARCHITECTURE.md).

---

## 5. Backend module boundary

The Laravel application is one backend deployable with 22 domain modules and shared infrastructure. The proposed internal layers, folder boundaries, event/provider contracts, and persistence rules are in [BACKEND_ARCHITECTURE.md](./BACKEND_ARCHITECTURE.md); module responsibilities and dependency directions are in [MODULE_ARCHITECTURE.md](./MODULE_ARCHITECTURE.md).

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

Queue driver changes require configuration, operational, and retry/idempotency validation. Redis is optional and should be introduced only when throughput, shared-cache, or session requirements justify it.

---

## 9. Security Layers

| Layer | Mechanism |
|---|---|
| Transport | TLS 1.2+ enforced at Nginx |
| Authentication | Sanctum/session mode + WebAuthn; browser/custom-domain strategy remains an open security decision |
| Authorization | Laravel Policies + Role-based gates |
| Tenant isolation | Validated tenant context + policies + tenant-aware queries + database constraints; global scope is defense in depth |
| Input validation | Laravel Form Requests (all endpoints) |
| CSRF | Protect browser stateful sessions with CSRF; apply the approved authentication model to other clients |
| SQL injection | Eloquent ORM (parameterized) |
| Rate limiting | Nginx + Laravel throttle middleware |
| Payment webhooks | Current provider-protocol validation + transactional idempotency |
| Video access | Time-limited playback sessions validated by backend/CDN |
| Audit | Immutable audit log, every sensitive action |

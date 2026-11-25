# EDUVERSE — Backend Architecture

> **Scope:** Laravel Modular Monolith proposal in `eduverse-backend/`
> **Status:** Architecture draft; Laravel 13 scaffold exists, but module contracts and domain implementation remain gated

## 1. Runtime and repository boundary

The backend is an API-first Laravel Modular Monolith in the `eduverse-backend/` directory of the existing monorepo. It is intended to expose REST endpoints under `/api/v1/`; the React frontend is a separate application directory and will communicate through the versioned API contract.

Laravel 13.44.1 is currently resolved in the scaffold lockfile on PHP 8.3.30. Verify the supported production release and PHP, MySQL, Sanctum, WebAuthn, and provider-package compatibility before implementing domain modules. MySQL server behavior and production compatibility are not yet tested.

## 2. Module layout and ownership

```text
app/
  Modules/
    Identity/
      Domain/
      Application/
      Infrastructure/
      Http/
      routes.php
    Tenancy/
    AccessControl/
    DomainManagement/
    Marketplace/
    InstructorManagement/
    CourseManagement/
    Learning/
    Video/
    Assessment/
    ParentManagement/
    Attendance/
    Scheduling/
    Payments/
    SaaSBilling/
    MarketplaceFinance/
    Telegram/
    Notifications/
    Analytics/
    Audit/
    Files/
    SystemConfiguration/
  Shared/
    Contracts/
    Events/
    Exceptions/
    Tenancy/
    Support/
```

The folder names are a proposal, not a package-per-module mandate. Keep modules in one deployable application and database. Each module owns its application rules, persistence, migrations, events, and API entry points. A module may expose a small contract for another module; consumers must not depend on private classes, tables, or controllers. Review [MODULE_ARCHITECTURE.md](./MODULE_ARCHITECTURE.md) for the initial 22-module inventory and dependency graph.

## 3. Application layers

| Layer | Responsibility |
|---|---|
| HTTP / API | Versioned routes, controllers, Form Requests, API Resources, authentication middleware |
| Application | Use cases, transaction boundaries, orchestration, idempotency, authorization decisions |
| Domain | Entities/value objects, domain rules, state transitions, domain events |
| Infrastructure | Eloquent persistence, queues, provider adapters, external HTTP clients, storage/CDN integrations |
| Shared | Cross-cutting contracts and infrastructure primitives only; must not become a dumping ground for business logic |

Controllers stay thin: validate through request objects, invoke one application use case, and map the result to a resource response. Policies authorize each resource action. Services must surface expected failures as typed/domain errors that the API exception mapper translates to stable error codes; do not silently return success-shaped fallbacks.

## 4. Request and tenant-security pipeline

For tenant-scoped routes:

1. Nginx terminates TLS and is configured as a trusted proxy; reject untrusted Host values.
2. Resolve a verified tenant from the normalized Host/custom-domain mapping or approved `/t/{slug}` path. Never trust a client-supplied tenant ID/header.
3. Set request-scoped tenant context and fail closed if a tenant-scoped operation has no context.
4. Authenticate the approved Sanctum/session or non-browser credential.
5. Check tenant membership, role, resource ownership, feature entitlement, and current resource state.
6. Validate request input, execute the application use case, persist atomically, and publish durable events where needed.

Platform-level routes use explicit platform permissions. They must not bypass tenant authorization merely by running without a tenant context. Background jobs must carry a server-validated tenant identifier or explicitly use a privileged platform operation. Global scopes are defense in depth, not the sole isolation mechanism; use database constraints and cross-tenant read/write tests as well.

## 5. Cross-module communication

- Use synchronous published contracts when a caller needs a result to complete its operation.
- Use domain events for independent reactions such as notifications, analytics projections, parent reports, and downstream entitlement updates.
- For payment settlement and other critical state transitions, persist the business update and an outbox/event record in the same database transaction. Queue consumers must be retry-safe and idempotent.
- Avoid direct cross-module database writes, unrestricted model access, circular service dependencies, and controller-to-controller calls.
- Keep external integrations behind provider interfaces (payment, SMS, video, object storage, notification channel); provider-specific credentials are configuration secrets and never API responses.

## 6. API, validation, and error handling

- Centralize route versioning at `/api/v1/`; mount module route files under the versioned API group.
- Use Form Requests or equivalent validators for every mutating endpoint.
- Use API Resources/DTOs to expose public UUIDs rather than internal database keys.
- Apply consistent pagination, timestamps, money representations, rate limiting, and error codes as defined in [API_SPECIFICATION.md](./API_SPECIFICATION.md).
- Validate provider webhooks against the current provider protocol, persist event identity, and make processing idempotent before changing payment, enrollment, or subscription state.
- Do not activate paid access based on browser redirects or frontend claims.
- Do not return stack traces, raw SQL, credential material, or unredacted provider payloads.

## 7. Persistence and migrations

MySQL is the planned relational database. Use migrations for schema changes, explicit foreign keys/indexes, transaction boundaries for related state changes, and query plans for performance decisions. Tenant-scoped rows carry tenant ownership; composite keys/foreign keys should prevent cross-tenant references where possible.

Migration order and schema details in [DATABASE_DESIGN.md](./DATABASE_DESIGN.md) and [DATABASE_ERD.md](./DATABASE_ERD.md) are conceptual. A complete schema requires the separate approval phase. Destructive migrations require a verified backup and explicit approval; favor backward-compatible expand/contract releases.

## 8. Jobs and external side effects

Queued work includes OTP delivery, notification dispatch, video processing, report generation, webhook follow-up, and scheduled reminders. Choose queue/cache drivers based on measured requirements; Redis is optional, not a prerequisite. Define retry/backoff, idempotency key, timeout, failure visibility, and operator recovery for each critical job. Do not send notifications or make external provider calls directly from controllers.

Use the Laravel scheduler for recurring work only after timezone, duplicate-run, and retry behavior are specified. Payment webhook acknowledgement must be based on durable processing state and the provider's documented response contract.

## 9. Configuration and secrets

- Keep environment-specific configuration outside source control; commit only non-secret examples.
- Validate required configuration at startup and report missing configuration explicitly.
- Use feature flags/entitlements for controlled rollout, while authorization remains enforced independently.
- Separate local, CI, staging, and production credentials and providers.
- Never log OTP codes, passkey challenge secrets, bearer/session tokens, payment credentials, or full sensitive payloads.

## 10. Verification strategy

Backend CI should include formatting/static checks selected for the approved framework, unit tests for domain rules, integration tests against the selected MySQL version, API/policy tests, migration checks, and cross-tenant isolation cases. Add provider contract tests with test credentials/sandbox fixtures; do not require live payment/SMS services in normal CI.

No backend scaffold, Composer package, migration, or application code has been created during this design work.

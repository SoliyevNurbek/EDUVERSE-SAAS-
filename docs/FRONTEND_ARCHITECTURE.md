# EDUVERSE — Frontend Architecture

> **Scope:** Phase 2 component boundaries for `eduverse-frontend/` in the `EDUVERSE-SAAS-` monorepo.
> **Status:** Architecture draft; a React/Vite scaffold exists, while API integration and product workflows remain unimplemented.

## 1. Goals and boundaries

The frontend is a responsive React single-page application (SPA) for public discovery and authenticated student, teacher, parent, center-admin, and platform-admin workflows. It consumes the backend's versioned REST API; it does not own business rules, tenant authorization, payment state, or identity verification.

The frontend and backend are separate application directories in one GitHub repository. The backend API contract is the source of truth; generated TypeScript types/client artifacts may be shared after the API contract is approved. Do not copy backend domain logic into the client.

## 2. Proposed technology

| Concern | Selection |
|---|---|
| UI | React + TypeScript |
| Build/dev server | Vite |
| Styling/components | Tailwind CSS + shadcn/ui |
| Client routing | React Router |
| Server state | TanStack Query |
| API | Typed REST client for `/api/v1/` |

The current scaffold resolves React 19.3.1, TypeScript 7.0.2, Vite 8.3.8, Tailwind CSS 4.3.5, React Router 8.5.3, and TanStack Query 5.108.4. Production compatibility and final API/authentication choices remain to be verified.

## 3. Feature boundaries

```text
src/
  app/                    # App bootstrap, providers, route tree, layouts
  features/
    public-site/           # Landing pages, public content
    marketplace/           # Catalog, search, course detail, reviews
    student/               # Enrollments, learning, assessments, certificates
    teacher-studio/        # Instructor profile, course authoring, learners
    parent-portal/         # Linked children, progress, attendance, timetable
    center-admin/          # Tenant users, courses, settings, reports
    platform-admin/        # Platform operations, plans, tenant oversight
    payments/              # Checkout status, history, manual payment proof
    analytics/             # Authorized tenant/platform reporting views
  shared/
    api/                   # HTTP transport, generated contract types, errors
    auth/                  # Session/passkey UI adapters and route helpers
    components/            # Design-system primitives
    hooks/
    i18n/
    lib/
    types/
  assets/
```

Each feature owns its pages, feature-specific components, hooks, and API queries. A feature may depend on `shared/` and its own internal modules; it must not import another feature's private implementation. Shared UI components remain business-neutral. Cross-feature operations are composed at route/layout level or through an explicit shared contract.

### Feature responsibility and trust boundary

| Feature | Primary responsibility | Required authority |
|---|---|---|
| Public site | Platform information and public entry points | Public API fields only |
| Marketplace | Search, catalog, course details, eligible reviews | Public publication state; authenticated actions remain backend-authorized |
| Student | Enrollments, learning, assessments, certificates | Server-verified student membership and course access |
| Teacher Studio | Instructor profile, authoring, learners | Server policy for instructor/course ownership |
| Parent Portal | Linked children, progress, attendance, timetable | Server-verified guardian link and per-child policy |
| Center Admin | Tenant settings, staff, courses, reports | Role in the server-resolved tenant |
| Platform Admin | Platform operations, tenant oversight, plans | Explicit platform-level permission |
| Payments | Checkout handoff, payment status, manual proof | Payer/finance policy; never treat browser return as settlement |
| Analytics | Tenant/platform reporting views | Server-side report permission and tenant scope |

### Frontend-to-backend component flow

```mermaid
flowchart LR
    Browser[Browser]
    Router[App shell and route layouts]
    Features[Public, marketplace, student, teacher, parent, admin, payments, analytics features]
    Shared[Shared UI, auth adapter, typed API client, query cache]
    API[Laravel REST API /api/v1]
    Context[Backend tenant resolution, authentication, policies]
    Domain[Backend modules and application services]
    DB[(MySQL)]
    Providers[Payment, SMS, Telegram, video, storage providers]

    Browser --> Router
    Router --> Features
    Features --> Shared
    Shared --> API
    API --> Context
    Context --> Domain
    Domain --> DB
    Domain <--> Providers
```

The diagram is a logical boundary diagram, not a deployment topology. The browser does not call payment/SMS/video providers with server credentials and does not decide tenant authority or payment state.

## 4. Routing and authorization

- Use route groups/layouts for public, authenticated, and role-specific experiences.
- Load feature route bundles lazily where it improves initial-load performance.
- Frontend route guards improve navigation and UX only. Every API request is independently authenticated and authorized by Laravel policies.
- Hide unauthorized actions in the UI, but never treat hidden controls or client role state as an access-control boundary.
- A `403` or tenant-context change invalidates relevant cached queries and returns the user to a safe route.

Proposed route groups (final paths depend on approved tenant URL rules):

```text
/                         public site
/marketplace/*            catalog and public course pages
/learn/*                  student learning
/teach/*                  teacher studio
/parent/*                 parent portal
/center/*                 tenant administration
/platform/*               platform administration
/checkout/*               payment UX
```

## 5. API client and tenant context

The shared API client:

- Uses one configured API base URL and `/api/v1/`.
- Sends credentials according to the approved Sanctum/session design and handles CSRF setup for stateful browser requests.
- Reads tenant context from the current host or an approved `/t/{slug}` route. It does **not** send a client-selected `tenant_id` or security-sensitive tenant header.
- Normalizes validation, authentication, authorization, rate-limit, and service errors into typed UI states.
- Uses TanStack Query for server state, with query keys that include the resolved host/path tenant context where appropriate.
- Clears user- and tenant-sensitive cached data on logout, account switch, or tenant switch.
- Does not persist bearer credentials in `localStorage` or `sessionStorage`.

The backend remains authoritative for tenant resolution from a validated host/path and for whether the authenticated user belongs to that tenant. Custom-domain hosts must be mapped and verified server-side.

## 6. Authentication considerations

Passkey ceremony UI uses browser WebAuthn APIs and sends challenge responses to the backend for verification. The browser never receives or stores private credential material outside the platform authenticator.

The app must support OTP/recovery fallback, device/session revocation UI, loading/expired-challenge states, and clear recovery errors. Do not collect biometric templates, face images, or fingerprints.

**Open design constraint:** WebAuthn relying-party IDs are origin/domain-bound. A passkey registered on `eduverse.uz` is not automatically usable on an unrelated tenant custom domain. The authentication origin strategy and cookie/session behavior across custom domains must be decided before implementing sign-in.

## 7. Responsive design, accessibility, and localization

- Support narrow mobile screens, tablets, and desktop layouts; prioritize lesson viewing, attendance, and parent alert flows on mobile.
- Use semantic HTML, keyboard-operable controls, visible focus, accessible labels, and sufficient contrast.
- Provide loading, empty, retry, offline/network failure, and permission-denied states; avoid success-shaped fallbacks.
- Keep user-facing text localizable from the beginning. Launch languages, translation ownership, and directionality requirements are open decisions; do not hard-code a language set yet.

## 8. Error and payment UX

The payment UI displays backend-confirmed states (`pending`, `completed`, `failed`, `cancelled`, or `refunded`) and may show a provider redirect return as informational only. A redirect/query parameter from Click, Payme, or the browser never grants course access. Access is reflected only after the backend has processed a verified provider notification.

Never expose provider secrets, webhook credentials, internal exception details, or raw payment payloads in the browser. Manual payment proof uploads use the backend file authorization flow and show pending review until an authorized administrator confirms them.

## 9. Testing and delivery

| Layer | Initial approach |
|---|---|
| Type checks/build | TypeScript compiler and Vite production build |
| Unit/component | Vitest + React Testing Library, selected after scaffold approval |
| API contract | Type/client generation or schema checks against the approved OpenAPI artifact |
| E2E | Playwright for critical cross-role journeys when the app is running |
| Accessibility | Keyboard and automated checks on key pages |

Critical journeys include OTP/passkey sign-in, course discovery/enrollment, lesson access, teacher publishing, parent-child linking, and payment status updates. Client tests supplement but do not replace backend authorization and cross-tenant tests.

## 10. Repository and contract governance

1. Keep `eduverse-frontend/` and `eduverse-backend/` as separate application boundaries within the existing monorepo; do not create or overwrite another GitHub repository.
2. Version the API contract independently from frontend releases.
3. Generate or validate TypeScript API types from the approved OpenAPI description.
4. Treat breaking contract changes as an API versioning decision; do not silently change a published v1 response.
5. Add frontend package versions and CI only after this architecture and API contract are approved and the repository is ready.

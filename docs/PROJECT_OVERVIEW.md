# EDUVERSE SaaS — Project Overview

> **Status:** Phase 0 complete; Phase 1 requirements approved 2026-11-25; Phase 2 architecture draft ready for review
> **Date:** 2026-11-25
> **Author:** Principal Architecture Team

---

## 1. Vision

EDUVERSE is a **commercial-grade, multi-tenant Education Marketplace SaaS** that connects education centers, independent teachers, students, and parents on a single scalable platform.

It supports both online and offline education delivery, course sales, subscriptions, structured learning paths, parental monitoring, and secure access-controlled video content.

---

## 2. Business Model

| Dimension | Detail |
|---|---|
| **Model** | Multi-tenant SaaS + Marketplace |
| **Tenants** | Education centers, independent teachers |
| **End Users** | Students, parents |
| **Revenue Streams** | Tenant subscriptions, course sales commissions, teacher payouts |
| **Delivery** | Online (video, assignments) + Offline (attendance, scheduling) |

---

## 3. High-Level Feature Map

```
EDUVERSE Platform
├── 🏢 Tenant Management
│   ├── Multi-domain routing (main / subdomain / path / custom)
│   ├── Tenant branding & configuration
│   └── Tenant subscription & feature entitlements
│
├── 👤 Identity & Access
│   ├── Phone + OTP registration
│   ├── WebAuthn / Passkeys (Face ID, Windows Hello, Android Biometric)
│   ├── Multi-tenant role system
│   └── Session & device management
│
├── 🎓 Marketplace & Courses
│   ├── Subject taxonomy & categories
│   ├── Course creation & publishing
│   ├── Enrollment & access control
│   ├── Ratings, reviews & certificates
│   └── Search & discovery
│
├── 🎥 Video Platform
│   ├── YouTube embed (unlisted/public)
│   ├── Private upload → HLS encoding → CDN delivery
│   ├── Signed playback tokens (time-limited)
│   └── Progress tracking & access logs
│
├── 📝 Assessment Engine
│   ├── Quizzes, tests, homework
│   ├── Grading & results
│   └── Progress reports
│
├── 👨‍👩‍👧 Parent Portal
│   ├── Multi-child dashboard
│   ├── Progress, attendance, results
│   └── Telegram bot integration
│
├── 💳 Payments
│   ├── Click & Payme gateways
│   ├── Manual bank/card confirmation
│   ├── Marketplace commissions
│   ├── Teacher payouts & ledger
│   └── Refunds & transaction records
│
├── 📊 Analytics & Audit
│   ├── Tenant-level analytics
│   ├── Platform-wide admin reporting
│   └── Full audit trail
│
└── ⚙️ System
    ├── Notification engine (Email, SMS, Telegram)
    ├── File management with CDN
    └── Feature flags & configuration
```

---

## 4. Repository Structure

Two independent application repositories are planned. The currently configured repository is only a planning workspace; it has no commits or application code.

| Repository | URL | Purpose |
|---|---|---|
| Current planning workspace | `github.com/SoliyevNurbek/EDUVERSE-SAAS-` (configured remote) | Documentation-only planning repository; application code is not yet created |
| `eduverse-backend` | To be created/confirmed after approval | Laravel Modular Monolith API |
| `eduverse-frontend` | To be created after approval | React + TypeScript SPA |

---

## 5. Technology Summary

| Layer | Technology | Version |
|---|---|---|
| Backend | Laravel | Version not selected; choose a supported release and validate dependencies before scaffolding |
| Language | PHP | 8.3.30 / 8.4.19 binaries available; CLI works by absolute path, not current PATH |
| Database | MySQL | 8.0.45 / 8.4.8 clients available; server is not running and target version is undecided |
| Frontend | React + TypeScript + Vite | Proposed; no package manifest or lockfile exists |
| UI | Tailwind CSS + shadcn/ui | Proposed; package versions unverified |
| Data fetching | TanStack Query | Proposed; package version unverified |
| Routing | React Router | Proposed; package version unverified |
| Auth | Laravel Sanctum + WebAuthn | Proposed; session and custom-domain origin decisions remain open |
| Queue | Laravel Queue | Database driver is a possible initial default; confirm after runtime design |
| Web server | Nginx 1.29.5 binary available locally | Not running; production version not selected |
| CDN | Provider-abstracted object storage/CDN | Provider not selected |

---

## 6. Development Phases

| Phase | Title | Status |
|---|---|---|
| 0 | Read-only environment audit | ✅ Findings documented; Composer/framework compatibility remains unverified |
| 1 | Requirements analysis and open business decisions | ✅ Findings approved 2026-11-25; individual open business decisions remain |
| 2 | Component architecture and module boundaries | 📝 Component, backend, frontend, and module-boundary draft prepared; awaiting Phase 2 review |
| 3 | Complete database ERD and migration-ready schema | 🔲 Pending approval and unresolved data/business decisions |
| 4 | Security and authentication design | 📝 Preliminary draft; custom-domain/passkey/session decisions pending |
| 5 | API contracts and OpenAPI | 📝 Initial endpoint catalog drafted; final OpenAPI pending |
| 6 | Approved implementation roadmap | 📝 Provisional roadmap; no production implementation started |

---

## 7. Governance Rules

- No production coding begins until the architecture and relevant open decisions are approved.
- No destructive database changes without verified backup + explicit approval.
- No files removed without approval.
- Never overwrite existing projects.
- Architecture Decision Records (ADRs) document every significant design choice.
- All changes tracked via Git with descriptive commit messages.

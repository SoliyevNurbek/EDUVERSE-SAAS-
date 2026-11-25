# EDUVERSE SaaS — Project Overview

> **Status:** Phase 0/1 complete; Phase 2 architecture approved to proceed; Phase 3 schema and ERD prepared for review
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

Per the user's latest direction, the existing `EDUVERSE-SAAS-` repository is the single monorepo. Documentation and application scaffolds live together, while frontend/backend runtime and API boundaries remain separate.

| Directory | Purpose |
|---|---|---|
| `docs/` | Architecture, schema, security, and API design |
| `eduverse-backend/` | Laravel Modular Monolith API scaffold |
| `eduverse-frontend/` | React + TypeScript SPA scaffold |

---

## 5. Technology Summary

| Layer | Technology | Version |
|---|---|---|
| Backend | Laravel | 13.44.1 resolved in `eduverse-backend/composer.lock`; production compatibility remains unverified |
| Language | PHP | 8.3.30 used for the scaffold; PHP is not on the current PATH |
| Database | MySQL | 8.0.45 / 8.4.8 clients available; server is not running and target version is undecided |
| Frontend | React + TypeScript + Vite | 19.3.1 / 7.0.2 / 8.3.8 resolved in `eduverse-frontend/package-lock.json` |
| UI | Tailwind CSS + shadcn/ui | Tailwind 4.3.5; initial shadcn/ui component scaffold |
| Data fetching | TanStack Query | 5.108.4 |
| Routing | React Router | 8.5.3 |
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
| 2 | Component architecture and module boundaries | ✅ Approved to proceed by user instruction |
| 3 | Complete database ERD and schema | 📝 Complete proposed table catalog and logical ERD prepared; schema approval and listed business decisions remain open |
| 4 | Security and authentication design | 📝 Threat model and security baseline drafted; session, consent, and retention decisions pending |
| 5 | API contracts and OpenAPI | 📝 Endpoint catalog and structurally validated OpenAPI draft prepared; provider contracts and final approval pending |
| 6 | Approved implementation roadmap | 📝 Provisional roadmap; only application scaffolds exist |

---

## 7. Governance Rules

- No production coding or migrations begin until the architecture, schema, security design, API contract, and relevant open decisions are approved.
- No destructive database changes without verified backup + explicit approval.
- No files removed without approval.
- Never overwrite existing projects.
- Architecture Decision Records (ADRs) document every significant design choice.
- All changes tracked via Git with descriptive commit messages.

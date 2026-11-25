# EDUVERSE — Scalability Plan

> **Scope:** Scaling principles and validation plan | **Status:** Draft; capacity figures must come from benchmarks

---

## 1. Capacity and service objectives

No trustworthy throughput or tenant-capacity estimate is available before implementation, representative workload definitions, and load tests. Do not treat example server sizes or CDN delivery as an availability/capacity guarantee. Define expected active tenants, peak concurrent learners, video egress, storage growth, API latency, and recovery objectives with the product owner, then benchmark a production-like environment before setting capacity targets.

---

## 2. Scaling Steps (in order)

### Step 1: Vertical Scaling (immediate, no code change)
- Increase server RAM/CPU
- Tune MySQL `innodb_buffer_pool_size` (target 70% of RAM)
- Tune PHP-FPM worker count
- Add Nginx keepalive tuning
- Tune OPcache settings

### Step 2: Add shared cache only when measured
- Evaluate a shared cache (such as Redis) for cache/session/queue needs when measured workload requires it
- Cache tenant branding (1hr TTL)
- Cache permission/role lookups (5min TTL)
- Cache plan entitlements (1hr TTL)
- Cache course catalog (5min TTL)

### Step 3: Database read scaling
- Add MySQL read replica
- Route `SELECT` queries to replica
- Laravel DB::connection('read') / connection('write')
- Requires read-after-write analysis, replica-lag handling, monitoring, and application/query validation; do not assume zero code or behavior changes

### Step 4: Horizontal Web Server Scaling
- Add second application server
- Shared NFS or S3 for uploaded files (`storage/`)
- Centralized Redis for sessions + cache
- Load balancer (Nginx upstream / HAProxy)
- Session affinity depends on the approved browser authentication/session store; do not assume all sessions are stateless

### Step 5: Extract High-Load Modules
Only if specifically needed:
- **Video Processing** → dedicated worker server or cloud encoder (Cloudflare Stream, AWS Elastic Transcoder)
- **Analytics** → read-only replica + separate analytics query service
- **Notifications** → dedicated worker with higher throughput

### Step 6: CDN for All Static Assets
- Frontend SPA hosted on Cloudflare Pages or similar
- API calls go to backend
- Zero-load static serving

---

## 3. Database Scaling Strategy

### Indexing (always first)
All planned indexes are in the initial migration. Explain analysis before adding new queries.

### Partitioning (future, only after feasibility review)
Partitioning is not a default optimization. MySQL partitioning can constrain foreign-key design and migration/retention operations. Evaluate it only against measured table size and query plans, and verify database-version constraints before proposing a migration.

### Archival
- Retention and archival windows → set only after legal/privacy review and verified restore procedures
- Never purge audit, payment, or ledger evidence with a generic soft-delete cleanup job

---

## 4. Queue Scaling

| Phase | Queue Setup |
|---|---|
| Development | Database driver, 1 worker |
| Early production | Redis driver, 4-6 workers via Supervisor |
| Growth | Redis driver, Supervisor on 2+ servers |
| Scale | Laravel Horizon for Redis queue monitoring and auto-scaling |

---

## 5. Multi-Region Considerations (future v3+)

Not in scope for v1. For future reference:
- Database: MySQL Group Replication or PlanetScale
- Files: S3-compatible storage with multi-region
- CDN: Cloudflare (global)
- Application: separate region clusters, no cross-region DB writes
- Tenant-to-region assignment needed

---

## 6. Performance Monitoring Targets

| Metric | Target | Alert Threshold |
|---|---|---|
| API p50 response time | < 100ms | — |
| API p95 response time | < 500ms | > 1s |
| API p99 response time | < 1s | > 2s |
| Database query time (p95) | < 50ms | > 200ms |
| Queue job processing time | < 30s | > 120s |
| Queue depth (pending jobs) | < 100 | > 500 |
| Error rate | < 0.1% | > 1% |

# EDUVERSE — Tenant Architecture

> **Scope:** Shared-database tenancy proposal | **Status:** Architecture baseline approved to proceed; detailed schema and implementation remain gated

---

## 1. Tenancy Model: Shared Database with tenant_id Isolation

EDUVERSE uses a **single shared MySQL database** with `tenant_id` column isolation — not separate databases per tenant.

| Approach | Pros | Cons | Decision |
|---|---|---|---|
| Separate DB per tenant | Strong isolation, easy backup | Ops complexity, N DB connections | ❌ Not chosen |
| Separate schema per tenant | Medium isolation | Still complex | ❌ Not chosen |
| Shared DB + tenant_id | Simple ops, single connection pool | Requires strict scoping | ✅ **Chosen** |

---

## 2. Tenant Resolution

Tenant identity is resolved **server-side** from an allowlisted HTTP host/domain or an approved path route.

```
Validated Host/path → TenantResolutionMiddleware → TenantContextService → Tenant Model
```

Resolution order:
1. Normalize and validate the host using configured trusted-proxy/host rules.
2. Resolve a verified exact host mapping in `tenant_domains`; for path mode, resolve the allowlisted host and normalized path slug through `tenant_path_routes`.
3. Reject unknown, unverified, ambiguous, or suspended tenant contexts as defined by policy.
4. Set immutable request-scoped tenant context for the request.
5. Apply tenant-aware authorization and query constraints; use database constraints as a second boundary.

> [!CAUTION]
> A `tenant_id` or tenant-selection header submitted by the client is never an authority source. The application must validate the host/path mapping. If a reverse proxy supplies internal metadata, it must strip any inbound copy, set its own value, and be the only trusted proxy; direct application access must not bypass that boundary.

---

## 3. Domain Routing Matrix

| URL Pattern | Type | Example |
|---|---|---|
| `eduverse.uz` | Main platform | Public marketplace |
| `brightacademy.eduverse.uz` | Subdomain | Tenant's own branded portal |
| `eduverse.uz/t/brightacademy` | Path-based | Same as above, path-routed |
| `brightacademy.uz` | Custom domain | Tenant owns their domain, points to our servers |

### Reverse-proxy and custom-domain strategy

Nginx terminates TLS and forwards the original host only through a configured trusted-proxy boundary. Laravel resolves that host against the verified domain registry. Do not select tenant authority from an arbitrary `X-Tenant-Slug` or `X-Tenant-Key` request header.

Custom-domain onboarding must prove domain ownership before activation. Do not generate or reload Nginx configuration from untrusted tenant input. Certificate issuance, renewal, domain removal, and DNS changes require a controlled provider/automation design and an audited operational workflow.

---

## 4. Eloquent Global Scope (Tenant Isolation)

```php
// Applied automatically to all tenant-aware models
class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContextService::class)->getTenantId();

        if ($tenantId === null) {
            throw new MissingTenantContextException();
        }
        $builder->where($model->getTable() . '.tenant_id', $tenantId);
    }
}

// Base model for all tenant-scoped models
abstract class TenantModel extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope());

        static::creating(function (self $model) {
            $tenantId = app(TenantContextService::class)->requireTenantId();
            if (isset($model->tenant_id) && (int) $model->tenant_id !== $tenantId) {
                throw new TenantMismatchException();
            }
            $model->tenant_id = $tenantId;
        });
    }
}
```

---

## 5. Cross-Tenant Isolation Tests (Automated)

These tests run on every CI push:

```php
// Example isolation test
public function test_student_cannot_access_other_tenant_course(): void
{
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $courseA = Course::factory()->for($tenantA)->create();

    $this->actingAsStudentOf($tenantB)
         ->getJson("/api/v1/courses/{$courseA->uuid}")
         ->assertStatus(404); // Not 403, to avoid leaking existence
}

public function test_payment_query_scoped_to_tenant(): void
{
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $paymentA = Payment::factory()->for($tenantA)->create();

    // Set context to tenant B
    app(TenantContextService::class)->setTenant($tenantB);

    // Tenant scope must constrain the database query itself.
    $this->assertFalse(Payment::query()->whereKey($paymentA->id)->exists());
}
```

---

## 6. Users Across Multiple Tenants

A `User` record is **shared globally** (no `tenant_id` on `users` table). The `user_tenant_roles` table establishes membership and role in each tenant.

```
User "Nurbek" (users.id = 42)
  ├── user_tenant_roles: { user_id: 42, tenant_id: 1, role_id: instructor }   → Bright Academy
  ├── user_tenant_roles: { user_id: 42, tenant_id: 2, role_id: student }      → Star School
  └── user_tenant_roles: { user_id: 42, tenant_id: 5, role_id: tenant_admin } → Own center
```

When a request comes in, the user's effective role is determined by the **resolved tenant** + their `user_tenant_roles` entry for that tenant.

---

## 7. Tenant Verification Flow

```
1. Admin registers new education center
   POST /api/v1/platform/tenants { name, type: 'center', owner_phone }
   - Tenant created { status: 'pending' }

2. Platform admin reviews (manual or automated)
   POST /api/v1/platform/tenants/{id}/approve
   - Tenant status → 'active'
   - Owner notified

3. Tenant admin logs in, completes onboarding:
   - Branding (logo, colors)
   - Domain setup
   - Subscription selection
   - Instructor invitations
```

---

## 8. Tenant Feature Entitlements

The plan names and limits below are illustrative examples only. Pricing, quotas, free-tier availability, and enforcement/grace behavior are open business decisions.

Plan limits enforced at API layer via `PlanLimitService`:

| Feature Key | Free | Basic | Professional | Enterprise |
|---|---|---|---|---|
| `max_courses` | 3 | 20 | 100 | Unlimited |
| `max_students` | 50 | 500 | 5000 | Unlimited |
| `max_instructors` | 1 | 5 | 20 | Unlimited |
| `custom_domain` | ❌ | ❌ | ✅ | ✅ |
| `video_private` | ❌ | ✅ | ✅ | ✅ |
| `parent_portal` | ❌ | ✅ | ✅ | ✅ |
| `telegram_bot` | ❌ | ❌ | ✅ | ✅ |
| `analytics` | Basic | Standard | Advanced | Full |
| `api_access` | ❌ | ❌ | ❌ | ✅ |

Checks are performed in service layer, never in controllers directly:
```php
$this->entitlementService->require('video_private', $tenant);
// Throws FeatureNotAvailableException if not entitled
```

---

## 9. Tenant Branding

Each tenant can customize:
- Logo
- Favicon
- Primary + secondary colors
- Custom subdomain

Branding uses allowlisted logo/favicon assets and color values only; arbitrary CSS is not accepted. Cache implementation and TTL are deployment choices and must be invalidated on update.

---

## 10. Independent Teachers

An "independent teacher" is a special tenant type (`type = 'independent'`). They:
- Get their own tenant context (a personal "mini-tenant")
- Can create and sell courses directly
- Have no subordinate instructors
- Use the same platform subscription model at a lower plan tier
- Can optionally join a center's tenant as an `instructor` role in addition

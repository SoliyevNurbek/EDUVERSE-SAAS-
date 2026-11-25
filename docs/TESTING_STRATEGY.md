# EDUVERSE — Testing Strategy

> **Scope:** Initial testing strategy | **Status:** Draft only; no application or CI workflow exists yet

---

## Testing Pyramid

```
         /\
        /  \  E2E Tests (few, critical paths)
       /────\
      /      \  Integration Tests (API endpoint coverage)
     /────────\
    /          \  Unit Tests (services, calculators, validators)
   /────────────\
```

---

## 1. Unit Tests (PHPUnit)

**Goal:** Test individual classes in isolation with mocked external providers. Final framework and test runner depend on the approved Laravel/package versions.

| Module | Key Tests |
|---|---|
| OtpService | Hash generation, TTL check, attempt counting, rate limit |
| CommissionService | Commission calculation for various rates |
| PlaybackTokenService | Token generation, expiry, replay detection |
| PlanLimitService | Limit enforcement for each plan tier |
| DomainResolutionService | Subdomain, path, custom domain resolution |
| GradingService | Multiple choice auto-grade accuracy |
| CertificateService | Completion criteria, PDF generation |

---

## 2. Integration Tests (PHPUnit + Laravel RefreshDatabase)

**Goal:** Test full API request → database → response flow against the same supported MySQL release line selected for CI/production.

### Authentication
```php
// OTP flow
test_user_can_register_with_phone_and_otp()
test_otp_expires_after_10_minutes()
test_otp_locked_after_3_failed_attempts()
test_passkey_registration_stores_credential()
test_passkey_authentication_issues_sanctum_token()
test_revoked_device_cannot_authenticate()
test_account_recovery_via_otp()
```

### Tenant Isolation (MANDATORY — run on every CI push)
```php
test_student_cannot_access_other_tenant_course()
test_payment_query_scoped_to_resolved_tenant()
test_enrollment_not_visible_across_tenants()
test_client_supplied_tenant_id_is_ignored()
test_instructor_cannot_edit_other_tenant_course()
test_parent_cannot_see_children_in_other_tenant()
test_assessment_results_scoped_to_tenant()
test_analytics_data_scoped_to_tenant()
test_admin_cannot_query_other_tenant_users()
test_financial_ledger_scoped_to_tenant()
```

### Payments
```php
test_click_prepare_webhook_validates_signature()
test_click_complete_webhook_activates_enrollment()
test_duplicate_webhook_is_idempotent()
test_payment_cannot_be_activated_from_frontend_signal()
test_payme_check_perform_validates_amount()
test_payme_perform_transaction_completes_payment()
test_manual_payment_requires_admin_confirmation()
test_refund_revokes_enrollment()
test_commission_calculated_on_payment_complete()
```

### Video
```php
test_playback_token_requires_active_enrollment()
test_expired_token_is_rejected()
test_used_token_cannot_be_replayed()
test_non_enrolled_user_cannot_get_token()
test_youtube_asset_stores_video_id()
test_private_video_status_transitions()
```

### Course Access
```php
test_free_preview_lessons_accessible_without_enrollment()
test_paid_lessons_require_enrollment()
test_enrollment_activated_only_after_verified_payment()
test_expired_enrollment_blocks_access()
```

---

## 3. Security Tests

```php
// SQL Injection
test_course_search_is_injection_safe()
test_user_id_parameter_cannot_be_injected()

// Authorization
test_student_cannot_delete_course()
test_instructor_cannot_access_other_instructor_earnings()
test_parent_cannot_modify_child_enrollment()
test_non_admin_cannot_confirm_manual_payment()
test_platform_admin_endpoint_requires_platform_role()

// Rate Limiting
test_otp_rate_limit_blocks_after_threshold()
test_api_rate_limit_returns_429()

// WebAuthn
test_webauthn_challenge_is_fresh_and_single_use()
test_webauthn_origin_and_rp_id_are_verified()
```

---

## 4. Test Database Strategy

- Separate `eduverse_test` database
- `RefreshDatabase` trait: wraps each test in a transaction, rolled back after
- Factories for all major models
- Seeders for reference data (roles, permissions, default plans)

```php
// Example factory
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'instructor_id' => Instructor::factory(),
            'title' => fake()->sentence(),
            'slug' => fake()->slug(),
            'status' => 'published',
            'price' => fake()->randomElement([0, 50000, 100000, 200000]),
        ];
    }

    public function free(): static
    {
        return $this->state(['price' => 0, 'is_free' => true]);
    }

    public function forTenant(Tenant $tenant): static
    {
        return $this->state(['tenant_id' => $tenant->id]);
    }
}
```

---

## 5. CI Pipeline (Illustrative)

The workflow below is a design sketch, not a runnable project configuration. Pin actions/images and PHP/MySQL versions only after selecting the supported Laravel release, repairing Composer, and creating the repositories. Add Redis only if the approved implementation actually requires it.

```yaml
# .github/workflows/test.yml
name: Tests

on: [push, pull_request]

jobs:
  test:
    runs-on: ubuntu-latest

    services:
      mysql:
        image: mysql:${{ vars.MYSQL_IMAGE_TAG }}
        env:
          MYSQL_DATABASE: eduverse_test
          MYSQL_ROOT_PASSWORD: secret
        options: --health-cmd="mysqladmin ping"

    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '${{ vars.PHP_VERSION }}'
          extensions: pdo_mysql, sodium, gd, intl, zip

      - run: composer install --no-interaction --prefer-dist
      - run: cp .env.ci .env && php artisan key:generate
      - run: php artisan migrate --force

      # Run tests with isolation tests first (fastest failure)
      - run: php artisan test --group=isolation
      - run: php artisan test --group=security
      - run: php artisan test
```

---

## 6. Test Coverage Targets

| Category | Target Coverage |
|---|---|
| Services (business logic) | 90% |
| Controllers (API) | 80% |
| Models | 70% |
| Middleware | 95% |
| Payment flows | 95% |
| Tenant isolation | 100% |
| Auth flows | 95% |

---

## 7. Frontend Testing

| Tool | Purpose |
|---|---|
| Vitest | Unit tests for hooks, utilities, state logic |
| React Testing Library | Component tests |
| Playwright (future) | E2E tests for critical paths (login, enroll, pay) |

Critical paths to test E2E:
1. Phone registration → OTP → Passkey setup
2. Student browses marketplace → enrolls in course → watches lesson
3. Parent links child → views progress report
4. Instructor creates course → publishes → student sees it

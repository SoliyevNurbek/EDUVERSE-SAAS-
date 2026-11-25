# EDUVERSE — Payment Architecture

> **Scope:** Initial payment/billing architecture | **Status:** Draft for review; provider and financial rules are not approved

---

## 1. Two Separate Payment Flows

| Flow | Purpose | Models |
|---|---|---|
| **A. Marketplace Payments** | Students pay for courses | `payment_intents`, `payments`, `instructor_earnings`, `financial_ledger` |
| **B. SaaS Billing** | Tenants pay platform subscription | `tenant_subscriptions`, `subscription_renewals`, `payments` |

Both flows share the same payment provider infrastructure but have separate business logic.

---

## 2. Provider Interface

```php
interface PaymentProviderInterface
{
    public function createIntent(PaymentIntentDTO $dto): PaymentIntentResult;
    public function verifyWebhook(Request $request): bool;
    public function parseWebhookEvent(Request $request): PaymentWebhookEvent;
    public function refund(Payment $payment, Money $amount): RefundResult;
    public function getStatus(string $providerTransactionId): string;
}
```

Implementations:
- `ClickPaymentProvider`
- `PaymePaymentProvider`
- `ManualPaymentProvider`

---

## 3. Click Integration

```
Flow:
1. Backend creates PaymentIntent { provider: 'click', amount, currency }
2. Frontend redirects to Click payment page with generated click_trans_id
3. Click processes payment
4. Click calls our webhook: POST /api/v1/payments/click/webhook
   - Two-step: PREPARE → COMPLETE
   Step 1 (PREPARE):
     - Verify the current Click-specified signature and request fields against the official merchant integration specification
     - Check merchant_trans_id exists and amount matches
     - Return { error: 0, click_trans_id, merchant_trans_id, merchant_prepare_id }
   Step 2 (COMPLETE):
     - Verify second sign_string
     - If error == 0: mark payment completed
     - Fire PaymentCompleted event
     - Return { error: 0, click_trans_id, merchant_trans_id, merchant_confirm_id }

Security:
  - Validate PREPARE before COMPLETE; confirm field ordering, digest construction, response codes, and retry semantics from the applicable Click contract before implementation
  - Store raw webhook payload in payment_webhook_logs
  - Idempotency: skip if already processed
  - Validate amount matches PaymentIntent exactly
```

---

## 4. Payme Integration

```
Flow:
1. Backend creates PaymentIntent { provider: 'payme', amount }
2. Frontend redirects to Payme checkout
3. Payme calls our JSON-RPC webhook: POST /api/v1/payments/payme/webhook
   Methods handled:
   - CheckPerformTransaction: validate order exists and amount is correct
   - CreateTransaction: create/return transaction record
   - PerformTransaction: mark as completed, activate access
   - CancelTransaction: handle cancellation/refund
   - CheckTransaction: return transaction status
   - GetStatement: return transactions in date range

Security:
  - Verify the exact Payme merchant authentication mechanism configured for the account
  - Convert and validate the provider amount using the unit/precision specified by the active Payme contract
  - Return proper JSON-RPC error codes
```

---

## 5. Manual Payment Flow

```
Flow:
1. Student initiates manual payment
   POST /api/v1/payments/manual/initiate
   - Returns bank account details + reference code
2. Student makes bank transfer / card payment offline
3. Student uploads proof: POST /api/v1/payments/manual/upload-proof
   - Uploads receipt image → file_assets
4. Admin reviews: GET /api/v1/admin/payments/manual/pending
5. Admin confirms: POST /api/v1/admin/payments/manual/{id}/confirm
   - Only authorized admin can confirm
   - PaymentCompleted event fired
   - Course access activated
   OR
   Admin rejects: POST /api/v1/admin/payments/manual/{id}/reject
   - Reason stored
   - Student notified
```

---

## 6. Payment Ledger & Commission

```
When a course payment is completed:

1. Payment record finalized { status: 'completed' }
2. CommissionService calculates split:
   - Look up CommissionRule for tenant (or use platform default)
   - platform_share = amount * platform_rate
   - instructor_share = amount * instructor_rate
3. InstructorEarning record created { gross: amount, commission: platform_share, net: instructor_share }
4. Immutable financial ledger entries are appended:
   - balanced entries representing funds received, instructor payable, and platform commission
5. Payout is NOT instant — batched for manual or scheduled processing
```

---

## 7. Refund Flow

```
1. POST /api/v1/payments/{id}/refund
   - Authorized: platform_admin, tenant_admin
   - Request includes: amount (partial or full), reason
2. RefundService:
   - Validates payment is in refundable window
   - Checks if provider supports programmatic refund
   - For Click/Payme: calls provider refund API
   - For manual: flags for admin action
3. Refund record created
4. If full refund: course enrollment revoked
5. InstructorEarning reversed (or marked for clawback)
6. Original ledger entries remain unchanged; append compensating/reversal entries with a link to the refund
7. Notifications sent to student + instructor
```

---

## 8. Idempotency

Every retryable payment operation uses an `idempotency_key`:

```
Key format: {provider}:{provider_transaction_id}
OR for manual: {user_id}:{intent_uuid}

Provider delivery is generally at-least-once. The objective is one business effect through transactional idempotency, not a claim that the network delivers exactly once. Before processing any webhook:
  1. Persist the verified provider event under a provider-scoped unique event/transaction key
  2. In one database transaction, validate the legal state transition and update the payment plus ledger/outbox records
  3. On a duplicate, return the provider-required acknowledgement without repeating the business effect
  4. Retry failures safely; do not mark an event complete before its durable business effect is committed
```

---

## 9. Subscription Billing

```
Tenant Subscription Lifecycle:

1. Tenant selects plan → POST /api/v1/tenant/subscribe { plan_id }
2. PaymentIntent created for subscription amount
3. Payment completed via standard flow
4. SubscriptionCreated event:
   - TenantSubscription { status: active, expires_at: now+30days }
   - Feature entitlements activated
5. Cron job: 3 days before expiry → NotifyExpiringSubscription
6. Cron job: on expiry date → attempt auto-renewal
   - If payment succeeds: SubscriptionRenewed, expires_at extended
   - If payment fails: 3-day grace period, then SubscriptionExpired
7. On expiry: tenant features downgraded to free tier limits
```

---

## 10. Security Checklist

| Check | Implementation |
|---|---|
| Never trust frontend "paid" signal | Access activated only after verified webhook |
| Webhook signature validation | Required before any state change |
| Amount validation | Server checks amount == PaymentIntent.amount |
| Idempotency | Duplicate webhooks cannot repeat the business effect; DB uniqueness and transactions enforce this |
| SQL injection | Eloquent ORM only |
| Sensitive data | Card numbers never stored (handled by provider) |
| Audit trail | Every payment state change logged in audit_logs |
| Refund authorization | Policy-gated, not user-accessible |

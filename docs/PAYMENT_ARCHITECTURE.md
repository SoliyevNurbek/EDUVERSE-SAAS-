# EDUVERSE — Payment Architecture

> **Scope:** Payment, billing, and finance architecture | **Status:** Phase 4/5 security and contract draft; provider and financial rules remain unapproved

---

## 1. Two Separate Payment Flows

| Flow | Purpose | Models |
|---|---|---|
| **A. Marketplace Payments** | Students pay for courses | `payment_intents`, `payments`, `instructor_earnings`, `ledger_transactions`, `ledger_entries` |
| **B. SaaS Billing** | Tenants pay platform subscription | `tenant_subscriptions`, `subscription_renewals`, `payments` |

Both flows share the same payment provider infrastructure but have separate business logic.

---

## 2. Provider Interface

```php
interface PaymentProviderInterface
{
    public function createPaymentAttempt(PaymentIntentDTO $dto): PaymentAttemptResult;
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
1. Backend creates a server-priced PaymentIntent and a Click Payment attempt; amount/currency are not accepted from the client
2. Frontend redirects to Click payment page with generated click_trans_id
3. Click processes payment
4. Click calls our webhook: POST /api/v1/webhooks/click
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
  - Store the provider event ID, payload digest, and only an approved sanitized payload in payment_webhook_logs; never retain unrestricted raw payloads or secrets
  - Idempotency: skip if already processed
  - Validate amount matches PaymentIntent exactly
```

---

## 4. Payme Integration

```
Flow:
1. Backend creates a server-priced PaymentIntent and a Payme Payment attempt; amount/currency are not accepted from the client
2. Frontend redirects to Payme checkout
3. Payme calls our JSON-RPC webhook: POST /api/v1/webhooks/payme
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
   POST /api/v1/payment-intents
   - Returns bank account details + reference code
2. Student makes bank transfer / card payment offline
3. Student uploads proof: POST /api/v1/manual-payment-proofs
   - Uploads receipt image → file_assets
4. Authorized finance reviewer lists pending proofs through the finance-scoped API
5. Authorized finance reviewer confirms: POST /api/v1/platform/manual-payment-proofs/{id}/confirm
   - Only authorized admin can confirm
   - PaymentCompleted event fired
   - Course access activated
   OR
   Reviewer rejects: POST /api/v1/platform/manual-payment-proofs/{id}/reject
   - Reason stored
   - Student notified
```

---

## 6. Payment Ledger & Commission

```
When a course payment is completed:

1. Payment record finalized { status: 'completed' }
2. CommissionService calculates split using the effective basis-point rule:
   - Look up CommissionRule for tenant (or use platform default)
   - platform_share = amount_minor * platform_rate_basis_points / 10000 (with approved rounding)
   - instructor_share = gross_minor - platform_share, less any separately approved fees/taxes
3. InstructorEarning record created { gross: amount, commission: platform_share, net: instructor_share }
4. Immutable `ledger_transactions` and `ledger_entries` are appended:
   - balanced entries representing funds received, instructor payable, and platform commission
5. Payout is NOT instant — batched for manual or scheduled processing
```

---

## 7. Refund Flow

```
1. POST /api/v1/payments/{id}/refunds
   - Authorized: finance permission under the approved platform/tenant ownership policy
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
Tenant Subscription Lifecycle (illustrative; grace periods, renewal timing, and default-plan behavior are not approved):

1. Tenant selects plan → POST /api/v1/tenant/subscription-intents { plan_uuid, billing_period }
2. PaymentIntent created for subscription amount
3. Payment completed via standard flow
4. SubscriptionCreated event:
   - TenantSubscription is activated only after verified payment; exact period and status transitions follow the approved contract
   - Feature entitlements activated
5. Scheduled job may notify before expiry according to an approved schedule
6. Renewal requires an approved provider flow and idempotent payment attempt
7. Grace period, cancellation, and post-expiry entitlements are business decisions; do not silently downgrade or auto-charge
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

## 11. Implementation Status (2026-11-26)

**Active now: manual payment verified by receipt.**

1. Student enrolls in a paid course → `payment_intents` row (`pending`), amount always computed on the server.
2. Student sees the center's payment details (`tenants.payment_instructions`, set in Center Admin → Settings; falls back to `PAYMENT_MANUAL_INSTRUCTIONS`).
3. Student uploads a receipt: `POST /api/v1/payments/{id}/receipt` (jpg/png/webp/pdf, ≤ `PAYMENT_RECEIPT_MAX_KB`). Stored on the private `local` disk under a random name; never publicly served.
4. Center admin views it via `GET /api/v1/payments/{id}/receipt` (owner, that tenant's center admin, or platform admin only; others get 404) and confirms/rejects.
5. With `PAYMENT_REQUIRE_RECEIPT=true` a payment without a receipt cannot be confirmed.
6. Every "paid" transition goes through `PaymentSettlement::markPaid()` (row lock, idempotent, dispatches `PaymentSucceeded`).

**Implemented but disabled: Click and Payme** (`CLICK_ENABLED=false`, `PAYME_ENABLED=false`).

| Provider | Endpoint | Verification |
|---|---|---|
| Click SHOP API | `POST /api/v1/webhooks/click/prepare`, `/complete` | MD5 `sign_string`, `service_id`, amount, idempotent by `click_trans_id` |
| Payme Merchant API | `POST /api/v1/webhooks/payme` (JSON-RPC) | Basic auth `Paycom:KEY`; Check/Create/Perform/Cancel/CheckTransaction/GetStatement; 12h timeout |

While disabled the webhooks return 404 and `POST /payments/{id}/checkout` returns 422. To enable: sign the merchant contract, fill the keys in `.env`, set `*_ENABLED=true`, and register the webhook URLs in the provider dashboard (Payme account field = `order_id`). Then run end-to-end tests in the provider sandbox — the current tests use simulated requests only.

Provider transactions are stored in `payment_transactions` (unique `provider + external_id`). A Payme cancel after perform sets the payment to `cancelled` and closes course access.

Not yet implemented: commissions/payouts, ledger, SaaS subscriptions.

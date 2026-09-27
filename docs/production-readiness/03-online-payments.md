# Online payment and checkout specification

Priority: first launch slice after the P0 order contract repair. Actors: customer, bakery staff, payment provider, background worker. Scope: BHD web checkout for pickup or delivery; cash on delivery/pickup may remain available under a staff-approved policy. Tap is a candidate adapter, not a contracted provider.

## Customer journey

1. Customer selects fulfillment type, owned saved address or valid new address, and an available slot. Server returns a quote with itemized BHD amounts, delivery eligibility, tax, discount, total, quote expiry and availability version. UI displays the exact amount that will be charged before the customer submits.
2. On submit, frontend sends a stable `checkout_key` for that intended purchase. Server validates quote and catalog again, atomically creates one pending order with snapshots, reserves stock/capacity, and creates a payment attempt. Repeating the same key returns the same order/attempt. Changing material inputs requires a new quote and key.
3. Server asks provider for a hosted payment session/charge with a provider idempotency reference, order reference, BHD amount and callback URLs. Only the server holds secret credentials. Customer is redirected or shown a provider-supported payment UI. No raw card data enters Easy Bake.
4. Return URL shows **verifying payment** until a server-read provider result or authenticated webhook has established captured/failed status. `success` is shown only after authoritative capture; the route query string alone never proves payment.
5. On capture, transactionally mark attempt captured, order paid/confirmed, consume reservations, write order event and outbox records for staff alert, receipt issuance and customer message. Replayed webhook creates none of these twice.
6. On failure or expiry, record the reason, release reservations exactly once, and offer safe retry as a new payment attempt on the same order only while price and availability remain valid. If not, require a new quote. Customer and staff can see the final state.

## State machine

| Object | Allowed states | Important transitions |
| --- | --- | --- |
| Order payment | `awaiting_payment`, `paid`, `failed`, `expired`, `partially_refunded`, `refunded` | `paid` only from verified capture. Refund status derives from successful refund amounts, not a manual select field. |
| Payment attempt | `created`, `provider_pending`, `captured`, `failed`, `expired`, `cancelled` | Terminal attempts are immutable apart from append-only provider event metadata. A late capture after timeout enters exception handling. |
| Stock reservation | `active`, `consumed`, `released`, `expired` | Exactly one terminal transition. Capture and expiry race under a row lock. |
| Refund | `requested`, `provider_pending`, `succeeded`, `failed`, `manual_review` | Never set `succeeded` from a request initiation response. |

Staff order fulfillment has its own state. A paid order may be cancelled or refunded later without rewriting the capture event.

## API contract, version 1 proposal

| Endpoint | Auth | Behavior |
| --- | --- | --- |
| `POST /api/v1/checkout/quote` | Customer session | Validate cart, address/slot and coupon; return `quote_id`, expires, item lines and exact fixed-scale totals. No stock decrement. |
| `POST /api/v1/checkout/orders` | Customer session | Body: `quote_id`, `checkout_key`, `payment_method`. Return `{order, payment_attempt, next_action}`. Idempotent for the same key and input hash. |
| `GET /api/v1/orders/{id}` | Owner | Return normalized order, payment status, allowed actions and document links. |
| `GET /api/v1/orders/{id}/payment` | Owner | Server-verified status; safe to poll. Provider lookup may be rate limited and cached. |
| `POST /api/v1/orders/{id}/payment-attempts` | Owner | New attempt after a verified failure and renewed quote. |
| `POST /api/v1/webhooks/payments/{provider}` | Provider | Verify raw-body hash/signature, source/provider identity, replay key, amount/currency/reference; durable inbox then respond promptly. |
| `POST /api/v1/admin/orders/{id}/refunds` | Authorized manager | Reason, amount and idempotency key; queue/refund provider call, never mutate paid status directly. |

The frontend and backend must share the exact field names and response envelopes. `cash`/`cod`, `address_id`/`shipping_address_id`, `notes`/`customer_notes`, nested response shapes, and order list pagination are resolved in the P0 contract slice. Disable Axios automatic retry for POST/PATCH/DELETE unless the command carries a server-enforced idempotency key.

## Provider adapter and security

- Define `createPaymentAttempt`, `retrievePayment`, `requestRefund`, and `verifyWebhook` behind an adapter. Provider-specific source IDs and hashing stay inside it. Store provider and method separately. `Benefit` debit and `BenefitPay` wallet are separate labels and acceptance tests.
- Tap's [Benefit guide](https://developers.tap.company/docs/benefit) says Benefit debit is BHD-only and resolves asynchronously by webhook or retrieve-charge API. Tap's [BenefitPay guide](https://developers.tap.company/docs/benefitpay-web-sdk) describes a different wallet UI. Confirm merchant enablement, Apple Pay/card support, allowed refunds and final pricing before selecting methods.
- Use provider [idempotent references](https://developers.tap.company/docs/idempotency) plus the local unique `checkout_key`. Their 24-hour provider window is not a substitute for permanent local deduplication.
- Follow the provider's [webhook hash verification](https://developers.tap.company/docs/webhook) on the raw payload; compare exact `order`, `amount` (`0.000` format), currency and provider charge ID. Persist a minimal sanitized event record. Never log secrets or card/PIN/CVC data.
- Initiate external API calls outside SQL locks. Handle timeout with lookup using the stored provider reference; do not blindly create a second charge. Queue slow post-capture work after commit.
- Reconcile daily against provider captured charges, refunds and settlement/payout report. Surface `provider paid / local unpaid`, `local paid / provider missing`, amount mismatch, duplicate charge, and refund mismatch. A human resolves exceptions with an audited command.

## Failure and acceptance scenarios

| ID | Given | Expected |
| --- | --- | --- |
| PAY-01 | Double click or POST retry with same key | One order, one active payment attempt, one reservation. |
| PAY-02 | Gateway call times out after creating a charge | Lookup/reuse same provider reference; no second charge. |
| PAY-03 | Customer returns before webhook | Verifying screen; no paid receipt or kitchen release yet. |
| PAY-04 | Duplicate/out-of-order signed webhooks | One state transition; stale events recorded and ignored. |
| PAY-05 | Bad signature, different BHD amount or other order reference | Reject/quarantine; order remains unpaid; alert staff. |
| PAY-06 | Payment fails or expires | Reservation released once, cart contents recoverable or a new quote available. |
| PAY-07 | Capture arrives after expiry/release | Manual review queue; do not auto-confirm an oversold order. |
| PAY-08 | Two customers buy the last variant | At most one paid/reserved order; other receives availability error before payment. |
| PAY-09 | Full/partial refund is requested twice | One provider refund per key; total successful refunds never exceeds captured amount. |
| PAY-10 | Provider captures BHD 1.005 | Stored, displayed, invoiced and reconciled as exactly `1.005`; no float drift. |

## Release gate

Sandbox plus one controlled live transaction per enabled method, a real refund, webhook replay, timeout/recovery, last-item concurrency, settlement reconciliation, and staff-visible exception handling must pass. The merchant owner verifies the payment methods and contract. Do not enable a method merely because the UI has a button.

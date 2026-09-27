# Release sequence and acceptance gates

This is a dependency-ordered delivery roadmap, not a claim that any slice is implemented. Each slice needs a separate implementation plan with exact code changes and focused verification before coding. Stop the rollout when a gate fails; do not compensate by editing order or payment status by hand.

## Slice 0 — Establish a reliable baseline (P0)

**Goal:** One delivery and one pickup order can be created exactly once with correct item/address snapshots and totals, using a single agreed API contract.

- Freeze request and response schemas for auth, addresses, cart, orders and order items. Correct `cash`/`cod`, `address_id`/shipping fields, nested response envelopes, address field names, password change fields and pagination. Publish example JSON fixtures consumed by both repositories.
- Make pickup fields nullable in a forward migration and validate delivery fields conditionally. Resolve saved address through the order owner's relation and copy the snapshot. Reject unsupported delivery zones instead of defaulting to a fee.
- Replace variant availability type mismatch and reject mismatched or unavailable product/variant pairs. Make stock decrement atomic and fail the whole transaction if insufficient. Preserve cart until the order reaches the correct terminal/accepted state.
- Remove automatic network retries for unsafe mutations. Add a unique checkout command key and return the original result on a duplicate request. Define customer-visible recovery after a timeout.
- Disable generic Filament order creation/editing of financial facts until shared order commands exist. Remove hard-delete actions on orders and children.
- Separate production reference seeders from demo users/data. Provision initial owner through a one-time secure process with a generated credential and required reset. Make role/setting seeders idempotent.

**Gate:** API contract checks, fresh migration and upgrade migration on the target DB, pickup/delivery/variant last-stock scenarios, duplicate checkout, cross-user address denial, and production seeding without factory credentials.

## Slice 1 — Exact pricing and online payments (P0)

**Goal:** A customer sees a final quote and completes a BHD gateway payment once; refunds and settlement remain auditable. [Payment specification](03-online-payments.md) and [data model](02-data-model.md) govern this slice.

- Build exact-decimal pricing with line tax categories, discount allocation, shipping tax treatment, clear inclusive/exclusive policy and server-owned final quote. Respect product tax flags and approved VAT configuration. Display the server quote unchanged in UI.
- Add order reservation, payment attempt, provider event, refund and outbox tables with unique keys and explicit FK/delete actions.
- Implement one gateway adapter, hosted payment initiation, return verification, signed webhook inbox, expiry/release, safe retry and manager exception queue.
- Add reconciler for charge/refund/settlement mismatches. Create an operational dashboard for stuck pending, payment failure, late capture and duplicate provider event.
- Keep cash as a separately defined method. Cash orders must not be marked paid or issued a paid receipt until cash is collected.

**Gate:** Sandbox and controlled live BHD purchase/refund; duplicate, lost-response, out-of-order webhook, late-capture and concurrent last-item scenarios; provider dashboard matches internal records; business owner confirms enabled methods and fees.

## Slice 2 — Order operations and customer documents (P1)

**Goal:** Staff can accept and prepare paid orders; customers receive accurate status and an immutable receipt.

- Replace direct status editing with transition commands and an append-only history. Authorize cashier, manager and owner capabilities separately. Notify staff on paid/accepted order and customer on accepted, ready, dispatched, delivered or cancelled events.
- Introduce server-validated preparation/pickup/delivery slots, business hours, closures, cutoff, lead time and capacity. A slot is reserved or rejected atomically; no promise is made solely from a frontend dropdown.
- Issue versioned receipt/invoice snapshots and credit documents from the settled order. Add customer download, staff view/reprint and a narrow print layout. Have a Bahrain accountant sign off exact tax content and retention before live issuance.
- Add a simple kitchen queue with accepted orders, preparation notes and a clear unpaid warning for approved cash orders.

**Gate:** A paid web order appears once in staff queue, customer sees every transition, issued document totals equal order and capture, cancellation/refund produces an auditable correction, and two simultaneous customers cannot reserve the last slot.

## Slice 3 — Counter POS and printer integration (P1)

**Goal:** Staff can sell at the counter using the same order/pricing/stock core, reconcile cash, and print customer and kitchen output. [POS specification](04-pos-and-receipts.md) governs this slice.

- Build cashier product search/cart/tender screen with customer optional, pickup default, manager-controlled discount/void/refund. Use named staff identities and a shift-opening workflow.
- Store cash, external terminal and online payment link as distinct tenders. Record terminal references and shift cash movements. Add closeout and variance approval.
- Persist print jobs and use manual browser printing as fallback. Integrate one selected printer protocol only after hardware trial; implement acknowledgement, retry, offline display and audited reprint.
- Generate daily sales/tender/tax/refund/void/stock movement reports from transaction rows, with CSV export and reconciliation to provider payout and cash drawer.

**Gate:** Supervised 50-sale pilot with cash/card/online orders, failures, Arabic receipt, kitchen ticket, reprint, refund and closeout; no duplicate financial or print records.

## Slice 4 — Hardening and public launch (P1)

| Area | Required check |
| --- | --- |
| Security | Roles and policies on every staff action; remove force-delete; secure owner provisioning; session regeneration and recovery; CSRF/CORS/cookie-domain verification; secrets outside repo; webhook signature/replay checks; rate limits; image/upload validation. |
| Reliability | Production DB backups with restore exercise; migration rehearsal from production copy; queue failure and dead-letter review; scheduled expiry/reconciliation; health check beyond HTTP only; alert on checkout errors and stuck payments. |
| Customer experience | English/Arabic checkout and receipt review, RTL and printer Arabic test, keyboard/mobile accessibility, correct final price, useful decline/retry messages, real contact/address/hours, order status and support path. |
| Legal and data | Merchant identity, VAT status and document signoff; published privacy/terms/refund/delivery policies; data retention/deletion policy; permission to send marketing messages. |
| Performance | Catalog and checkout load time on mobile, image hosting and cache behavior, query plans for busy order and reporting screens, load trial at expected order peak. |
| Deployment | Environment variables for both apps, matching API origin and Sanctum domains, TLS, production image host in Next config, queue worker and scheduler, rollback path, smoke purchase on deployed build. |
| Observability | Structured correlation IDs through quote/order/provider/print, error reporting, metrics for payment conversion and failures, printer backlog and unprocessed webhooks, on-call runbook. |

**Launch gate:** Owner signs off one complete live order and refund; staff signs off POS closeout and printer fallback; accountant signs off invoice; engineering signs off backup restore, alert routing and rollback. Keep cash/online method feature switches independent so one provider outage does not corrupt order state.

## Later enhancements (P2)

After the base is measured and stable: repeat order, saved favorites, abandoned-cart recovery with consent, customer feedback, product recommendations, recipe/component stock, supplier purchasing, barcode scan, terminal API integration, delivery partner API, and offline POS. Each needs a measurable bakery problem and its own data/privacy/failure spec. Multi-branch and B2B are excluded by product scope.

## Implementation handoff format

For each slice, create a plan that names exact files in both repositories, migration/backfill/rollback steps, API fixtures, tests for the listed failure modes, monitoring and operational runbook updates. The review order is data integrity → checkout contract → payment lifecycle → document lifecycle → cashier/printing → public UX. Review migrations on the actual production engine and inspect generated indexes/constraints. Do not merge a slice based only on a frontend demo or a green build.

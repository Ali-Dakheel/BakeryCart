# Data model and database standards

Status: design specification. Scope: single operating location. Production recommendation: MySQL 8.4 InnoDB with `utf8mb4`, strict mode, foreign keys enabled; confirm against actual hosting before migration. Current `.env.example` defaults to SQLite and the backend Dockerfile installs `php8.4-mysql`, so development and production must be aligned. Do not treat a passing SQLite test as proof of MySQL locking or migration behavior.

## Non-negotiable data rules

- Money is BHD at three decimal places. Store monetary columns as `DECIMAL(12,3)` and exchange amounts in APIs as fixed-scale strings such as `"1.250"`. Never use PHP floats or JavaScript numbers to calculate an authoritative charge. Use a decimal library or integer fils internally and one documented rounding rule; convert only at the boundary. Store percent rates as `DECIMAL(7,4)` and snapshot the applied rate.
- One server-side pricing service computes merchandise subtotal, line discount, order discount allocation, delivery fee, tax by line, total and refund allocation. Enforce `total = subtotal - discount + tax + delivery` at the service boundary and in reconciliation. Do not assume every product is standard rated. Tax configuration is versioned by effective date and approved by the business accountant.
- Each persisted order line holds immutable product name, SKU, variant, quantity, unit price, discount, tax category/rate/amount and line total. Foreign keys to live catalog records are optional pointers; deleting a product must not erase the sold snapshot.
- Use `NOT NULL` for required facts, `CHECK` where supported for nonnegative monetary/quantity values and valid status values, `UNIQUE` for business keys and idempotency keys, and foreign keys with explicit delete action. Application validation complements database constraints; it does not replace them.
- Keep UTC instants in the database; display in `Asia/Bahrain`. A promised pickup/delivery slot needs a local date, start/end time and timezone or a foreign key to a versioned slot definition. Timestamps of payment capture, refund and document issue must not be backfilled by UI edits.
- Append financial and operational events. Corrections use reversal/credit note/refund records. Do not hard-delete orders, payments, refunds, issued documents, cash movements or print history. Retention and anonymization policy is separate from the financial audit trail.
- Add indexes for measured query patterns and unique constraints, and inspect the engine's automatic FK indexes before adding duplicates. Existing `payments.transaction_id` and several foreign keys already have duplicate index definitions. Avoid indexing every low-cardinality status column without query evidence.
- All externally retried commands have a client-generated idempotency key stored under a unique constraint. Provider event IDs or a stable payload fingerprint are unique per provider. A duplicate command or webhook returns the original result without a second order, charge, stock decrement, receipt or print job.

These rules follow [MySQL exact numeric behavior](https://dev.mysql.com/doc/refman/8.4/en/precision-math-numbers.html), [MySQL foreign keys](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html), [PostgreSQL's clear treatment of constraints](https://www.postgresql.org/docs/18/ddl-constraints.html) as a cross-check, and [Laravel 12 transaction and locking documentation](https://laravel.com/docs/12.x/database), [query locking](https://laravel.com/docs/12.x/queries#pessimistic-locking). Constraint behavior must be verified on the chosen engine.

## Relationship contract

```mermaid
erDiagram
  users ||--o{ orders : places
  addresses o|--o{ orders : selected_at_checkout
  orders ||--|{ order_items : contains
  products o|--o{ order_items : historical_pointer
  product_variants o|--o{ order_items : historical_pointer
  orders ||--o{ payment_attempts : tries
  payment_attempts ||--o{ payment_events : receives
  payment_attempts ||--o{ refunds : reverses
  orders ||--o{ order_events : transitions
  orders ||--o{ issued_documents : issues
  issued_documents ||--o{ print_jobs : prints
  orders ||--o{ print_jobs : kitchen_tickets
  users ||--o{ cashier_shifts : opens
  cashier_shifts ||--o{ cash_movements : records
  orders o|--o{ cash_movements : tender
  coupons o|--o{ coupon_redemptions : redeemed
  orders ||--o{ coupon_redemptions : applies
  products ||--o{ stock_movements : affected
  orders o|--o{ stock_movements : cause
```

### Core additions and changes

| Entity | Required fields and keys | Relation and lifecycle |
| --- | --- | --- |
| `orders` | Existing PK; unique `order_number`; unique nullable `checkout_key`; `channel` (`web`, `pos`, `phone`); `delivery_type`; `pricing_version`; `currency='BHD'`; exact totals; `placed_at`; `expires_at`; payment/fulfillment status | `user_id` nullable for cashier/guest orders. Pickup allows null shipping fields. Delivery requires a validated snapshot. `shipping_address_id` may be nullable and must belong to customer if supplied. No hard delete. |
| `order_items` | `order_id`, optional product/variant FK, snapshot fields, `quantity > 0`, exact prices/tax/discount | Historical line is authoritative; catalog pointers are not. Retain with order. Consider FK `SET NULL` only after catalog delete policy is settled; do not cascade historical lines from product. |
| `payment_attempts` | `order_id`, `provider`, `method`, `amount`, `currency`, `status`, unique `request_key`, unique `(provider, provider_charge_id)` when present, `expires_at`, `captured_at` | Many attempts per order; one live attempt at a time enforced transactionally. Distinguish `online_gateway`, `external_terminal`, and `cash` methods. Never store PAN, PIN, CVC or full provider payload. |
| `payment_events` | `payment_attempt_id`, `provider`, unique `(provider, provider_event_id)` or fingerprint, event type, sanitized payload digest, received/processed timestamps, outcome | Append-only inbox. Verify signature/hash and amount/currency/order match before transition. |
| `refunds` | `order_id`, `payment_attempt_id` nullable for cash, unique `refund_key`, provider refund ID unique when present, amount, status, reason, actor, timestamps | Many partial refunds; sum of completed and pending refunds cannot exceed captured amount. Cash return requires shift movement and staff actor. |
| `issued_documents` | `order_id`, unique document number, `kind`, `version`, issued timestamp, exact immutable merchant/customer/items/tax/tender JSON snapshot plus content hash, status | Versioned receipt/tax invoice/credit note. Legal content is accountant-approved. Do not regenerate an issued document from mutable products/settings. Reprint uses the stored snapshot. |
| `print_jobs` | `order_id`, optional `issued_document_id`, `kind`, destination, unique `(kind, source_id, revision, destination)`, status, attempts, last error, queued/acked timestamps | One or more printers can receive a document or ticket. Print state never changes payment state. Reprint is a new explicit revision/job with actor and reason. |
| `order_events` | `order_id`, from/to status, actor or system source, reason, occurred_at, unique command key | Append-only transition history. Side effects consume event/outbox records after commit. |
| `stock_movements` | product/variant FK, order line FK nullable, signed quantity, movement type, unique business command key, actor, occurred_at | Reserve, release, consume, correction, return. Current stock is a controlled balance or derived view, never an unaudited free-form edit. |
| `cashier_shifts` and `cash_movements` | cashier, opening/closing time, opening/expected/count amounts; unique shift command keys | Track opening float, cash sales, refunds, paid in/out and counted variance. One open shift per cashier/device policy, with manager approval for variance. |
| `coupon_redemptions` | coupon/order/user, amount, state, unique `(coupon_id, order_id)` | Replace or reconcile `used_count` and unused `coupon_usages`; reserve then commit or release atomically. |

Existing `payments` may be evolved into `payment_attempts` if existing production data is absent; otherwise add new tables, backfill, dual-read for a limited release, then retire the old path. Do not rename/drop a populated financial table in one deploy.

## Data integrity decisions

1. **Ownership:** Query an address through the authenticated user's relation before copying it into an order. A plain `exists:addresses,id` rule allows choosing another customer's ID. POS may supply a validated address without a user.
2. **Variant membership:** Require `product_variants.product_id = requested product_id`. Use the variant's stock and price consistently; reject inactive products/variants.
3. **Stock concurrency:** In one short transaction, lock relevant inventory rows in stable ID order or use conditional updates (`stock >= quantity`). Write a matching movement. Never hold a database lock while calling a payment API or printer.
4. **Order finalization:** Reservation has an expiry. Captured payment consumes it once. Expiry/failure releases it once. A late capture after release enters an exception queue for fulfillment or refund; it must not silently oversell.
5. **Coupon concurrency:** Lock the coupon or use a conditional counter update, insert a unique redemption, and release/void it when an order fails. Guest usage limit policy must be explicit; email alone is not identity proof.
6. **Status changes:** Enforce allowed transitions in one service, with optimistic version or row lock. Admin/POS/customer routes all call the service. Direct mass assignment of total/payment/status in Filament is prohibited.
7. **Deletion:** `orders` and financial children are retained. Customer deletion/anonymization should remove PII where legally permitted while keeping accounting records. A cascade from `orders` to `payments`, `order_items`, or cancellations is unsafe if force delete remains available.
8. **Indexes:** Start with unique business keys and access paths `(user_id, created_at)`, `(channel, placed_at)`, `(status, placed_at)`, `(order_id, created_at)` and print queue `(status, queued_at)`. Validate plans against real query data, then trim redundant single-column indexes.

## Migration and review gate

1. Capture actual production engine/version, `SHOW CREATE TABLE` or equivalent schema export, row counts, invalid-row counts, backups and restore test. No destructive migration before this inventory.
2. Add nullable columns/new tables and constraints that existing rows satisfy. Backfill snapshots and normalize statuses in batches. Audit rows with missing addresses, impossible totals, orphan references and duplicate business IDs.
3. Deploy compatible writers/readers. Switch checkout to the new transaction service. Verify reconciliation before enforcing `NOT NULL` or removing old columns.
4. Verify fresh migrate and upgrade from a copy of production on MySQL/InnoDB, including rollback where practical. Check FK names, constraints, indexes, three-decimal rounding, concurrency, duplicate callbacks and performance.
5. Review every `CREATE TABLE`/`ALTER TABLE` migration against this document, the [Laravel migration guide](https://laravel.com/docs/12.x/migrations), and actual DB engine documentation. Record why each FK uses `RESTRICT`, `SET NULL` or `CASCADE`.

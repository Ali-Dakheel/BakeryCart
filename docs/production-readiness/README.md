# Easy Bake production specification

Status: draft for product and engineering review. Reviewed 2026-09-27. Scope: one Bahrain bakery, one operating location, English and Arabic storefront, online ordering and a browser-based counter POS. Online payments have priority. No multi-branch, marketplace, table service, or native mobile app is in scope.

This directory is the source of truth for the next development cycle. It describes desired behavior, not existing behavior. No implementation was changed during this audit.

| Document | Purpose |
| --- | --- |
| [01-code-audit.md](01-code-audit.md) | Evidence-backed repository findings and severity |
| [02-data-model.md](02-data-model.md) | Database standards, relationships, migration contract |
| [03-online-payments.md](03-online-payments.md) | Checkout, provider, webhook, reconciliation and refund contract |
| [04-pos-and-receipts.md](04-pos-and-receipts.md) | Counter sales, cash control, fiscal document and printing contract |
| [05-launch-plan.md](05-launch-plan.md) | Ordered delivery slices, acceptance gates and operating readiness |
| [06-references.md](06-references.md) | Primary documentation and open source references |

## Product outcomes

1. A customer can place and pay for a delivery or pickup order once, see its actual payable total before confirmation, and retrieve its status and receipt later.
2. Staff can accept online orders and create in-store or phone orders through the same pricing and inventory rules. Cash, external card terminal, and online gateway settlements remain distinguishable.
3. A paid sale has a durable, reprintable customer document. A kitchen ticket carries preparation details. Printer failure never changes payment or order truth.
4. Stock, payment, refund, tax, and cash reports reconcile to stored transaction records rather than mutable admin fields.

## Architecture decision

Keep Laravel 12 as the transaction owner, Filament as the initial staff interface, and Next.js as the customer storefront. Add focused services for pricing, checkout, payments, fulfillment, documents, and print delivery. Both online and POS channels create orders through one application service. This avoids building a second POS ledger or treating a Filament CRUD form as a cashier workflow.

Alternatives considered: (a) adopt a complete open source POS, which duplicates the existing catalog and creates synchronization risk; (b) add gateway calls and print buttons directly to existing controllers, which leaves retries and financial auditability unresolved. The shared transaction service is the recommended path for this one-store product.

## Decision gates

These choices require business evidence before live activation; the specs supply safe defaults for development.

| Decision | Development assumption | Required live confirmation |
| --- | --- | --- |
| Gateway | Provider adapter with Tap as first candidate | Merchant contract, enabled BHD methods, fees, settlement and refund capabilities |
| Benefit terminology | Distinguish Benefit debit from BenefitPay wallet | Exact methods enabled on the merchant account |
| Tax document | Versioned receipt/invoice snapshot; tax rules configurable | Bahrain VAT registration and invoice content signed off by accountant against NBR guidance |
| Printer | 80 mm browser print first; durable print queue ready for a supported printer adapter | Exact printer model, connection, Arabic glyph support, paper width and deployment topology |
| Counter card payments | Record an external terminal reference after staff confirms the terminal result | Terminal vendor and whether terminal API integration is available |
| Database engine | MySQL/InnoDB production target, matching current Docker PHP driver; SQLite only for local smoke checks | Confirm actual deployed engine, version, backup method and data volume before migrations |

Do not create a live gateway charge, fiscal document, or production data migration until the matching decision gate is satisfied. This is a requirement on rollout, not a request to pause specification work.

## Definition of done for each slice

Each slice has an owner, API/schema contract, state transitions, authorization, failure behavior, acceptance scenarios, reversible migration plan, and an operations note. A feature is complete only after the acceptance scenarios pass on the target production database engine and the deployed frontend/backend pair.

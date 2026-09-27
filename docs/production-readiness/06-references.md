# Research and implementation references

Reviewed 2026-09-27. These links support design choices; they are not evidence that a provider contract or hardware combination is already available to Easy Bake. Primary vendor/database docs govern integration behavior. Open source repositories are examples to inspect, not code to copy without license and compatibility review.

## Primary documentation

| Source | Design use |
| --- | --- |
| [Ordable Bahrain online ordering](https://www.itsordable.com/en/bahrain/product/online-ordering), [POS](https://www.itsordable.com/en/bahrain/product/point-of-sale) | Published comparison: ordering, delivery, payments, marketing, reporting and auto-print. These are vendor claims, not an independent product test. |
| [Tap Benefit debit](https://developers.tap.company/docs/benefit), [BenefitPay web SDK](https://developers.tap.company/docs/benefitpay-web-sdk), [payment best practices](https://developers.tap.company/docs/recommendations-best-practices) | Bahrain method distinction, BHD formatting, redirect/status and live integration checklist. Verify current merchant eligibility and terms. |
| [Tap webhook](https://developers.tap.company/docs/webhook), [idempotency](https://developers.tap.company/docs/idempotency), [refund API](https://developers.tap.company/reference/create-a-refund) | Secure asynchronous capture, duplicate prevention and refund state. Local idempotency must last longer than the provider's documented window. |
| [Laravel 12 database transactions](https://laravel.com/docs/12.x/database), [pessimistic locks](https://laravel.com/docs/12.x/queries#pessimistic-locking), [migrations](https://laravel.com/docs/12.x/migrations), [jobs after transactions](https://laravel.com/docs/12.x/queues#jobs-and-database-transactions) | Short transaction boundaries, stock/coupon locks, FK migrations and post-commit work. |
| [MySQL 8.4 exact numeric types](https://dev.mysql.com/doc/refman/8.4/en/precision-math-numbers.html), [foreign keys](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html), [locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html) | Exact BHD arithmetic, referential integrity and concurrency on recommended production engine. |
| [PostgreSQL current constraints](https://www.postgresql.org/docs/18/ddl-constraints.html) | Cross-engine design check for `NOT NULL`, `CHECK`, `UNIQUE` and foreign key semantics. It does not imply PostgreSQL is installed in this project. |
| [NBR VAT General Guide](https://www.nbr.gov.bh/publications/view/VAT_General_guide) | Merchant tax and invoice signoff source. Application code cannot determine registration status or every product's tax treatment. |
| [MDN browser print](https://developer.mozilla.org/en-US/docs/Web/API/Window/print), [Star CloudPRNT protocol](https://star-m.jp/products/s_print/archive/CloudPRNTSDK/Documentation/en/developerguide/introduction.html) | Manual print behavior and printer-pulled job/acknowledgement option. |

## Open source examples to inspect

| Repository | Useful pattern | Boundary |
| --- | --- | --- |
| [Medusa](https://github.com/medusajs/medusa) and its [payment collection documentation](https://docs.medusajs.com/resources/commerce-modules/payment/payment-collection) | Separate payment sessions, payments and refunds; allow multiple attempts without rewriting one boolean. | Its architecture and JavaScript code are much broader than a one-store Laravel bakery. Copy the state idea, not its whole platform. |
| [Open Source Point of Sale](https://github.com/opensourcepos/opensourcepos) | Cashier flows, sale lines, customer records and operational reports. | CodeIgniter/MySQL project; inspect workflows and permissions, not framework code as a drop-in. |
| [mike42/escpos-php](https://github.com/mike42/escpos-php) | PHP thermal receipt formatting and printer connectors; repository includes examples. | Device protocol, Arabic output and server-to-printer network access require a physical trial. |
| [QZ Tray](https://github.com/qzind/tray) | Browser-to-local-device print bridge for a cashier workstation. | Requires local software, signing/security review and staff device management. |

## Repository evidence scope

`Backend` contains Laravel 12, Filament 5, Sanctum, migrations, seeders and only example tests. `Frontend` contains Next.js 16 and the customer storefront. The root folder itself is not a Git repository; the documentation is placed in the backend repository so it can be versioned and pushed with the data and payment work. See [the audit](01-code-audit.md) for file-level evidence.

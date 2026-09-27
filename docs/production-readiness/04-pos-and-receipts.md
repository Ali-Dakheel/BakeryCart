# Counter POS, receipts and printing specification

Priority: after online checkout and payment state are reliable. One bakery location, browser-based cashier screen inside a dedicated staff route or Filament page. No tables, split bills, multiple branches, loyalty wallet, or offline payment authorization in the first release. POS and web orders share catalog, pricing, stock, orders, status events and documents.

## Counter workflow

1. Cashier signs in with a named account and opens a cash shift with starting float. Roles: cashier may sell and reprint; manager may approve voids, refunds and cash variance; owner controls prices, tax and staff access. Never use a shared admin login.
2. Cashier searches products/variants, adjusts quantity and sees availability. A phone order may add customer name/phone and delivery address. POS defaults to in-store pickup; changing to delivery requires eligible zone and a slot.
3. Same server pricing service returns exact BHD subtotal, discounts, applicable VAT, total and tender due. Cashier can apply only authorized discounts; every override records actor, reason and before/after value.
4. Tender options: cash, verified online payment link, or **external card terminal**. For external terminal, cashier records terminal transaction/reference and confirms success from the terminal before marking paid. A future terminal API adapter can replace manual confirmation. Never classify a pending terminal transaction as paid.
5. Cash sale records amount tendered and change, adds a shift movement, commits stock and order, and issues a receipt once. A card sale records no cash movement. Receipt and kitchen ticket are queued after transaction commit. Printer failure leaves the sale intact and visible for reprint.
6. Cashier can find a sale, reprint, and request a void/refund. Manager confirms the action. A refund creates a refund record and, for cash, a negative shift movement; it does not erase the original sale.
7. Closing shift shows expected cash, counted cash, variance, tender mix, voids and refunds. Manager records variance acknowledgement. Export/report is derived from transactions, not manually edited totals.

Existing `Backend/app/Filament/Resources/Orders/Pages/CreateOrder.php` directly creates a record from editable totals without lines or tender. Disable that path for sales and use the shared order command. Existing generic delete/force-delete and payment-status selects must be removed from financial workflows.

## Receipt and kitchen ticket are different documents

| Field | Customer receipt / tax document | Kitchen ticket |
| --- | --- | --- |
| Purpose | Proof of sale and payment; customer download/reprint | Preparation and handoff |
| Trigger | Captured/confirmed payment, or documented unpaid invoice policy | Order accepted by bakery; COD clearly labeled unpaid |
| Content | Merchant legal/display name, address and required registration fields; unique document number; issue date/time; order number; item names/qty/unit price; discount, delivery, tax categories/rates/amounts and total; tender and payment state; refund/credit reference | Order number, acceptance time, channel, fulfillment type/slot, items/variants/quantity, allergen or preparation notes, handoff/customer reference and payment warning where operationally useful |
| Lifecycle | Immutable issued snapshot with correction/credit document | Revisioned ticket on material order change; no fiscal numbering |
| Audience | Customer and cashier | Kitchen and dispatch staff |

The National Bureau for Revenue publishes the current [VAT General Guide](https://www.nbr.gov.bh/publications/view/VAT_General_guide). A Bahrain accountant must approve the exact invoice type, required fields, VAT registration number, timing, credit-note behavior and retention before live tax documents are issued. The gateway's payment receipt is not a substitute for the bakery's own sale document.

## Printing architecture

1. Render both an accessible HTML/PDF customer document and a narrow 80 mm print layout from the stored issued-document snapshot. Provide manual Print/Download and an authenticated Reprint action. Browser `window.print()` opens a dialog and is the hardware-independent baseline; it does not promise silent printing. [MDN](https://developer.mozilla.org/en-US/docs/Web/API/Window/print)
2. Persist `print_jobs` with type, source document/order revision, destination, status, attempts, timestamps and last error. Queue jobs after commit. Staff sees queued, sent, acknowledged, failed or offline. A reprint creates a new audited job; it does not issue a new fiscal document number.
3. Choose one adapter after the exact device is known. A compatible [Star CloudPRNT](https://star-m.jp/products/s_print/archive/CloudPRNTSDK/Documentation/en/developerguide/introduction.html) printer can poll a server for jobs and acknowledge results. A local network/USB ESC/POS printer may use a trusted local print agent or the open source [escpos-php](https://github.com/mike42/escpos-php) library when deployment topology permits. [QZ Tray](https://github.com/qzind/tray) is another local bridge. None is assumed compatible without a hardware trial.
4. Protect job endpoints with device-specific credentials, least privilege and short-lived payload access. Do not expose the printer or raw ESC/POS socket on the public internet. Keep sensitive address/phone data off kitchen tickets unless necessary.
5. Define an acknowledgement boundary. `window.print()` only means the dialog opened; user cancellation or physical output cannot be inferred. For automatic adapters, acknowledge only when the adapter reports completion. Retry transient failures with backoff and deduplicate source revision/destination. Never retry indefinitely or silently print duplicate customer receipts.
6. Test actual Arabic text shaping, numerals, logos, long names, QR/barcodes if used, cut behavior, paper widths, disconnected printer, paper out, power loss, duplicate jobs and reprints on the selected model.

## POS state and safety rules

- POS needs a live connection for authoritative pricing, stock and payment state in release one. When offline, disable sale completion and show a clear retry/recovery state. A future offline mode would require its own conflict, key and sync specification.
- Product price, tax treatment and discounts come from the server; cashiers cannot type arbitrary totals. A manager override is a separate permissioned command with an event.
- Every tender and refund has an actor, timestamp, method, exact amount and external reference where applicable. The sum of successful tenders equals paid amount; change due is derived, not a negative sale.
- A paid sale cannot be force-deleted. Void before payment cancels the order and releases stock; refund after payment creates a reversal and optional restock reason.
- Kitchen tickets print only after an order reaches the bakery's accepted state. Payment link orders stay off the preparation queue until verified capture, unless a manager explicitly accepts risk and records why.

## Acceptance scenarios

| ID | Scenario | Expected |
| --- | --- | --- |
| POS-01 | Cashier sells two variants for cash | One order, correct exact total/change, stock movements, shift cash movement, receipt and kitchen ticket. |
| POS-02 | Browser closes after server committed sale | On reconnect the same command key retrieves original sale; no duplicate charge, stock movement or fiscal number. |
| POS-03 | External card terminal declines | No paid order or customer receipt; cashier can retry tender or cancel. |
| POS-04 | Printer offline/paper out | Sale remains valid; job visible as failed/offline; authorized reprint works without another invoice number. |
| POS-05 | Kitchen ticket changes after acceptance | New revision identifies added/removed items and reason; original ticket remains auditable. |
| POS-06 | Manager partially refunds | Refund and credit document link to original; payment/shift and stock remain reconcilable. |
| POS-07 | Shift close has variance | Count, expected amount, variance, actor and manager acknowledgement persist. |
| POS-08 | Cashier attempts total edit, force delete or refund beyond captured amount | Denied by policy and service validation. |

## Hardware acceptance gate

Record printer make/model, firmware, interface, paper width, Arabic capability, driver/adapter, till device and fallback procedure. Run a supervised 50-sale pilot with online and POS sales, reprints and failure cases before enabling automatic printing.

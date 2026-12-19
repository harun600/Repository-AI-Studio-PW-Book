# PointOfWear Books & Simple POS

A PHP 8.1+ / MySQL 8 or MariaDB small-business sales, cashbook and simple POS application. This repository is separate from PW-01 Daily Book.

## Included workflows
- Password login, session regeneration, secure cookie flags, CSRF-protected actions and role-gated admin/cashier/technician functions.
- Browser installer and database schema.
- Product and customer records; stock-aware POS sales with transaction/row locking and duplicate-line stock protection.
- Cash, card, bank and credit tender selection; partial payments and outstanding balance collection.
- Admin-controlled VAT enable/disable switch and configurable rate (default 15%); VAT choice/rate is stored per invoice; printable invoice view.
- Multiple independent books (Daily Book, Bank Book, Petty Cash, Technician Book, etc.) with per-book opening balance, categories, custom columns, separate transactions and reports.
- Live dashboard and ledger refresh every 30 seconds without a full page reload.
- Admin book creation, customisation and archiving; archived books retain their history.
- Daily Book cash receipts, collections, expenses and refunds.
- Expense recording and full-invoice return/refund workflow with stock restoration and audit trail.
- Technician records, job assignment and status tracking.
- Admin user creation with admin/cashier/technician roles.
- Audit log for operational changes.

## Install
1. PHP 8.1+ with PDO MySQL and MySQL/MariaDB.
2. Create an empty database and restricted database user.
3. Copy `config.example.php` to `config.php` and set DB credentials.
4. Open `install.php` and create the first administrator (12+ character password).
5. Delete `install.php` after setup. Keep the hidden `.installed` lock file in place.
6. Sign in over HTTPS.

## Updating an existing installation
1. Back up the full website directory and database first.
2. Upload the new application files over the existing application, but do not overwrite `config.php` or `.installed`.
3. Sign in as Admin and open `/upgrade.php`.
4. Run the database upgrade once; it adds the multi-book tables/columns and assigns all existing Daily Book entries to the original Daily Book.
5. Delete `upgrade.php` after the success message. Keep `.installed`; do not run `install.php` and do not create a new database for an in-place upgrade.

Do not commit `config.php`. Back up before upgrades. The installer targets a fresh, empty database. Existing installations use the protected, idempotent browser migration at `upgrade.php`. Never point it at an existing business database.

## Tests
Run `php tests/run.php`. GitHub Actions runs PHP 8.1/8.3 syntax and application checks plus a disposable MySQL integration test. These do not replace browser acceptance, penetration testing, accounting review, or concurrency stress testing.

## Important limitations — not production approved
VAT is a basic configurable calculation only. This is **not** ZATCA Phase 1/Phase 2 compliant e-invoicing: no QR/cryptographic stamp/XML generation, signing, clearance or reporting integration. Returns are whole-invoice only (not partial item returns). POS entry currently supports up to three product lines. Technician pay/commission ledger, advanced per-action permissions, stock adjustment/transfer, cash drawer reconciliation, purchase/GRN and full accounting ledger are not included. The VAT calculation and printed layout must be reviewed against Saudi tax/invoice requirements before use for statutory purposes. Test on staging and obtain independent accounting/security review before live business use.

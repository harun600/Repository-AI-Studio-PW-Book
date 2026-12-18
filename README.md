# PointOfWear Books & Simple POS

A new PHP 8.1+ / MySQL 8 or MariaDB application foundation for small-business sales and books. This repository is separate from PW-01 Daily Book.

## Current scope
- PHP/PDO login with password hashing, session regeneration, secure cookie flags and CSRF tokens.
- Browser installer and MySQL schema.
- Product and customer creation.
- Basic POS invoices with stock checks and transaction/row locking.
- Cash/card/bank/credit tender selection and partial payments.
- Daily Book cash-in entries for receipts and balance collections.
- Outstanding invoice list and payment collection with row locking.
- Audit log for product/customer/sale/payment actions.
- Starter technician and technician-job schema.

## Install
1. Use PHP 8.1+ with PDO MySQL and MySQL/MariaDB.
2. Create an empty database and a restricted database user.
3. Copy `config.example.php` to `config.php`; set credentials.
4. Open `install.php`, create the first administrator (password minimum 12 characters).
5. Delete `install.php` and `.installed` after successful setup.
6. Open `index.php` and sign in.

Do not commit `config.php`. Use HTTPS in production. Back up the database before upgrades.

## Tests
Run `php tests/run.php`. These are lightweight logic/schema/security-presence checks, not full browser or database integration tests.

## Not yet production-ready
No independent end-to-end database test has been run in this environment. VAT/ZATCA, returns/refunds, expenses, technician assignment UI and balances, user administration/selected permissions, print templates, stock adjustments, and deployment hardening remain future work. The initial sale UI accepts up to three line items. Test with a disposable database before business use.

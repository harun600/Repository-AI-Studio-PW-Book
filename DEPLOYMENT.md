# cPanel deployment checklist — PointOfWear Books & Simple POS

## Before upload
- Use a new staging subdomain or empty staging directory first.
- Back up any existing website files and database. Do not overwrite a live site or reuse a business database.
- Create a new, empty MySQL/MariaDB database and a dedicated database user. Grant that user privileges only on this database.
- Confirm PHP 8.1+ and enable PDO MySQL.

## Upload and configure
1. Upload the ZIP to the staging document root using cPanel File Manager.
2. Extract the ZIP. Place the application files directly in the intended document root (so `index.php` and `install.php` are at its root).
3. Copy `config.example.php` to `config.php`.
4. Edit `config.php` with the database name, database username, database password and host supplied by cPanel. Keep the password private; never upload `config.php` to GitHub.
5. Visit `https://YOUR-STAGING-DOMAIN/install.php`, create the first administrator, and wait for the installation-complete message.
6. Delete `install.php` immediately after setup. Keep the hidden `.installed` lock file.
7. Open `https://YOUR-STAGING-DOMAIN/` and sign in. Confirm the browser shows HTTPS.

## Existing installation upgrade (preserve business data)\n- Take a verified backup of the complete website directory and database.\n- Upload the updated files over the existing app, preserving `config.php` and `.installed`.\n- Sign in as Admin and open `/upgrade.php`; submit the one-time migration form.\n- The migration creates the Books table, adds book/category/custom-field columns, and assigns legacy cashbook rows to the original Daily Book. It does not delete sales, products, users or ledger rows.\n- Delete `upgrade.php` after the success message. Keep `.installed`. Do not run the fresh installer for an in-place upgrade.\n\n## First checks on staging
- Create a test product and customer.
- Make a test sale with VAT enabled, then disable VAT in Admin and make another test sale. Confirm the first invoice keeps its original VAT and the second has zero VAT.
- Test partial payment, balance collection, expense, full return/refund, stock restoration, technician assignment, user roles and invoice printing.
- Confirm non-admin users cannot access admin-only operations.
- Check PHP/application logs and verify no warnings or errors.

## Important
- This is a fresh-install package, not a safe in-place upgrade. Existing data requires a separately designed and tested migration.
- Never delete existing website files or databases until a verified backup and rollback plan exist.
- The VAT feature is a basic calculation control, not ZATCA e-invoicing compliance. Obtain Saudi accounting/tax review before statutory use.
- Do not use for live business until staging acceptance and independent security/accounting review are complete.

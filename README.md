# Lanay Restaurant System

Lanay is a PHP/MySQL restaurant ordering and staff-station application. Serve it through Apache/PHP (for example XAMPP); do not open the HTML files with `file://`. Customer and staff browsers read and write shared database state through `api.php`, with the stations refreshing every four seconds.

## Requirements

- XAMPP with PHP 8.1+ and PDO MySQL enabled; PDO SQLite is also required to run the test suite
- MySQL or MariaDB database available to the PHP runtime
- Node.js 18+ only if you want to run the JavaScript syntax checks

## Local XAMPP setup

1. Put the repository in `C:\xampp\htdocs\lanay` (or use an Apache virtual host pointing to the project root).
2. Start Apache and MySQL in the XAMPP Control Panel. In phpMyAdmin, create a database named `lanay` using `utf8mb4` and `utf8mb4_unicode_ci`.
3. Copy `.env.example` to `.env`. Set the database user/password and replace every `LANAY_*_PASSWORD` placeholder with a unique password of at least 12 characters. The default account emails are `owner@lanay.local`, `waiter@lanay.local`, `kitchen@lanay.local`, and `cashier@lanay.local`; change the corresponding email variables if desired. Passwords are never stored in this repository; setup hashes them with PHP's `password_hash()`.
4. From PowerShell, initialize the schema and seed data:

   ```powershell
   Set-Location C:\xampp\htdocs\lanay
   php setup.php
   ```

5. Open `http://localhost/lanay/` for the staff station links or `http://localhost/lanay/customer/index.html?table=1` to preview a customer table. The owner can print QR codes from the Table QR station.
6. For access from other devices, configure Apache/firewall access and use the host's LAN URL. Before exposing the app on a LAN, use unique staff passwords, restrict database access, and serve it over HTTPS. `LANAY_SESSION_SECURE=auto` detects HTTPS from PHP; use `1` to force secure-only session cookies once HTTPS is confirmed.

The initial schema migration is `database/schema.sql`; idempotent menu, category, table, zero-on-hand stock-item and settings seed data is in `database/seed.sql`. There are no sample recipes, orders, payments, customer feedback, calls, deliveries or catering records. `setup.php` records the baseline and applies ordered SQL files from `database/migrations/`, refreshes catalog defaults without overwriting existing rows, and creates the four staff accounts only when their email is not already present. Setup does not reset existing passwords, inventory quantities, or operational records. Back up the database before applying migrations to an existing installation.

Existing installations apply `database/migrations/002_unified_catering_queue.sql` through `php setup.php`. This migration adds online/staff source tracking and follow-up notes, maps legacy `pending` inquiries to `new`, and keeps legacy `completed` inquiries available in the unified queue.

Migration `003_catering_menu_items_delivery_status.sql` adds the requested-menu line items for catering quote inquiries and the explicit `out_for_delivery` / `delivered` delivery states. Existing delivery requests marked `completed` become `delivered`; legacy `ready` requests remain actionable for dispatch.

## Hostinger deployment

These steps use the Hostinger hPanel values for your account; database hostnames, database names, usernames, available terminal access, and document roots vary by account and plan.

1. In hPanel, create a MySQL database and database user. Copy the exact database name, user and host shown there, and grant the user access to that database.
2. Upload the repository contents into the selected domain's document root (often `public_html`) or a subdirectory such as `public_html/restaurant/`. Keep the `.htaccess` file at the application root. Open the public domain or subdirectory URL and confirm the staff page and `customer/index.html?table=1` load.
3. Create a private environment file outside the public document root when your account permits it, for example `/home/ACCOUNT/private/lanay.env`. Copy the keys from `.env.example`, set `LANAY_ENVIRONMENT=production`, `LANAY_DSN=mysql:host=HOST_FROM_HPANEL;dbname=DATABASE_FROM_HPANEL;charset=utf8mb4`, the hPanel database username/password, and unique passwords for all four initial staff accounts. Set `LANAY_SESSION_SECURE=auto` or `1` after enabling HTTPS. Configure `LANAY_ENV_FILE` in the PHP process environment to the private file's absolute path. If your account cannot set process variables, put `.env` beside `config.php`; the provided `.htaccess` denies HTTP requests for `.env` and config/setup files. Never put secrets in HTML, JavaScript, SQL, a public URL, or Git.
4. Initialize the database using one supported method:
   - If your hPanel account has Terminal/SSH access with the site's PHP runtime, run `php setup.php` from the application root. This applies the baseline and pending migrations, inserts the catalog/settings defaults, and creates only missing staff accounts.
   - If command-line PHP is unavailable, import `database/schema.sql` and then `database/seed.sql` in phpMyAdmin. After both imports succeed, run `INSERT IGNORE INTO schema_migrations (migration_name) VALUES ('000_initial_schema');`. Generate a password hash locally with `php tools/password-hash.php` and insert the first Owner row into `staff` with that hash; never save the plaintext password in SQL or a script. Use Owner → Staff to create other accounts. After terminal access becomes available, `php setup.php` can apply future migrations. For manual future migrations, back up first, apply numbered files in order, and record each successful filename in `schema_migrations`.
5. Confirm HTTPS is enabled. Visit the API session endpoint through the deployed HTTPS origin and inspect the `LANAYSESSID` cookie: it should be HttpOnly, SameSite=Lax, Secure, and scoped to the application subdirectory. `LANAY_SESSION_SECURE=1` forces the Secure attribute if automatic detection is not reliable.
6. Sign in as Owner, create the remaining accounts or confirm the setup-created accounts, and enter real opening stock levels. Seed inventory is zero on hand; replace the example recipes/quantities with measured kitchen usage. Do not copy staging data into production.
7. Print a table QR code from Owner → Table QR and verify it points to the deployed subdirectory/domain. Test it on a second device using mobile data or another network, not only the server's own browser.

The root `.htaccess` disables directory listings and blocks web access to `.env*`, `config.php`, `setup.php`, SQL files, and development/database/tool directories. `setup.php` and the password hash helper also refuse HTTP execution and are CLI-only. Production mode refuses to fall back to local development database credentials. Do not remove these protections. If your server does not honor `.htaccess`, move private configuration outside the document root and configure equivalent server-level deny rules before deployment.

## Hostinger staging verification

Use a separate staging database and preferably a staging subdomain or subdirectory. Do not run deployment checks against a live restaurant database.

1. Run `php setup.php` on staging (or import the schema/seed as above), then run `php tests\mysql-smoke.php` from a shell configured with the staging `LANAY_DSN`, `LANAY_DB_USER`, and `LANAY_DB_PASSWORD`. The smoke check verifies required tables, the migration baseline, catalog and hashed staff accounts without displaying credentials or customer data.
2. Run the application API tests locally with `php tests\run.php` and the subdirectory URL check with `node tests\deployment-paths.js`, plus the PHP and JavaScript syntax checks below.
3. Verify `https://STAGING_HOST/OPTIONAL_SUBDIRECTORY/`, the staff login, and `customer/index.html?table=1`. In browser developer tools, confirm `api.php`, CSS, JavaScript, icons and images all resolve under that same application base path with no mixed-content or 404 errors.
4. Inspect the session cookie attributes and confirm HTTP requests are redirected to HTTPS by the Hostinger/domain HTTPS configuration. Confirm `/OPTIONAL_SUBDIRECTORY/.env`, `/OPTIONAL_SUBDIRECTORY/config.php`, `/OPTIONAL_SUBDIRECTORY/setup.php`, `/OPTIONAL_SUBDIRECTORY/database/schema.sql`, `/OPTIONAL_SUBDIRECTORY/tests/run.php`, and `/OPTIONAL_SUBDIRECTORY/.git/` return 403/404 rather than file contents.
5. Exercise a public order, sold-out rejection, kitchen state updates, waiter table move, cashier cash/discount payment, receipt, refund and shift close. Confirm changes appear in a second browser/device after the refresh interval and that payments/stock movements are retained in MySQL.
6. Back up staging and production before deploying each numbered migration. Promote only the reviewed migration files; do not run the setup script through a browser.

## Configuration

`config.php` reads the file set by `LANAY_ENV_FILE`, or `.env` beside the application when unset. The default environment is production, which requires an explicit DSN, database user, and password and never falls back to local MySQL defaults. Use `LANAY_ENVIRONMENT=development` only for local XAMPP. Supported settings:

| Variable | Purpose |
| --- | --- |
| `LANAY_DSN` | PDO DSN, normally `mysql:host=127.0.0.1;dbname=lanay;charset=utf8mb4` |
| `LANAY_DB_USER`, `LANAY_DB_PASSWORD` | Database login |
| `LANAY_SESSION_SECURE` | `auto` detects HTTPS, `1` always enables Secure cookies, `0` disables them for local HTTP only |
| `LANAY_ENV_FILE` | Optional absolute path to a private environment file outside the document root |
| `LANAY_OWNER_EMAIL`, `LANAY_OWNER_PASSWORD` | Initial owner account |
| `LANAY_WAITER_EMAIL`, `LANAY_WAITER_PASSWORD` | Initial waiter account |
| `LANAY_KITCHEN_EMAIL`, `LANAY_KITCHEN_PASSWORD` | Initial kitchen account |
| `LANAY_CASHIER_EMAIL`, `LANAY_CASHIER_PASSWORD` | Initial cashier account |

`.env` and `.env.example` are ignored by HTTP access rules; `.env` is ignored by Git. Never commit environment files, database exports containing customer/staff data, or production credentials.

## Staff access and permissions

Select a station from the home page and sign in with that staff account's email and password. Password hashes are verified server-side; PHP sessions use HttpOnly/SameSite cookies, session ID rotation, and a CSRF token for authenticated mutations. The API—not the selected HTML page—enforces roles:

- **Waiter:** place orders, serve ready orders, move tables and clear waiter calls
- **Kitchen:** advance tickets, change item availability and log waste
- **Cashier:** take payment, close shifts, record refunds and void unpaid orders
- **Owner:** manage menu/prices, staff, inventory/recipes, delivery requests, catering inquiries and settings; view discounts and reports

Create staff accounts from the Owner → Staff station. New passwords must be at least 12 characters.

## API overview

All responses are JSON. The browser uses the same-origin `api.php?action=...` endpoint.

| Method/action | Access | Purpose |
| --- | --- | --- |
| `GET session`, `POST login`, `POST logout` | Public / signed-in | Staff session lifecycle |
| `GET bootstrap?table=1` | Public table view / staff session | Menu, table, order and station data |
| `POST order`, `call`, `bill`, `feedback` | Public table / authorized waiter | Dine-in ordering requires `mode: "dine_in"` and a valid table |
| `POST status`, `move`, `close-calls` | Role-restricted staff | Order transitions and table operations |
| `POST menu-update`, `menu-create`, `setting` | Kitchen/owner or owner | Menu and restaurant settings |
| `POST payment`, `refund`, `void`, `shift-close` | Cashier (refund/void also owner) | Immutable payment records, discounts, change and shift reconciliation |
| `POST stock-add`, `waste`, `recipe-set` | Owner or kitchen for waste | Stock movements, recipe deductions and low-stock data |
| `POST staff-create`, `delivery-create`, `delivery-status`, `catering-create`, `catering-inquiry-update` | Owner | Restaurant operations and unified catering inquiry management |
| `POST customer-delivery`, `catering-inquiry` | Public customer forms | Delivery requires `mode: "delivery"`; catering quote requests include selected menu items and quantities |
| `POST delivery-request-status` | Owner | Confirm, prepare, dispatch, deliver, or decline customer requests |

Order creation uses an idempotency key and a database transaction. Menu availability, table existence, valid station transitions, payment totals, stock recipes and cash tender are checked server-side. Recipe quantities are configured under Owner → Inventory. The initial seed has no on-hand inventory or recipe deductions; configure real stock, thresholds and ingredient quantities before relying on automatic deductions or low-stock alerts.

Menu changes are validated before writes and commit atomically; duplicate item names within a category are rejected. Stock waste is recorded with its inventory movement in one transaction. Cashier shift summaries include only that cashier's cash sales and refunds since their previous close.

Customer ordering visibly distinguishes Dine in and Delivery. A table QR preselects Dine in, but the customer may switch to Delivery; Dine in requires the active table context from the QR. Delivery sends the menu cart with the customer's contact name, phone number and address to the Owner queue. It reserves no stock and does not calculate or collect a delivery fee/payment. Owner actions advance requests through Confirmed, Preparing, Out for delivery, and Delivered, or Declined; staff coordinate any fee or payment directly.

Catering is a quote application: customers choose menu dishes and quantities, then provide contact details, event date, guest count and requirements. Each submission is a separate inquiry and creates no automatic price, booking or payment. Online quote applications and staff-entered leads appear together in Owner → Catering with the requested menu, source, status and editable follow-up notes. Statuses are New/Pending, Contacted, Quoted, Confirmed and Declined. Inquiry details are visible only in the Owner station, and public endpoints cannot update requests or access Owner tools.

## Tests and checks

The focused API integration suite creates a temporary SQLite database from the shared MySQL schema, starts PHP's built-in server, and verifies authentication/roles, idempotent order placement, sold-out and stock checks, order transitions, discounts, tender/change, refunds/voids and table moves:

```powershell
php tests\run.php
```

For a deployed staging database, configure the three `LANAY_*` connection variables and run:

```powershell
php tests\mysql-smoke.php
```

PHP syntax checks:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Optional JavaScript syntax checks:

```powershell
Get-ChildItem -Recurse -Filter *.js | Where-Object { $_.Name -notin @('qrcode.js', 'logo.js') } | ForEach-Object { node --check $_.FullName }
```

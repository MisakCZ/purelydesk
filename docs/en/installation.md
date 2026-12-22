# Installation

This guide describes a clean development or test installation after cloning the project from GitHub. It does not assume any organization-specific infrastructure.

## Requirements

- PHP 8.4.1 or newer in PHP 8.x, matching `composer.json`.
- Node.js (asset builds): 20.19+ on 20.x or 22.13+ on 22.x (current Node 22 LTS recommended).
- Composer.
- MariaDB or MySQL.
- A web server for browser testing, for example Nginx or Apache.
- PHP extensions commonly required by Laravel, including:
  - `ldap`
  - `mbstring`
  - `openssl`
  - `pdo_mysql`
  - `fileinfo`
  - `ctype`
  - `json`
  - `tokenizer`
  - `xml`

## Clone the Repository

```bash
git clone https://github.com/MisakCZ/purelydesk.git
cd purelydesk
```

Use your fork's URL if appropriate. For an existing installation, use the [upgrade checklist](upgrade.md).

## Install PHP Dependencies

```bash
composer install
```

For production builds use `composer install --no-dev --optimize-autoloader`.

## Create the Environment File

```bash
cp .env.example .env
```

Edit `.env` and configure at least:

- `APP_URL`
- `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
- `LDAP_*` settings if LDAP login should be active
- `MAIL_*` settings if outgoing notifications should be active

Inbound reply processing is optional and experimental. Keep `HELPDESK_INBOUND_MAIL_ENABLED=false` unless you are explicitly testing Maildir delivery and reply routing.

The main ticket list shows `HELPDESK_TICKETS_PER_PAGE` tickets per page. The default is `15`. After changing this value in `.env` on an installation with cached configuration, run:

```bash
php artisan config:clear
```

Persistent browser login is optional. When `HELPDESK_REMEMBER_LOGIN_ENABLED=true`, the login form can show a "Stay signed in" checkbox backed by Laravel's standard remember-me cookie. `HELPDESK_REMEMBER_LOGIN_DEFAULT=false` keeps the checkbox unchecked by default. Remembered users are still loaded from the local synchronized `users` table and inactive users are blocked by the application middleware.

The web UI can periodically poll for unread ticket activity while the user is signed in. `HELPDESK_WEB_REFRESH_ENABLED=true` enables lightweight polling for the header activity indicator. `HELPDESK_WEB_REFRESH_INTERVAL_SECONDS` controls how often the unread activity badge is refreshed, and `HELPDESK_WEB_REFRESH_PAGE_CHECK_SECONDS` controls how often overview/detail pages check whether they should show a manual "Refresh page" prompt. The application does not automatically reload forms with user input.

## Generate the Application Key

```bash
php artisan key:generate
```

Never reuse a production `APP_KEY` between installations and never commit it to Git.

## Configure the Database

Create an empty MariaDB/MySQL database and a database user with privileges for that database.

Example values in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=helpdesk
DB_USERNAME=helpdesk
DB_PASSWORD=secret
```

## Run Migrations

```bash
php artisan migrate
```

## Seed Initial Data

```bash
php artisan db:seed
```

This step is required for normal use of the application. Seeders create the basic roles, ticket statuses, priorities, and categories required by the helpdesk workflow. Without these records, forms can show empty role, status, priority, or category lists and ticket creation may not be usable.

The base seeders are written to be idempotent, so they are safe to run again after cleaning or rebuilding a development database:

```bash
php artisan db:seed
```

If you need to restore only selected lookup tables, you can also run the individual seeders:

```bash
php artisan db:seed --class=RoleSeeder
php artisan db:seed --class=TicketStatusSeeder
php artisan db:seed --class=TicketPrioritySeeder
php artisan db:seed --class=TicketCategorySeeder
```

## Optional Local Demo Login Without LDAP

Production authentication is LDAP-based. For quick local evaluation after cloning the repository, you can enable an explicit local demo login. It works only when all of these conditions are true:

- `APP_ENV=local` or `APP_ENV=testing`
- `LDAP_ENABLED=false`
- `HELPDESK_DEMO_LOGIN_ENABLED=true`

The demo login is rejected outside local/testing environments, even if it is accidentally enabled in `.env`. Do not use it in production.

Example local `.env` values:

```env
APP_ENV=local
LDAP_ENABLED=false
HELPDESK_DEMO_LOGIN_ENABLED=true
```

Create the demo accounts with:

```bash
php artisan db:seed --class=DemoUserSeeder
```

The seeder creates these active local demo users:

- `admin@example.org` / `password`
- `solver@example.org` / `password`
- `user@example.org` / `password`

The demo users are created with `auth_source=local-demo` and assigned the matching `admin`, `solver`, or `user` role. The seeder also ensures the basic roles, ticket statuses, priorities, and categories exist. It is idempotent and does not delete existing users.

## Run Tests

Use a separate, uncached test checkout, a disposable APP_KEY and no live service configuration. Do not use the installation's MariaDB database or clear its configuration cache to run tests.

```bash
composer test-safety
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= MAIL_MAILER=array php artisan test
```

Tests should pass before you start changing the application.

## Local Development Server

For simple local testing you can use Laravel's built-in server:

```bash
php artisan serve
```

For LDAP and mail integration testing, configure `.env` to point to test services, not production services.

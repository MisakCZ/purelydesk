# Project rules

- Framework: Laravel
- Database: MariaDB
- Auth uses standard LDAP login
- UI: Blade templates, no SPA
- Keep code simple and conventional
- Do not add new packages unless explicitly requested
- Public and internal ticket comments must stay separate
- Ticket visibility must support public and restricted modes
- Prepare clean migrations, models, controllers, and policies
- Do not modify deployment/server config unless requested

## Tests

- Run the complete test suite with `composer test` in an isolated, uncached checkout. Tests refuse an existing cache and never clear it.
- Direct `php artisan test` runs are also guarded and must stop unless `APP_ENV=testing`, the database connection is `sqlite`, and its database is exactly `:memory:`.
- Never bypass the test database safety checks or run tests while `bootstrap/cache/config.php` exists.

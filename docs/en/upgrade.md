# Upgrading an existing installation

This is a manual checklist for an authorized administrator. For a new installation, use [Installation](installation.md). For server-specific settings, use [Deployment](deployment.md). Do not run these steps unattended or against production before testing the exact release in a separate environment.

## 1. Identify and validate the release

- Record the installed tag/commit, the approved target tag/commit, PHP and database versions, current migration status, and the storage layout.
- Use the approved release's exact Composer and npm lockfiles; do not resolve or update dependencies on a production server.
- Build assets in a clean checkout of the exact approved commit. Use a supported PHP runtime (8.4.1+ in 8.x) and the supported Node version from [Installation](installation.md). Check that source, lockfile hashes, package audits, CI and build artifact all match the release under review. Record the artifact checksum.
- The following are build and test commands for the **isolated build environment only**, not the installed application or its database:

```bash
composer validate --strict
composer audit --locked
composer audit --locked --no-dev
composer install --no-interaction --prefer-dist
test ! -e .env && test ! -f bootstrap/cache/config.php || exit 1
printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)" > .env
composer test-safety
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= MAIL_MAILER=array php artisan test
npm audit
npm ci --ignore-scripts --no-audit --no-fund
npm run build
```

The test checkout must have a disposable application key and no configuration cache. Never disable or bypass the database safety checks. Confirm the build includes the Vite manifest and referenced assets. Keep the approved build immutable.

## 2. Verify configuration and recoverability

Before any migration or switch:

- Prepare a separate DEV installation with isolated database, LDAP test identities, attachment storage and test-only mail delivery. Do not copy production credentials or personal data into a test environment.
- Take consistent, access-restricted backups of the database, private attachments, existing application files/assets, and environment configuration. Verify that restoration works in a separate environment. Record the backup identifiers, checksums, recovery point and available space.
- Keep the existing application key for an upgrade. Do not overwrite the environment file or run the demo or initial-data seeders on an existing installation.
- Confirm LDAP uses LDAPS or StartTLS with trusted certificates, a read-only search account, a stable directory identity and complete group DNs. Review the current [LDAP guidance](ldap.md).
- Verify production HTTPS, secure session cookies, private attachment storage and existing attachment paths. Keep demo login and development fallback disabled in production.
- Leave `HELPDESK_INBOUND_MAIL_ENABLED=false`. Incoming mail is experimental and needs separate validation and approval.
- Review migration files against the **installed** version and capture `php artisan migrate:status` on DEV. If upgrading an installation with pending migrations, test them on a representative isolated database before scheduling production.

## 3. DEV acceptance checklist

Record PASS, FAIL or NOT VERIFIED with the exact source SHA and artifact identifier; stop on a failed or unverified required item.

| Area | Expected result |
| --- | --- |
| Upgrade | Existing tickets, accounts, activities and attachments are retained; pending migrations behave as documented. |
| LDAP | Trusted TLS and ordinary users authenticate; invalid identities are rejected; changing roles and disabling an account behave as expected. |
| Sessions | Login/logout, expiration, remember-me policy and secure cookies behave as configured. |
| Authorization | Requester, unrelated user, solver, assignee and admin see only authorized tickets; public comments and internal notes stay separate. |
| Attachments | Authorized download and permitted image preview work for new and existing files; unrelated accounts cannot read them; storage remains non-public. |
| Notifications | Test recipients only; public events, reminders and batches are correct, internal notes do not generate external mail, and diagnostic logs do not disclose message content or secrets. |
| UI and scheduler | Administration, ticket forms, filters, activity view and both languages work; background jobs follow the approved configuration. |
| Inbound mail | Disabled; any future inbound trial is a separate task, not part of this acceptance. |

## 4. Authorized production update

Proceed only after DEV acceptance, verified backups and an agreed maintenance window. Disable or pause writes and scheduled/queued jobs using the site's approved maintenance procedure; confirm no jobs remain active. Keep the previous application, assets and configuration available for rollback.

1. Stage the exact approved release and matching build artifacts outside the live webroot. Prepare locked PHP dependencies with `composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist` in the release directory, not by running Composer updates against production.
2. Check release checksum, private storage mounts, permissions, environment values and the unchanged application key; retain only the intended site-specific branding. Verify the inbound mail setting is still off.
3. Review migration status and tested migration plan. Apply only pending, separately authorized migrations during the maintenance window. Do not run a fresh install, database seed, destructive reset or unconditional rollback.
4. Switch to the approved application/asset pair using the site's established procedure. Refresh framework caches in the new release and reload application workers as required by the established deployment method. Never use cache clearing to make an unsafe test run succeed.
5. Verify the installed revision, asset manifest, health, authorized login and representative operations. Examine application logs and pending job status without exposing secrets. Resume workers and normal access only after the checks pass.

Stop if the candidate SHA or checksum differs, a required audit or test fails, migration plans differ, backup recovery is unproven, account/attachment authorization is wrong, or logs indicate data loss or unexpected delivery.

## 5. Restore if the update fails

Keep maintenance mode active and prevent further writes or mail dispatch. If no schema or data changes occurred, switch back to the known previous application, assets and matching configuration, then verify availability and authorization. If migrations or data changes occurred, do not assume switching code back is sufficient: use the tested, approved restoration procedure for a consistent database and attachment recovery point. Preserve diagnostic evidence and document any data written after the backup; never silently discard it. Verify the restored version and service health before re-opening access or resuming jobs. Record the decision, time, backup and approval used.

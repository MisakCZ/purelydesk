# Security

This document summarizes baseline security recommendations for operating the helpdesk.

## Production Debug Settings

Use:

```env
APP_ENV=production
APP_DEBUG=false
```

Never run production with debug mode enabled. Debug output can expose paths, environment values, SQL errors, and other sensitive data.

## HTTPS

Use HTTPS in production. Login credentials, session cookies, ticket contents, comments, and attachment downloads must not travel over plain HTTP.

Set secure cookie options according to your deployment and reverse proxy setup.

## LDAP Security

Use LDAPS or StartTLS in production:

```env
LDAP_ENCRYPTION=ldaps
```

or:

```env
LDAP_ENCRYPTION=starttls
```

Use a read-only LDAP bind account. Do not use a privileged admin account for LDAP search.

The operating system must trust the certificate authority used by the LDAP server certificate.

## Secrets

Do not commit real secrets to Git:

- production `APP_KEY`
- database passwords
- LDAP bind password
- SMTP password
- private server names or internal hostnames

The `.env` file must not be versioned. Keep `.env.example` generic and safe.

## Attachments

Attachments are stored outside the public webroot and served through controller actions. Download and preview actions must check ticket permissions before returning a file.

Do not expose attachment storage as a public directory.

## Ticket Visibility Rules

The application supports:

- `public`: visible to authenticated users according to policy.
- `internal`: visible to requester, solvers, and admins.
- `private`: visible to requester, assignee, and admins.

Watcher records never automatically grant access to private tickets.

Admins can see all tickets, but admin visibility does not automatically mean admins receive every notification. Notification recipient selection is handled separately.

## Resolved Ticket Workflow

Solvers and admins can mark a ticket as `resolved`. The requester can then confirm the resolution or report that the problem still persists. If the requester does not respond before the configured `auto_close_at` deadline, the scheduled command can close the ticket automatically.

Configure the grace period with:

```env
HELPDESK_RESOLVED_AUTO_CLOSE_DAYS=5
```

Run Laravel's scheduler in production so `helpdesk:close-resolved-tickets` can process due resolved tickets. The command ignores archived tickets, writes ticket history, and uses the same permission-filtered notification rules as other ticket events.

## Backups

Back up:

- database
- non-public attachment storage
- production environment configuration stored outside Git

Encrypt backups if they contain ticket content, personal data, or attachments.

## Dependency Updates

Review and update dependencies in an isolated maintenance branch, then validate the exact lockfiles and run the test suite. On production, install only an approved release's locked dependencies; do not run `composer update`. See [Upgrading](upgrade.md).

### Content limits and mail diagnostics

Ticket descriptions, comments, notes and announcements allow up to 16,000 characters per input. Announcement HTML is parsed and rebuilt from an allowlist; sanitized output over 65,000 bytes is refused. Incoming mail is limited to 26 MiB of raw input, 12 nested MIME levels below the root and 100 parts including containers. The 16,000-character limit also applies to inbound comment text. Mail failure logging records a fixed event and, where useful, the exception type rather than the exception message or mail content. Existing logs and historical diagnostic records are unchanged.

### Continuous checks

GitHub CI checks pushes to `main` and pull requests targeting `main` or `maintenance/sec-*`. It uses read-only repository access, no persistent checkout credentials, pinned Actions, and no deployment environments or application secrets. It checks the committed diff, audits the locked Composer and npm dependencies, runs the test database safety checks and isolated PHP tests, and compares two frontend builds from the same lockfile and Node version. A failed or unavailable registry audit blocks CI; inspect the detailed output in a trusted, private checkout with `composer audit --locked` and `npm audit`. CI does not publish detailed audit reports.

The Dependabot configuration proposes weekly Composer, npm and Actions updates for the default branch once the configuration is merged there. Review its pull requests; the configuration does not enable auto-merge or change repository settings. Keep the standard test application on SQLite `:memory:` with synthetic fixtures and the in-memory mail transport. Repeated-reply and ticket-matching tests do not prove concurrency on MariaDB; verify that separately with two workers in a separately authorized disposable environment before enabling inbound production mail.

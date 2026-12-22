# Changelog

All notable changes to PurelyDesk will be documented in this file.

The format is inspired by Keep a Changelog.

## Unreleased

[Český přehled připravovaného vydání](docs/cs/release-notes.md)

### Added

- Ticket activity overview, read states and lightweight change notifications.
- Optional batching of outgoing ticket notifications and waiting-status reminders.

### Changed

- Improved text formatting, attachment handling, dashboard views and Czech/English localization.
- Strengthened sign-in, session, directory identity and file handling.
- Refreshed locked dependencies; improved automated checks, isolated test database safeguards and reproducible asset builds.
- Updated installation and upgrade guidance.

### Upgrade notes

- See the [manual upgrade checklist](docs/en/upgrade.md) before updating an existing installation.
- Inbound e-mail remains experimental and disabled by default; validate it separately before enabling.
- This candidate does not add MFA and does not claim OWASP ASVS L2 compliance. Automated checks do not replace validation in the target environment.
- This section describes proposed changes; no release version is assigned until approval.

## 0.1.0 - Initial public release

### Added

- Laravel-based ticket workflow.
- LDAP authentication with local user profile synchronization.
- Role model with user, solver, and admin roles.
- Ticket visibility levels: public, internal, and private.
- Ticket comments and separate internal notes.
- Attachments for tickets and public comments.
- Protected attachment preview and download.
- Resolved-ticket workflow with requester confirmation and automatic closing.
- Expected resolution deadline workflow.
- Outgoing e-mail notifications.
- Experimental Maildir-based inbound reply processing.
- Local demo login for local/testing environments.
- Czech and English UI localization.
- GitHub Actions CI.

### Notes

- Inbound e-mail processing is experimental and limited to public comments on existing tickets.
- Inbound e-mail does not create new tickets, change workflow state, or import attachments.

# Changelog

## 0.2.0 — unreleased

### Added

- Feed health, last success, failure details and next retry time in Manage feeds.
  Administrators can queue one refresh or retry without waiting for backoff.
- OPML 1.0 and 2.0 preview, selective import and OPML 2.0 export with optional
  RSS+ settings. Folder names become tags.
- Same-subscription duplicate detection and a read-only duplicate audit.
- Native ARM64 CI for branch pushes and pull requests, including a cold restore
  from the previous release. Image publication remains restricted to release tags.

### Changed

- Feed failures back off from 15 minutes to 24 hours. Failed fetches keep the
  last good articles and success time. First automatic fetches are batched.
- The subscription editor has responsive controls, clearer keyboard focus and
  improved light and dark theme contrast.
- Articles without usable dates retain a stable first-seen time. Publisher
  identifiers remain primary. Different identifiers match only with a
  matching normalized URL, title and genuine timestamp. No historical cleanup.
- SQLite gains feed health fields, a subscription and publication index,
  and article timestamp provenance. Pruning uses batches of 250.

### Security and compatibility

- Feed, diagnostic, metadata and thumbnail downloads use the same public-only
  HTTP policy, validated redirects, connection pinning, TLS and size limits.
  Private network feeds and DTDs are blocked. Literal HTML in CDATA is accepted.
- Thumbnail formats and dimensions are checked before storage. SVG is excluded.
- Health probes use /up without refreshing subscriptions. Installation checks
  the effective bind address when HTTP administration is enabled.
- Updated league/commonmark to 2.11.1. The runtime build updates Alpine
  packages and CI checks the BusyBox security patch level.

Before upgrading, read [the migration and rollback guide](docs/UPGRADE.md)
and [security policy](SECURITY.md).

## 0.1.0

Initial ARM64 release with file-based subscriptions, browser administration,
SQLite article storage and a persistent per-installation encryption key.

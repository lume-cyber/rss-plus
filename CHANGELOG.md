# Changelog

## 0.3.0 — unreleased · The Reading Experience

### Security

- Updated egulias/email-validator from 4.0.5 to 4.0.7 for SMTP input handling
  and Unicode validation costs, and league/commonmark from 2.11.1 to 2.12.0
  for bounded Embed fetching.
- Updated nette/utils from 4.1.6 to 4.1.7 to address excessive CPU use in
  string transliteration. See the [dependency review](docs/PRE-RELEASE-AUDIT.md).

### Qualification

The [Pi 4 exception](docs/PHASE-6D.md) covers only the missed individual
read/unread latency target. SQLite continues to use DELETE and FULL.
The public reader, all four layouts and existing subscription files remain supported.

### Added

- Optional local reader profile with CLI setup, recovery, HTTPS sessions
  and private-only access. Public reading remains the upgrade default.
- Manual or optional on-open read marking, filtered bulk confirmation,
  Today, Unread, Recently Read, Bookmarks and Read Later.
- Persistent folders, unread totals, local time zones, theme, density,
  text size, ordering and layout overrides.
- Optional reading panel with previous and next navigation, shortcuts,
  mobile full-screen reading and bounded publisher-supplied text.
- Isolated benchmarks and native ARM64 upgrade and restore checks from 0.2.0.

### Changed

- Stable timestamp and ID ordering, cursor pagination with legacy page
  links, literal search, responsive layouts and higher contrast controls.
- One short-lived count cache per reader with revision and day checks.
  Pruning commits deletions and revision changes together.
- Thumbnail access now runs through Laravel. Remove any old direct static
  storage mapping and purge edge caches before enabling private reading.

### Upgrade

Back up the stopped instance and preserve the encryption key and
administrator credentials. Four additive migrations introduce personal
state and feed content. See [upgrade and rollback](docs/UPGRADE.md).

## 0.2.0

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

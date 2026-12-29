# RSS+ v0.2.0 release notes (archived draft)

RSS+ now shows when a feed last worked, what failed and when it will retry.
Use **Refresh** or **Retry** in Manage feeds to request an earlier update.
Reader pages continue to show cached articles while publishers are unavailable.

Move subscriptions with **Import OPML** and **Export OPML**. Review the
preview before saving. Import keeps existing settings. Tags, colors and
hidden status can round-trip between RSS+ installations.

The reader also handles undated RSS and Atom entries, suppresses matching
stories published under different GUIDs and improves small-screen and
dark-theme controls. Existing duplicates remain in place. The command
`php85 artisan rss:audit-duplicates` reports possible matches without edits.

## Before installing

- Target platform is Linux ARM64. Planned image is
  `ghcr.io/lume-cyber/rss-plus:0.2.0`. Use it only after publication.
- Back up your stopped installation including its SQLite files, encryption
  key, subscriptions, thumbnails and environment. Startup applies three
  additive migrations. Roll back with the complete pre-upgrade snapshot.
- Private-network feeds, DTDs, insecure HTTPS redirects and oversized
  responses are blocked. The default feed limit is 8 MiB. Some thumbnails
  may be skipped. OPML folders become flat tags.
- Review [installation](../README.md), [upgrade and recovery](UPGRADE.md),
  [fetch restrictions](FETCHING.md) and [OPML compatibility](OPML.md).

No changes to your reverse proxy are required if it already forwards the
original HTTPS scheme and its exact address is trusted by RSS+. Verify
authentication after the upgrade.

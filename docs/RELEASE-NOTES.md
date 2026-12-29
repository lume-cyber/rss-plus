# RSS+ v0.3.0 · The Reading Experience

Keep the familiar public reader or sign in to a personal workspace.
Card, Grid, List and Compact are all available with or without the
reading panel. Open **Read here** for a preview, use J and K to move
between stories, or choose the publisher link. Press ? in the panel
for keyboard help.

## Highlights

- Follow unread stories across devices. Mark one article or confirm a
  filtered selection. On-open marking is optional.
- Organize feeds in multiple personal folders without editing subscription
  tags. Choose layouts by feed or folder, set a local time zone for Today
  and adjust theme, text size, reading width, density and thumbnails.
- Keep Bookmarks and Read Later separately. Saved excerpts survive normal
  article pruning and feed removal.
- Search for literal text, move through stable pages and see unread totals
  with a bounded cache that refreshes after library changes.

## Dependency security

EmailValidator 4.0.7, CommonMark 2.12.0 and Nette Utils 4.1.7 address
four advisories involving email validation, embedded content fetching
and string processing. No new packages or configuration changes are required
for these fixes.
Use the matching release image or install from the committed Composer
lockfile. The feed reader still displays escaped publisher text.

## Before upgrading

Back up the stopped storage directory, environment file and Compose
configuration. Preserve the installation key and administrator hash.
Use the matching v0.3.0 image and Compose file. The application applies
four additive migrations. Public reading stays enabled by default.

Provision the optional profile with the interactive account command.
Reader access requires HTTPS outside explicit loopback development.
Remove direct storage aliases and purge old public caches before enabling
private mode. Rolling back to v0.2.0 restores public behavior.

## Limits

One personal profile per installation. Authenticated readers can access
publisher-supplied feed text up to 32 KiB per article, with 1 MiB of
writes per refresh and a default 128 MiB text budget. No web scraping
or full-page archive. Public previews and older articles use excerpts.
Saved copies retain bounded excerpts. Devices reconcile while visible
and on focus, so remote changes can take up to the next 30-second check.

[Upgrade and rollback](https://github.com/lume-cyber/rss-plus/blob/rssplus-v0.3.0/docs/UPGRADE.md) ·
[Reader setup](https://github.com/lume-cyber/rss-plus/blob/rssplus-v0.3.0/docs/READER-ACCOUNT.md) ·
[Changelog](https://github.com/lume-cyber/rss-plus/blob/rssplus-v0.3.0/CHANGELOG.md)

## Raspberry Pi qualification

The public reader stays available by default. An administrator can
separately enable a personal profile and restrict anonymous access.
The panel displays sanitized feed text. R toggles read state, B bookmarks,
L toggles Read Later and Escape closes the panel. Letter shortcuts can be disabled.
Cursor navigation retains older page links.

On a one-core Pi 4 with 8 GB running DietPi ARM64, 100 feeds and
10,000 articles, reader, grouped unread and search passed. Read/unread
p95 failed the original target below 150 ms. A v0.3.0 exception applies
only to this latency result on this setup. DELETE/FULL measured 114.95 ms
median, 212.56 ms p95 and 262.40 ms maximum, with 38/200 misses and
zero operation failures. No replacement threshold or durability change.
[Full comparison](https://github.com/lume-cyber/rss-plus/blob/rssplus-v0.3.0/docs/PHASE-6D.md).

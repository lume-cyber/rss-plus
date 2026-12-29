# RSS+

A lightweight, self-hosted RSS reader for Raspberry Pi, Orange Pi,
DietPi and other ARM64 Linux systems.

An independently maintained fork of [DanB/RSS](https://codeberg.org/danb/rss).

## Features

- Browser-based subscription management.
- Add, edit, remove and categorize feeds.
- Password-protected administration.
- Custom feed names, tags and colours.
- Search, thumbnails and multiple reading layouts.
- Automatic feed retrieval.
- Persistent SQLite storage.
- Optimized container startup.
- Unique per-installation encryption keys.
- Automated ARM64 builds and tests.

## v0.3.0 · The Reading Experience

Public reading remains enabled by default. This version adds
one local profile, a separate sign-in at `/reader/login` and an optional
private-only mode. Follow the [installation, access and recovery guide](docs/READER-ACCOUNT.md)
before changing visibility. The released 0.2.0 image does not enforce these settings.

In the authenticated workspace, use All Articles, Today, Unread and
Recently Read to browse your feeds. Bookmarks and Read Later share a
private copy when you use both collections and retain it through normal pruning. See the [personal
library guide](docs/PERSONAL-LIBRARY.md) for bulk marking, storage limits,
synchronization and retention. The [personal sidebar](docs/PERSONAL-LIBRARY.md#folders-and-navigation) adds folders, unread counts, layout overrides, appearance settings and local-day filtering.

Choose **Read here** to preview excerpts or read publisher-supplied feed
text when signed in. See the [reading panel guide](docs/READING-PANEL.md)
for keyboard commands, marking preferences, privacy and storage limits.

## Feed management and compatibility

Use **Import OPML** in Manage feeds to preview and select subscriptions,
or **Export OPML** to download your list. See [OPML limits, categories
and RSS+ settings](docs/OPML.md).

RSS+ now checks new GUIDs for duplicate articles within each subscription.
Run `php artisan rss:audit-duplicates` to report existing candidates without
changing them. See [matching rules and limitations](docs/DEDUPLICATION.md).

RSS+ records refresh failures and shows retry times in
Manage feeds. Cached articles remain readable after failures, subject to
normal retention. Retries start at 15 minutes and double up to 24 hours.
A successful fetch clears the failure count. Scheduled checks run every
five minutes, so the actual retry may occur after the displayed time.

Only public HTTP and HTTPS destinations are supported. Private-network
subscriptions, unsafe redirects and XML document types are blocked.
Review the [outbound request policy and compatibility notes](docs/FETCHING.md)
before upgrading.

Feed downloads default to 8 MiB each. For larger subscriptions, set
RSSPLUS_FEED_MAX_BYTES in .env.rssplus to a positive byte count. Raising
this limit increases memory use during XML parsing. Daily pruning now
processes expired posts in batches of 250.

Upgrading from v0.2.0 adds personal library tables and a bounded text store.
Read [upgrade and rollback](docs/UPGRADE.md) before changing the image.
See [changes](CHANGELOG.md) and the [security policy](SECURITY.md).

GitHub Actions builds and tests ARM64 images on branch pushes and pull
requests. Only release tags can publish an image.

## Requirements

- 64-bit ARM Linux (aarch64).
- Docker Engine and the Compose v2 plugin with up --wait and config --format json.
- Git and an available TCP port.

The target is a Raspberry Pi 4 or similar ARM64 system with DietPi or Debian.

No host installation of PHP, Node.js, SQLite or a web server is required.

## Raspberry Pi qualification

The [four physical trials](docs/PHASE-6D.md) passed the personal reader,
unread SQL and search targets. Individual read/unread changes can pause
while SQLite commits. On the tested Pi 4 the pooled DELETE/FULL p95 was
212.56 ms. The original target below 150 ms failed and has a narrowly
approved v0.3.0 exception. No durability setting changed.

## Fresh installation

The v0.3.0 tag and image are release targets. Wait for publication before
using these commands. For an existing installation follow the upgrade guide.
Use a Docker-authorized account and a private directory. Verify the host
reports aarch64 and that Docker Compose is available.

    uname -m
    docker compose version
    git clone --branch rssplus-v0.3.0 --depth 1 https://github.com/lume-cyber/rss-plus.git
    cd rss-plus
    ./install.sh

For a digest-pinned installation follow the [ARM64 installation checklist](docs/INSTALL.md).
Choose a free port. The interactive installer offers a local administrator
password of at least 12 characters. Non-interactive setup leaves management
disabled by default. The installer retains an existing .env.rssplus, including
any pinned image. Confirm startup and substitute your chosen port below.

    docker compose --env-file .env.rssplus ps
    curl -fsS -o /dev/null http://127.0.0.1:5280/up

The default ./data bind mount persists the database, feeds.txt, thumbnails
and app/.rssplus-app-key. Keep this directory on local storage. Never share
it between running instances or bake it into an image.

## Access

Default reader URL: http://localhost:5280

Feed management: http://localhost:5280/manage/feeds

For remote access through an encrypted SSH tunnel:

    ssh -N -L 127.0.0.1:5280:127.0.0.1:5280 user@dietpi-host

Replace the username, host and port as required.

## Configuration

Settings are stored in .env.rssplus.

Defaults:

- Localhost-only access.
- One CPU core equivalent.
- Hourly feed refresh.
- 30-day article retention.
- Automatic container restart.

For Caddy keep the backend on loopback, set RSSPLUS_ADMIN_ALLOW_HTTP=false
and list only exact proxy addresses in RSSPLUS_TRUSTED_PROXIES.
See the [DietPi plan](docs/UPGRADE.md) for proxy checks. Do not expose
a backend that trusts forwarded headers directly to the LAN.

Administration over a network requires HTTPS with correctly configured
trusted proxies, or a localhost-only installation accessed via SSH.

Reading is public by default. For private-only access use the
[account guide](docs/READER-ACCOUNT.md) and verify a signed-out browser
cannot access existing thumbnail URLs. Avoid exposing the backend directly.

| Variable | Default | Effect |
| --- | --- | --- |
| RSSPLUS_READER_ENABLED | false | Enable one local reader account alongside public access |
| RSSPLUS_PUBLIC_READER_ENABLED | true | Set false to require sign-in and enable the workspace |
| RSSPLUS_READING_STORAGE_BYTES | 134217728 | Extended text budget in bytes. Zero stops new body writes |
| RSSPLUS_RETENTION_DAYS | 30 | Live article retention. Saved excerpts survive pruning |
| RSSPLUS_FEED_MAX_BYTES | 8388608 | Per-feed response limit |

Recreate the service after environment changes. The existing installer
retains the pinned image. Follow the [v0.2.0 upgrade plan](docs/UPGRADE.md)
to change versions. The [qualification report](docs/PHASE-6.md) covers
performance, accessibility and the [isolated Pi procedure](docs/PI-BENCHMARK.md).

## Maintenance

Check status:

    docker compose --env-file .env.rssplus ps

Stop:

    docker compose --env-file .env.rssplus stop

Start:

    docker compose --env-file .env.rssplus up -d

Use the [cold backup and recovery procedure](docs/UPGRADE.md) before
upgrades. OPML exports contain subscription metadata only.

## Known limitations

- A single administrator manages subscriptions. Public mode exposes feed URLs,
  including hidden subscriptions. The optional reader profile is shared by its signed-in devices.
- Only public HTTP(S) feeds are supported. Some XML and image formats are
  rejected. DNS delay may exceed the HTTP budget. See [fetch policy](docs/FETCHING.md).
- Existing duplicates remain. Undated entries with different identifiers
  stay separate. See [matching rules](docs/DEDUPLICATION.md).
- OPML import flattens folders and accepts up to 500 subscriptions per file.
- One queue worker limits concurrency. Large imports and thumbnail jobs can
  delay updates. Initial checks start up to ten new feeds per automatic pass.
- ARM64 is the release target. A CPU quota limits compute, not memory or
  disk use. Monitor SQLite growth, backups, logs and thumbnail storage.

## Attribution and license

RSS+ builds on DanB/RSS by Dan Brown.

The original project documentation is preserved in
[docs/UPSTREAM.md](docs/UPSTREAM.md).

Released under the [MIT License](LICENSE).

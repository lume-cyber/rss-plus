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

## v0.2.0 development notes (unreleased)

Use **Import OPML** in Manage feeds to preview and select subscriptions,
or **Export OPML** to download your list. See [OPML limits, categories
and RSS+ settings](docs/OPML.md).

RSS+ now checks new GUIDs for duplicate articles within each subscription.
Run `php artisan rss:audit-duplicates` to report existing candidates without
changing them. See [matching rules and limitations](docs/DEDUPLICATION.md).

The development branch records refresh failures and shows retry times in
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

The upgrade adds feed health columns to SQLite. Back up the data directory
before upgrading. The installation instructions below still target v0.1.0.

GitHub Actions builds and tests ARM64 images on branch pushes and pull
requests. Only release tags can publish an image.

## Requirements

- 64-bit ARM Linux (aarch64).
- Docker Engine and Docker Compose.
- Git and an available TCP port.

Tested on Raspberry Pi 4 with DietPi and Debian 12.

No host installation of PHP, Node.js, SQLite or a web server is required.

## Installation

    git clone --branch rssplus-v0.1.0 --depth 1 https://github.com/lume-cyber/rss-plus.git
    cd rss-plus
    ./install.sh

Choose an available port and optionally configure an administrator password.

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

For LAN reader access, set RSSPLUS_BIND_IP to your server's LAN IP
and set RSSPLUS_ADMIN_ALLOW_HTTP=false before recreating the container.

Administration over a network requires HTTPS with correctly configured
trusted proxies, or a localhost-only installation accessed via SSH.

The reader itself is not password-protected. Do not expose RSS+
directly to the public internet.

## Maintenance

Check status:

    docker compose --env-file .env.rssplus ps

Stop:

    docker compose --env-file .env.rssplus stop

Start:

    docker compose --env-file .env.rssplus up -d

Back up the data directory and .env.rssplus securely while the
container is stopped.

To upgrade, first back up your data and change RSSPLUS_IMAGE to the
desired published release version. Then run:

    docker compose --env-file .env.rssplus pull
    docker compose --env-file .env.rssplus up -d --wait

Do not delete the data directory to retain your feeds, database,
thumbnails and installation encryption key.

## Known limitations

- Single administrator, no multi-user accounts.
- Feed validation and error reporting need improvement.
- Existing duplicates remain available. See the [article matching and audit policy](docs/DEDUPLICATION.md).
- No OPML import or export yet.
- ARM64 is the initial release architecture.

## Attribution and license

RSS+ builds on DanB/RSS by Dan Brown.

The original project documentation is preserved in
[docs/UPSTREAM.md](docs/UPSTREAM.md).

Released under the [MIT License](LICENSE).

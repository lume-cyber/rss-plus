# RSS+ personal reader · v0.3.0

The public reader remains the default. One optional local profile can sign
in at `/reader/login` and use `/reader`. The profile has no administrative
permissions. The separate HTTP Basic credentials for `/manage` do not sign
anyone into the reader.
See the [personal library guide](PERSONAL-LIBRARY.md) for reading history, bookmarks and Read Later.

## Installation and safe setup

Use a verified v0.3.0 build. The published 0.2.0 image ignores these
settings and serves public content. An existing environment file may still pin that release. Never rely on new settings alone to secure an older image.

1. Back up the stopped storage volume and environment file. Keep the
   installation key, SQLite database, feeds.txt and thumbnail files together.
   Protect the backup, which can contain password hashes and sessions.
2. For an isolated source build, install the locked dependencies, build the
   frontend and build the development image on an ARM64 Docker host.

   ```sh
   docker buildx build --platform linux/arm64 --load -f docker/Dockerfile -t rss-plus:reader-test .
   ```

   Use a separate checkout, unused port and empty data directory for tests.
   Copy `.env.rssplus.example` to a new `.env.rssplus` for a fresh instance.
   Keep the file private. Set `RSSPLUS_IMAGE=rss-plus:reader-test` for this build.
   The container runs the additive readers migration on startup. Bare PHP
   installations run `php artisan migrate` and rebuild cached config and routes.
3. Terminate HTTPS at the trusted edge. Keep the application port on loopback
   or an isolated network. Set `RSSPLUS_TRUSTED_PROXIES` to the exact addresses
   of the proxy peers seen by Laravel. The edge must replace untrusted
   forwarding headers. Do not expose the backend port directly.
4. Leave public reading enabled during verification **only on an already
   public site or behind a restricted edge**. For a new private installation,
   isolate the instance first or start directly in private-only mode.
   Set these values in the Compose environment file for a dual-access site.

   ```dotenv
   RSSPLUS_READER_ENABLED=true
   RSSPLUS_PUBLIC_READER_ENABLED=true
   ```

5. Start the development instance and provision the local profile through a
   terminal. Run Artisan as the application user. No password belongs in
   Compose, command arguments, shell history, chat or logs.

   ```sh
   docker compose --env-file .env.rssplus up -d --wait
   docker compose --env-file .env.rssplus exec --user www rss-plus php85 artisan rss:reader create
   docker compose --env-file .env.rssplus exec --user www rss-plus php85 artisan rss:reader status
   ```

   Enter the hidden username and the password twice. Use 1–64 ASCII letters,
   digits, periods, hyphens or underscores, starting with a letter or digit.
   Names are lowercased. Choose a unique password of 12–72 bytes. The CLI
   requires a terminal and refuses visible password fallback. There is no
   public registration, email recovery or default password.
6. Verify HTTPS login, feed and tag navigation, search, pagination and logout.
   Check all four layouts. The workspace inherits the browser's existing
   `post-format` choice until a profile layout is saved. Select
   Appearance & timezone to set the default. Feed and folder overrides
   each fall back to that default. Public preferences remain separate.

## Private-only checklist

| Public reader | Workspace flag | Effective access |
| --- | --- | --- |
| true | false | Public reading only, the upgrade default |
| true | true | Public reading and optional sign-in |
| false | true or false | Sign-in required. Disabling public reading implies an enabled workspace. |

To switch to private-only, set `RSSPLUS_PUBLIC_READER_ENABLED=false` and
recreate the service with `docker compose --env-file .env.rssplus up -d --wait`.
A restart alone does not apply new Compose variables. Verify status and
sign in before opening the edge. Without a profile, private mode remains
closed. Run the local create command even while web access is disabled.
Use reset for a disabled or existing account. Keep local console access.

The supplied image no longer creates a public storage symlink and rejects
an existing public/storage mapping on startup. For custom hosts remove
any legacy **symlink only**, preserving the target data. Never alias storage
into the web root. Route thumbnail requests through Laravel, including URLs
ending in image extensions. Run the status check before enabling access.
Remove any edge rule that serves or caches storage directly. Purge prior
public caches, including cached pages and images. Previously downloaded
content cannot be recalled.

From a signed-out browser, verify that /, /t and /f article pages lead to
login and that /feed, /reader/feed/{id} and an actual
/storage/thumbs/{feed}/{post}.png URL return no data. Test direct links,
Inertia requests and the browser Back button. Authenticated thumbnails
require a matching post and configured subscription. The public feed status
endpoint stays closed in private mode. Public administration remains subject
to its separate enablement and authentication policy.

## Account maintenance

Use the same Compose exec prefix as above or run these in an isolated source
checkout as the application user.

| Command | Effect |
| --- | --- |
| `php artisan rss:reader status` | Show effective modes and profile readiness. Also check for an unsafe public/storage mapping. |
| `php artisan rss:reader create` | Create the one profile. Existing profiles cannot be overwritten. |
| `php artisan rss:reader reset` | Choose a new password, re-enable the account and revoke prior sessions. |
| `php artisan rss:reader reset --rename` | Replace both username and password when the username is lost. |
| `php artisan rss:reader revoke` | Invalidate all current sign-ins without changing the password. |
| `php artisan rss:reader disable` | Confirm and disable the account, revoking sessions. A private site stays closed until reset. |

Sign out ends the current session. Reset, disable and revoke change an
authentication version checked on protected requests. After restoring a
backup or before temporarily disabling the workspace, revoke old sessions.
File sessions default to 120 minutes. Workspace page visits renew activity.
Background thumbnail and status requests do not renew the reader idle timer.
The login form throttles five failed attempts per name and source or
15 across names from one source per minute. Check proxy configuration if
unrelated clients share a rate limit or HTTPS requests receive 403.

HTTPS is required outside explicit local development. For source previews
only, use `APP_ENV=local`, `RSSPLUS_READER_ALLOW_HTTP=true` and a server
bound to 127.0.0.1. The exception requires a direct loopback client and
loopback host. The supplied Compose service does not enable it. Never
publish a development listener. Reader and admin HTTP exceptions are separate.

## Upgrade and rollback

Four migrations add personal state and bounded text storage. Existing
articles, feeds and thumbnail paths stay intact. The authenticated session guard uses the existing
application key. Replacing that key breaks existing cookies. For rollback,
close the edge first, restore a matching cold backup and image, then check
access before reopening. Older versions do not implement private reading.

## Activation after upgrade

For a public-only upgrade leave the workspace disabled. To add personal
reading later, enable the workspace over HTTPS, recreate only the RSS+
service and use the interactive create and status commands above. Confirm
sign-in from another browser before separately deciding whether to disable
public reading. Recheck signed-out article and thumbnail access after
each change. [Return to the upgrade checks](UPGRADE.md).

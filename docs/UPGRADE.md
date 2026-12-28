# RSS+ v0.2.0 to v0.3.0 upgrade and rollback

Use this plan only after release approval and publication. It targets the
DietPi checkout at `/opt/rss-plus-secure`. It assumes Compose service
`rss-plus`, an existing private Caddy edge and one local storage bind
mount. These are planning assumptions. The live host, Caddyfile and
production storage were not inspected. Stop if the service, project name,
paths or ownership differ. Do not change other services or the shared
proxy as part of this procedure.

**Visibility warning.** The old image always serves public content.
Keep a restricted edge during testing and rollback. Never rely on a
v0.3.0 environment flag to protect a v0.2.0 container. Preserve administrator
credentials. Create the separate reader profile only after migration.

## 1. Inventory and stage without downtime

Use the installation owner's Docker-authorized account. Do not run this
procedure from a development checkout. In one Bash session, use the same
Compose project name, overrides and environment file as the existing
service. The examples assume no extra overrides. Avoid printing the full
resolved environment, which includes the password hash.

    set -euo pipefail
    umask 077
    cd /opt/rss-plus-secure
    dc() { docker compose --env-file .env.rssplus "$@"; }
    uname -m
    dc config --quiet
    dc ps rss-plus
    systemctl is-active jellyfin
    test "$(uname -m)" = aarch64
    test "$(docker inspect -f '{{.State.Health.Status}}' "$(dc ps -q rss-plus)")" = healthy
    test "$(dc ps -q rss-plus | wc -l)" -eq 1
    id_before=$(dc ps -q rss-plus)
    test -n "$id_before"
    test "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/app/storage"}}{{.Type}}{{end}}{{end}}' "$id_before")" = bind
    old_image=$(docker inspect --format '{{.Image}}' "$id_before")
    data=$(docker inspect --format '{{range .Mounts}}{{if eq .Destination "/app/storage"}}{{.Source}}{{end}}{{end}}' "$id_before")
    test -n "$data"
    test -d "$data"
    df -h "$data" "$HOME"
    docker image inspect "$old_image" --format '{{.Architecture}} {{.Id}}'

Confirm the mount is a bind directory on local storage, with space for a
cold backup, a restored copy, both images and SQLite temporary files.
Keep the old image available. Record the old image reference and digest,
published loopback port, project and network names, external hostname,
retention, thumbnail setting and current health. Check pending jobs and
allow the worker to drain. Capture article, subscription and thumbnail
counts privately. Save an OPML export only if supported by the old version.

Review the installed Compose file against the release version. Stage the
reviewed file outside the live directory. Preserve custom mounts, network,
CPU, service name, port and Caddy integration. Use the new Compose environment mapping for
RSSPLUS_READER_ENABLED, RSSPLUS_PUBLIC_READER_ENABLED and
RSSPLUS_READING_STORAGE_BYTES. The defaults are false, true and 134217728.
Allow space for SQLite overhead and up to 128 MiB of additional body text.
Leave the reader public only where that is already intended.
Ensure no exported shell variable overrides the chosen image or data path.
Stage the approved image by digest and verify linux/arm64. For example,
after setting NEW_IMAGE to the published, verified image reference:

    [[ ${NEW_IMAGE:?immutable image required} =~ ^ghcr.io/lume-cyber/rss-plus@sha256:[0-9a-f]{64}$ ]]
    [[ ${REVISION:?published release commit required} =~ ^[0-9a-f]{40}$ ]]
    docker pull "$NEW_IMAGE"
    test "$(docker image inspect -f '{{.Os}}/{{.Architecture}}' "$NEW_IMAGE")" = linux/arm64
    test "$(docker image inspect -f '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$NEW_IMAGE")" = "$REVISION"
    docker image inspect "$NEW_IMAGE" --format '{{.Os}}/{{.Architecture}} {{.Id}}'

## 2. Cold backup and rehearsal

Schedule a maintenance window and stop RSS+ alone. Keep the Caddy service
running. Use a private backup directory outside the checkout and storage
mount. Preserve any external APP_KEY separately in its secret store. Do
not generate a replacement key. If a command fails, keep the old configuration
and data together and investigate before proceeding.

    backup=$(mktemp -d "$HOME/rssplus-backup.XXXXXXXX")
    cp -p .env.rssplus compose.yml "$backup/"
    printf '%s\n' "$old_image" > "$backup/image-id"
    docker image save -o "$backup/old-image.tar" "$old_image"
    dc stop -t 90 rss-plus
    test "$(docker inspect -f '{{.State.Running}}' "$id_before")" = false
    docker run --rm --network none --user www --entrypoint tar \
      --mount "type=bind,src=$data,dst=/snapshot,readonly" \
      "$old_image" -C /snapshot -cf - . > "$backup/storage.tar"
    (cd "$backup" && sha256sum old-image.tar storage.tar .env.rssplus compose.yml image-id > SHA256SUMS && sha256sum -c SHA256SUMS)
    tar -tf "$backup/storage.tar" | grep -E '^\./(feeds.txt|database/database.sqlite|app/\.rssplus-app-key)$'

Verify all three entries and the expected app/public/thumbs files when
present. Include the whole directory so SQLite sidecars, jobs, cache locks,
feed settings and key stay together. Save any custom Compose overrides and
approved proxy configuration separately. Keep an encrypted off-device copy.
Do not start an isolated replica with production feeds on a live network.

Rehearse extraction into a new private directory. Check SQLite offline
using the prior image and a read-only mount. The extracted files belong
to the operator, so the verifier uses that same numeric identity.

    restored=$(mktemp -d "$HOME/rssplus-restore.XXXXXXXX")
    tar -xf "$backup/storage.tar" -C "$restored"
    test -s "$restored/app/.rssplus-app-key"
    test -f "$restored/feeds.txt"
    docker run --rm --network none --user "$(id -u):$(id -g)" --entrypoint php85 \
      --mount "type=bind,src=$restored,dst=/restore,readonly" "$old_image" \
      -r '$db=new PDO("sqlite:/restore/database/database.sqlite");
          exit($db->query("PRAGMA integrity_check")->fetchColumn()==="ok"
              && !$db->query("PRAGMA foreign_key_check")->fetch() ? 0 : 1);'

## 3. Upgrade and validate

1. Keep the original data path. Set RSSPLUS_IMAGE in .env.rssplus to the
   approved digest. Apply only the reviewed Compose differences. Preserve
   the password hash with single quotes, trusted proxy addresses, localhost
   binding and RSSPLUS_ADMIN_ALLOW_HTTP=false for the HTTPS setup.
2. Check `dc config --quiet` and `dc config --images`. Run
   `dc up -d --no-deps --wait --wait-timeout 180 rss-plus`.
   Confirm the running image ID equals the staged ID with
   `test "$(docker inspect -f '{{.Image}}' "$(dc ps -q rss-plus)")" = "$(docker image inspect -f '{{.Id}}' "$NEW_IMAGE")"`.
   Startup applies four additive migrations for the profile, library,
   folders and bounded text storage. Existing posts keep their IDs.
   The new image refuses a public/storage mapping. Remove any custom
   static alias or legacy symlink without deleting its target. Purge
   cached public pages and thumbnails before switching to private mode.
3. Verify `dc ps rss-plus` and
   `dc exec -T --user www rss-plus php85 artisan migrate:status`.
   All eleven migrations should be applied. Repeat the SQLite checks
   inside the running container against /app/storage/database/database.sqlite.
   Compare counts, key fingerprint and representative thumbnails with the
   snapshot. Do not print the key. Check for failed jobs and worker restarts.
4. Check the existing Caddy hostname with certificate verification enabled.
   Expect /up to return 200. Test public pagination and a real thumbnail
   where public reading is intended. For personal reading follow the
   [account guide](READER-ACCOUNT.md). In private mode verify redirects
   for signed-out page requests, denied JSON and thumbnail access and
   successful sign-in and logout. When admin is enabled expect
   401 from /manage/feeds without credentials, 200 after login and 403
   from direct backend HTTP. Verify HTTPS assets, a CSRF-protected action,
   a normal public feed refresh and no repeated duplicate articles.
   Caddy must forward the original host and HTTPS scheme. Laravel trusts
   exact IPs in RSSPLUS_TRUSTED_PROXIES, typically the Docker bridge gateway
   for a host proxy. Verify this address after any network recreation.
   Never substitute a wildcard or expose the backend to fix a 403.
5. Observe a scheduler pass and the next configured refresh interval.
   Check CPU, memory, disk and queue depth. Keep the backup and prior
   image until the acceptance window closes. Avoid editing subscriptions
   during validation so rollback does not lose changes.

## 4. Roll back if acceptance fails

Close external access before rollback. Stop on migration or integrity errors, key mismatch, missing content,
persistent queue failures or an authentication regression. Do not run
migrate:fresh, delete volumes or point the old image at the upgraded
database. A rollback discards changes made since the cold backup.

    dc stop -t 90 rss-plus
    (cd "$backup" && sha256sum -c SHA256SUMS)
    cp -p "$backup/compose.yml" "$backup/.env.rssplus" .
    docker image inspect "$old_image" --format '{{.Id}}'

Restore the original overrides too. Keep the upgraded directory intact
for diagnosis. Choose a durable, empty restore path under the installation
owner's control. Extract the verified archive there as in step 2 and
repeat the integrity checks. Set RSSPLUS_DATA_DIR in the restored
.env.rssplus to that absolute path. Verify the old image reference resolves
to the saved image ID, and use the original Compose project and network.
Run `dc config --quiet` then
`dc up -d --no-deps --pull never --wait --wait-timeout 180 rss-plus`.
Confirm the mounted path, key, content, HTTPS and worker health again.
Retain both copies until the incident is resolved.

## DietPi acceptance record

Record the following privately before the maintenance window and again
after startup and any rollback. Run the same checks on the stopped backup
copy to establish exact migration baselines. Investigate changes from
normal scheduled refresh or pruning separately from migration loss.

    dc exec -T --user www rss-plus php85 -r '
      $db = new PDO("sqlite:/app/storage/database/database.sqlite");
      $db->exec("PRAGMA query_only=ON");
      foreach (["feeds","posts","jobs","failed_jobs"] as $table)
          echo $table," ",$db->query("SELECT count(*) FROM ".$table)->fetchColumn(),PHP_EOL;
      foreach (["journal_mode","synchronous","integrity_check"] as $check)
          echo $check," ",$db->query("PRAGMA ".$check)->fetchColumn(),PHP_EOL;
      exit($db->query("PRAGMA foreign_key_check")->fetch() ? 1 : 0);'
    dc exec -T --user www rss-plus sha256sum storage/feeds.txt storage/app/.rssplus-app-key
    dc ps rss-plus
    systemctl is-active jellyfin

Expect delete, 2 and ok on this verification connection. A hash comparison
requires the default file-backed key. For an external key verify the
same secret version in its store. Preserve password hashes without
printing them. Test the same administrator sign-in through Caddy.
Keep public reading enabled and the workspace off for the standard upgrade.
Any later account creation and any later private-only switch are separate
decisions. Neither is required to complete migration.

If the old image is missing on rollback, verify SHA256SUMS and load the
private old-image.tar before checking its ID. Restore ownership compatible
with the original container. Use the prior image ID as RSSPLUS_IMAGE if
a mutable tag changed. Never run a project-wide down, prune Docker
resources, restart Jellyfin or edit the shared proxy. Halt if unrelated
services degrade. The rehearsal uses synthetic data only.

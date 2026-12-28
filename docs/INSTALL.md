# Installing RSS+ v0.3.0 on Linux ARM64

These steps are for a new instance after publication. For an existing
installation use the [cold upgrade procedure](UPGRADE.md). Use Docker
with Compose v2, Bash, a free loopback port and local persistent storage.
Keep the database on the same local filesystem as its journal. Budget
space for articles, thumbnails, the default 128 MiB feed-text allowance,
unpruned saved excerpts, temporary files and backups.

Use the signed-off release digest and full release commit from the release
record. A tag alone can move. In a fresh directory run the following with
DIGEST set to the full sha256 digest and REVISION to the release commit.

```bash
set -euo pipefail
umask 077
test "$(uname -m)" = aarch64
docker compose version
git clone --depth 1 --branch rssplus-v0.3.0 https://github.com/lume-cyber/rss-plus.git
cd rss-plus
test "$(git rev-parse HEAD)" = "${REVISION:?release commit required}"
[[ ${DIGEST:?release digest required} =~ ^sha256:[0-9a-f]{64}$ ]]
export RSSPLUS_IMAGE="ghcr.io/lume-cyber/rss-plus@$DIGEST"
docker pull "$RSSPLUS_IMAGE"
test "$(docker image inspect -f '{{.Os}}/{{.Architecture}}' "$RSSPLUS_IMAGE")" = linux/arm64
test "$(docker image inspect -f '{{index .Config.Labels "org.opencontainers.image.revision"}}' "$RSSPLUS_IMAGE")" = "$REVISION"
test ! -e .env.rssplus
./install.sh
docker compose --env-file .env.rssplus ps rss-plus
```

Use a clean shell with no other Compose overrides. Keep the installer
on loopback. Decline local HTTP administration for a networked site.
Verify /up and the homepage at the selected port, restart only rss-plus
and confirm the same feeds and installation key persist. Keep the storage
tree and .env.rssplus private. The default CPU quota is one core.

Configure trusted HTTPS before exposing the site. Public reading is on,
personal reading is off. Follow [reader setup](READER-ACCOUNT.md) to
activate it. For sensitive feeds restrict the edge before adding anything
and check anonymous access after enabling private-only mode.

# Isolated Raspberry Pi qualification

Run this only in a development checkout with an already authorized
non-root account and a quiet test window. Do not use the installed RSS+
directory or its volumes. No Compose project, HTTP port, Docker socket
mount, privileged mode, system package installation or live feed is needed.
The development host reported aarch64 and a Docker CLI. Docker permissions,
available images and device performance must be checked separately.

## Prepare an independent fixture

Use Bash. Record the candidate SHA, board model, storage medium, available
space, temperature and throttling before and after. Stop on contention,
low disk space or throttling. Keep logs under the ignored .qa directory.

```bash
set -euo pipefail
umask 077
cd /home/rssdev/rss-plus-dev
test "$(id -u)" != 0
test "$(uname -m)" = aarch64
test "$(git branch --show-current)" = feature/reading-experience-v0.3.0
git status --short
git rev-parse HEAD
df -h .
mkdir -p .qa
work=$(mktemp -d "$PWD/.qa/qualification.XXXXXXXX")
mkdir "$work/src" "$work/src-fixtures"
git archive HEAD | tar -x -C "$work/src"
test ! -e "$work/src/.env"
test ! -e "$work/src/storage/feeds.txt"
flags=(--rm --user "$(id -u):$(id -g)" --cpus=.75 --memory=512m
       --cap-drop ALL --security-opt no-new-privileges --pids-limit 128
       --mount "type=bind,src=$work/src,dst=/app" -w /app -e HOME=/tmp)
```

Stage trusted ARM64 images locally before the offline run. Use the same
Composer and Node image digests as the verified CI build where available.
Record digests. Use only the following preparation steps with registry
access. They install locked dependencies into the disposable checkout.

```bash
docker run "${flags[@]}" --entrypoint sh composer:2 -ec \
  'composer install --prefer-dist --no-interaction --no-scripts --no-plugins'
docker run "${flags[@]}" --entrypoint sh node:24 -ec 'npm ci && npm run build'
docker image inspect composer:2 node:24 --format '{{.Architecture}} {{.Id}}'
```

## Measure offline

The additional bind mount places temporary SQLite and counter files on
the selected storage medium. Verify the temporary path before testing.
The harness refuses cached application configuration and uses synthetic
.invalid subscriptions, a random key, fake queues and isolated sessions.
Run one case at a time. No worker or scheduler is started.

```bash
bench() {
  docker run "${flags[@]}" --pull never --network none \
    --mount "type=bind,src=$work/src-fixtures,dst=/fixtures" \
    -e APP_ENV=testing -e TMPDIR=/fixtures --entrypoint php composer:2 "$@"
}
bench -r 'echo PHP_VERSION," ",(new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(),PHP_EOL; exit(sys_get_temp_dir()==="/fixtures"?0:1);'
for n in 100 500 1000; do
  bench tests/Benchmarks/reader.php "$n" --library --folders --file-cache --plans \
    > "$work/reader-$n.log" 2> "$work/reader-$n.plan"
  grep '^repeat .* 0 marked' "$work/reader-$n.log"
done
bench tests/Benchmarks/reader.php 500 --library --folders --pi --plans \
  > "$work/pi.log" 2> "$work/pi.plan"
grep '^repeat .* 0 marked' "$work/pi.log"
bench tests/Benchmarks/content.php | tee "$work/content.log"
grep '^Run 5,' "$work/content.log"
```

Repeat on three fresh processes per size. Report the median run and range.
The default workload measures 20 warm requests after one warm-up. The Pi
case uses 500 feeds, 50,000 posts, 25,000 read, 1,000 saved and 100 requests
per case. Cold means the count entry was evicted, not a cold operating
system cache. Record end-to-end process startup separately. Compare SQL
plans, heap, SQLite growth and p95. Targets are below 250 ms each for
timeline and grouped counts, 500 ms for search and 150 ms for one toggle.

Separately qualify two sessions during synthetic refreshes on an isolated
test system. Check for lost flags, persistent lock errors and worker backlog.
Compare idle container memory against a matching v0.2.0 test instance on
the same device, targeting at most 20% growth. Kernel timing alone cannot
certify these checks. Retain the logs and remove only the disposable
qualification directory after verifying its exact path.

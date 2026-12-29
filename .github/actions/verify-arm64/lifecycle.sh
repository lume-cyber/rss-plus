#!/usr/bin/env bash
set -euo pipefail
: "$RUNNER_TEMP"
work=$(mktemp -d "$RUNNER_TEMP/rssplus.XXXXXXXX")
project="rssplus-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT"
export COMPOSE_PROJECT_NAME="$project" RSSPLUS_PORT=15280 RSSPLUS_IMAGE=rss-plus:ci
base="http://127.0.0.1:$RSSPLUS_PORT"
cp install.sh compose.yml .env.rssplus.example "$work/"
mkdir "$work/legacy"
# Pin the old tree. Never run an installer downloaded from a moving branch.
legacy=2fed7f1823ea556b1f81d7370013bd508820f19b
git fetch --no-tags --depth=1 https://github.com/lume-cyber/rss-plus.git refs/tags/rssplus-v0.2.0
test "$(git rev-parse FETCH_HEAD^{commit})" = "$legacy"
git archive "$legacy" | tar -x -C "$work/legacy"
docker buildx build --platform linux/arm64 --load -f "$work/legacy/docker/Dockerfile" \
    -t rss-plus:legacy "$work/legacy"

cd "$work"
compose() { docker compose --env-file .env.rssplus "$@"; }
app() { compose exec -T --user www rss-plus "$@"; }
cleanup() {
    docker rm -f "$project-proxy" >/dev/null 2>&1 || true
    compose down >/dev/null 2>&1 || true
}
trap cleanup EXIT
./install.sh </dev/null
test "$(stat -c %a .env.rssplus)" = 600
test "$(curl -s -o /dev/null -w '%{http_code}' "$base/manage/feeds")" = 404
app php85 -r 'exit(extension_loaded("pcntl") && function_exists("ctype_digit") && defined("CURLOPT_CONNECT_TO") ? 0 : 1);'
key_hash() { app sha256sum storage/app/.rssplus-app-key | cut -d ' ' -f1; }
app apk list --installed
# Alpine 3.25's base initially shipped a BusyBox build below four security fixes.
busybox=$(app apk list --installed busybox | cut -d' ' -f1)
test -n "$busybox"
comparison=$(app apk version -t "${busybox#busybox-}" 1.38.0-r13)
[[ "$comparison" == '=' || "$comparison" == '>' ]]
fresh=$(key_hash)
test -n "$fresh"
compose restart rss-plus
curl -fsS --retry 30 --retry-all-errors --retry-delay 1 -o /dev/null "$base/up"
test "$fresh" = "$(key_hash)"
echo 'Fresh installation and restart passed'

# Use a local TLS edge with a disposable self-signed certificate and exact bridge trust.
gateway=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.Gateway}}{{end}}' "$(compose ps -q rss-plus)")
test -n "$gateway"
export RSSPLUS_READER_ENABLED=true RSSPLUS_PUBLIC_READER_ENABLED=false
export RSSPLUS_ADMIN_ENABLED=true RSSPLUS_ADMIN_ALLOW_HTTP=false RSSPLUS_TRUSTED_PROXIES="$gateway"
password=$(openssl rand -hex 20)
RSSPLUS_ADMIN_PASSWORD_HASH=$(printf %s "$password" | docker run --rm -i --network none --user www \
    --entrypoint php85 rss-plus:ci -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);')
export RSSPLUS_ADMIN_PASSWORD_HASH
compose up -d --wait --wait-timeout 120
mkdir tls
openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj '/CN=localhost' -addext 'subjectAltName=DNS:localhost' \
    -keyout tls/key.pem -out tls/cert.pem 2>/dev/null
chmod 644 tls/key.pem
cat > tls/Caddyfile <<EOF
{
    admin off
    auto_https disable_redirects
}
https://localhost:15443 {
    bind 127.0.0.1
    tls /tls/cert.pem /tls/key.pem
    reverse_proxy $base
}
EOF
docker run -d --name "$project-proxy" --user www --network host -e HOME=/var/lib/www \
    -v "$work/tls:/tls:ro" --entrypoint /usr/sbin/caddy rss-plus:ci run --config /tls/Caddyfile
secure() { curl --cacert tls/cert.pem --resolve localhost:15443:127.0.0.1 -sS "$@"; }
admin_request() {
    printf 'user = "admin:%s"\n' "$password" | secure --config - "$@"
}
admin=https://localhost:15443/manage/feeds
secure --retry 20 --retry-all-errors --retry-delay 1 -f -o /dev/null https://localhost:15443/up
test "$(curl -s -o /dev/null -w '%{http_code}' "$base/manage/feeds")" = 403
code=$(secure -o /dev/null -w '%{http_code}' "$admin")
echo "HTTPS authentication challenge $code"
test "$code" = 401
admin_request -c cookies -f "$admin" > page.html
grep -q 'https://localhost:15443/build/' page.html
admin_request -f "$admin/opml" | grep -q '<opml'
# Verify a real HTTPS session and CSRF token through both Caddy hops.
xsrf=$(python3 -c 'from urllib.parse import unquote
print(next(unquote(line.split()[-1]) for line in open("cookies") if "XSRF-TOKEN" in line))')
printf '%s' '<opml version="2.0"><body><outline text="Test" xmlUrl="https://example.com/feed"/></body></opml>' > test.opml
admin_request -b cookies -H "X-XSRF-TOKEN: $xsrf" -H 'Accept: application/json' \
    -F file=@test.opml -f "$admin/opml/preview" > preview.json
python3 -c 'import json; assert json.load(open("preview.json"))["rows"][0]["status"]=="ready"'
echo 'Verified TLS, proxy trust, HTTPS assets, CSRF preview and protected administration'

# A real file must be unreachable even through Caddy's static file handling.
app mkdir -p storage/app/public/thumbs/1
app sh -c 'echo private > storage/app/public/thumbs/1/1.png'
app test ! -e public/storage
reader=https://localhost:15443
test "$(secure -o /dev/null -w '%{http_code}' "$reader/reader/login")" = 200
test "$(secure -o /dev/null -w '%{http_code}' "$reader/")" = 302
test "$(secure -o /dev/null -w '%{http_code}' "$reader/storage/thumbs/1/1.png")" = 404
test "$(secure -o /dev/null -w '%{http_code}' "$reader/feed")" = 404
for path in reader/article/posts/1 reader/article/saves/1 reader/library/version reader/folder/unfiled; do
    test "$(secure -H 'Accept: application/json' -o /dev/null -w '%{http_code}' "$reader/$path")" = 401
done
test "$(curl -s -o /dev/null -w '%{http_code}' "$base/reader/login")" = 403
# Exercise a real browser-style session against the isolated CI SQLite file.
reader_password=$(openssl rand -hex 20)
printf %s "$reader_password" | app php85 -r '
    $db = new PDO("sqlite:storage/database/database.sqlite");
    $db->prepare("INSERT INTO readers(id,username,password_hash) VALUES(1,?,?)")
       ->execute(["fixture", password_hash(stream_get_contents(STDIN), PASSWORD_BCRYPT)]);
'
reader_token() { python3 -c 'import json,sys;print(json.load(sys.stdin)["props"]["csrf"])'; }
token=$(secure -f -c reader.cookies -H 'X-Inertia: true' "$reader/reader/login" | reader_token)
login_code=$(printf 'username=fixture&password=%s&_token=%s' "$reader_password" "$token" |
    secure -b reader.cookies -c reader.cookies --data-binary @- -o /dev/null -w '%{http_code}' "$reader/reader/login")
test "$login_code" = 303
token=$(secure -f -b reader.cookies -H 'X-Inertia: true' "$reader/reader" |
    python3 -c 'import json,sys;p=json.load(sys.stdin);assert p["component"]=="Reader";print(p["props"]["reader"]["csrf"])')
test "$(secure -b reader.cookies -o /dev/null -w '%{http_code}' "$admin")" = 401
test "$(printf '_token=%s' "$token" | secure -b reader.cookies -c reader.cookies --data-binary @- -o /dev/null -w '%{http_code}' "$reader/reader/logout")" = 303
test "$(secure -b reader.cookies -o /dev/null -w '%{http_code}' "$reader/reader")" = 302
echo 'Reader login, admin isolation, logout and private thumbnails verified through TLS proxy'
unset RSSPLUS_READER_ENABLED RSSPLUS_PUBLIC_READER_ENABLED
docker rm -f "$project-proxy"
unset RSSPLUS_TRUSTED_PROXIES
compose down

# Keep the same synthetic credentials across both images. Only this
# disposable, loopback-bound fixture permits HTTP administration.
export RSSPLUS_ADMIN_ALLOW_HTTP=true
export RSSPLUS_DATA_DIR=./upgrade RSSPLUS_IMAGE=rss-plus:legacy
verify_access() {
    test "$(curl -s -o /dev/null -w '%{http_code}' "$base/manage/feeds")" = 401
    printf 'user = "admin:%s"\n' "$password" | curl --config - -fsS -o /dev/null "$base/manage/feeds"
    curl -fsS -H 'X-Inertia: true' "$base/t/News?page=2" > public.json
    python3 -c 'import json
page=json.load(open("public.json"))
p=page["props"]
assert page["component"]=="Posts" and len(p["posts"])==100 and int(p["page"])==2
assert not {"reader","library","navigation"}.intersection(p)
assert all("state" not in item for item in p["posts"])'
    curl -fsS "$base/storage/thumbs/1/1.png" > thumb.png
    cmp thumb.png <(app cat storage/app/public/thumbs/1/1.png)
    echo 'Public pagination, thumbnail bytes and administrator credentials verified'
}
compose up -d --wait --wait-timeout 150
old=$(key_hash)
test -n "$old"
test "$fresh" != "$old"
# A documentation-only address must be rejected offline by the new worker.
app php85 <<'PHP'
<?php
$db = new PDO('sqlite:storage/database/database.sqlite');
$url = 'https://192.0.2.1/feed';
file_put_contents('storage/feeds.txt', "-$url Test_Feed[#abc] #News\n");
mkdir('storage/app/public/thumbs/1', 0755, true);
file_put_contents('storage/app/public/thumbs/1/1.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
$db->prepare('INSERT INTO feeds(url,last_fetched_at,last_accessed_at) VALUES(?,?,?)')->execute([$url,time(),time()]);
$db->beginTransaction();
$insert = $db->prepare('INSERT INTO posts(feed_id,title,description,url,guid,published_at,thumbnail) VALUES(1,?,?,?,?,?,?)');
for ($id=1; $id<=300; ++$id) {
    $insert->execute(["Story $id", 'Résumé & news', "$url/article/$id", "guid-$id", time(), $id===1?'thumbs/1/1.png':'']);
}
$db->commit();
PHP
snapshot() {
    app php85 <<'PHP'
<?php
$db = new PDO('sqlite:storage/database/database.sqlite');
if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok'
    || $db->query('PRAGMA foreign_key_check')->fetch()
    || (int)$db->query('SELECT count(*) FROM posts')->fetchColumn() !== 300) {
    exit(1);
}
echo hash('sha256', serialize([
    $db->query('SELECT id,url,last_fetched_at FROM feeds ORDER BY id')->fetchAll(),
    $db->query('SELECT id,feed_id,title,description,url,guid,published_at,thumbnail,first_seen_at,published_at_is_estimated FROM posts ORDER BY id')->fetchAll(),
    file_get_contents('storage/feeds.txt'), file_get_contents('storage/app/public/thumbs/1/1.png'),
]));
PHP
}
verify_access
before=$(snapshot)
test -n "$before"
compose stop
docker run --rm --user www --network none --entrypoint tar -v "$work/upgrade:/data:ro" rss-plus:legacy \
    -C /data -cf - . > backup.tar
export RSSPLUS_IMAGE=rss-plus:ci
compose up -d --wait --wait-timeout 150
test "$old" = "$(key_hash)"
test "$before" = "$(snapshot)"
app php85 artisan migrate:status
verify_access
echo 'v0.2.0 upgrade preserved subscriptions, 300 posts, thumbnail, key and SQLite integrity'
app php85 <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$feed = App\Models\Feed::sole();
App\Jobs\RefreshFeedJob::dispatch($feed)->delay(15);
App\Jobs\RefreshFeedJob::dispatch($feed)->delay(15);
exit(Illuminate\Support\Facades\DB::table('jobs')->count() === 1 ? 0 : 1);
PHP
compose restart rss-plus
recovered=0
for attempt in {1..40}; do
    if app php85 -r '$db=new PDO("sqlite:storage/database/database.sqlite");
        exit($db->query("select last_fetch_error_type from feeds")->fetchColumn()==="blocked"
        && !$db->query("select count(*) from jobs")->fetchColumn()
        && !$db->query("select count(*) from failed_jobs")->fetchColumn() ? 0 : 1);'; then
        recovered=1
        break
    fi
    sleep 1
done
test "$recovered" = 1
test "$before" = "$(snapshot)"
test "$old" = "$(key_hash)"
echo 'Single pending job recovered after restart and backoff preserved cached data'
docker stats --no-stream --format 'Idle memory {{.MemUsage}}' "$(compose ps -q rss-plus)"
compose down
mkdir restored
tar -xf backup.tar -C restored
export RSSPLUS_IMAGE=rss-plus:legacy RSSPLUS_DATA_DIR=./restored
compose up -d --wait --wait-timeout 150
test "$old" = "$(key_hash)"
test "$before" = "$(snapshot)"
verify_access
app php85 -r '$db=new PDO("sqlite:storage/database/database.sqlite");
    exit((int)$db->query("SELECT count(*) FROM sqlite_master WHERE name IN (\x27readers\x27,\x27post_content\x27)")->fetchColumn());'
echo 'Cold backup restored on v0.2.0'

# RSS+ ARM64 pilot transfer

This is a disposable test image for 100 feeds and 10,000 synthetic articles.
No installation, Compose change or benchmark is part of this transfer.
The application commit is 6dc7807a43734482a3cbe62b63d0e1fde1373e0d and
the benchmark commit is 88fb54935d6726f81deadcc118d5de9248f33bee.
Use the image ID from this run. Rebuilding later can change the base layers.

## Verify on the development Mac

Download rssplus-6dc7807-arm64-pilot from the successful GitHub Actions
run while signed in. Keep the original ZIP. Compare its SHA-256 with the
upload step or separately supplied digest before extraction. Set ZIP_SHA256
to that value, then run these commands from the download directory in Bash.

~~~bash
set -euo pipefail
zip=rssplus-6dc7807-arm64-pilot.zip
printf '%s  %s\n' "${ZIP_SHA256:?Set the trusted ZIP digest}" "$zip" | shasum -a 256 -c -
work=$(mktemp -d)
unzip -q "$zip" -d "$work"
cd "$work"
shasum -a 256 -c SHA256SUMS
shasum -a 256 SHA256SUMS
gzip -t rssplus-6dc7807-arm64.tar.gz
cat BUILD.txt
~~~

Match image, candidate, benchmark and platform with the run record. Keep the
SHA256SUMS digest separately for the destination check. Stop on any mismatch.

## Transfer only after authorization

Use an existing development account with a verified SSH host key. The
commands below assume the existing .qa directory is private to rssdev and
is a real directory under the development checkout. They create a fresh
private staging directory. They never contact Docker. Use the same Bash session.

~~~bash
opts=(-o BatchMode=yes -o StrictHostKeyChecking=yes -o IdentitiesOnly=yes -i ~/.ssh/rssplus-dev-pi)
host=rssdev@192.168.2.155
dest=$(ssh "${opts[@]}" "$host" 'set -eu; cd /home/rssdev/rss-plus-dev/.qa; test "$(pwd -P)" = /home/rssdev/rss-plus-dev/.qa; mktemp -d "$PWD/arm64-pilot-XXXXXXXX"')
[[ $dest =~ ^/home/rssdev/rss-plus-dev/\.qa/arm64-pilot-[A-Za-z0-9]{8}$ ]]
printf 'Staging directory %s\n' "$dest"
scp "${opts[@]}" rssplus-6dc7807-arm64.tar.gz pilot.tar BUILD.txt PILOT-TRANSFER.md \
  capped.json monitored.json results.json SHA256SUMS "$host:$dest/"
manifest=$(shasum -a 256 SHA256SUMS | cut -d ' ' -f1)
ssh "${opts[@]}" "$host" "set -eu; cd '$dest'; echo '$manifest  SHA256SUMS' | sha256sum -c -; sha256sum -c SHA256SUMS; gzip -t rssplus-6dc7807-arm64.tar.gz; tar xf pilot.tar; cd pilot-6dc7807; sha256sum -c SHA256SUMS"
~~~

If SFTP is unavailable, the same scp command can use the legacy -O option
with the checked path. Stop after verification. Keep the printed path.
No files are needed in production storage.

## Separate future image import

Only with separate approval and existing authorized Docker access, from
the verified staging directory, use docker image load -i rssplus-6dc7807-arm64.tar.gz.
Inspect the image by its full sha256 ID from BUILD.txt. Verify linux/arm64 and
the org.opencontainers.image.revision label against the application commit
above. The archive was saved by ID. Do not rely on a tag or start the normal
entrypoint. If rssdev still lacks Docker access, stop without changing permissions.

The two CI runs use a 512 MiB ceiling and an uncapped monitored container
respectively. Monitoring cannot enforce a hard memory ceiling. Neither
qualifies the Pi's thermal behavior or authorizes a physical trial.

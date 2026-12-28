#!/usr/bin/env bash
# Fetch and extract signed Docker Engine packages only on a disposable CI runner.
set -euo pipefail
test "$RUNNER_ENVIRONMENT" = github-hosted
test "$(uname -m)" = aarch64
case "$ENGINE" in 28.0.4|29.10.2) ;; *) exit 1;; esac
work=$(mktemp -d "$RUNNER_TEMP/engine.XXXXXXXX")
cd "$work"
export GNUPGHOME="$work/keys"
mkdir -m 700 "$GNUPGHOME"
base=https://download.docker.com/linux/ubuntu
curl -fsSL --retry 3 "$base/gpg" -o docker.asc
gpg --batch --import docker.asc
gpg --batch --export 9DC858229FC7DD38854AE2D88D81803C0EBFCD88 > docker.gpg
test -s docker.gpg
curl -fsSL --retry 3 "$base/dists/noble/InRelease" -o InRelease
gpgv --keyring "$work/docker.gpg" InRelease
repo=stable/binary-arm64/Packages
hash=$(awk -v p="$repo" 'length($1)==64 && $3==p {print $1}' InRelease)
curl -fsSL --retry 3 "$base/dists/noble/$repo" -o Packages
echo "$hash  Packages" | sha256sum -c -
for pkg in docker-ce docker-ce-cli; do
  name="${pkg}_${ENGINE}-1~ubuntu.24.04~noble_arm64.deb"
  path="dists/noble/pool/stable/arm64/$name"
  hash=$(awk -v p="$path" '$1=="Filename:" {matchfile=($2==p)} $1=="SHA256:" && matchfile {print $2}' Packages)
  test "${#hash}" = 64
  curl -fsSL --retry 3 "$base/$path" -o "$name"
  echo "$hash  $name" | sha256sum -c -
  dpkg-deb -x "$name" extracted
done
bin="$work/extracted/usr/bin"
"$bin/docker" --version
"$bin/dockerd" --version
echo "$bin" >> "$GITHUB_PATH"
echo "ENGINE_BIN=$bin" >> "$GITHUB_ENV"

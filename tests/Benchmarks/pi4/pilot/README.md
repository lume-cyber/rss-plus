# RSS+ monitored pilot | 6dc7807 | awaiting approval

This package supports only 100 synthetic feeds and 10,000 posts. It is
separate from the standard qualification launcher. Do not run it on the Pi
until the operator has approved the residual risks, the missing firmware
power telemetry and the execution environment. The earlier read-only check
found no Docker access for rssdev. The command stops there on that host.
Do not add permissions, switch accounts, change boot settings or use sudo.

**PHP process limits and monitoring are not equivalent to a container-wide
memory limit.** This test has no container memory or swap cap. Native
allocations, page cache, temporary files and spikes between observations
can escape PHP accounting or RSS sampling. RSS may double-count shared pages.
An OOM event or disruption to unrelated services is possible. Prefer an
isolated Pi. On a shared system avoid Jellyfin playback, backups, RSS+ refresh
bursts and other load. Stop on any service impact. Throttling and undervoltage
are unverified because rssdev cannot access the firmware sensor.

## Review and verification on the development machine

Run from this directory using Python 3.11+ and PHP CLI 8.5.

~~~sh
shasum -a 256 -c SHA256SUMS
python3 -B test_watchdog.py
~~~

See runtime-tests.txt for the development Mac results. The tests launch
disposable real PHP processes. They freeze a worker and withdraw its heartbeat,
exercise a shortened deadline with live pulses and inject excessive or missing
RSS. The Python monitor sees a stalled trace from a stopped process and requests
exact-ID removal through a mock, then kills the local waiting process. Synthetic
host values test all threshold categories. Mock Docker metadata tests network,
mount, CPU, privilege and PID rejection. No Docker engine was available on
the Mac. These tests establish process behavior only. Before Pi execution
use an authorized isolated development container to verify actual namespace
cleanup, CPU quota, PID cap, monitor loss and network isolation using idle
fixtures. Do not use the shared Pi to discover whether cleanup works.

## Controls

* A private PID namespace contains a separate 32 MiB PHP watchdog as PID 1,
  a 160 MiB PHP driver and a 160 MiB PHP loopback server. Docker requests one
  CPU and eight tasks. The watchdog checks positive equal quota and period
  in cpu.max, pids.max of 8, non-root UID and loopback-only networking before
  starting the driver and every 200 ms. Missing enforcement stops the run.
  CPU quota limits aggregate CPU time. It does not pin a particular core.
* Combined process RSS at or above 384 MiB, failed samples or a heartbeat
  stalled for four seconds stop the worker. PID 1 exits to tear down its PID
  namespace. The host monitors the reverse heartbeat and requests forced removal
  by exact ID if the trace stops growing for four seconds. An independent
  600-second monotonic deadline runs on each side. Sampling and cleanup can
  be delayed by scheduling, blocked I/O or a failed Docker daemon.
* Host samples every 500 ms include MemAvailable in KiB, aggregate CPU busy
  percentage including I/O wait, CPU temperature in °C, one-minute load and
  free development disk bytes. Initial limits are at least 5 GiB available,
  below 50% CPU, 65 °C and 1.5 load. During execution stop below 4 GiB
  available or at 75% CPU, 70 °C or 2.5 load. Require 4 GiB free disk throughout.
* Docker uses network none, no published port, no automatic restart, no health
  check, no capabilities and a read-only image. The only binds are newly
  created code and pulse directories (read-only), synthetic storage and trace
  directories (writable). No Docker socket is mounted. No production paths,
  scheduler, refresh worker or external fetches. The client uses 127.0.0.1
  inside the container with proxy and redirects disabled.
* Each feed has 100 posts. The fixture has 5,000 read entries, four folders,
  200 bookmarks, 100 also in Read Later and 1,000 extended bodies. One client
  issues sequential loopback requests with 250 ms pacing for timed series.
  One warmup and 100 samples per series cover public and personal timelines,
  forced counter misses, folder, search, deep cursor, article and toggle.
  Bulk changes must affect 5,000 rows then zero. No concurrency test.
  These timings exclude TLS, Caddy, PHP-FPM and browser rendering.

## Operator commands

Suggested extraction directory on an approved target is
/home/rssdev/rss-plus-dev/.qa/pilot-6dc7807. Use a new directory. Compare
the ZIP checksum with the separately supplied value before extracting.

Read-only host preflight after staging. This cannot start a container or
contact Docker. It will report missing socket authorization on the known Pi.

~~~sh
cd /home/rssdev/rss-plus-dev &&
(cd .qa/pilot-6dc7807 && sha256sum -c SHA256SUMS) &&
python3 -B .qa/pilot-6dc7807/pilot.py --check-only
~~~

For a future approved run use a pre-staged, independently verified ARM64
image. On a trusted off-device builder, from the release repository, the
following is the build recipe. Do not execute it as part of preflight.

~~~sh
set -eu
rc=6dc7807a43734482a3cbe62b63d0e1fde1373e0d
test "$(git rev-parse "$rc^{tree}")" = 8553a454be70a96ba184d1fbfc93978be062e30d
work=$(mktemp -d)
git archive "$rc" > "$work/source.tar"
docker buildx build --platform linux/arm64 --load -f docker/Dockerfile \
  --label "org.opencontainers.image.revision=$rc" -t rssplus-pilot:6dc7807 - < "$work/source.tar"
id=$(docker image inspect -f '{{.Id}}' rssplus-pilot:6dc7807)
docker image save -o "$work/candidate.tar" "$id"
printf '%s\n' "$id"
(cd "$work" && shasum -a 256 candidate.tar)
~~~

Keep the image ID and archive digest in an independent build record.
Verify the archive against that record before separately approved staging.
A label alone cannot prove provenance. The launcher never builds, loads or
pulls. Set RSSPLUS_IMAGE_ID to the trusted sha256:... image ID, then use
the following only after explicit approval and successful runtime checks.

~~~sh
cd /home/rssdev/rss-plus-dev &&
(cd .qa/pilot-6dc7807 && sha256sum -c SHA256SUMS) &&
python3 -B .qa/pilot-6dc7807/pilot.py \
  --image "${RSSPLUS_IMAGE_ID:?Set the verified ARM64 image ID first}" \
  --approve-monitored-100 6dc7807a43734482a3cbe62b63d0e1fde1373e0d \
  --accept-missing-power-telemetry
~~~

Stay attached. Ctrl-C requests cleanup of this container only. If the
daemon fails verify the printed random name, matching rssplus.pilot label
and image ID before any manual cleanup. Never prune. Retain host.jsonl,
trace/guard.jsonl and summary.json from the printed directory. Any missing
trace, invalid sample, integrity error or interrupted run invalidates the
trial. Treat synthetic storage as private. Do not escalate to larger sizes.

## Native ARM64 rehearsal

The pilot.yml GitHub workflow uses a disposable ARM64 VM and a single
local image from the approved source archive. It verifies the exact mount
set, loopback-only interface, process rejection at eight tasks and CPU
throttling with a short two-process probe. Sleeper probes exercise lost
host pulses, a frozen PID 1 and a shortened four-second deadline. These
probes never start the HTTP application. The host observes a growing trace
and uses the same cleanup and supervision functions as the Pi launcher.
The hosted environment samples CPU and memory without Pi thermal sensors.

The workflow runs the sequential 100-feed workload twice with fresh data.
It checks memory.max at 512 MiB and then max, verifies exact row counts
and checks database integrity and foreign keys again after cleanup. The
second run has no per-container memory ceiling. Its runner still has a
memory controller. This does not reproduce a DietPi kernel, qualify board
temperature or authorize physical execution. The evidence artifact contains
the reviewed scripts and numerical JSON reports only. No image, database,
session files or keys are uploaded.

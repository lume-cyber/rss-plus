# RSS+ administrator pilot for 6dc7807

Manual operation only. Use an existing administrator shell. This grants
nothing to rssdev. Do not install a sudo rule, run a script in the rssdev
checkout as root, or use this as a service. Keep the original non-root
launcher unchanged. No Docker import, pull, build or service operation is
part of admin.py. If the approved image is absent, stop.

## Establish trust before running any code

Download rssplus-admin-6dc7807-engine28-29.zip from the successful GitHub Actions run on a
trusted computer. Check the ZIP digest against the independently recorded
GitHub digest before extracting. The artifact contains admin.py, README.md
and SHA256SUMS. Never run ci.py on the Pi. Record the separate admin.py
SHA256 from the successful workflow log, not from an untrusted staging area.
## Upgrade the existing protected stage

These commands are for a separate authorized manual operation. Do not run
from the rssdev checkout. Use a trusted administrator inbox containing the
new regular admin.py file. Set INBOX to its absolute directory and ADMIN_SHA256
to the new independently published digest. The existing stage must contain
the original two verified archives, the 16f9278 launcher and its older backup.
No image import or daemon change is required. Run once from root Bash.
Do not source a transferred manifest or BUILD.txt as shell code.

~~~bash
(
  set -euo pipefail
  umask 077
  export PATH=/usr/sbin:/usr/bin:/sbin:/bin
  stage=/root/rssplus-pilot-6dc7807.0SRohm
  test "$(id -u):$(id -g)" = 0:0
  [[ $ADMIN_SHA256 =~ ^[a-f0-9]{64}$ ]]
  [[ $INBOX = /* && -f $INBOX/admin.py && ! -L $INBOX/admin.py ]]
  cd -P "$stage"
  test "$PWD" = "$stage"
  test "$(stat -c '%u:%g:%a' .)" = 0:0:700
  for f in admin.py admin.py.previous; do
    test -f "$f"
    test ! -L "$f"
    test "$(stat -c %u:%g:%a:%h "$f")" = 0:0:600:1
  done
  old=e46e4b93a138bb907b00fd3196994815063e99cfc671ff64e359398a0c7fa9fb
  previous=71312f6113903474734bdace2432730b2a75a4d64575bddfb8cde5a69f58d0e0
  echo "$old  admin.py" | sha256sum -c -
  echo "$previous  admin.py.previous" | sha256sum -c -
  backup=$(mktemp -d "$stage/backup-16f9278.XXXXXXXX")
  printf 'Retain this backup directory: %s\n' "$backup"
  install -o root -g root -m 600 -- "$INBOX/admin.py" "$backup/new.py"
  echo "$ADMIN_SHA256  $backup/new.py" | sha256sum -c -
  cp -p -- admin.py "$backup/admin.py"
  echo "$old  $backup/admin.py" | sha256sum -c -
  mv -T -- "$backup/new.py" admin.py
  test "$(stat -c %u:%g:%a:%h admin.py)" = 0:0:600:1
  echo "$ADMIN_SHA256  admin.py" | sha256sum -c -
  echo "$previous  admin.py.previous" | sha256sum -c -
  /usr/bin/python3 -I -S -B "$PWD/admin.py" --verify-bundle
  /usr/bin/python3 -I -S -B "$PWD/admin.py" --check-only | tee "$backup/preflight.log"
  grep -Fx 'Verified loaded image containerd sha256:2722bea53b0592a78e534d16b5b4148f0a6e3c964319998fd67681b48824b3fb' "$backup/preflight.log"
)
~~~

Stop on any failure. The existing admin.py.previous is read only for
verification. The replaced 16f9278 file remains in its own new directory.
Do not repeat the replacement if the new file has already been installed.
Keep the preflight output for review. The last check specifically expects
the already identified DietPi containerd installation.

## Docker compatibility

Docker 29 can omit empty image Config fields. Config.Volumes may be
absent, null or an empty JSON object. Any declaration or wrong type stops
verification. A missing Config, revision label, identity, root filesystem
or isolation evidence is still fatal. Optional unused request collections
are type checked independently of the actual four-bind allowlist.
See [Docker's API change](https://docs.docker.com/engine/deprecated/#emptynil-fields-in-image-config-from-inspect-api).

The offline check authenticates both original archives, verifies the single
OCI manifest and configuration, and hashes all 17 uncompressed layers. Their
sizes, media types and ordered hashes must match the manifest, configuration
DiffIDs and Docker archive ordering. The second check also verifies the DietPi
board, CPU and PID controllers, telemetry and local Docker image. Neither
creates a container. The only allowed object IDs depend on the store.

| Store | Required identity |
| --- | --- |
| Classic overlay2 with backing filesystem metadata | sha256:b9ffef2818f9c314308808f2695370fb007a3ead2be922be3020643fdb75659a |
| overlayfs with io.containerd.snapshotter.v1 | sha256:2722bea53b0592a78e534d16b5b4148f0a6e3c964319998fd67681b48824b3fb |

Both require linux/arm64, revision 6dc7807a43734482a3cbe62b63d0e1fde1373e0d
and the full ordered live root filesystem. Containerd requires matching OCI
manifest descriptors on the image and container. Unexpected stores or missing
required metadata stop execution. Do not switch drivers, retag, substitute
an ID or relax validation. During a trial the launcher checks the store and
archive again after creation, checks the stopped container and re-inspects
its bound image before allowing a start. No reimport is needed for an already
loaded verified image.

The default Docker daemon, Python, system binaries and administrator must
be trusted. Python 3.11+ and a Docker CLI supporting nonrecursive binds
are required. An unsupported control is grounds to stop.

## Only after separate physical approval

**No hard container-wide memory limit is provided.** PHP and combined RSS
limits cannot prevent spikes, native allocations, filesystem cache pressure
or host OOM. Power and undervoltage are unobserved. Shared storage and heat
can affect other services. Prefer a dedicated Pi. Use a quiet attended
window with no playback, transcoding or maintenance. From the same verified
directory, after accepting both residual risks, use the single fixed trial.

~~~bash
cd -P /root/rssplus-pilot-6dc7807.0SRohm &&
printf '%s  admin.py\n' "$ADMIN_SHA256" | sha256sum -c - &&
/usr/bin/python3 -I -S -B "$PWD/admin.py" \
  --run-100 --accept-no-container-memory-limit --accept-no-power-telemetry
~~~

The only workload is 100 feeds and 10,000 synthetic posts, sequential.
The root host checks available memory (5 GiB initially, 4 GiB minimum),
CPU (below 50% initially and 75% during), temperature (below 65/70 °C),
one-minute load (below 1.5/2.5) and disk (4 GiB minimum) at approximately
500 ms intervals. Two independent monitors check progress with four-second
timeouts and 600-second deadlines. PID 1 checks CPU quota, PID cap, loopback
and sampled RSS every 200 ms. RSS at 384 MiB triggers shutdown. Blocking I/O
and scheduler delays can delay detection.

All container tasks run as 65534:65534 with one CPU, eight tasks, no network
except private loopback, no capabilities, no privilege gain, a read-only
image, private process namespace and 16 MiB temporary filesystem. PHP limits
are 32 MiB for the guard and 160 MiB each for client and server. Only four
fresh nonrecursive binds are allowed. Code and pulse are read-only. The two
empty scratch directories for synthetic storage and trace are given to UID
65534 under a new mode 0700 root-only parent. No existing user, group, socket
or system file permissions change. No production mount, Docker socket, host
namespace, published port or arbitrary Docker argument is available to the
container. The host Docker socket itself has full daemon authority. This is
a trusted administrator tool, never an authorization mechanism for others.

Ctrl-C requests cleanup. The host targets only the full newly created ID.
After an interruption or daemon outage check only the printed trial ID and
matching rssplus.admin-pilot label. Do not prune. Treat any missing trace,
interrupted run or monitor failure as invalid. The private run directory
contains summary.json, host.jsonl, trace/guard.jsonl and synthetic storage.
Keep it private and never execute or source output files.

## Verification boundary

Four disposable native ARM64 jobs pair Docker 28.0.4 and 29.10.2 with classic
and containerd stores. All load the exact approved image archive from GitHub Actions
artifact 18008395492 and use its matching pilot.tar. The CI harness selects
the isolated socket, substitutes board, temperature and load readings and
injects monitoring failures. It never replaces the pinned IDs or image.
Each pairing must pass invalid-metadata tests, safety probes, cleanup checks
and the full 100-feed trial before packaging. Hosted CI cannot establish
Pi performance, power status or live host readiness.

# RSS+ administrator pilot for 6dc7807

Manual operation only. Use an existing administrator shell. This grants
nothing to rssdev. Do not install a sudo rule, run a script in the rssdev
checkout as root, or use this as a service. Keep the original non-root
launcher unchanged. No Docker import, pull, build or service operation is
part of admin.py. If the approved image is absent, stop.

## Establish trust before running any code

Download rssplus-admin-6dc7807-dual-store.zip from the successful GitHub Actions run on a
trusted computer. Check the ZIP digest against the independently recorded
GitHub digest before extracting. The artifact contains admin.py, README.md
and SHA256SUMS. Never run ci.py on the Pi. Record the separate admin.py
SHA256 from the successful workflow log, not from an untrusted staging area.
Move the script to a trusted administrator inbox when authorized. Do not
execute it there. Use the private stage previously created by the administrator
or a fresh directory matching /root/rssplus-pilot-6dc7807.XXXXXX with six
random alphanumeric characters. Never copy an entire directory as root.
Use only the two previously verified regular archives and admin.py.

The following Bash session assumes a root-owned mode 0700 stage and
root-owned mode 0600 archives. Set STAGE to that actual absolute path,
INBOX to the trusted file directory and ADMIN_SHA256 to the independent
digest. Do not source BUILD.txt or other input as shell code. Do not reuse
any stage that was writable by another user.

~~~bash
set -euo pipefail
umask 077
test "$(id -u)" = 0
[[ $STAGE =~ ^/root/rssplus-pilot-6dc7807\.[A-Za-z0-9]{6}$ ]]
[[ $ADMIN_SHA256 =~ ^[a-f0-9]{64}$ ]]
cd -P "$STAGE"
test "$PWD" = "$STAGE"
test "$(stat -c '%u:%g:%a' .)" = 0:0:700
test ! -L admin.py
new=$(mktemp "$PWD/admin-new.XXXXXXXX")
install -m 600 -- "$INBOX/admin.py" "$new"
printf '%s  %s\n' "$ADMIN_SHA256" "$new" | sha256sum -c -
if [[ -e admin.py ]]; then
  test -f admin.py
  test ! -e admin.py.previous && test ! -L admin.py.previous || exit 1
  cp -p -- admin.py admin.py.previous
fi
mv -T -- "$new" ./admin.py
printf '%s  admin.py\n' "$ADMIN_SHA256" | sha256sum -c -
/usr/bin/python3 -I -S -B "$PWD/admin.py" --verify-bundle
/usr/bin/python3 -I -S -B "$PWD/admin.py" --check-only
~~~

For an existing stage the commands retain the previous launcher as
admin.py.previous and stop if that backup already exists. Verify the staged
file again before retrying preflight. Do not use an old digest for the new file.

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

Two disposable native ARM64 runners use independent classic and containerd
daemons. Both load the exact approved image archive from GitHub Actions
artifact 18008395492 and use its matching pilot.tar. The CI harness selects
the isolated socket, substitutes board, temperature and load readings and
injects monitoring failures. It never replaces the pinned IDs or image.
Each store must pass invalid-metadata tests, safety probes, cleanup checks
and the full 100-feed trial before packaging. Hosted CI cannot establish
Pi performance, power status or live host readiness.

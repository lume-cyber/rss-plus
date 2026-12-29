# RSS+ administrator pilot for 6dc7807

Manual operation only. Use an existing administrator shell. This grants
nothing to rssdev. Do not install a sudo rule, run a script in the rssdev
checkout as root, or use this as a service. Keep the original non-root
launcher unchanged. No Docker import, pull, build or service operation is
part of admin.py. If the approved image is absent, stop.

## Phase 6D procedure for review

No physical trial is authorized by this package. Download rssplus-phase6d-6dc7807
from the verified run. Compare ZIP SHA256 with GitHub before extraction. Compare
admin.py, workload.php and README.md with the successful package log independently
on the trusted computer and after transfer. Only transfer to new private staging
as rssdev after approval. Never execute code from that account as administrator.

After separate authorization use a fresh root-owned mode 0700 directory matching
/root/rssplus-pilot-6dc7807.XXXXXX created with mktemp -d under umask 077.
Copy the original pilot.tar and rssplus-6dc7807-arm64.tar.gz from the protected
/root/rssplus-pilot-6dc7807.0SRohm directory. Leave previous launchers and evidence
untouched. Install only the independently verified admin.py and workload.php from a
trusted inbox. Require all four inputs to be regular, single-link root:root 0600
files. Verify both new files against independent hashes again inside the new stage.
No image import. Stop immediately on any mismatch or service health issue.

From the new protected directory run each check manually and review its output.

~~~bash
/usr/bin/python3 -I -S -B "$PWD/admin.py" --verify-bundle
/usr/bin/python3 -I -S -B "$PWD/admin.py" --check-only
~~~

Confirm the expected Docker 29.10.2 containerd digest, RSS+ health and active
Jellyfin before and after. Stop for a separate trial decision.

The administrator authenticates the original pilot and uses its unmodified guard
with a separately pinned Phase 6D workload. This keeps loopback HTTP in local mode
for the synthetic account, disables Inertia DevTools and requires OPcache and
a fresh private config cache. It approximates production caching without Caddy,
TLS or the production FPM pool. Do not export config.php, sessions or the database.
The ordered metrics record time, operation direction, cgroup CPU deltas, optional I/O pressure stall time (null if unavailable), SQL,
writer reservation, commit, file session write, revision and grouped query events.
No submitted credentials, cookies or raw SQL are recorded. Compare p95 strictly
below 250 ms for reader and grouped SQL, 500 ms for search and 150 ms for toggle.
Treat any missed target as a failed qualification even if the workload completes.

## Controlled journal comparison

Each invocation accepts exactly one final argument, either delete or wal, and
creates a new guarded container and fresh database. Never switch an installed
database. No changes to application defaults or image contents. The connector
and probe connections require the selected journal, synchronous FULL (2) and
foreign keys. The setup clock for publication, read and save timestamps is fixed
to keep the fixtures comparable. Feed freshness, generated credentials, keys
and real measurement clocks are per trial. Compare fixture hashes.

* One warmup and 100 samples per original operation, sequential and paced at
  250 ms. Report median, nearest-rank p95, max and failures. Any operation
  error aborts qualification. A missed timing target remains a completed but
  failed performance result. Analyze individual runs before pooling.
* HTTP wall includes an explicit timed Laravel disconnect before the response
  leaves the server. The PHP server timer ends before disconnect. Do not add
  close time to wall. The trial includes all last-handle close costs where
  applicable. The previous diagnostic had a different lifecycle.
* After bulk and repeat, run ten additional PATCH requests with short-lived
  connections, then 100 with a second connection open. Measure the next
  authenticated article GET after each of the first ten writes in both arms
  and every tenth held write thereafter. Sample database and sidecar sizes.
  Measure ten explicit PASSIVE checkpoints outside HTTP latency in the held
  WAL arm. Leave automatic checkpoints enabled. Report checkpoint time separately.
  Sampled sizes can miss peaks. DELETE has no WAL checkpoint metric.
* Twelve bounded overlaps use a synthetic SQL helper and one reader holding
  a snapshot for 30 ms after the writer signals its pending commit. Confirm
  the snapshot remains stable, then see the new revision. These synthetic
  timings include intentional overlap and are separate from HTTP gates.
* SIGKILL a disposable child after dirtying uncommitted state, then separately
  after an acknowledged commit. Reopen and verify both outcomes. This tests
  process failure with a running OS. It cannot establish power-loss behavior.
  Revalidate integrity, foreign keys, all expected reads, saves, folder mappings,
  revisions and zero queued jobs. With the server stopped and handles closed,
  reject remaining journal sidecars. Copy every synthetic storage file and
  directory to cold and restore subdirectories, verifying file hashes at both
  steps. Reopen the restored database, checkpoint WAL, switch the restored
  copy only to DELETE, close, reopen and recheck. Leave primary data intact.
  Cold/restore and config/session files must stay private. These are temporary
  synthetic restore tests, never backups of an installation.

### Pi scheduling for later review

After approval, compare DELETE then WAL, and WAL then DELETE in a second
matched window if approved. Run a single trial per manual decision. Before
each, repeat the verified preflight, check service health, free space, no
competing workload, and wait for comparable idle load and temperature. Record
the initial conditions. Never loop automatically. Allow cooldown and review
each result, container removal and service health before continuing. Do not
combine trials under one deadline or extend it. Stop on a guard, identity,
correctness or cleanup failure. Record timing misses as failed gates.
The only authorized data for comparison are synthetic. Compare results across
orders and keep all four p95 gates. An isolated CI pass cannot authorize WAL
on the Pi. Checkpoint behavior, storage headroom, recovery and worst-case latency
must be reviewed separately.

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
directory, after accepting both residual risks, use only the separately approved
mode. Set APPROVED_MODE manually to delete or wal for that single trial.

~~~bash
# Stay in the NEW verified stage. Supply both independent package log hashes.
test "$PWD" != /root/rssplus-pilot-6dc7807.0SRohm &&
printf '%s  workload.php\n' "${WORKLOAD_SHA256:?}" | sha256sum -c - &&
printf '%s  admin.py\n' "${ADMIN_SHA256:?}" | sha256sum -c - &&
/usr/bin/python3 -I -S -B "$PWD/admin.py" \
  --run-100 --accept-no-container-memory-limit --accept-no-power-telemetry "${APPROVED_MODE:?}"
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

Eight disposable native ARM64 jobs pair Docker 28.0.4 and 29.10.2 with classic
and containerd stores. All load the exact approved image archive from GitHub Actions
artifact 18008395492 and use its matching pilot.tar. The CI harness selects
the isolated socket, substitutes board, temperature and load readings and
injects monitoring failures. It never replaces the pinned IDs or image.
Each pairing must pass invalid-metadata tests, safety probes, cleanup checks
and the full 100-feed trial per mode before packaging. Hosted CI cannot establish
Pi performance, power status or live host readiness.

# Phase 6B • Raspberry Pi performance investigation

**Physical qualification remains on hold.** No application changes proposed for immediate deployment. Candidate 6dc7807a43734482a3cbe62b63d0e1fde1373e0d, administrator 4f0e608, Pi 4 8 GB DietPi ARM64, Docker 29.10.2 containerd, one CPU, 100 feeds and 10,000 articles.

## Evidence and release gates

Recomputed all percentiles from the administrator export. The archived samples are sorted. Times are milliseconds. The pilot uses 100 retained requests per timed case and nearest-rank p95.

| Case | Median | p95 | Strict p95 gate | Outcome |
|---|---:|---:|---:|---|
| Public homepage | 185.73 | 193.64 | — | Reference |
| Reader | 345.75 | 365.78 | <250 | Fail, 100/100 over 250 |
| Forced reader miss | 367.61 | 404.09 | — | Diagnostic |
| Grouped unread SQL | 12.86 | 13.68 | <250 | Pass |
| Folder | 211.82 | 233.50 | — | Reference |
| Search | 372.09 | 401.17 | <500 | Pass |
| Cursor | 361.71 | 374.33 | — | Reference |
| Article | 60.46 | 82.52 | — | Reference |
| Toggle | 121.65 | 260.92 | <150 | Fail, 45/100 over 150 |

Reader needs over 115.78 ms reduction at p95 and toggle over 110.92 ms. The 5,000-row bulk action took 516.87 ms and repeat 97.68 ms with zero changes. These are single observations. Final DB 8.07 MiB, peak sampled process RSS sum 119.96 MiB, CPU 47.63% of one core over 429.57 seconds. RSS can double-count shared pages and miss peaks. Monitoring provides no hard memory ceiling. Production RSS+ and Jellyfin status came from the operator.

## Method and attribution

Rechecked the local ARM64 transfer bundle against SHA256SUMS and the archive constants in tests/Benchmarks/pi4/admin/admin.py. The pilot.tar workload matches tests/Benchmarks/pi4/pilot/workload.php byte for byte (SHA256 2fe5c83d9fe7b6588eca4cea016f4a940d01910e7f88ccbd36b69fbb16db02d9). No image import. The application and locked PHP sources were read from the approved archive. All timing probes were confined to a disposable Mac copy.

The pilot times curl_exec over loopback for JSON Inertia requests including response transfer. It excludes client JSON decoding, post-request pacing, browser layout, TLS and Caddy. Server termination may continue after delivery. Every series discards one warm-up. Eight series × 101 × 250 ms plus ten idle seconds account for at least 212 s. Average CPU therefore cannot establish request-time headroom. The sorted samples lose their order. Phase-level host/guard overlap can be inspected, but exact tail requests cannot be aligned to CPU spikes, individual commits or toggle direction.

The ARM64 bundle's existing monitored CI run (PHP 8.5.14) recorded p95 reader 56.81, grouped 2.91, search 63.62, article 12.71 and toggle 12.79. Capped CI reader and toggle were 57.20 and 12.81. CI and the Pi show a similar reader-to-article median ratio near 5–6. Toggle and article medians were near equal on CI and about 2:1 on the Pi. This supports separate investigation of the write path. CI hardware and storage differ from the Pi.

### Local controlled measurements

Mac PHP 8.5.12 with the image's Laravel dependencies, original seed function, temporary SQLite, file sessions/cache, generated key and authenticated CSRF requests. One server at a time, loopback PHP server or one private FPM worker over a Unix socket. 20 measured reads per endpoint after three warmups, 40 alternating writes and 40 matching no-ops per mode. Writes interleaved with subsequent reads to inspect invalidation. No network feed traffic. No Pi pacing, scheduler quota, TLS, production proxy or production storage. FPM still uses local mode for isolated HTTP authentication. Timers add overhead. Compare modes within this diagnostic only.

| Local p95 ms | CLI DevTools on | CLI off¹ | FPM off¹ | FPM off¹ + config cache |
|---|---:|---:|---:|---:|
| Reader | 33.28 | 8.23 | 8.33 | 7.31 |
| Toggle | 4.67 | 4.13 | 3.56 | 2.99 |
| Search | 38.17 | 11.97 | 11.64 | 10.65 |
| Public | 17.61 | 7.97 | 9.57 | 6.66 |

¹ Off refers to Inertia DevTools. OPcache was active in all four modes. The exploratory local harness collected 1,200 primary measurements plus the OPcache comparison. These are diagnostic samples, not revised physical results.

1. **High-confidence benchmark overhead.** The pilot forces APP_ENV=local with APP_DEBUG=false. Inertia Laravel v3.8.0 DevTools/DevTools.php enables recording by default in local mode. PropsResolver recursively reports each property to RequestRecorder, then Response::toResponse calls pageRendered to build the collected payload. The production image defaults to production mode. Local warm reader median fell from 31.44 to 7.97 with only recording disabled. Prop resolution fell from 13.31 to 1.74 and the page recorder span from 11.14 to 0.002. JSON encoding was about 0.11 in both. Response bodies were about 84 KB for reader, 66 KB public, 71 KB folder and 4.4 KB article. Posts account for about 58.6 KB, feeds 16.4 KB and navigation 6.5 KB of reader JSON. The folder still returns 100 posts but only 25 display feeds. This explains a large local cost with the same endpoint pattern as the Pi. The physical fraction remains unmeasured.
2. **Runtime.** The pilot launches php85 -S with 160M and bypasses docker/run.sh configuration and view caching. Routes are cached in the image. No explicit OPcache enable override appeared in the examined image PHP INI files. The pilot does not report effective server OPcache. In a separate ten-sample local comparison with recording off, the CLI server reported active OPcache even with enable_cli=0. Explicitly disabling opcache.enable moved reader median from 7.97 to 66.15 and bootstrap from 1.20 to 41.03. Check actual server status rather than inferring it from CLI settings. Under active OPcache, switching to FPM alone made little local reader difference. Caching configuration reduced FPM reader bootstrap from 1.24 to 0.51. Pre-controller work after bootstrap was about 2.03 including routing, session and authentication. FPM was probed directly, without normal proxy overhead.
3. **SQL and counters.** With recording off on the local HTTP server, warm reader ran five statements (~0.98 ms total median). Forced miss ran six (~3.04 including grouped ~2.07). Search SQL cost ~4.21. The physical warm reader series asserts no grouped query. The 21.86 ms physical difference between miss and hit medians is descriptive, not paired. ReaderNavigation caches one aggregate slot per profile for 120 s keyed by database, reader, authentication and library revisions, day bounds, feed IDs and search. Search changes can evict the prior slot. Folder and saved totals are assembled separately. ReadingState increments the revision on change. Each observed post-toggle GET recalculated grouped counts and the next GET hit the cache. No grouped query ran inside the PATCH.
4. **Unresolved physical toggle tail.** The transaction reserves a writer, validates membership and existing state, inserts or deletes the read record, increments the revision and checks the result. The local CLI recording-off toggle used seven statements (~0.39 ms), median commit ~0.24 vs ~0.02 on no-op, session read/write ~0.04/0.05. Local journal mode DELETE, synchronous 2. Query events exclude commit and may exclude connection setup. Local file times cannot establish Pi sync latency. Candidate causes include journal flush, storage contention, session writes, scheduling and CPU throttling. The single-client pilot gives no evidence of competing RSS+ application writers. Do not infer failing storage or change durability from percentile differences.

## Evidence review

The exported ZIP matched SHA256 4f749467b4fe94a4754f68ff4709c39b6c50e39a35227b87e6e477b5f2b1824a before opening. All result fields matched summary.json. The summary identifies the containerd manifest 2722bea53b0592a78e534d16b5b4148f0a6e3c964319998fd67681b48824b3fb, PHP 8.5.14 and SQLite 3.54.1. The administrator ran integrity and FK checks on an in-memory copy. checks.json confirms integrity OK, zero FK errors, 100 feeds, 10,000 posts, 10,000 distinct live reads for the synthetic reader, 200 bookmarks, 100 Read Later, four folders, 1,000 extended bodies and zero jobs. The database stayed on the Pi. Its reported 8,458,240 bytes agree with result.json.

All 850 host and 2,136 guard observations were read. Maximum sample gaps were 1.46 and 0.34 s. The quota remained 100000/100000 with 1–3 processes, peak 122,844 KiB sampled RSS, no hard memory telemetry and no power data. Host CPU peaked at 44.06%, temperature ranged from 53.07 to 59.40 °C, one-minute load from 0.33 to 0.89, minimum available memory about 6.50 GiB and minimum free disk 17.36 GiB. These samples show no resource guard excursion. They cannot exclude short stalls.

| Phase | Mean HTTP ms | CPU ms per iteration | Host CPU mean % | Mean °C | Mean load | Peak RSS MiB |
|---|---:|---:|---:|---:|---:|---:|
| Home | 187.04 | 191.78 | 12.74 | 55.31 | 0.42 | 112.41 |
| Reader | 339.25 | 342.10 | 17.63 | 56.51 | 0.57 | 118.02 |
| Forced miss | 359.25 | 359.10 | 17.80 | 57.43 | 0.69 | 118.52 |
| Folder | 217.38 | 218.71 | 14.37 | 57.13 | 0.75 | 118.46 |
| Search | 371.03 | 369.40 | 17.64 | 57.72 | 0.71 | 119.96 |
| Cursor | 340.26 | 344.02 | 16.81 | 58.01 | 0.78 | 118.51 |
| Article | 63.46 | 63.81 | 8.09 | 56.50 | 0.67 | 115.71 |
| Toggle | 154.02 | 74.71 | 11.15 | 55.49 | 0.72 | 113.90 |

CPU is the cgroup delta over 101 iterations including warm-up, client, guard and untimed work. HTTP means exclude warm-up. The two measures are indicative and can cross. Host means are sample averages within phase time bounds. Host utilization rises during computationally expensive reads. The worst toggle tail occurred in a cooler, lower-CPU phase. The warm reader appears CPU-bound and the strongest reproduced cause is local-mode Inertia instrumentation. The toggle phase has an approximate 79 ms per-iteration wall/CPU gap. Durable journal writes are a leading hypothesis, with scheduling, session I/O or other waits still possible. The first bulk action used 257 ms CPU in 517 ms elapsed versus approximately 100 ms CPU in 98 ms on repeat. Different row work and single samples preclude causal attribution. No per-request ordering, storage I/O or throttle counters survived the original run. There is no evidence to justify application changes or lower durability.

## Corrected pilot and retest decision

The admin package keeps 6dc7807, the original guard and both archive pins. It separately authenticates workload.php. Effective OPcache, configuration and route caching and disabled Inertia diagnostics are mandatory. A file session handler subclass times the parent write. Transaction events bound the commit, SQL events identify writer reservation, revision changes and grouped queries. The last changed revision must miss once then hit. Ordered samples include epoch and monotonic clocks, direction, cgroup usage and throttling, and optional cgroup I/O pressure. Pressure is aggregate stall time and can be unavailable. It cannot identify competing host services. No session data or SQL bindings are collected.

The corrected Mac smoke test used shortened pacing, simulated cgroup values and temporary paths. It confirmed active OPcache, cached configuration and routes, recording off and SQLite DELETE/FULL. Reader, grouped, search and toggle p95 were respectively 7.66, 2.14, 10.90 and 3.25 ms. Native CI retains all original delays, one core, eight PIDs and the safety checks. Neither environment qualifies the Pi.

After approval follow the packaged operator guide, using a fresh private stage and the already loaded image. Review preflight before authorizing a single attended run. Preserve sorted and ordered results and both monitor traces. Compare slow toggles with fast toggles by direction, commit, session, reservation, CPU throttling and I/O pressure. If durable commit dominates, investigate isolated storage first. If bootstrap dominates, check the effective runtime and proxy differences. If the reader remains slow, profile property processing with diagnostics off before changing response structure. Retain existing acceptance gates, privacy, security, SQLite durability, all four reader layouts and public behavior. No production changes or physical execution form part of this investigation.

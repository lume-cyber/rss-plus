# RSS+ v0.3.0 • Final physical journal comparison

**Approved performance exception for v0.3.0.** Individual read/unread p95 failed the original strict target below 150 ms. The exception covers only that latency criterion on the tested Raspberry Pi 4, 8 GB, DietPi ARM64, one CPU, 100 synthetic feeds and 10,000 articles. DELETE with FULL synchronization measured 114.95 ms median, 212.56 ms p95 and 262.40 ms maximum. 38 of 200 requests missed the target with zero operation failures. There is no replacement threshold. All remaining performance, security, functionality, durability, resource and integrity requirements still apply.

## Evidence and method

Application 6dc7807a43734482a3cbe62b63d0e1fde1373e0d. Diagnostic implementation 937aac27944734321efb6a5f9006413a742c1c71, PHP 8.5.14, SQLite 3.54.1. All summaries identify containerd manifest 2722bea53b0592a78e534d16b5b4148f0a6e3c964319998fd67681b48824b3fb. Four successful single-core 100-subscription, 10,000-post trials used DELETE, WAL, WAL, DELETE in sequence.

Verified ZIP SHA256 5147b6d815586eb7678d6194ab200e995a7c3bc71860196d15b885e8912f9d94 before opening. All 20 expected files matched SHA256SUMS. Complete result objects matched the corresponding fields in each summary. For each trial we checked 100 monotonically ordered, nonoverlapping toggles of the same post, alternating read and unread, against the independent sorted timing list. Each had a positive commit, one revision increment, one checked HTTP connection and no grouped unread query. The first subsequent reader refresh recalculated counts, the next reused them.

Medians average the middle pair. The nearest-rank p95 is observation 95 of 100, 190 of 200 or 380 of 400 after sorting. Misses are successful requests taking at least 150 ms. No warmups or extra probes enter these pools. All values below are milliseconds unless stated otherwise.

## Original acceptance gates

| Trial | Reader <250 | Grouped SQL <250 | Search <500 | Toggle <150 | Toggle misses |
|---|---:|---:|---:|---:|---:|
| 1 DELETE | 101.48 | 15.89 | 122.65 | 239.89 | 27/100 |
| 2 WAL | 96.91 | 15.59 | 120.75 | 157.03 | 11/100 |
| 3 WAL | 104.06 | 15.35 | 121.78 | 238.36 | 30/100 |
| 4 DELETE | 100.71 | 15.82 | 120.17 | 168.13 | 11/100 |

| Primary toggle | Median | p95 | Maximum | Miss rate |
|---|---:|---:|---:|---:|
| 1 DELETE | 124.92 | 239.89 | 262.40 | 27% |
| 2 WAL | 107.64 | 157.03 | 186.95 | 11% |
| 3 WAL | 137.11 | 238.36 | 281.81 | 30% |
| 4 DELETE | 105.65 | 168.13 | 203.64 | 11% |
| DELETE pooled | 114.95 | 212.56 | 262.40 | 38/200 (19%) |
| WAL pooled | 119.57 | 215.99 | 281.81 | 41/200 (20.5%) |
| Both modes | 116.20 | 215.99 | 281.81 | 79/400 (19.75%) |

All four runs had zero operation failures. Of the 400 toggles, 31 took at least 200 ms and five reached 250 ms. The first pair favored WAL by 82.85 ms at p95, the reverse pair favored DELETE by 70.23 ms. The pooled gap of 3.43 ms is small compared with the variation between runs. There are two trials per mode on the same host, not 400 independent hardware replications. There is no consistent end-to-end WAL advantage.

## Where time went

Each cell is median / p95 / maximum. Costs are paired within a request before calculating percentiles. The wall clock includes a timed disconnect before sending the response. The server timer ends before disconnect. Neither is a measure of browser rendering.

| Primary sample, 200 per mode | DELETE | WAL |
|---|---:|---:|
| Commit interval | 58.38 / 156.63 / 191.88 | 27.95 / 125.68 / 196.53 |
| Connection close | 0.77 / 0.87 / 1.45 | 25.88 / 100.99 / 181.00 |
| Commit plus close | 59.15 / 157.38 / 192.68 | 61.11 / 160.46 / 227.08 |
| Remaining wall time | 55.00 / 69.01 / 77.39 | 54.94 / 69.20 / 78.41 |
| SQL statements | 6.34 / 6.70 / 8.96 | 6.56 / 6.96 / 7.63 |
| File session write | 0.66 / 0.76 / 4.29 | 0.67 / 0.74 / 3.49 |

Across passing and slow requests respectively, mean commit plus close was 55.42 and 134.69 for DELETE, 54.25 and 137.90 for WAL. All other work averaged 55.05 versus 56.39 and 55.10 versus 56.17. Commit plus close alone breached 150 ms 13 times on DELETE and 17 times on WAL. Arithmetic removal of every measured SQL statement and session write would still leave 205.57 and 208.53 ms p95. This sensitivity check does not propose removing those operations.

The dominant variation is in durable commit and last-handle release. WAL's shorter commits shift significant cost to close, consistent with final-handle checkpoint and cleanup. The trace cannot distinguish the exact share from filesystem flush, checkpoint, scheduling or competing I/O. The [SQLite WAL documentation](https://sqlite.org/wal.html) describes the last-connection behavior. Keeping FULL and acknowledging changes only after commit protects the existing contract.

## Secondary probes

The following measurements occur after bulk marking. They use a different state distribution from the primary HTTP trial. The short arm always precedes the held arm. Checkpoints are outside HTTP timing. No secondary result substitutes for a failed primary gate.

| Probe, samples per mode | DELETE median / p95 / max | WAL median / p95 / max |
|---|---:|---:|
| Additional short-lived PATCH, 20 | 124.48 / 144.50 / 149.92 | 151.87 / 233.49 / 239.80 |
| Next authenticated article GET, 20 | 65.06 / 67.20 / 67.21 | 68.99 / 108.77 / 197.93 |
| Second connection held open, PATCH, 200 | 114.76 / 248.99 / 323.62 | 71.76 / 174.29 / 316.62 |
| Held commit, 200 | 59.75 / 193.93 / 262.97 | 17.17 / 119.86 / 260.14 |
| Held HTTP disconnect, 200 | 0.76 / 0.87 / 0.95 | 0.85 / 0.94 / 1.01 |
| Subsequent GET with open handle, 38 | 65.40 / 89.74 / 124.48 | 62.22 / 74.69 / 124.53 |
| PASSIVE checkpoint, 20 WAL | n/a | 28.78 / 72.36 / 155.71 |
| Concurrent writer commit, 24 | 131.09 / 227.99 / 232.41 | 17.47 / 44.76 / 73.24 |
| Concurrent snapshot read, 24 | 2.84 / 2.96 / 2.97 | 2.89 / 2.99 / 2.99 |

Held WAL missed 12/200 versus 49/200 for DELETE. Individual held WAL p95 varied from 186.23 to 102.19 ms. The final keeper closes cost 1.37 and 1.40 ms for WAL after periodic checkpoints, and 0.52 and 0.57 for DELETE. The concurrent SQL probe deliberately keeps the reader snapshot open for 30 ms. WAL helps this contention case. It does not demonstrate sufficient benefit in the existing short-lived HTTP path to justify a persistent connection, altered checkpoint scheduling or changed backup behavior.

## Controls, storage and reliability

All four runs matched fixture SHA256 beeec73ed47f35b0f6b1b3ac592106794cf8a982683ffce3b831d56084897c96. Each reported the expected mode, FULL (2), active OPcache and configuration cache, and disabled DevTools. The pinned [workload](https://github.com/lume-cyber/rss-plus/blob/937aac27944734321efb6a5f9006413a742c1c71/tests/Benchmarks/pi4/admin/workload.php) checks journal, FULL and foreign keys on relevant connector and probe opens. All 3,656 recorded HTTP observations show one checked connection apiece. The exporter records the reported setting. The databases were excluded, so there was no independent live connection inspection or local SQLite recheck.

All four administrator reports confirm integrity, zero FK errors, 100 feeds, 10,000 articles and reads, 200 bookmarks, 100 Read Later entries, four folders, 1,000 extended bodies and zero jobs. Final size was 8,458,240 bytes each. Each run recorded 5,000 bulk changes then zero on repeat, successful interrupted-transaction rollback and acknowledged state recovery, final revision 225, nine files backed up and restored, and a verified restored copy in DELETE mode. These are process-crash and restore tests. They do not establish power-loss behavior. No database sidecars were reported after final close.

There were 2,785 host and 6,973 guard observations. The CPU quota was one core throughout. No primary toggle was throttled. Five throttle events occurred in other recorded operations. No primary request supplied I/O pressure data. Mean toggle-phase host CPU ranged from 9.00% to 10.40%, whole-run maximum temperature was 55.50°C, maximum one-minute load 1.14, minimum available memory 6.54 GiB and minimum free space 17.13 GiB. Peak sampled combined RSS ranged from 113.71 to 114.24 MiB. No guard violation was evident. Sampled WAL maxima were 16,512 bytes during primary toggles, up to 173,072 held and 197,792 during overlap, with 32,768 bytes shared memory. Samples can miss transient file growth.

Host trace gaps between trials were 510.34, 610.38 and 154.45 seconds. Trial 4 started at 54.04°C versus 52.10–52.58°C earlier. Its shorter cooldown may have affected caches, temperature or background activity. The size and direction of bias are unknown. Trial 4 remains included. No measurement identifies failing hardware, an individual storage device or competing service as the cause.

## User experience and decision

The candidate's [library handler](https://github.com/lume-cyber/rss-plus/blob/6dc7807a43734482a3cbe62b63d0e1fde1373e0d/resources/js/Parts/useLibrary.js) guards duplicate actions on the same article. [Article controls](https://github.com/lume-cyber/rss-plus/blob/6dc7807a43734482a3cbe62b63d0e1fde1373e0d/resources/js/Parts/ArticleActions.vue) disable while pending. State changes only after success, with a status notice, error handling and cross-tab notification. A refresh is scheduled after 70 ms when no mutation remains pending. A delay can therefore be visible while marking articles, and counters can settle later. These loopback timings do not include the real browser, network or rendering. No UI credit is applied to the gate.

Retain DELETE with FULL synchronization. WAL moved costs from commit to connection close and provided no consistent advantage on the primary path. The measurements do not justify a persistent database connection or application changes. This decision does not authorize a release or deployment.

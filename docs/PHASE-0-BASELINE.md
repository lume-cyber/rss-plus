# Phase 0 · Public reader baseline

Measured on 2026-12-26 against rssplus-v0.2.0 (2fed7f1) in a clean archive.
Application source, database schema and production configuration are unchanged.

## Regression checks

- PHPUnit 13.5.4 passed 192 tests and 987 assertions on isolated SQLite.
  PHPStan passed at the configured level. Existing PostViewController tests
  cover public home, a partial second page, title search, tag and encoded
  feed navigation. The benchmark additionally checks HTTP 200, the Posts
  component, expected page lengths, unique URLs within each synthetic page,
  matching titles and no queued refreshes.
- Headless Chromium used the 100-feed home response rendered by Laravel
  with local built assets and intercepted requests. Select each layout,
  reload, verify post-format and 100 rendered posts, then compare document
  scrollWidth with clientWidth. All 32 combinations preserved the selection.
  This checks browser storage and rendering, not a live server round trip.

| Width in CSS px | Card | Grid | List | Compact |
| --- | --- | --- | --- | --- |
| 320 | Fits | 72 px overflow | Fits | Fits |
| 390 | Fits | 2 px overflow | Fits | Fits |
| 768 | Fits | Fits | Fits | Fits |
| 1440 | Fits | Fits | Fits | Fits |

Both themes produced the same results. Grid uses a fixed minimum tile width.
The future layout gate requires zero horizontal overflow in every case.
Other known limitations from code review include non-deterministic ties,
search lost on page navigation, the query 0 and literal wildcard handling,
and a Next link for exactly 100 results. Preserve supported behavior while
testing these separately as defects. See [acceptance gates](READING-EXPERIENCE.md#required-regression-and-acceptance-tests).

## Method

Run from an isolated checkout with locked Composer development dependencies
and built assets. The CLI harness creates and migrates a fresh temporary
file-backed SQLite database per size, fakes the queue, prevents stray Laravel
HTTP requests and removes fixtures on exit. No real subscription data.

```sh
for feeds in 100 500 1000
do
  APP_ENV=testing php tests/Benchmarks/reader.php "$feeds"
done
```

ARM64 Mac, PHP 8.5.12, SQLite 3.54.1, default indexes without ANALYZE.
Each feed has 100 fresh synthetic posts, 180-byte descriptions and one
title containing needle. Ten posts share each timestamp. A tag covers 25
feeds. Database sizes were 3.08, 15.84 and 32.01 MiB respectively.

Each case uses one warm-up and 20 timed Inertia JSON GETs. Reset the route
controller and feed provider each time. The Laravel HTTP kernel runs in
process with array sessions and cache. App time includes middleware,
catalogue loading, SQLite access writes, hydration and response generation.
It excludes bootstrap, termination, network, proxy and browser rendering.
SQL timings use Laravel query events. Posts is the article SELECT alone.
All times are medians in milliseconds except nearest-rank app p95. Peak
is maximum PHP heap in MiB during handling, including the warm framework,
excluding native SQLite allocations and process RSS. Payload is uncompressed
response KiB. A small warm sample is directional, not a Pi capacity claim.

Deep starts at offset 80% of the dataset. Past requests the first empty
page. Hit searches needle, miss searches absent. Each nonempty result has
100 posts. Query counts include the feed catalogue and access updates.

### 100 feeds · 10,000 articles

| Case | Rows | Queries | Posts | All SQL | App | App p95 | Peak | Payload |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 100 | 4 | 1.60 | 2.67 | 7.44 | 8.21 | 38.08 | 62.8 |
| second | 100 | 4 | 1.97 | 3.05 | 7.95 | 8.82 | 36.21 | 62.8 |
| deep | 100 | 4 | 10.93 | 12.02 | 17.24 | 18.14 | 34.33 | 63.0 |
| past | 0 | 4 | 10.56 | 11.68 | 14.37 | 15.53 | 33.46 | 13.7 |
| hit | 100 | 4 | 2.30 | 3.33 | 8.09 | 8.96 | 33.90 | 63.7 |
| miss | 0 | 4 | 4.68 | 5.79 | 8.56 | 9.26 | 33.49 | 13.7 |
| feed | 100 | 3 | 0.11 | 0.58 | 3.87 | 4.49 | 33.83 | 49.3 |
| tag | 100 | 3 | 0.50 | 1.02 | 4.67 | 4.96 | 33.77 | 52.5 |

### 500 feeds · 50,000 articles

| Case | Rows | Queries | Posts | All SQL | App | App p95 | Peak | Payload |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 100 | 4 | 6.46 | 9.32 | 22.59 | 23.79 | 39.43 | 118.1 |
| second | 100 | 4 | 6.67 | 9.35 | 22.48 | 23.91 | 38.96 | 118.5 |
| deep | 100 | 4 | 66.31 | 69.36 | 83.26 | 91.85 | 38.48 | 118.3 |
| past | 0 | 4 | 68.51 | 71.37 | 83.29 | 84.42 | 38.01 | 69.0 |
| hit | 100 | 4 | 24.38 | 27.09 | 41.09 | 44.00 | 38.45 | 119.0 |
| miss | 0 | 4 | 49.78 | 52.92 | 65.03 | 74.49 | 38.04 | 69.0 |
| feed | 100 | 3 | 0.12 | 1.24 | 7.56 | 7.92 | 38.05 | 49.3 |
| tag | 100 | 3 | 0.52 | 1.67 | 8.22 | 8.98 | 37.67 | 52.5 |

### 1,000 feeds · 100,000 articles

| Case | Rows | Queries | Posts | All SQL | App | App p95 | Peak | Payload |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 100 | 4 | 12.97 | 17.86 | 42.73 | 44.60 | 42.01 | 187.4 |
| second | 100 | 4 | 12.82 | 17.30 | 41.48 | 44.37 | 43.00 | 187.9 |
| deep | 100 | 4 | 139.01 | 143.72 | 168.93 | 171.12 | 43.44 | 187.7 |
| past | 0 | 4 | 141.69 | 146.36 | 169.39 | 178.99 | 43.04 | 138.4 |
| hit | 100 | 4 | 52.18 | 56.86 | 81.80 | 86.06 | 43.48 | 188.3 |
| miss | 0 | 4 | 101.34 | 106.44 | 128.78 | 134.84 | 43.07 | 138.4 |
| feed | 100 | 3 | 0.11 | 1.94 | 11.70 | 12.58 | 42.68 | 49.3 |
| tag | 100 | 3 | 0.54 | 2.48 | 12.71 | 13.47 | 42.04 | 52.5 |

## Interpretation and targets

At 100,000 articles deep pagination spends 139 ms in the posts query,
while a miss scans for 101 ms. Even the empty page returns 138 KiB of
metadata. A single-feed query stays near 0.1 ms while its application
cost triples as the catalogue grows. Query count alone misses this cost.
Prioritize deterministic navigation, avoiding repeated catalogue work
and measuring real plans before adding indexes. No optimization is included.

- Re-run all sizes with the same environment and fixtures. Investigate
  reproducible increases above 20% in median application time, p95, heap
  or payload over three runs. Keep query count independent of dataset size.
  Require correct scope, stable pagination for fixed data and no data loss.
- Native ARM64 CI must pass image and frontend builds, PHPStan, PHPUnit,
  startup and installation, HTTPS, upgrade, recovery and rollback checks.
  Consult the Actions run for the exact commit.
- Separately qualify on a file-backed Pi with simultaneous refresh and
  reading. At 500 feeds target timeline and counts p95 below 250 ms each,
  search below 500 ms, writes below 150 ms and idle memory growth at most
  20%. See the [full plan](READING-EXPERIENCE.md#delivery-and-acceptance-gates).
  Personal state, concurrent workloads and Pi latency remain future tests.

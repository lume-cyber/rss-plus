# RSS+ v0.3.0 qualification

This historical baseline predates the [final audit](PRE-RELEASE-AUDIT.md) and [physical decision](PHASE-6D.md). Use the latest dependency review for release decisions.

Review scope covers the changes from rssplus-v0.2.0 (2fed7f1) through
Phase 5 (5fc075f) and the Phase 6 fixes. The test systems used synthetic
feeds and disposable credentials. Production data and services were outside
this review.

## Counter cost

The Phase 4 regression came from calculating a live total and a local-day
total across the entire catalogue on every page. EXPLAIN QUERY PLAN showed
covering indexes on posts(feed_id, published_at) and reader_reads(post_id).
The index lookup still ran for each matching article. No new index was needed.

ReaderNavigation uses one replaceable entry per profile for the two
numeric maps. It expires after 120 seconds. The keyed fingerprint covers
the database, profile and authentication versions, library revision,
day boundaries, configured IDs and exact search. Searches do not create
new cache keys. No text, URLs or raw search terms are stored in the maps.
Folders and visibility are recalculated from current membership. The
smaller saved aggregate runs live. A hit takes five queries for a library
page, a miss six. Public requests bypass personal counts entirely.

Feed health updates invalidate the revision inside the refresh transaction.
Read changes, saves, bulk marking and folder changes also advance it.
Each pruning batch now commits its invalidation alongside the deletes,
even if the worker stops between batches. Tests include an interrupted
revision write, a cache hit without the aggregate, overlapping folders,
search, DST, hidden feeds and read changes. Direct SQL edits outside
the application do not participate in this protocol. Restore matching
storage and cache together. Never share the cache across installations.

## Measurements

ARM64 development Mac, PHP 8.5.12, SQLite 3.54.1. The same file-backed
fixture before and after used 100 articles per feed, half read, one
saved per 100 and 25 feeds per folder. Timings cover in-process Laravel
HTTP requests after one warm-up and 20 measured samples. They exclude
bootstrap, network and browser rendering. Phase 5 used the original
array-cache harness without a count cache. Phase 6 used a disposable
file cache. Run the commands in [Pi qualification](PI-BENCHMARK.md) to
repeat. Times in milliseconds.

| Articles | All before | All warm | Warm p95 | Count miss page | Grouped SQL p95 | Unread before / warm | Search before / warm |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 10,000 | 7.30 | 6.90 | 9.23 | 9.28 | 2.69 | 7.23 / 5.91 | 11.91 / 9.87 |
| 50,000 | 27.50 | 16.92 | 17.75 | 27.97 | 10.75 | 27.09 / 17.00 | 51.41 / 34.38 |
| 100,000 | 53.68 | 31.99 | 38.10 | 54.45 | 22.41 | 53.83 / 31.60 | 101.82 / 66.86 |

Values other than p95 are medians. Cache misses still scan matching
articles. The first request after a mutation may be slower than Phase 5.
Repeated searches benefit only while their slot remains current. At 10,000
articles the warm p95 rose from 7.62 to 9.23 ms in this run. A separate
run measured 5.45 ms. Treat small differences as variable. At 100,000,
a second run measured 32.07 ms warm and 55.84 ms with eviction.

| Articles | Base DB MiB | With personal data MiB | Peak list heap MiB | Toggle ms | Bulk ms |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 10,000 | 3.16 | 3.37 | 34.53 | 1.06 | 26.80 |
| 50,000 | 15.91 | 17.04 | 37.33 | 1.27 | 65.02 |
| 100,000 | 32.09 | 34.32 | 40.82 | 1.44 | 122.21 |

Bulk marks half the dataset once. Repeating changed zero rows. Peak
list heap includes search. The largest measured bulk heap was 39.89 MiB.
The separate content fixture stored 3,276,800 UTF-8 bytes in 100 entries,
with 3,342,336 bytes of SQLite growth including posts and 38.04 MiB peak
PHP heap. A fifth identical refresh added no pages. The default 128 MiB
limit covers text only. Allow for the rest of SQLite and backups.

The 100-request Pi workload was exercised on the Mac with 50,000 posts
and 1,000 saves. Warm timeline, grouped count, search and toggle p95
were 17.70, 10.91, 39.60 and 1.73 ms respectively. These figures cannot
establish physical Pi latency, concurrent contention or idle memory.

## Security and compatibility

- The session guard rotates the session and CSRF token on login. Logout,
  expiry, reset and revocation are covered. Source and account throttling
  complement HTTPS and exact proxy trust. Basic administration remains separate.
- The review followed public, private, tag, feed, saved, thumbnail and
  article routes through their middleware. Private requests require a
  live session. Saved IDs are owner scoped. A configured source is required
  for live text and a matching local thumbnail. Public mode intentionally
  exposes feed URLs and article excerpts. Disable it for sensitive sources.
- Feed and thumbnail requests share the existing public-destination HTTP
  client. Reading content is extracted offline and interpolated as text.
  No raw HTML sink was found in Vue. Saved excerpts stay within their
  existing limits. See [security](../SECURITY.md) for operating assumptions.
- Composer audit against composer.lock and npm audit reported zero known
  advisories including development dependencies. No lockfile changed.
  A pattern review of reachable Git blobs for common keys, tokens, hashes
  and embedded credentials found example configuration and test fixtures.
  No live secret was identified. Pattern scans cannot rule out every secret.
- Local PHPUnit passed 224 tests and 1,626 assertions. PHPStan and the
  optimized frontend build passed. The [upgrade procedure](UPGRADE.md)
  requires a stopped backup and a separate restore location.

## Interface and manual checks

Isolated Chromium exercised Card, Grid, List and Compact at 320, 390,
768 and 1440 CSS pixels in light and dark across signed-in private and
anonymous public modes. All 64 cases passed. Tests included navigation,
keyboard help, article movement, read and save controls, focus return,
scroll restoration and interception of third-party requests. We corrected
public publisher-label contrast, search text and the mobile filter button.
Sampled axe WCAG A/AA checks passed on both themes at 320 and 1440,
including sign-in, management, mobile menu, settings and article reader.

Before declaring accessibility conformance, check VoiceOver and NVDA
announcements, reading order, modal focus, shortcut opt-out, live counters,
keyboard-only folder editing, 200–400% zoom, forced colors, reduced motion,
touch targets and mobile orientation on physical devices. Automated results
alone do not establish conformance.

## Native compatibility rehearsal

[ARM64 CI run 52147549303](https://github.com/lume-cyber/rss-plus/actions/runs/52147549303)
passed on 87cae39. The isolated workflow built the candidate and the pinned
v0.2.0 source at 2fed7f1. It verified fresh startup, restart, HTTPS proxy
trust, CSRF, reader and administrator isolation, private routes, logout
and thumbnail protection. The upgrade retained the feed configuration,
300 articles, representative thumbnail bytes, the installation key and
SQLite integrity. The same synthetic administrator credentials and public
page-two query worked before migration, after migration and after restoring
the stopped backup on v0.2.0. One pending job recovered across restart.
Idle container memory was 93.33 MiB in this CI sample. It is not a Pi
comparison. No release image was published.

No blocking defect was found in these checks. Keep the physical-device
load comparison and manual accessibility work visible in release planning.

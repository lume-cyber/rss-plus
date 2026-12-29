# Phase 1 · Public reader navigation and presentation

Based on 9c2f734. See the [Phase 0 measurements](PHASE-0-BASELINE.md)
and the [reading experience plan](READING-EXPERIENCE.md).

## Compatibility and behavior

- Home, tag and double-encoded feed paths retain 100 posts per page and
  accept plain page numbers. A 101st result determines whether Next exists.
  Keep the existing guest layout key and Card fallback. ArticleList,
  ArticleMeta and ArticlePagination are reusable. The optional actions slot
  is empty. This phase adds no account, reading state or reading panel.
- New links keep the page number and search term and carry an encrypted,
  authenticated cursor. It binds the filter, feed IDs, query and page size.
  Next and Previous seek from the edge by publication time and ID. The first
  query records the highest post ID in that same SQLite snapshot. Later
  inserts, including backdated imports, appear on a fresh timeline.
  Invalid or mismatched cursors fall back to the requested numbered page.
- This is an insertion boundary, not a long-lived database transaction.
  Edits that move publication dates, pruning and subscription changes can
  change an active traversal. Plain numbered requests without a cursor see
  live offsets. Return home to start a new traversal.
- Search checks title and description together inside the feed scope.
  SQLite LIKE treats %, underscore, backslash and the escape character as
  literal input here. The query 0 works. SQLite's default Unicode case
  folding limitations remain. Submitting a search resets pagination.
- Warm pages use two SQL queries across all sizes. One loads configured
  feeds and the other fetches posts with the optional scalar maximum ID.
  The access timestamp is written in batches at most once per minute for
  sequential fresh requests. A cold feed catalogue needs additional bounded
  inserts and reads for missing rows. Refresh queue work is separate.

## Query plans

Reproduce in the same isolated test setup as Phase 0. Use
`APP_ENV=testing php tests/Benchmarks/reader.php 500 --plans` for plans.
Timings below use the same command without the plans flag at all sizes.
The additional cursor case obtains the preceding page outside the timer and
checks that the returned IDs exactly match the deep numbered page.

SQLite EXPLAIN QUERY PLAN showed the following access paths on all fixtures.

| Request | Observed plan |
| --- | --- |
| Multi-feed home | Ordered scan on posts_published_at_index using SQLite likely() on membership |
| Deep home cursor | Range search on posts_published_at_index with published_at upper bound |
| Single feed | Search on posts_feed_id_published_at_index |
| Tag or literal search | Search on posts_feed_id_index followed by a temporary order B-tree |

SQLite secondary indexes already include the rowid, which aliases the integer
post ID. The reverse publication scan resolves ties without an extra index.
The broad home hint avoids a temporary sort on fresh databases. Applying it
to substring searches performed worse on the sparse match fixture, so search
retains planner choice. Recheck on installations with many inactive or hidden
feeds. Substring search and legacy deep offsets still scale with data size.

## Measurements

Same ARM64 development Mac, PHP 8.5.12 and SQLite 3.54.1. File-backed
fixtures, ten equal timestamps per group, 100 articles per subscription,
one warm-up and 20 timed in-process Inertia GETs per case. Each deep query
starts at 80% of the dataset. Times in ms, memory in MiB. SQL measures
the article SELECT. Application time includes database and serialization,
excluding bootstrap, browser and network. These are development measurements.
Pi qualification remains a later gate.

### 100 feeds · 10,000 articles

| Case | Phase 0 median | Phase 1 median | Phase 1 p95 | SQL before | SQL after | Peak before | Peak after |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 7.44 | 4.75 | 4.91 | 1.60 | 0.16 | 38.08 | 38.29 |
| second | 7.95 | 4.76 | 5.14 | 1.97 | 0.19 | 36.21 | 37.39 |
| deep | 17.24 | 7.02 | 7.58 | 10.93 | 2.38 | 34.33 | 36.48 |
| past | 14.37 | 5.55 | 5.82 | 10.56 | 3.00 | 33.46 | 35.09 |
| hit | 8.09 | 8.04 | 8.25 | 2.30 | 3.34 | 33.90 | 34.66 |
| miss | 8.56 | 5.56 | 5.71 | 4.68 | 3.16 | 33.49 | 33.65 |
| feed | 3.87 | 3.56 | 3.66 | 0.11 | 0.11 | 33.83 | 34.07 |
| tag | 4.67 | 4.28 | 4.44 | 0.50 | 0.51 | 33.77 | 34.05 |
| cursor | — | 4.87 | 4.97 | — | 0.16 | — | 34.09 |

### 500 feeds · 50,000 articles

| Case | Phase 0 median | Phase 1 median | Phase 1 p95 | SQL before | SQL after | Peak before | Peak after |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 22.59 | 12.60 | 12.75 | 6.46 | 0.27 | 39.43 | 39.62 |
| second | 22.48 | 12.75 | 12.94 | 6.67 | 0.30 | 38.96 | 39.67 |
| deep | 83.26 | 43.36 | 43.87 | 66.31 | 30.36 | 38.48 | 39.70 |
| past | 83.29 | 47.69 | 48.81 | 68.51 | 37.14 | 38.01 | 39.26 |
| hit | 41.09 | 29.42 | 29.94 | 24.38 | 16.67 | 38.45 | 39.82 |
| miss | 65.03 | 27.05 | 27.70 | 49.78 | 16.53 | 38.04 | 39.37 |
| feed | 7.56 | 6.89 | 7.13 | 0.12 | 0.11 | 38.05 | 39.48 |
| tag | 8.22 | 7.65 | 8.06 | 0.52 | 0.54 | 37.67 | 39.25 |
| cursor | — | 12.78 | 13.00 | — | 0.27 | — | 39.35 |

### 1,000 feeds · 100,000 articles

| Case | Phase 0 median | Phase 1 median | Phase 1 p95 | SQL before | SQL after | Peak before | Peak after |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| home | 42.73 | 22.85 | 23.15 | 12.97 | 0.44 | 42.01 | 42.17 |
| second | 41.48 | 22.82 | 23.19 | 12.82 | 0.46 | 43.00 | 43.24 |
| deep | 168.93 | 85.19 | 87.13 | 139.01 | 62.17 | 43.44 | 44.29 |
| past | 169.39 | 99.16 | 100.13 | 141.69 | 78.29 | 43.04 | 44.87 |
| hit | 81.80 | 56.49 | 57.18 | 52.18 | 33.55 | 43.48 | 46.22 |
| miss | 128.78 | 54.24 | 54.52 | 101.34 | 33.48 | 43.07 | 45.79 |
| feed | 11.70 | 11.19 | 11.53 | 0.11 | 0.12 | 42.68 | 45.52 |
| tag | 12.71 | 12.08 | 12.52 | 0.54 | 0.55 | 42.04 | 45.10 |
| cursor | — | 23.05 | 23.34 | — | 0.44 | — | 45.36 |

Hit searches for needle, miss searches for absent, past is the first empty
page. Deep uses the legacy numbered URL. Cursor is the new equivalent.

## Regression evidence

- PHPUnit passed 197 tests with 1,082 assertions. PHPStan and Vite passed.
  Includes tied timestamps, inserts during traversal, reverse navigation,
  exact page boundaries, feed/tag isolation, hidden feeds, legacy links,
  scoped cursors, literal searches and bounded catalogue query counts.
- Chromium exercised all four layouts at 320, 390, 768 and 1440 CSS pixels
  in light and dark themes against a loopback preview of 500 synthetic posts.
  All 32 cases retained the selected layout after reload, rendered 100
  posts and had zero document or pane horizontal overflow. Grid previously
  overflowed by 72 and 2 pixels at 320 and 390 respectively.
- Desktop navigation checked disjoint first and second search pages,
  reversal to the same first page, search persistence on tag and feed
  links, no Next for exactly 100 articles and a literal 0 search.

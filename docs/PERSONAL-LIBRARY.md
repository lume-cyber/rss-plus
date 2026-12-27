# Personal library · Phase 3

[Set up a reader account](READER-ACCOUNT.md) and open `/reader`. The library
belongs to that profile in the existing SQLite database. Public pages retain
the anonymous reader, even when the same browser is signed in. Management
credentials do not grant a reader session. No additional worker is required.

## Using the library

| View | Contents and order |
| --- | --- |
| All Articles | Retained articles, newest publication first |
| Today | Publication or estimated first-seen date within the current UTC day |
| Unread | Retained articles without a read record |
| Recently Read | Currently read articles, newest read time first |
| Bookmarks | Private snapshots ordered by bookmark time |
| Read Later | Private snapshots ordered by time added to the queue |

Select a feed, tag or search term to narrow the view. **Clear filters**
returns to the same library view across subscriptions. The main timeline
ignores hidden feeds. Explicit feed and tag filters preserve the existing
visibility rules. Unfiltered saved collections also contain hidden sources
and archived copies. Search in a saved collection matches the saved text.
Use Next and Previous for 100-item pages. Times tie-break on descending ID.
Changing filters starts a new traversal. Edits, pruning or membership changes
can move results between pages.

The **Unread** dot and **Read** check include text. Activate that control
to switch between the two. Opening a link never marks it read. Marking
unread removes the item from Recently Read. New posts require no read row.
A refresh that updates an existing article in place preserves its flags.

**Mark All as Read** asks for confirmation and covers all pages of the
current selection. A server-issued token binds the reader, authentication
version, filters, configured feed IDs, date scope and highest existing ID.
It expires after 15 minutes. Refresh and review the list if asked. The
server applies the same search and view predicates again. Newly imported
rows, including backdated articles, future publication times and archived
copies are excluded. Membership and text edits to existing records can
change the matches before confirmation. Existing read timestamps stay
unchanged. There is no automatic bulk undo.

## Snapshot storage and retention

Bookmark and Read Later are independent. An item in both uses one private
copy. Marking read never clears either flag. The first save captures plain
text from the server, not client-supplied content. Later source edits leave
the copy unchanged. It is an excerpt, not a downloaded publisher page.

| Stored field | Maximum UTF-8 bytes |
| --- | ---: |
| Source name | 256 |
| Title | 1,024 |
| Excerpt | 4,096 |
| Original article link | 2,048 |

Oversized or invalid links, credentials and schemes other than HTTP(S) are
omitted. Valid links may still include sensitive query strings. The maximum
text payload is 7,424 bytes per copy plus SQLite metadata and indexes. No
images, raw XML or full-page HTML are archived. There is no expiry or
automatic quota eviction. Monitor disk space and protect cold backups.

Pruning removes live read history and thumbnails. SQLite nulls the saved
post reference while retaining the copy. Unsubscribing hides the live
article immediately on the next request. Archived copies remain searchable
in the library and can move between collections. They cannot be marked
read or unread. Removing the last flag deletes the snapshot. The UI asks
before removing the last archived copy. A reimport with a new post ID is a
new unread article. The archive is never matched by a similar title or URL.
Deleting the reader profile or rolling back the library migration destroys
personal data. Back up the full stopped storage volume first.

## Synchronization and access

State mutations require the reader session and Laravel web CSRF protection.
The server derives ownership from the session. Each mutation uses a SQLite
transaction. Only supplied flags change. Concurrent changes to different
flags survive, and the last committed value wins for the same flag. A
zero-row update reserves the SQLite writer before reading current state,
avoiding a deferred lock upgrade without modifying a record.

| Method and path | Purpose |
| --- | --- |
| GET /reader, /reader/t/{tag}, /reader/f/{id} | Filter by view, query and pagination cursor |
| PATCH /reader/posts/{id}/state | Set read, bookmarked or later using explicit JSON booleans |
| PATCH /reader/saves/{id} | Change a saved copy by its own ID, including after pruning |
| POST /reader/mark-read | Require confirmed and an encrypted selection token |
| GET /reader/library/version | Check for changes without renewing the reader activity timer |

A committed change increments a profile revision. Tabs send a change signal
through BroadcastChannel without article data. Visible clients check the
revision on focus, on visibility changes and every 30 seconds. A mismatch
refreshes the current page. Other devices need connectivity. Synchronization
does not push feed refreshes or pruning events. No offline edits are queued.

## Verification

Upgrade rehearsal from 1f2a1c8 preserved five subscriptions, 500 posts,
thumbnail bytes, feed configuration and the installation key. SQLite
integrity and foreign key checks passed. Browser checks covered public and
private modes, Card, Grid, List and Compact, light and dark themes, widths
320, 390, 768 and 1440 CSS pixels, two tabs and separate authenticated
sessions. The two-process SQLite test writes both collections and a common
read flag to 20 articles from competing workers.

Run the extended Phase 0 harness from an isolated test checkout with the
locked development dependencies and built assets.

```sh
APP_ENV=testing php tests/Benchmarks/reader.php 1000 --library --plans
```

ARM64 development Mac, PHP 8.5.12 and SQLite 3.54.1. File-backed database
with 1,000 feeds, 100,000 articles, 50,000 read and 1,000 saved in both
collections. One warm-up and 20 in-process Laravel HTTP kernel requests per
case, excluding browser rendering, network and startup. These measurements
do not predict Raspberry Pi latency.

| Request | SQL queries | Median ms | p95 ms |
| --- | ---: | ---: | ---: |
| All Articles | 3 | 22.59 | 22.79 |
| Deep cursor at 80% | 3 | 22.66 | 22.75 |
| Today | 3 | 22.67 | 22.81 |
| Unread | 3 | 22.64 | 22.67 |
| Recently Read | 3 | 22.58 | 22.71 |
| Bookmarks | 3 | 21.87 | 21.99 |
| Read Later | 3 | 21.90 | 21.98 |
| Title/description search | 3 | 56.37 | 57.38 |
| Individual read toggle | 7 | 1.55 | 4.86 |

Peak measured PHP heap was 44.96 MiB. One confirmed bulk request marked
50,000 rows in 118.43 ms using four queries. Repeating it changed zero
rows in 31.85 ms. The bulk operation uses one INSERT SELECT, with no PHP
article list. Very large writes still hold the single SQLite writer until
commit. Query plans showed an unnecessary temporary sort for broad live
timelines with both joins. Those pages use the existing publication index.
Recent and saved views use dedicated timestamp indexes. No feed fetching,
deduplication or existing article index was changed.

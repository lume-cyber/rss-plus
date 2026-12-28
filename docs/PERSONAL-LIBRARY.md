# Personal library · v0.3.0

[Set up a reader account](READER-ACCOUNT.md) and open `/reader`. The library
belongs to that profile in the existing SQLite database. Public pages retain
the anonymous reader, even when the same browser is signed in. Management
credentials do not grant a reader session. No additional worker is required.

## Folders and navigation

Open **Library & settings** on a narrow screen. On desktop use **Hide
sidebar** or **Show sidebar**. Choose **New folder**, enter a name and
check the feeds to include. Use the **Edit** button beside a folder to
rename it, update membership, move it up or down, set its layout or
delete it. Escape cancels the dialog. The triangle button collapses or
expands the folder. A feed can appear in several folders. **Unfiled**
contains every configured feed without a membership. Deleting a folder
removes only that folder and its membership links. Subscription tags,
configuration, articles and saved copies stay intact.

Numbers are unread counts over the entire result, including other pages.
Recently Read has zero unread items. Archived saves have no live read
state. Folder and feed navigation opens All Articles with the current
search text. Select a library view to narrow that scope. Folder membership
is explicit, so hidden feeds can appear in folders and Unfiled. Each
member contributes once per folder. The library total counts visible feeds
directly, without adding overlapping folder totals. Feed details and tags
remain available below the navigation.

The workspace checks a single revision on focus and every 30 seconds
while visible. Local changes also notify other tabs. Refresh completion,
pruning and personal changes invalidate the revision. Counts use grouped
queries on navigation and reload. No periodic full count scan runs while
the revision and local date stay unchanged. Large searches still scan text
for the page and counters. The reader keeps a single replaceable cache of live unread totals for
up to two minutes. A revision change or a different day, search or feed
catalogue invalidates it immediately. See [measurements](PHASE-6.md).

## Personal settings

Under **Appearance & timezone**, choose a global layout, theme, text
size, density, newest or oldest ordering, thumbnail visibility, desktop
sidebar visibility and an IANA zone such as America/Toronto. System theme
follows the device. Today spans local midnight up to the next local
midnight, even on 23- or 25-hour days. Read marking defaults to manual. The [reading panel](READING-PANEL.md) can optionally mark articles when their text loads.

The four layout buttons save the scope shown above them. A feed uses
its own override, a folder uses its own override and each falls back
directly to the global layout. Reordering folders never changes feed
layout. All other scopes use the global layout. Search and library filters
retain the current scope. Choose **Use global layout** in feed settings
or the folder editor to remove an override. Until a global layout is saved,
the reader uses the old session layout, then the browser's public layout,
then Card. Saving settings adopts the displayed global choice. Private
changes leave the public browser preference untouched.

The additive migration creates reader_folders and reader_folder_feeds,
adds a nullable preferences field to readers and installs an SQLite
refresh trigger. Include the SQLite database in backups. Membership
and feed layouts reference local feed IDs. Unconfigured IDs are ignored,
and subscribing again with the same ID can restore old preferences.
Folder edits replace that folder's selected members. When two devices
edit the same folder simultaneously, the last successful save wins.

## Using the library

| View | Contents and order |
| --- | --- |
| All Articles | Retained articles, newest publication first |
| Today | Publication or estimated first-seen date within the configured local day (UTC by default) |
| Unread | Retained articles without a read record |
| Recently Read | Currently read articles, newest read time first |
| Bookmarks | Private snapshots ordered by bookmark time |
| Read Later | Private snapshots ordered by time added to the queue |

Select a feed, tag or search term to narrow the view. **Clear filters**
returns to the same library view across subscriptions. The main timeline
ignores hidden feeds. Explicit feed and tag filters preserve the existing
visibility rules. Unfiltered saved collections also contain hidden sources
and archived copies. Search in a saved collection matches the saved text.
Use Next and Previous for 100-item pages. The default order is newest first. Oldest first also reverses the ID tie-breaker.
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

## Phase 4 measurements

Run `APP_ENV=testing php tests/Benchmarks/reader.php 1000 --library --folders`
in an isolated development checkout. This extends the Phase 3 fixture with
40 folders of 25 feeds and checks the first folder's 1,250 unread posts.
The ARM64 development Mac used PHP 8.5.12 and SQLite 3.54.1. As above,
these are warm application measurements excluding network and rendering.

| Request | SQL queries | Median ms | p95 ms |
| --- | ---: | ---: | ---: |
| All Articles | 6 | 57.89 | 67.73 |
| Folder | 6 | 45.33 | 53.81 |
| Deep cursor | 6 | 59.37 | 68.25 |
| Today | 6 | 61.90 | 73.11 |
| Unread | 6 | 58.71 | 69.74 |
| Search | 6 | 108.29 | 120.80 |
| Individual read toggle | 7 | 1.44 | 1.68 |

Peak PHP heap was 40.66 MiB. Marking 50,000 matches took 142.68 ms
and four queries. The repeat changed zero rows. Compared with Phase 3,
All Articles rose from 22.59 ms to 57.89 ms. The additional work includes
one membership query, two unread aggregates and sidebar serialization.
A run without folders also took 50.92 ms for All Articles. Exact counts
across the catalogue account for most of the added work. Measure on
the target Pi before making device-specific latency claims.

## Feedback while saving

An individual action disables the affected controls while the request is
pending. Wait for confirmation before relying on a change. A refreshed
counter may appear later. If an error appears, reload the current view
and check the state before retrying. See the [Pi measurements](PHASE-6D.md).

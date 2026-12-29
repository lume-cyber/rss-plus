# RSS+ v0.3.0 · The Reading Experience

**Approved architecture and implementation plan.** Branch `feature/reading-experience-v0.3.0`
starts at `rssplus-v0.2.0` (`2fed7f1823ea556b1f81d7370013bd508820f19b`).
Phase 0 covers measurement and documentation only. See the [regression and performance baseline](PHASE-0-BASELINE.md).

## Recommendation

Keep the existing public reader as the default. Add an optional private
workspace at `/reader` for one local reader who wants the same state across
devices. Give it a dedicated sign-in and keep administration separate. Both
views reuse the same subscription catalogue, post query and Vue components.
Store private data in the existing SQLite database. Keep the current
queue, Vite, Vue, Inertia and Tailwind stack. No extra service is required.

A reader can browse anonymously, sign in to open Unread, save an article
for later, read it in a panel, and return to the same list position.
Logging out leaves the public reader usable and clears private views.
Public reading stays enabled by default. Operators may explicitly disable it
independently of the workspace. A separate edge policy can protect the whole site.

## What v0.2.0 does today

| Area | Evidence in the release | Design consequence |
| --- | --- | --- |
| Views | `resources/js/app.js` resolves Inertia pages. `Parts/Link.js` resolves links against the Blade base URL. `Pages/Posts.vue` owns search, filters, layout and pagination. `Pages/ManageFeeds.vue` owns edits, health, retry and OPML. | Reuse the base-aware link and the four layouts. Keep admin state outside the reader. |
| Articles | `Parts/Post.vue` links titles and thumbnails to the publisher. `RssParser::formatDescription` strips markup, decodes text and shortens descriptions to roughly 200 characters. Atom summary takes precedence over content. | Existing rows cannot provide full stories. Keep the source link and label excerpts honestly. Never render decoded feed text as HTML. |
| Navigation | `PostViewController` serves /, /t/{tag} and /f/{feed}. Home lists all feeds but excludes hidden feeds from the timeline. Direct tag/feed views can include hidden items. The feed path double-encodes the URL. | Preserve old links and hidden semantics. A hidden feed is discoverable. New private routes can use numeric IDs instead of putting feed tokens in URLs. |
| Queries | `PostProvider::getLatest` orders only by published_at, offsets by page, returns 100 and attaches a configured feed to each post. `Post` hides id, feed_id and guid. Vue infers Next from exactly 100 rows and supplies only page on those links. | Tie order is unspecified, exactly 100 matches can give an empty next page, and search can be lost. Expose stable IDs via explicit view models. Preserve filters, fetch one extra row and use keyed lists. |
| Search | The controller uses substring LIKE on title or description. It tests query truthiness and escapes wildcard characters without declaring a SQLite ESCAPE character. The form submits on change and submit. | Handle the string 0, literal %, _ and backslash. Group both predicates inside the permitted feed scope. Use one submit path and reset pagination on filter changes. |
| Subscriptions | `RssConfig` and `FeedConfigStore` own names, colors, tags and hidden flags in feeds.txt. `ConfiguredFeedProvider` maps URLs to database feeds and creates missing rows. OPML folders become flat tags. | Keep the file authoritative. Personal folders are an overlay. Older OPML nesting cannot be reconstructed reliably. |
| Request cost | Home calls getAll and getVisible, each updating last_accessed_at. Access can also dispatch refresh jobs. Each reloading `Feed.vue` polls /feed?url= every three seconds. `FeedController` looks up a configured feed, touching access time again. | Public browsing is read-only for the visitor, but still causes internal writes. Separate catalogue reads from refresh scheduling. Coalesce access writes and poll active refreshes together. |
| Identity | `RssPlusAdmin` gates /manage with a configuration flag, HTTP Basic credentials, transport checks and a shared throttle. File sessions already exist. The default auth provider references a missing User model and there is no users migration. | There is no signed-in reader principal today. Keep the management gate intact. Reader sign-in must never create admin privileges. |
| Persistence | `FeedPostStore` keeps the post ID on known GUID edits. `PostPruner` removes old articles and their thumbnails in batches of 250. No private state, folders or article bodies exist. Only the post-format key is stored locally. | Use post IDs for live actions. Save small private snapshots independently of public retention. Avoid duplicating thumbnails. |

## Access and privacy

1. Default `RSSPLUS_READER_ENABLED=false`. No public registration, automatic
   account creation, enterprise identity, email or second database. When off,
   with public reading enabled, private endpoints return 404 and the public interface has no sign-in prompt.
   Default `RSSPLUS_PUBLIC_READER_ENABLED=true`. When false, guard /, /t,
   /f, /feed and batch status before catalogue access, polling or scheduling.
   Private-only mode implies an enabled workspace even if the separate
   workspace flag is false. Redirect guest page requests to reader login,
   signed-in visitors to /reader via login, and return 404 for public status.
   Local profile setup and recovery remain available. See the
   [Phase 2 account guide](READER-ACCOUNT.md). Keep login and management independently accessible.
   Static storage can bypass Laravel. Before allowing private-only mode,
   deny direct thumbnail paths at the web server, serve authorized media
   through a scoped route, and purge shared caches. Document that previously
   copied public content cannot be recalled.
2. Provision one named profile with an interactive Artisan command, using
   hidden password input and Laravel hashing. Support local reset, disable
   and session revocation. Never pass a password in command arguments.
   Use a dedicated Reader model, provider and session guard. Keep the schema
   owner-scoped even with one profile. Multiple accounts are outside this release.
3. Require HTTPS for remote access. Permit plain HTTP only by explicit
   loopback configuration for local or tunneled installations. Respect the
   configured proxy list. Keep private session cookies HttpOnly, SameSite Lax
   and Secure on HTTPS. Regenerate the session at login. Invalidate it and
   rotate CSRF tokens at logout. Check an authentication version on every
   private request so resetting a password invalidates other devices.
4. Apply the web middleware, CSRF, login throttling by source and normalized
   username, generic failures and separate bounded write limits. Derive the
   owner from the session. Scope reads and writes before loading objects.
   Verify live feed membership from current configuration, including after
   unsubscribes. Never accept owner IDs, snapshots or raw SQL sort keys.
5. Public controllers never include private props, flags, counts or content.
   Keep private responses private/no-store, avoid private data in shared
   Inertia props and browser storage, and clear private navigation history
   on logout. Test Back, stale tabs, partial reloads and browser cache restore.
   Use text-only errors and exclude feed URLs, search terms and bodies from logs.
6. Anonymous users and authenticated readers have no writing access to
   subscriptions. Admin Basic credentials alone confer no reading identity.
   OPML downloads remain admin-only. Private state stays out of OPML.
   Backups now include personal data and must be protected accordingly.

## Data model proposal

The [Phase 3 implementation](PERSONAL-LIBRARY.md) keys active saves by
reader and retained post ID. Archived snapshots keep their independent IDs
and never reconnect automatically to a new post. The profile revision
synchronizes state. Folder and profile appearance tables remain future work.

All tables are additive in the existing SQLite database. Use integer primary
keys, UTC Unix seconds and explicit foreign keys. Nullable timestamps mean the
action is inactive. Use transactions for related mutations. The following is
a design contract, not executable migration code.

| Table | Columns and invariants | Keys and access paths |
| --- | --- | --- |
| readers | id, username (normalized, unique), password_hash, auth_version default 1, disabled_at nullable, created_at, updated_at | Primary id. Profile deletion cascades to owned tables. |
| reader_preferences | reader_id, theme (system/light/dark), layout nullable (card/grid/list/compact), text_scale, line_spacing, mark_on_open, updated_at | Primary reader_id. Constrain enums and bounded scale values. Absence uses defaults. |
| reader_reads | reader_id, post_id, read_at | Primary (reader_id, post_id), index (post_id). Both foreign keys cascade. Absence means unread. |
| reader_saves | id, reader_id, post_id nullable, source_feed_id, source_guid, title, url nullable, excerpt, source_name, published_at, is_estimated, bookmarked_at nullable, later_at nullable, updated_at | Unique (reader_id, source_feed_id, source_guid). Index post_id, plus partial indexes (reader_id, bookmarked_at DESC, id DESC) and (reader_id, later_at DESC, id DESC) when set. post_id uses ON DELETE SET NULL. The source identity is archival metadata. At least one save flag must be set. |
| reader_folders | id, reader_id, name, normalized_name, position, layout nullable | Unique (reader_id, normalized_name) and (reader_id, id). One flat level for v0.3. |
| reader_folder_feeds | reader_id, folder_id, feed_id | Primary (reader_id, folder_id, feed_id). Composite foreign key (reader_id, folder_id) enforces common ownership. Feed and folder deletion cascade. Index (feed_id). |
| reader_feed_layouts | reader_id, feed_id, layout | Primary (reader_id, feed_id). Both foreign keys cascade. Delete on unsubscribe. |

All layout columns accept only the four values above. A missing feed override
or null folder layout inherits the global choice. Resolve the active scope
once per navigation. Include its override and the global preference in
private props. No per-article preference lookup.

**State semantics**

- No import-time fan-out. Existing and new retained posts begin unread.
  Opening the panel marks read only after content displays when that
  preference is enabled. Default to explicit marking. Never mark on
  scroll, preload, focus, refresh, or a GET. Article edits keep the same
  state. Pruning ends read history for that row. A newly imported row is unread.
- Bookmark means keep. Read Later is a queue. They are independent.
  Marking read does not remove either. Explicitly remove from Read Later
  or unbookmark. Delete the private snapshot only when both are off.
  Save a bounded text excerpt and publisher link from the server on first save.
  Reject unsafe source links and omit links containing credentials.
  Do not copy full content or thumbnail bytes. Explain
  that saved links may still contain sensitive parameters.
- A private snapshot survives pruning and unsubscribe. After unsubscribe
  only the owner's saved copy is accessible. Archive views show the source
  and a saved-copy label. No archive contributes to live unread totals.
  An exact feed ID and GUID match may reconnect a returning article. Avoid
  fuzzy relinking. New URLs can create new feed IDs. Do not transfer state
  based on a name or tag. Removing a folder never deletes feeds or articles.
- Permit multiple personal folders per feed. Tags remain shared labels.
  Show only current subscriptions in folders. Ignore stale membership at
  read time and reconcile on explicit configuration changes. Count each
  distinct feed once per folder. Home counts visible feeds only. Explicit
  feed, folder and tag filters can include hidden feeds. Sidebar counts
  reflect all retained posts in scope, independent of the search box.
- Use explicit desired booleans and atomic upserts/deletes. Repeating a
  request must not move a saved item or reset read time. Change only the
  requested flags. Serialize writes to the same item in the client and
  reconcile with the server after network failures. Last committed change
  wins for the same flag. Foreign keys must be enabled for web, CLI and jobs.

## Proposed HTTP contract

Keep existing public URLs subject to the public access switch. Preserve admin routes. Use Laravel web routes and
session-authenticated JSON for mutations, with Inertia for navigation.
Use base-aware URLs throughout. No bearer tokens or separate API service.

| Method and path | Contract |
| --- | --- |
| GET /reader/login, POST /reader/login, POST /reader/logout | Optional sign-in, session creation and logout. No public account creation. |
| GET /reader | Inertia workspace. Inputs include view=all/unread/bookmarks/later, one of feed/folder/tag, query, cursor. Saved views use snapshot IDs and saved dates. Reject unsupported filter combinations. |
| GET /reader/posts/{post} | Current configured article detail only. No side effects. |
| PATCH /reader/posts/{post}/state | Accept any nonempty subset of read, bookmarked, later as booleans. Return canonical flags, saved item ID and affected feed count. |
| GET /reader/saves/{save}, PATCH /reader/saves/{save} | Owner-only saved detail and changes to either save flag, including after pruning. No public article lookup by archived ID. |
| GET /reader/counts | One grouped result of feed IDs and unread counts. Merge with the authenticated folder catalogue. |
| GET, POST /reader/folders | List or create personal folders. |
| PATCH, DELETE /reader/folders/{folder} | Rename, reorder, set layout (null resets) or remove a folder. |
| PUT, DELETE /reader/folders/{folder}/feeds/{feed} | Idempotent membership change scoped to owner and configured feed. |
| GET, PATCH /reader/preferences | Load or change global layout, appearance and auto-read settings. |
| PUT, DELETE /reader/preferences/feeds/{feed} | Set or clear an owned layout override for a configured feed. |
| GET /feeds/status | Optional public batch replacement for existing status polling. Only configured numeric IDs, up to 50 per request. No personal fields or arbitrary URLs. Keep /feed compatible. |

For live lists, intersect the selected scope with configured feeds before
searching. In saved views allow text search and bookmark/later filters
only, including archived entries. Do not expose arbitrary feed URLs to
the detail controller. Use a stable saved ID after the source post expires.

For private JSON, use 401 for missing sessions, 404 for unavailable resources,
419 for CSRF expiry, 422 for invalid fields and 429 for throttling. Return
the updated state or 204 for deletion. A pruned live post returns 404 and
the UI refreshes its list. Do not silently save stale client data. Consider
bulk mark-read later, after single-item behavior is reliable.

## Four interchangeable feed layouts

The public reader and private workspace both offer Card, Grid, List and
Compact through FormatSelector on every feed timeline. Keep the switcher
available without opening an article. Preserve results, order, filters,
pagination, pending actions and the visible article anchor on a switch.
Use one keyed ArticleList and one set of controls across layouts.

| View | Presentation and narrow-screen behavior |
| --- | --- |
| Card | One column with prominent title, optional image and excerpt. Wrap actions below. |
| Grid | Responsive tiles with consistent media space and a text fallback. Allow one column at small widths without changing the saved layout. |
| List | Rows with a small optional image and excerpt. Stack metadata when space runs short. |
| Compact | Dense text rows without images. Keep state indicators visible and expose labeled actions via keyboard and touch. |

Every layout supports light and dark themes, keyboard navigation, and the
same signed-in read/unread indicators and controls, bookmarks and Read Later.
Public visitors can change presentation locally without private state.

### Preference resolution and upgrade

- Retain the v0.2.0 `post-format` localStorage key and its existing lowercase
  values. Read before first paint where possible. Missing, invalid or blocked
  storage falls back to Card and permits switching in memory. Never erase a
  valid choice on upgrade. Guest feed overrides use a separate browser map
  keyed by installation and opaque feed ID. Never store feed URLs as keys.
- A signed-in global layout follows the profile across devices. Until set,
  use the existing browser choice. Offer explicit adoption as the profile
  default. Never overwrite a saved profile on login or write private choices
  to guest storage. Logout restores the browser's own choices.
- Show the active preference scope. Allow setting the global default and
  separately setting or clearing an override for this feed or private folder.
  A feed timeline uses its own override then global. A folder timeline uses
  its folder override then global, even for feeds in multiple folders.
  All, tag and saved collections use global. Search and Unread inherit the
  active timeline. A mixed timeline always renders one layout.
- Resetting an override resumes inheritance immediately. Changing the global
  preference leaves explicit overrides intact. Reconcile failed saves against
  server state and announce the error.

## Reader interface

Keep `Pages/Posts.vue` as the public entry point. Add `Pages/Reader.vue`
and `Pages/ReaderLogin.vue`. Both list pages compose the following pieces.

- **ReaderShell** owns mobile navigation, list and optional detail regions.
  **FeedNavigator** renders All, Unread, Read Later, Bookmarks, folders,
  feeds and tags according to capability. Reuse Feed and Tag presentation.
- **ArticleToolbar** combines a labeled search field, active filters,
  FormatSelector and AppearanceMenu. **ArticleList** uses stable keyed
  Post components, a page boundary and explicit next/previous links.
  **ArticleActions** owns separate keyboard-accessible state buttons.
- **ReadingPanel** displays title, source, real or estimated date, local
  thumbnail, available text and a clearly labeled publisher link. Keep
  the current title link to the publisher and add a separate in-app read
  control. Public previews use only text already in the page payload.
  Private actions require the workspace session. Preserve list focus, scroll and filter state. Closing the panel
  restores focus. Never remove the focused unread item mid-read.
- Small composables handle query serialization, pending state per post,
  preferences and one cancellable status poller. Use Vue state and Inertia
  props. No global store, UI framework or infinite-scroll dependency.
- Preserve the existing browser-local post-format choice. For signed-in
  readers, a saved preference takes priority. Do not copy private choices
  into a shared browser's anonymous settings. Use the system theme by
  default and support explicit light and dark. Apply the theme before
  paint and keep the management interface compatible.
- Give RSS+ a distinct reading surface with a compact RSS+ wordmark, warm
  white and charcoal surfaces, a restrained teal accent and system fonts.
  Use a small solid unread dot with a text equivalent and a separate outline
  bookmark. Keep publisher colors decorative. Use a 60–75 character reading
  measure, generous paragraph spacing and reduced-motion support.
- Start with the reading panel closed. At 320/390 px give navigation,
  timeline and article separate views with Back support. At 768 px switch
  between timeline and detail when space is limited. At 1440 px offer an
  optional three-panel desktop workspace with navigation, the selected
  timeline and adjustable article detail. Opening, closing or resizing
  detail never changes layout preferences. Switching layouts keeps the
  open article. Publisher links work independently of the panel.
  Use semantic landmarks, real buttons, aria-pressed and aria-expanded,
  visible focus, Escape, focus restoration and polite status announcements.
  Aim for 44 px targets, 4.5:1 normal text and 3:1 controls in each theme.

### Reading panel boundary

Start with the stored excerpt and a direct publisher link. Do not promise
full text for historical rows. If longer reading is approved, add an
optional `post_content(post_id PRIMARY KEY REFERENCES posts ON DELETE CASCADE,
body_text, source_kind, updated_at)` table for publisher-supplied RSS
content:encoded or Atom content. Process during the existing secure feed
refresh, capped at 32 KiB UTF-8 per article and 1 MiB newly stored per
refresh, with a configurable disk budget. Skip excess content without
failing refresh. Load body text only on demand. Treat the body as escaped
plain text. Sanitize feed HTML with a bounded offline parser, discard
scripts, styles, forms, embedded content and event attributes, normalize
text and escape at render time. Never use v-html. Restrict publisher links
to validated HTTP(S). Fall back to the excerpt if sanitization fails.
No synchronous publisher requests, page scraping, iframes or new fetcher.
Measure XML memory, writes and disk growth before enabling on a Pi.

## SQLite and Raspberry Pi performance

The release already indexes feed_id, published_at, (feed_id, published_at)
and unique (feed_id, guid). Use descending (published_at, id) for stable
ordering. Keep the existing 100-row public page contract and old query URLs.
Offer the workspace a cursor over both sort keys, 50 rows plus one lookahead.
Bind cursors to the scope and filters. A corrected publisher date can move
an item across a live cursor. Reset on explicit refresh and deduplicate by ID.
Do not make a new index until query plans show one is needed.

### Baseline measurement

Isolated ARM64 development Mac, PHP 8.5.12, SQLite 3.54.1, release migrations,
in-memory database. 500 feeds, 50,000 posts evenly distributed, 180-character
descriptions, groups of ten identical publication seconds. Median milliseconds
over ten warm PDO executions after one warm-up. Includes fetching SQL rows,
excludes Eloquent, HTTP, DOM and disk. Separate fixtures with and without
ANALYZE. The cursor comparison targets approximately the same deep boundary.

| Query | Initial statistics | After ANALYZE |
| --- | ---: | ---: |
| First 100 across 500 feeds | 15.30 | 0.11 |
| Offset 40,000 across 500 feeds | 243.13 | 8.89 |
| First 100 in one feed | 0.09 | 0.08 |
| First 100 across 25 feeds | 0.95 | 0.95 |
| No-match title/description search | 25.91 | 14.15 |
| Grouped feed totals, no reading state | 2.03 | 1.96 |
| Deep two-key cursor comparison | 0.67 | 0.11 |

SQLite initially selected the feed index and a temporary sort for the
global timeline. After ANALYZE it used the publication index. The single
feed already used the composite index. These are baseline observations,
not Pi throughput claims or measurements of the proposed private schema.

- Check EXPLAIN QUERY PLAN on real file-backed fixtures. Compare periodic
  planner maintenance with current behavior outside request handling.
  Keep search literal, bounded and submitted deliberately. Consider FTS5
  only if measured latency justifies its storage and different semantics.
- Fetch page state in one bounded join or batch. Count unread with one
  grouped query over configured posts and an owner-scoped anti-join to
  reader_reads. Fill zeroes and aggregate folder IDs in memory. Avoid one
  query per feed, per article or per folder. Never compute personal counts
  for guests. Reconcile after mutations, refresh completion and visibility
  changes rather than polling every feed. Defer counter caches.
- Avoid resending the catalogue on every partial navigation. Do not embed
  full bodies or repeated rich feed objects in private list payloads.
  Render long navigation sections on expansion. Separate read-only catalogue
  resolution from feed materialization and throttle last-access updates.
- Keep one worker and bounded transactions. Leave SQLite journal mode and
  queue backend unchanged until contention tests justify tuning. Measure
  worker backlog, busy errors, memory and writes during refresh plus reading.
  Monitor snapshot growth. Never silently discard bookmarks for quota reasons.

## Delivery and acceptance gates

The following gates apply as each phase lands. Phase 0 records existing defects separately.

| Milestone | Scope | Acceptance before proceeding |
| --- | --- | --- |
| 0. Baseline | Freeze public behavior and capture representative fixtures. | Verify the release tree, existing PHPUnit and PHPStan checks, frontend and ARM64 build. Record public route payloads and installation defaults. |
| 1. Query and navigation | Stable order, search, filter persistence, lookahead and shared components. | Cover 0/99/100/101 matches, tied dates, 0, %, _, backslash, Unicode, tags, hidden feeds and old encoded links. No missing or duplicated rows for a fixed dataset. |
| 2. Private session | Profile provisioning, guard, login/logout, opt-in routes. | Verify all four public/private enablement combinations, direct media access, cache isolation and disabled polling. Check HTTPS behind Caddy, CSRF, throttling, reset, session fixation, private cache behavior and two synthetic owners. Neither identity grants the other role. |
| 3. Persistent actions | Reads, saves, lists, retention and counts. | Repeated and simultaneous writes are idempotent. Reading, later and bookmark flags stay independent. Recheck edits, undated imports, deduplication, pruning, unsubscribe, restart, backup and restore. No guest leakage. |
| 4. Navigation and appearance | Folders, counts, all four layouts, overrides, theme and typography. | Tally against a reference dataset after each operation. Test overlapping folders, zero counts, visibility rules, two devices, old local settings and logout. |
| 5. In-app reading | Excerpt panel with accessible controls. Longer feed text is a separate opt-in decision. | Test 320/390/768/1440 px in both themes, 200% zoom, keyboard-only and screen-reader navigation. Restore focus and scroll. No publisher request on open or script execution. |
| 6. Release qualification | Native ARM64 CI and isolated file-backed Pi rehearsal. | Run the full existing and new suites, PHPStan, frontend production build, dependency audits, clean install, upgrade from v0.2.0, HTTPS, queue restart, cold restore and rollback. No tag or deployment during development. |

**Provisional Pi budgets.** On a specified Pi 4 or equivalent ARM64 device,
with 500 feeds, 50,000 posts, 50% read and 1,000 saves, measure 100 warm
requests per case plus cold starts. Target p95 below 250 ms for timeline
and grouped counts separately, 500 ms for submitted search and 150 ms for
a single state mutation. Test concurrent refresh and two browser sessions.
Require no persistent lock errors, no lost saves, no query growth per
visible row, no extra idle worker and no more than 20% idle memory growth
over a v0.2.0 run on the same device. Report storage medium, SQLite build,
file sizes, memory and query plans with results. Revise budgets after
measuring on representative hardware.

**Upgrade and rollback.** Keep feeds.txt, the existing GUID rules, article
IDs, thumbnails, encryption key, admin credentials and public URLs intact.
Use additive migrations with an empty private state and no backfill.
Verify all legacy columns and files against a stopped test snapshot.
Disabling the workspace retains personal data. For binary rollback restore
the full matching cold backup and prior image. Warn that changes since the
snapshot would be lost. No live production data is needed for rehearsal.

## Required regression and acceptance tests

1. Run Card, Grid, List and Compact at 320, 390, 768 and 1440 CSS pixels in
   light and dark themes for public and signed-in modes. Check no horizontal
   overflow, clipped controls or forced layout changes, including zoom and
   long titles. Verify keyboard order, visible focus, screen-reader names,
   state announcements, contrast and touch access in every layout.
2. Switch between every pair of layouts with search, pagination and a
   selected article. Verify stable results and scroll anchor. Test with
   detail closed and open, desktop resizing, separate mobile views, Escape,
   browser Back and focus restoration. No automatic panel or layout switch.
3. In each layout toggle read/unread, bookmark and Read Later independently.
   Verify both collections after reload and pruning. Opening an article
   leaves it unread by default. Opt-in marking requires a successful render.
   Guests receive no personal indicators, data or write access.
4. Upgrade each legacy post-format value. Test absent, corrupt and denied
   storage, first login, another device, logout and rollback. Exercise
   global changes, overlapping folders, feed overrides, reset, deletion,
   stale feeds, invalid enums, failed writes and cross-owner denial.
5. Challenge excerpt and body rendering with encoded markup, script, SVG,
   unsafe schemes, event handlers, malformed tags and oversized content.
   Require inert output, no external loads or execution and a safe fallback.

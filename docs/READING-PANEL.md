# Reading in RSS+ · v0.3.0

Choose **Read here** under an article in Card, Grid, List or Compact.
The title still opens the publisher. On wider desktops the reader docks
beside the timeline. Expand it for a full-window view. Below 1100 CSS
pixels it opens full-screen. The arrow buttons follow the current search,
filters and ordering, including across page boundaries. Close returns
to the original list and scroll position. If a filter removed the opener,
focus returns to the timeline. As with list pagination, refreshes, edits
and changing membership can affect adjacent pages.

Use **Aa** to adjust text size, reading width and serif or sans-serif
type. Width sets a maximum that depends on available screen space.
Text size also affects the signed-in timeline. Personal choices follow
the reader profile. Public adjustments last for the current page.

The public preview uses the excerpt already visible on the page. Sign in
to load available feed text. Manual marking is the default. Enable **Mark
as read when the panel opens** in **Appearance & timezone** to mark a
live entry after its text loads. Previewing a link, opening the original
publisher or a failed text request does not mark an article. The controls
for Bookmarks and Read Later stay independent.

## Keyboard

With focus inside the reader, press **?** for help. Use Tab to reach
navigation, reading appearance, help, close, article actions and the
publisher link. Escape dismisses the active dialog. Single-letter
commands ignore modifiers, repeated keydown, composition, text entry
and selection controls. Disable them in help or personal settings.

| Key | Action |
| --- | --- |
| J / K | Next / previous in the current ordering |
| R | Toggle read status on a live article |
| B | Toggle Bookmark |
| L | Toggle Read Later |
| Escape | Close the reader or dismiss help |

Private commands require a signed-in reader. Archived snapshots retain
their saved controls and have no live read state.

## What RSS+ stores

The existing secure feed request supplies RSS content:encoded or
description and Atom inline content or summary. Atom text, HTML and
XHTML are supported. External Atom src targets and binary attachments
are skipped. No publisher page is scraped, and there is no paywall
bypass. RSS+ uses PHP's offline HTML parser or the validated XML tree to
extract text, discarding active elements, attributes, embedded media,
forms, scripts and link targets. Vue renders escaped text. The panel
loads no third-party assets. The separate publisher link requires a
user action and accepts HTTP(S) without credentials. Existing background
thumbnail fetching is unchanged.

A nullable association in post_content stores the body separately from
the timeline. Normal summaries, GUIDs, deduplication and search fields
are unchanged. A short body identical to the excerpt needs no extra row.
Old articles show the excerpt until a matching GUID supplies extended
text on refresh. Previously stored text can remain when a feed stops
providing its body or a write exceeds budget. Search covers titles and
excerpts only.

| Limit | Behavior |
| --- | --- |
| 128 KiB input per field for HTML/text conversion | Clip before conversion. Inline XHTML uses the validated XML tree. Traversal stops below depth 64. |
| 32 KiB UTF-8 per article | Clip at a character boundary. The panel indicates length truncation. |
| 1 MiB of new or changed text per feed refresh | Skip excess writes. Unchanged rows consume no allowance on later refreshes. |
| 128 MiB total body text by default | Skip writes exceeding the budget. Ordinary pruning reclaims this allowance. |
| 7,424 bytes per saved snapshot plus database overhead | Existing excerpt, title, source and link bounds remain unchanged. |

Set **RSSPLUS_READING_STORAGE_BYTES** in the application environment
or Compose environment and restart the app and workers to change the
body budget. Zero disables new body writes. Lowering the limit leaves
existing text intact. It covers text bytes only. Allow extra disk space
for SQLite pages, journals, backups, metadata, thumbnails and saved
copies. Pruning can leave reusable free pages in the SQLite file.
The additive migration installs byte accounting triggers. Back up the
SQLite database before upgrading. Rolling back this migration drops
the optional bodies and accounting table.

Signed-in GET requests to /reader/article/posts/{id} and
/reader/article/saves/{id} return private, non-cacheable JSON. Saved
entries may display current feed text while the live article and
subscription exist. Only the original private snapshot survives pruning
or loss of access to the feed. No full-text archive or automatic saved
copy expiry is introduced.

## Resource check

Run `APP_ENV=testing php tests/Benchmarks/content.php` in an uncached
development checkout. The fixture creates a temporary SQLite database
and processes 100 synthetic RSS articles from a 3,296,157-byte feed.
On the ARM64 development Mac with PHP 8.5.12, the first refresh stored
1,048,576 text bytes. Four passes stored all 3,276,800 text bytes
with 3,342,336 bytes of total SQLite growth including posts. A fifth
identical import added no database pages. Peak measured PHP heap was
38.04 MiB. This excludes native process overhead, network and thumbnail
work. Raspberry Pi memory and latency may differ.

## Using the panel without letter keys

Open **Keyboard shortcuts** and clear **Enable letter shortcuts**. Use
Tab and Shift+Tab to reach the named actions and Enter or Space to
activate buttons. Escape dismisses help before closing the reader.
Changing this preference does not change the selected feed layout.

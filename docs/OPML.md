# Moving subscriptions with OPML

Sign in at **Manage feeds** and choose **Import OPML**. Select a local
OPML 1.0 or 2.0 file and choose **Preview import**. Review the names, URLs,
tags and hidden status. New feeds start selected. Clear individual boxes
or use **Deselect all** to choose a smaller set. **Import selected** saves
the checked feeds and reports imported, skipped and invalid entries.

Preview and save use the same secure XML parser as RSS and Atom. Both
require administration access and CSRF protection. Save checks the
uploaded bytes against the signed preview and parses them again. RSS+
does not keep the uploaded file or log its URLs. Neither step resolves
hostnames, requests feeds, edits articles or dispatches refresh jobs.
The normal fetcher checks DNS and the public destination policy at refresh
time. A syntactically valid hostname may still fail then. Automatic refresh
passes start at most ten never-attempted feeds per pass. Manual refresh
and scheduled retries remain available.

## Compatibility and limits

- Files must fit within 1 MiB, 500 subscription entries (including duplicates
  and invalid entries), 12 outline levels and 2,000 elements below the root.
  Split larger exports before importing. Malformed XML, DTDs, unsupported
  encodings and external entities are rejected. Use UTF-8 for portability.
- RSS+ reads xmlUrl (also xmlurl), preferring text for the display name,
  then title, then hostname. Links to web pages and OPML includes are
  not followed. Feed URLs must use HTTP or HTTPS, be at most 2,048 bytes
  and pass the offline public URL checks. Credentials are rejected.
- RSS+ compares scheme and hostname case-insensitively, ignores fragments
  and default ports, and treats an empty path as /. Paths and query
  strings otherwise remain distinct. Existing subscriptions always win.
  For repeated URLs the first valid entry supplies settings and receives
  the combined tags. Save checks the current configuration again under
  the existing file lock and appends new entries in one atomic replacement.
- Nested folder names and comma-separated categories become flat tags.
  Slashes in category paths separate levels. Spaces and tag separators
  become hyphens. The first 20 distinct tags are retained, up to 79
  characters each plus #. Display names are limited to 200 characters.
  For compatibility with feeds.txt, underscores and whitespace become
  spaces and square brackets become parentheses. Preview shows the result.

## Export and restore

**Export OPML** downloads a UTF-8 OPML 2.0 document with one RSS outline
per subscription, including hidden feeds. The file contains full URLs,
which can include private tokens. Store it securely. It contains no
article history, thumbnails, health records or administrator credentials.

The standard text, title, xmlUrl and category attributes carry names, URLs
and flat categories. Optional rssplus:color, rssplus:hidden and rssplus:tags
attributes use the namespace https://github.com/lume-cyber/rss-plus/opml.
The tags attribute is a JSON list that preserves separators within tags.
Other readers may ignore these extensions or categories and may show
hidden feeds. RSS+ cannot reconstruct the original folder tree. To restore
settings, import into an empty list. Re-importing into the original list
skips existing URLs and leaves local edits intact.

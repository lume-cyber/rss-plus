# Article matching in RSS+ v0.2.0

## What happens during refresh

RSS+ looks up publisher GUIDs within a single subscription. A known GUID
updates its existing article in place, including any revised link, title,
publication time or nonempty summary. IDs and thumbnail paths stay intact.
When a feed repeats a GUID, the last occurrence supplies the update.

Known GUIDs are processed before new GUIDs. For a new GUID, RSS+ skips
insertion only if all three values match another article in that subscription.

- The URL matches after lowercasing scheme and host, ignoring a default
  port, treating an empty path as / and removing the tracking keys below.
- The title matches after Unicode lowercasing, trimming and collapsing
  whitespace. Punctuation and prefixes such as [Sponsor] matter.
- Publication times match to the exact Unix second, after timezone conversion.

RSS+ keeps the existing record or the first matching new item, including
its original link and GUID. A skipped copy cannot overwrite its metadata.
Only newly inserted posts request thumbnails. The feed health count still
reports the number of usable items parsed, including skipped copies.

## Tracking parameters

The case-sensitive allowlist is utm_source, utm_medium, utm_campaign,
utm_term, utm_content, utm_id, gclid, fbclid, msclkid, mc_cid and mc_eid.
The additional names at_medium and at_campaign are recognized only on
bbc.com and bbc.co.uk and their www hosts. Parameter names are percent
decoded for the allowlist check only.

RSS+ preserves the order, spelling, escaping, repetitions and empty values
of remaining query fields. It distinguishes fragments, paths, trailing
slashes, HTTP versus HTTPS and non-default ports. It never follows a link
to compare it. Comparison does not rewrite stored URLs.

For example, two BBC items with identical titles, links and timestamps
but different GUID suffixes produce one article. A Daring Fireball entry
and a separate sponsor post linking to the same page both remain.

## Existing installations and audit

The migration adds a non-unique SQLite index on (feed_id, published_at).
It requires space for the index and a one-time index build. It does not
rewrite, merge or remove posts. Rolling it back drops only that index.
The existing unique (feed_id, guid) index remains. Back up before upgrading.

Run from the application directory on the database you want to inspect.

    php artisan rss:audit-duplicates
    php artisan rss:audit-duplicates --feed=1

The command only reads posts. It streams in index order, keeping one
subscription and publication second in memory at a time. It reports the
first matching ID paired with each subsequent candidate, without printing
links or article text. A match is a review suggestion. It never deletes
posts or thumbnail files.

The refresh job retains its per-feed queue locks. It writes feed health
first inside the same SQLite transaction as the posts, acquiring the writer
lock before reading candidates. Other connections see the new health only
on commit. Queries use indexed batches of up to 250 GUIDs or publication
times. There is no persistent comparison hash or background cleanup task.

## Limits

- No matching across subscriptions, historical cleanup or fuzzy matching.
  Normal retention still applies. A pruned item can be imported again.
- A publisher reusing a GUID still updates that article. RSS without a GUID
  retains its existing full-link fallback. Atom requires an ID. Items without
  a usable link, title or date are skipped. An absent Atom date no longer
  defaults to the time of refresh.
- Metadata changes can distinguish two genuinely identical stories. Skipped
  GUIDs are not permanent aliases. A later distinct title, URL or timestamp
  on a previously skipped GUID can create a separate article.
- Matching uses the parsed title (up to 250 characters). Distinct stories
  with identical comparison fields can be suppressed even if their bodies
  differ. The audit does not infer identity from descriptions alone.

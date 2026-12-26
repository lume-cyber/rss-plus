# Article matching in RSS+ v0.2.0

## What happens during refresh

RSS+ looks up publisher GUIDs within a single subscription. A known GUID
updates its existing article in place, including any revised link, title,
publication time or nonempty summary. IDs and thumbnail paths stay intact.
When a feed repeats a GUID, the last occurrence supplies the update.
The last usable publisher date wins even if a later copy lacks a date.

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

## Undated articles

RSS+ accepts entries with a title and an HTTP or HTTPS link. It uses the
RSS GUID or Atom entry ID within the subscription. If the identifier is
missing or blank, the full unmodified link serves as the identifier.
Editing a title or supplying a date later keeps the same row.

RSS+ tries RSS pubDate then dc:date, or Atom published then updated.
Dates without a time zone use UTC. Missing fields, relative expressions,
invalid calendar dates and timestamps at or below 1000 Unix seconds
do not supply a usable date.

Each new row records first_seen_at once, in Unix seconds. Without a
publisher date, published_at uses that value for ordering and retention.
The reader labels it “First seen” and published_at_is_estimated is true.
Neither the duplicate audit nor cross-GUID matching uses these estimates,
even when another article has the exact same timestamp, title and link.

A later valid publisher date updates published_at in place and clears
the estimate flag. The original first_seen_at stays unchanged. Missing
or malformed dates never replace an existing publisher timestamp.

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

The index migration adds a non-unique SQLite index on (feed_id, published_at).
It requires space for the index and a one-time index build. It does not
rewrite, merge or remove posts. Rolling it back drops only that index.
The existing unique (feed_id, guid) index remains. Back up before upgrading.

The timestamp migration adds two columns without rewriting article data.
Existing rows keep their timestamps and use a null first_seen_at. Earlier
versions did not record date provenance, so existing dates remain eligible
for matching. Rolling back this migration loses the new provenance fields.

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
- A publisher reusing a GUID still updates that article. Without identifiers,
  entries sharing one exact link cannot be distinguished. A changed fallback
  link or a newly introduced ID can create a separate undated article.
  With different IDs, undated entries remain separate even if similar.
- Metadata changes can distinguish two genuinely identical stories. Skipped
  GUIDs are not permanent aliases. A later distinct title, URL or timestamp
  on a previously skipped GUID can create a separate article.
- Matching uses the parsed title (up to 250 characters). Distinct stories
  with identical comparison fields can be suppressed even if their bodies
  differ. The audit does not infer identity from descriptions alone.

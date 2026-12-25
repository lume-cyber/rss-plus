# Outbound HTTP policy for RSS+ v0.2.0

## Scope

Feed refreshes (scheduled and manual), the rss:test-feed diagnostic, article
metadata and Open Graph thumbnail downloads use PublicHttpClient. The
configuration file and SQLite database are local. No background fetch runs
in the management request. Browser navigation to an article, package
installation, container health checks and CI tooling are outside this policy.

## Destinations

Only absolute HTTP and HTTPS URLs up to 8192 bytes are allowed. Use ASCII
hostnames (punycode for international names), canonical IPv4 or bracketed
IPv6. Credentials in the authority, ambiguous numeric hosts, unqualified
names, zone identifiers, whitespace, backslashes and malformed escapes are
rejected. Explicit ports from 1 through 65535 are accepted.

Private-network feeds are blocked by default, with no override. The worker
checks every returned A and AAAA address and rejects mixed public/private
answers. Loopback, private, link-local, multicast, shared, documentation,
benchmark and reserved ranges are excluded. IPv6 is restricted to public
unicast within 2000::/3, excluding special-use and transition ranges.
IPv4-mapped IPv6 and NAT64 addresses are excluded. Split DNS, local names,
some legacy feeds and IPv6-only networks using NAT64 may be incompatible.

Each hop uses a fresh direct cURL connection to the first validated address,
preferring IPv4. CURLOPT_CONNECT_TO preserves the URL host, TLS SNI and
certificate checks. Proxy environment variables are ignored. No unpinned
fallback is used. A failed address is retried on a later refresh. HTTPS
downgrades are rejected. Up to three redirects are resolved relative to
the current URL and validated again, including same-host redirects.

The ARM64 image includes PHP cURL. Other installations require ext-curl
with CURLOPT_CONNECT_TO, DNS A/AAAA lookup support, fileinfo, DOM and SimpleXML.
Use a trusted system resolver. Public IP filtering cannot identify custom
routes to internal resources on public addresses. Restrict worker egress
at the network layer where needed.

## Limits and formats

- Connections have a five-second limit. Each fetch has a ten-second budget
  shared across hops. Time spent resolving DNS reduces that budget. The
  system DNS call itself follows OS resolver timeouts and can overrun it.
- Feed bodies default to 8 MiB, configured by RSSPLUS_FEED_MAX_BYTES.
  Article HTML and each image are limited to 1,000,000 bytes each.
  The decoded body limit includes redirect bodies. Oversized article
  pages skip thumbnail extraction.
- RSS, RDF and Atom must not include DTD or entity declarations. The parser
  rejects NUL-padded encodings and accepts UTF-8, ASCII (US-ASCII),
  ISO-8859-1 and Windows-1252 declarations. Predefined XML escapes work.
  PHP DOM checks the document type before handing the same tree to
  SimpleXML. HTML doctype text inside CDATA or comments is allowed.
  External resource loading is denied during parsing, including local
  files. DTD loading, validation and entity substitution remain disabled.
- Thumbnails require matching fileinfo and image-header results, bounded
  dimensions (8192 per side and 16 million pixels), and format-specific
  end or length checks. Only PNG, JPEG, GIF and WebP are stored. SVG and
  HTML are rejected. These checks do not fully decode or re-encode images.
  Existing stored files are unchanged.

## Failures and privacy

Blocked requests appear as blocked feed failures. Unsafe XML is classified
as invalid_feed. Normal backoff applies. Cached posts and the previous
successful timestamp survive failures. A blocked article or image skips
the thumbnail without changing feed health.

Transport exception text and redirect targets are excluded from saved errors.
The diagnostic reports article counts without printing article URLs or
titles. Subscription URLs remain visible to the reader, in configuration
and in the database. Avoid secrets in URLs, command history and proxy
access logs. Keep debug logging off.

## References

- [IANA IPv4 special-purpose registry](https://www.iana.org/assignments/iana-ipv4-special-registry/)
- [IANA IPv6 special-purpose registry](https://www.iana.org/assignments/iana-ipv6-special-registry/)
- [libcurl connection routing](https://curl.se/libcurl/c/CURLOPT_CONNECT_TO.html)

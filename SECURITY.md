# RSS+ security policy

RSS+ is a single-administrator reader for a trusted audience. The reader
is public to anyone who can reach it. It exposes subscription URLs, including
hidden feeds and tokens embedded in links. Hidden means excluded from the
main timeline. Use a private network or access control for the entire site.
Never give an untrusted user administrative access.

## Reporting

Use GitHub private vulnerability reporting for lume-cyber/rss-plus if
enabled. Otherwise open a minimal issue requesting a private contact
channel. Do not post secrets, real feed URLs, OPML exports, backups,
password hashes, database dumps or unredacted logs. Include the version,
architecture, affected component and impact privately. Report against
the latest published version and state whether the development branch
is affected. No fixed support window or response time is promised.

## Operating boundaries

- Bind the application to loopback. Use an SSH tunnel for local access or
  a TLS reverse proxy. The admin routes require HTTP Basic authentication
  when enabled. Browser writes also require the session CSRF token.
  The management group shares a 30 requests per minute throttle. Manual
  refresh also has a 30-second per-feed cooldown.
- Allow cleartext administration only on loopback behind an SSH tunnel.
  For HTTPS, turn that exception off and list only exact trusted proxy
  addresses. Keep the backend inaccessible to other clients. Configure the
  edge to replace forwarded headers and avoid logging paths and query strings.
  Confirm untrusted HTTP cannot reach administration.
- Protect .env.rssplus, data, backups and Docker access. Use a password
  manager and a unique administrator password. Keep the key with its data.
  Backups and OPML files are sensitive and are not encrypted by RSS+.
- The [fetch policy](docs/FETCHING.md) requires public destinations, verified
  TLS on HTTPS and independent redirect validation. DNS answers are checked
  when fetching. Import never makes network requests. Use network egress
  restrictions as defense in depth. Plain HTTP content lacks transport
  authentication. Prefer HTTPS feeds.
- Review Composer and npm advisories before release. Rebuild from reviewed
  lockfiles and check the selected container base and packages. Keep production
  debug output disabled. Do not publish from a development branch.

# v0.3.0 pre-release review

**Dependency hold cleared on 29 December 2026.** The approved [physical exception](PHASE-6D.md)
covers one failed latency gate only. No merge or publication is authorized.
The [initial review](PHASE-6.md), [runtime correction](PHASE-6B.md) and
[transaction analysis](PHASE-6C.md) explain the qualification sequence.

## Dependency review on 29 December 2026

The Composer resolver accepted EmailValidator 4.0.7 and CommonMark 2.12.0
under the existing 12-hour policy. The effective publication timestamps
were 28 December at 15:38:22 and 11:09:07 UTC respectively. The combined
eligibility window began 29 December at 03:38:22 UTC. Composer validation
passed and the three advisories below cleared. A separate audit finding
affected the existing transitive production dependency nette/utils 4.1.6
([quadratic string processing](https://github.com/nette/utils/security/advisories/GHSA-hccp-p4jh-xqp3),
low severity). Composer accepted 4.1.7, published 26 December at 20:01:47
UTC and eligible from 27 December at 08:01:47 UTC.

Against 3163276, only these three runtime packages changed. No requirements,
unrelated versions, development packages or npm lock entries changed.
Full Composer and npm audits returned zero advisories without exclusions.
These results cover reported issues at the time of the checks. They cannot
exclude undisclosed vulnerabilities.

All 443 installed files matched the Composer distribution archives and
the Git blobs at the upstream tags. Source and distribution references
agreed. The lockfile supplies no separate publisher archive checksums.

| Package | Upstream commit |
| --- | --- |
| egulias/email-validator 4.0.7 | e5e9c9f956ab8539002cc7c5569f119cd7b599b5 |
| league/commonmark 2.12.0 | 10aa7e58cf977bd51c3207d9b2535681b1d3d0c6 |
| nette/utils 4.1.7 | 08d394957db169a7295fcd455f63af200721610d |

The isolated rerun passed 224 PHPUnit tests with 1,626 assertions,
PHPStan and the production frontend build. The application has no direct
calls to the affected validation, Embed or transliteration functions.
Reader login uses a local username. Feed content follows the existing
XML and escaped text path. Reading transactions, counter invalidation,
sessions and migrations are unchanged from 6dc7807. SQLite still uses
DELETE with FULL synchronization. No relevant regression was observed.
The physical exception remains scoped to the original measurements.
No new Pi timing or memory measurements were taken.

## Earlier verification record and outstanding manual checks

- Local isolated PHPUnit passed 224 tests with 1,626 assertions including
  reader creation, password recovery, private endpoints and public compatibility.
  PHPStan reported no errors. Vite built the production assets. Local Node 26
  emitted a module.register deprecation and build timing diagnostics.
- Chromium passed 64 combinations across both access modes, four layouts,
  four widths and two themes. Sampled axe A/AA scans returned no violations.
  Keyboard tests covered folder creation, membership selection, rename and
  confirmed deletion, shortcut opt-out, help and reader focus return and
  restoration of the scroll position. Forced colors and reduced motion were
  emulated together at 640 and 320 CSS pixels for reader reflow.
- Counter names include unread context. Action notices use role=status.
  Individual counters are not live regions. Confirm actual speech, reading
  order and timing in NVDA and VoiceOver. Check folder reordering, nested
  modal traversal, true 200–400% browser zoom, high-contrast focus visibility,
  animation comfort, orientation and target spacing by touch on physical
  devices. Emulation and accessibility trees cannot certify WCAG compliance.
- Composer validation passed and npm audit reported zero vulnerabilities.
  Composer audit of the production lock entries flagged egulias/email-validator
  4.0.5 ([SMTP](https://github.com/egulias/EmailValidator/security/advisories/GHSA-gqww-hx7q-rvqm)
  and [validation CPU](https://github.com/egulias/EmailValidator/security/advisories/GHSA-8fc8-4g95-gg3h),
  both high) and league/commonmark 2.11.1
  ([Embed fetching](https://github.com/thephpleague/commonmark/security/advisories/GHSA-5gh6-chcf-gvwv),
  medium). Source review found no direct application mail, email validation
  or Markdown Embed path. This observation cannot exclude indirect exposure.
  The initial dry run found fixes under the 12-hour cooldown. The review
  above supersedes that hold. No advisory has been suppressed.
  The original estimate used source timestamps. The resolver used the later
  publication times recorded above.
- A reachable Git blob scan checked key material, credential patterns and
  embedded passwords. Matches involved placeholders, benchmark variables,
  factory data and negative tests. No live secret was identified. Pattern
  matching has blind spots. No raw trial exports or databases are tracked.
  The pinned pilot includes a short sanitized watchdog test transcript.
- Require green [native ARM64 CI](https://github.com/lume-cyber/rss-plus/actions/workflows/ci.yml)
  for the exact head. Review Alpine origins against security fixes and confirm
  startup, restart, HTTPS, private routes, credentials, preserved key,
  300-post migration, queue replay, cold restoration and rollback to 2fed7f1.
  The runner uses isolated storage and a temporary Caddy edge. Production
  topology still requires the [operator preflight](UPGRADE.md).

## Native release preparation rehearsal

[ARM64 run 52347870041](https://github.com/lume-cyber/rss-plus/actions/runs/52347870041)
passed on c913286. The image passed revision and artifact checks. PHPStan
and 224 tests with 1,626 assertions passed. All lifecycle checks above
passed including the HTTPS proxy and v0.2.0 restore. Idle memory was
92.4 MiB on that runner. A separate local empty SQLite install applied
all eleven migrations and passed interactive hidden-input account creation
and password reset.

The image contained 73 Alpine packages from 40 origins. The v3.25
[main](https://secdb.alpinelinux.org/v3.25/main.json) and
[community](https://secdb.alpinelinux.org/v3.25/community.json) security
databases listed fixes for 25 of those origins. No installed version fell
below a listed positive fix version. Zero-version entries have no upgrade
floor. Versions included BusyBox 1.38.0-r13, Caddy 2.11.9-r0, PHP
8.5.14-r0, SQLite 3.54.1-r1 and OpenSSL 3.5.10-r0. This comparison cannot
rule out unreported issues, unfixed vulnerabilities or embedded components
outside the package inventory. Repeat on the publication build.

## Release tree compared with 6dc7807

The following is the complete changed-path inventory by purpose. Verify
with `git diff --name-only 6dc7807 HEAD`. Application source, routes,
configuration, migrations, frontend, npm lockfile, installer, Compose,
Dockerfile and SQLite defaults remain identical. Floating base images and
Alpine upgrades can still produce different binary packages at build time.

- composer.lock updates the runtime packages recorded in the dependency review.
- Documentation and review only — README.md, CHANGELOG.md, SECURITY.md,
  docs/INSTALL.md, docs/PERSONAL-LIBRARY.md, docs/PHASE-6.md,
  docs/PHASE-6B.md, docs/PHASE-6C.md, docs/PHASE-6D.md,
  docs/PILOT-TRANSFER.md, docs/PRE-RELEASE-AUDIT.md, docs/READER-ACCOUNT.md,
  docs/READING-PANEL.md, docs/RELEASE-NOTES.md and docs/UPGRADE.md.
- Rehearsal and archive verification only — under .github/workflows/,
  admin-pilot.yml, pilot-archive.yml, pilot-identity.yml and pilot.yml.
- Isolated harness only — under tests/Benchmarks/pi4/, admin/README.md,
  admin/admin.py, admin/ci.py, admin/engine-ci.sh, admin/workload.php,
  identity/verify.py, pilot/README.md, pilot/SHA256SUMS, pilot/guard.php,
  pilot/pilot.py, pilot/probe.php, pilot/rehearse.py, pilot/runtime-tests.txt,
  pilot/test_watchdog.py and pilot/workload.php. None enter the runtime stage.
- .github/actions/verify-arm64/action.yml explicitly labels the checked-out
  revision, checks ARM64 and artifact exclusions and lists APK origins.
  This affects image metadata and CI only. The existing release workflow
  validates rssplus-v0.3.0 syntax and derives ghcr.io/lume-cyber/rss-plus:0.3.0
  on a separately authorized tag push. Verify the final published digest
  and revision against the release commit before any installation.

---

# v0.2.0 pre-release review

The comparison starts at rssplus-v0.1.0 (7da6d5b) and ends at the requested
development baseline ebc13d5. It covers 15 commits and 61 changed paths.
[ARM64 run 12](https://github.com/lume-cyber/rss-plus/actions/runs/51960438755)
tested the first review fixes on e89b14f. This record describes that run,
not a certification of the production host.

## Findings and evidence

| Area | Evidence and remaining constraints |
| --- | --- |
| Architecture | File-backed configuration stays separate from SQLite history. The editor and OPML importer share a locked atomic writer. The reader and scheduler dispatch jobs. The worker shares HTTP and XML policies and stores posts inside the feed health transaction. |
| Access | Manage routes share the admin gate and throttle. CI observed 404 when disabled, 403 for direct HTTP, 401 over TLS and successful authenticated requests through a second Caddy. Reader URLs remain visible. |
| Fetching | The single application HTTP call site uses cURL address pinning, TLS verification and per-hop validation. The suite covers DNS changes, mixed addresses, redirects, limits and invalid XML. System resolver delays and thumbnail format limits remain. |
| Persistence | Fresh install, restart and a pinned v0.1.0 source build with synthetic data passed. Comparison included subscription bytes, 300 post records, a thumbnail, the key fingerprint and SQLite integrity checks. Restore ran on a separate directory with the previous image. |
| Queue | Two dispatches produced one delayed database job. Restart recovered it, the worker recorded a blocked destination and retained cached content. Normal unique locks are released at completion. A two-hour expiry bounds orphan locks. An unusually long backlog can outlive that expiry. Execution middleware and indexed article matching provide additional protection. |
| Resource use | The ARM64 CI container used 91.93 MiB in one idle sample after recovery. This is not a peak or a Pi benchmark. One worker, a one-CPU default, 250-row batches and download caps bound individual operations. Large XML trees, post volume and thumbnails still affect memory and disk. |
| Development files | Both checkouts were clean at baseline. A pattern scan over 262 distinct Git blobs flagged a factory password hash and an invalid credential URL fixture. No live secret was identified. Pattern scans cannot guarantee absence. Local QA, hot/build output, feeds, cache and backup directories are excluded from image builds. Upstream Forgejo files and development Compose are not GitHub release inputs. |
| Dependencies | The initial audit identified CommonMark and Carbon. CommonMark was updated to 2.11.1. The subsequent Carbon review below closes the remaining two findings. |

[Run 13](https://github.com/lume-cyber/rss-plus/actions/runs/51961193109)
also verified a real session and CSRF-protected OPML preview over the TLS
proxy. Its inventory revealed BusyBox 1.38.0-r9 in the Alpine 3.25 base.
The [Alpine security database](https://secdb.alpinelinux.org/v3.25/main.json)
lists fixes through r13. The revised build upgrades Alpine packages and
tests the BusyBox version. The inventory comparison covers distribution
package records, not every vendored dependency in compiled binaries.

PHPStan level 3 identified 16 model, relation, proxy and lock type issues.
The review clarified the model types and query builder boundary and added
static analysis to the isolated CI job. The 512 MiB analysis limit is for
development tooling and does not change the running service.

## Carbon verification on December 26, 2026 (EST)

The 12-hour cooldown ended at 18:58:22 EST. The targeted Composer update
from baseline `39fb0ec` changed only nesbot/carbon from 3.15.2 to 3.17.0.
The policy stayed intact. A structured comparison of composer.lock confirmed
that only Carbon's version, source and distribution references, publication
timestamps and funding metadata changed. No dependency constraints changed.

Both [localized date parsing](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c)
and [interval parsing](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8)
affect versions below 3.17.0. Composer validation passed. The full locked
Composer audit and npm audit reported zero advisories without exceptions.
A clean local ARM64 install passed the frontend build, PHPStan level 3 and
all 192 PHPUnit tests with 987 assertions.

For the Linux ARM64 image, use the [branch verification runs](https://github.com/lume-cyber/rss-plus/actions/workflows/ci.yml?query=branch%3Afeature%2Ffeed-reliability-v0.2.0)
for the exact candidate commit. Require successful startup, HTTPS and CSRF,
v0.1.0 upgrade, queue recovery and cold restoration before release approval.

## Release checks

- Inspect the exact release image and its package inventory. The older image
  in CI is rebuilt from pinned source with current build tools and base images.
  It does not reproduce the installed binary digest or production customizations.
- Complete the [DietPi checklist](UPGRADE.md) in the approved maintenance
  window. A synthetic TLS edge cannot confirm the installed hostname,
  certificate, bridge address, mount permissions or available disk space.
- Keep branch tests separate from publishing. Only an explicitly approved
  release tag may trigger the registry push. The release notes are a draft.

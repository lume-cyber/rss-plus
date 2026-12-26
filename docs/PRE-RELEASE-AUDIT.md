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
| Dependencies | December 26 audit found no npm advisories. Composer identified CommonMark and Carbon. The review updated CommonMark to 2.11.1. Carbon 3.17.0 was inside the configured 12-hour cooldown at review time. Neither affected Carbon parser is called directly by the application. Feed dates use PHP DateTimeImmutable. Recheck the final lockfile before publishing. |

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

## Release checks

- Run Composer audit against the full lock and npm audit against the frontend
  lock. Resolve the two Carbon findings ([localized date parsing](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c)
  and [interval parsing](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8))
  with a reviewed targeted update, then rerun CI. Do not suppress advisories.
- Inspect the exact release image and its package inventory. The older image
  in CI is rebuilt from pinned source with current build tools and base images.
  It does not reproduce the installed binary digest or production customizations.
- Complete the [DietPi checklist](UPGRADE.md) in the approved maintenance
  window. A synthetic TLS edge cannot confirm the installed hostname,
  certificate, bridge address, mount permissions or available disk space.
- Keep branch tests separate from publishing. Only an explicitly approved
  release tag may trigger the registry push. The release notes are a draft.

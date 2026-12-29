# RSS+ Phase 6C • Physical reading-state latency

This investigation isolated the long tail to the commit interval. [Phase 6D](PHASE-6D.md) tested the journal hypothesis. No probe identified a particular device, system call or competing service.

## Scope and provenance

Raspberry Pi 4, 8 GB, DietPi ARM64, one CPU, 100 feeds, 10,000 articles. Application 6dc7807, diagnostic workload 09106d4. The summary identifies PHP 8.5.14, SQLite 3.54.1, the approved containerd image and active OPcache, route and configuration caches with DevTools disabled.

Verified SHA256 635d27ef2d729916f1715c588e89aeb28a38134b29b2d99957e5ec9c32e4e946 before opening the five-member ZIP. All result fields matched the summary. All eight HTTP series matched the sorted samples, with 100 retained ordered requests each. Grouped SQL matched the forced-miss records. Medians use the middle pair and p95 the 95th ordered value of 100 or 48th of 50.

The administrator's checks.json reports integrity OK, zero foreign-key violations, 100 feeds, 10,000 posts, 10,000 reading records and distinct live reads, 200 saves/bookmarks, 100 Read Later, four folders, 1,000 extended bodies and zero queued jobs. The 8,458,240-byte size matches both results. Reported database SHA256 is 78924b7f77eeb99f5201c7767b0356890aa0ae60a4787a3156041d846667e299. The ZIP excludes the database. These are validated report values, not an independent recheck of SQLite pages. DELETE and FULL (2) match both JSON records. The workload reads them on the setup connection before disconnecting. The export and HTTP handler did not independently verify each writer connection.

## Acceptance

| Operation | Median ms | p95 ms | Required p95 ms | Result |
|---|---:|---:|---:|---|
| Reader | 93.04 | 101.27 | <250 | Pass |
| Grouped unread | 14.78 | 15.74 | <250 | Pass |
| Search | 111.93 | 119.11 | <500 | Pass |
| Toggle | 124.07 | 238.83 | <150 | Fail |

Homepage p95 96.33, forced miss 114.34, folder 96.60, cursor 100.39 and article 71.57 ms.

## Toggle attribution

70 requests passed and 30 were at least 150 ms. All times are milliseconds. The last columns show means, permitting additive comparison across the same requests.

| Interval | Median | p95 | Fast mean | Slow mean |
|---|---:|---:|---:|---:|
| Wall | 124.07 | 238.83 | 107.88 | 200.54 |
| Server total | 116.67 | 232.10 | 100.99 | 193.60 |
| Bootstrap | 12.33 | 20.62 | 13.28 | 12.44 |
| SQL total | 6.03 | 6.36 | 5.98 | 5.86 |
| Writer reservation within SQL | 0.32 | 0.39 | 0.32 | 0.31 |
| Other SQL | 5.70 | 6.01 | 5.66 | 5.54 |
| Commit event interval | 61.57 | 187.53 | 52.00 | 146.74 |
| Session file write | 0.65 | 0.76 | 0.65 | 0.67 |
| Unassigned server work | 28.69 | 33.01 | 29.09 | 27.89 |
| Outside server timer | 7.06 | 8.48 | 6.89 | 6.93 |
| Wall excluding commit | 54.75 | 68.65 | 55.89 | 53.80 |
| Cgroup CPU, overlapping | 58.44 | 72.43 | 58.94 | 57.06 |
| Cgroup throttled | 0 | 0 | 0 | 0 |

Commit accounted for 73.2% of elapsed time across slow requests versus 48.2% across fast ones. Mean wall time increased 92.66 ms and mean commit increased 94.75 ms. Other work averaged 2.09 ms less. Pearson correlation of commit with wall was 0.993 and 0.991 excluding the worst request. This is a part-to-whole association. The narrow paired noncommit residual and slow/fast comparison are more informative.

The p95 request (#60) spent 184.03 of 238.83 ms committing. The worst (#62) spent 380.90 of 436.51 ms committing. Twelve commits alone exceeded the target. The 50 read requests had wall median/p95 117.66/226.91 and commit 60.72/173.50 with 12 failures. The 50 unread requests had wall 130.54/261.37 and commit 70.43/206.72 with 18 failures. All six slowest were unread. Failures per consecutive group of 25 were 4, 11, 12 and 3. Alternating directions, clustering and a single repeatedly toggled post limit any claim that deletion itself is slower.

Writer reservation is included in SQL. The other SQL figure covers all remaining statements, including authentication. The recorder lacks a transaction start timestamp and individual revision timing. The commit interval brackets PDO commit and Laravel event bookkeeping. The unassigned server residual subtracts bootstrap, SQL, session write and commit per request. It includes middleware, session read, PHP processing, database connection and any unmeasured waits. Outside-server time includes loopback, probe processing and PHP work outside the measured handler. CPU overlaps all phases. Percentiles cannot be added together.

## Transaction and resource review

The [state action](https://github.com/lume-cyber/rss-plus/blob/6dc7807a43734482a3cbe62b63d0e1fde1373e0d/app/Reading/ReadingState.php) reads feed configuration before entering one transaction, reserves the writer via a zero-row UPDATE, checks membership and saved state, inserts or deletes the read record, advances the revision on change and returns the actual state. No duplicate durable commit was identified. Each PATCH recorded seven statements, one revision update and no grouped unread query. The next reader GET ran grouped SQL once (26.70 ms), followed by a cache hit. The revision is needed for device synchronization and [counter invalidation](https://github.com/lume-cyber/rss-plus/blob/6dc7807a43734482a3cbe62b63d0e1fde1373e0d/app/Reading/ReaderNavigation.php). The session tracks authenticated activity and file expiry.

The 5,000-row bulk operation spent 199.03 ms committing and 84.56 ms on SQL out of 402.99 ms. Its repeat changed zero rows, issued no revision increment and spent 0.26 ms committing out of 90.92 ms. These single observations support a cost associated with changed pages, without isolating the storage mechanism.

599 host records and 1,500 guard records were reviewed. Maximum gaps were 0.616 s and 0.389 s. One-core quota was maintained. Whole-run peak combined sampled RSS was 113.81 MiB. During toggles, 78 host samples showed CPU 3.5–31%, load 0.31–0.44, at least 6.58 GiB available and 52.10–54.53 °C. The 192 guard samples ranged from 108.50 to 108.80 MiB. No throttled time or throttle events occurred in the 100 toggles. All I/O pressure values were null. Scheduler delay, device flush time, lock escalation and external storage contention cannot be separated. No conclusion about another service or failing media is warranted.

## Historical proposal before Phase 6D

1. **Compare journal modes on disposable copies, after approval.** Start locally and in native ARM64 CI. Retain the exact application, original guard protections, same SQLite version, identical data and one CPU. Pair DELETE/FULL controls with WAL/FULL. Check effective journal and sync on every writer, including web, queue and CLI. Record commit, request completion, last close, checkpoints, file growth, busy errors and tail latency. Keep the original 100 alternating samples and pacing as the acceptance series. Add separate long-running checkpoint and reader/writer overlap tests. Physical execution requires further approval.
2. **Investigate storage if commits remain slow.** Measure sync counts and durations, lock waits and storage latency in a disposable environment. Compare like-for-like controlled storage. Preserve FULL, atomic acknowledgment and watchdog limits. Do not tune production or attribute delays to other services from these traces.
3. **Defer application micro-optimizations.** Even subtracting each entire SQL span produces a modeled p95 of 232.86 ms. Removing only session file writes gives 238.18 ms. Neither closes the gap. Preserve writer ordering, authentication, CSRF, idle expiry, revision correctness and saved data. Do not add asynchronous acknowledgments, delayed state writes or speculative cache invalidation changes.

**Sensitivity, not a forecast.** Reducing every measured commit by 45% with all other spans unchanged yields 156.01 ms p95. Halving them yields 146.81 ms with five misses. A measured improvement must survive checkpoint and connection-close costs. No numerical WAL speedup is established.

## WAL/FULL decision criteria

SQLite [rollback commit](https://sqlite.org/atomiccommit.html) synchronizes journal and database changes and DELETE removes the journal to complete the transaction. These operations plausibly explain the measured interval. The actual cost of DELETE relative to another mode cannot be measured from one mode. [WAL](https://sqlite.org/wal.html) appends changes and permits concurrent readers with one writer. [FULL](https://sqlite.org/pragma.html#pragma_synchronous) still synchronizes each WAL transaction. Both depend on correct filesystem and storage flush behavior. No reduction to NORMAL or OFF is proposed.

WAL mode persists across opens. Use supported local storage and a shared directory for the database, WAL and shared-memory index. Monitor shared memory, page-cache pressure, transient disk usage and flash writes. The default automatic checkpoint is generally 1,000 pages. It can delay a commit. Long readers can prevent recycling. Last connection closure can checkpoint and remove sidecars. This matters for request-scoped PHP connections and a pilot that disconnects its setup connection. Measure shutdown and the next request as well as the original response.

Keep the [cold backup procedure](https://github.com/lume-cyber/rss-plus/blob/6dc7807a43734482a3cbe62b63d0e1fde1373e0d/docs/UPGRADE.md) with all writers stopped and full storage captured. For live snapshots use a verified [SQLite backup API](https://sqlite.org/backup.html) method. Never copy a live main database alone or delete the WAL to revert. Test recovery of acknowledged writes after interruption, restore integrity, foreign keys, read and saved counts, encryption key preservation, version invalidation, and a quiescent rollback on copies. The current exporter rejects WAL sidecars and cannot certify a live WAL database. Adapt verification to a consistent snapshot before any WAL trial. Require all four original p95 targets, no lost updates and no resource or security regressions.

No application, database, host or service changes were made. No physical run was initiated.

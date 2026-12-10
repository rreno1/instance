# Order inbox performance

Historical results predate the mobile-only refactor. Reproduce historical comparisons using the matching historical repository revisions; the current benchmark client uses bearer tokens.
The inbox uses an indexed, exclusive cursor and shows at most 30 conversations per page. It limits participant orders before retrieving message metadata or computing unread counts. Opening a conversation still loads up to 50 messages at a time. New messages can move a conversation to the newest page; Refresh starts there.

## Local comparison
Compared with main at `1e43fe8` using PHP 8.4 (four local server workers), SQLite, Tabo's normal authentication and a synthetic dataset: 300,000 accounts, 3,600 stores, 86,400 catalog items, 360,000 orders and 1,080,000 messages. A busy seller owns over 72,000 historical orders. No public systems received benchmark traffic.

| Seller action | Requests / concurrency | Baseline p95 | New p95 |
|---|---:|---:|---:|
| Inbox, serial | 8 / 1 | 453 ms | 119 ms |
| Inbox, burst | 32 / 16 | 3,942 ms | 670 ms |
| Open one conversation | 16 / 8 | 327 ms | 361 ms |

All measured requests succeeded. Median inbox JSON fell from 13,713 to 4,145 bytes. Both versions showed the same first 30 conversation IDs and existing unread counts. The next page contained no duplicates, and a nonparticipant received a 404. This run did not show a thread-detail speedup. The migration populated all 360,000 expected latest message pointers on the populated fixture.
Chromium smoke tests verified paging, refresh, and message loading at 390 and 1440 CSS pixels; the Laravel suite passed 20 tests and 316 assertions.

Reproduce using the SQLite benchmark setup in [PERFORMANCE.md](PERFORMANCE.md), adding `--accounts 300000 --messages` to the fixture seed. Copy the populated database before applying the inbox migration to the comparison copy. Run `node tools/performance/inbox-benchmark.mjs http://127.0.0.1:PORT baseline|optimized /path/to/test-password-file` separately against each local instance. The argument `baseline|optimized` means choose one mode, not a literal value. Use isolated fixture databases and the same generated password.

## Release prerequisites
These results do not demonstrate hundreds of thousands of simultaneous users or the capacity of the hosted demo. Before deploying, measure MySQL index creation and backfill duration/storage, verify query plans for both roles, and run a realistic, controlled soak test in private staging. Back up the database and pause app and queue writers for the migration and application rollout so old writers cannot omit the latest-message pointer. Verify inbox and wallet notifications before reopening traffic.

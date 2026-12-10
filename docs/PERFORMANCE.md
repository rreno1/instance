# Tabo performance and scale

Historical measurements below predate the mobile-only refactor. Use the matching historical revisions to reproduce them. The current API benchmark scripts use bearer tokens and require the new API-token migration; do not compare their results directly with the historical session-based baseline.

The marketplace sends at most 30 products per response. It fetches eligible items by product ID and reads storefront details only for their page. Search and pickup/delivery filtering are server-side; client input is debounced and stale requests are cancelled. A cart looks up only its saved item IDs (up to 25), independently of which catalog page is visible. Checkout still validates availability, price, permissions and idempotency on the server. The catalog and cacheable CSS/images are stateless; private API responses and cart refreshes are not shared-cached.

The order indexes support recent per-buyer and per-seller lists. The seller queue performs bounded queries for reported wallet payments and then other orders, preserving reported payments at the top. Admin searches for a full email use the unique index; partial substring searches still scan and should be revisited if they become a heavy workload.

## Measured in an isolated local fixture

PHP 8.4.27, Laravel 13, SQLite WAL, local file sessions/cache, four configured PHP dev-server workers, 128 MiB PHP memory limit, no shared proxy/cache in front. A matched fixture contains **100,000 accounts (98,799 customers, 1,200 sellers, 1 admin), 28,800 products and 120,000 historical orders**. No production data, external traffic or real payments were used. Before: repository revision `3a7c46c`. After: code in this change.

| Measurement | Before | After |
|---|---:|---:|
| First catalog response, uncompressed | 5,748,982 B (26,036 products) | 6,670 B (30 products) |
| PHP peak allocated memory, one catalog request | 80.0 MiB | 26.0 MiB |
| p95 catalog, 8 in flight (16 requests) | 3,333 ms | 929 ms |
| p95 catalog, 24-request parallel burst | 6,287 ms | 963 ms |
| Successful catalog responses in 24-request burst | 24/24 | 24/24 |
| Seller order list median, 4 in flight (8 requests) | 182 ms | 128 ms |
| Successful test cash checkouts, 4 in flight | 8/8 | 8/8 |

Peak PHP allocated memory is from a fresh CLI Laravel request; it is not process RSS or browser memory. A duplicate checkout replay returned the original order without increasing the database count. Query plans in SQLite confirmed use of the buyer recent-order and user-role count indexes. In the optimized fixture, the p95 was 305 ms for an eight-way catalog search and 383 ms for an eight-way cart validation (16 requests each). Some private endpoint timings fluctuated or increased; the small samples are not capacity guarantees.

All 20 automated feature tests (316 assertions) passed, including wallet permissions, cart bounds, and the oldest reported payments staying visible. Chromium at 390px and 1440px verified page navigation, search, fulfillment filtering, and cart refresh after adding from a later page.

## Reproduce the comparison

1. Install project dependencies in the baseline and current checkouts. Use Node 22+ and PHP 8.4 with SQLite/GD. Create private temporary `.env` files from the example with generated local-only application keys.
2. Create two entirely local database files named `tabo-load-base.sqlite` and `tabo-load-optimized.sqlite`. Migrate the empty baseline database with the baseline code. Set `TABO_BENCH_HASH` to an Argon2id hash of a random **test-only** password (32 hexadecimal characters; Argon memory 65,536, time 4, threads 1). Keep the plaintext in a mode-0600 temporary file, never in the repository. Run `python tools/performance/seed.py /absolute/path/tabo-load-base.sqlite`. This tool refuses an existing dataset. Copy the seeded database when no processes are accessing it and run the new migrations on the copy. Enable WAL on both, then run SQLite `ANALYZE` on each.
3. Run separate local-only application processes with `DB_CONNECTION=sqlite`, the corresponding `DB_DATABASE`, `SESSION_DRIVER=file`, `CACHE_STORE=file`, and `PHP_CLI_SERVER_WORKERS=4`. Use `php -d memory_limit=128M -S 127.0.0.1:8111 -t public public/index.php` from each backend, changing the second port to 8112. Keep authentication and throttles on. Do not point the scripts at any shared site.
4. Run `node tools/performance/benchmark.mjs http://127.0.0.1:8111 baseline /private/path/to/fixture-password`, then the same command with port 8112 and `optimized`. Each run creates eight fictional cash orders and replays one request; use a fresh fixture for a repeat.
5. To measure allocation, with the local application/database environment set, run `php -d memory_limit=128M tools/performance/peak.php /absolute/path/to/checkout`.

## Production gate

**100,000 stored accounts is not 100,000 simultaneous shoppers.** This verifies local behavior at the specified data size and a short 24-request catalog burst. It does not verify other hosting workloads, MySQL performance, sustained peak traffic, login bursts, or multiple app servers.

Before a public rollout, repeat the data-size and traffic mix on a private MySQL staging environment with the same worker, CPU, memory and database limits expected in production. Verify MySQL plans, latency/error rates, concurrent checkout, duplicated requests, wallet-report queues, and recovery from database and cache pressure. Record web worker saturation and database lock/wait metrics, not just the fastest response. Ramp and soak testing should be done on staging only.

Keep MySQL as the primary transactional store. Serve public assets separately or at the edge and share rate limits through Redis if the app grows beyond one node; retain authorization for private business documents and wallet files on shared storage. Move contains-search to a proper indexed search backend if measured catalog workloads require it. Avoid paying for or sizing infrastructure based on registered-user count alone. This change does not update the public demo or turn on live signup or email.

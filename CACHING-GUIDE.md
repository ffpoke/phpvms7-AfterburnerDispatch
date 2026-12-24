# Afterburner Dispatch — Caching & Performance Optimization Guide

Afterburner Dispatch and phpVMS v7 work out of the box on **any** host (including budget shared hosting with no Redis). However, choosing the fastest caching layers already available on your server can cut page-load times by **2×–5×**, reduce MySQL load, and make METAR weather, OSM gate lookups, Scenery checks, and Wingman lobbies feel instant.

> **Security Note:** Starting in **v5.0.0-beta.17.1**, one-time mobile pairing tokens are stored in your encrypted MySQL/MariaDB `afterburner_pair_tokens` table—**never** in Laravel Cache—so zero-key pairing works safely on every cache driver (`apc`, `redis`, `memcached`, `file`, `database`, or `null`).

---

## 1. Fastest to Slowest Rankings by Use Case

### Use Case A — Shared Hosting *(No Root Access, Single Server)*
| Rank | Cache Stack | Setup Effort | Why Choose It |
| :---: | :--- | :--- | :--- |
| **1 (Fastest)** | **PHP OPcache** + **APCu (`apc`)** + `artisan optimize` | **Zero install** (1-line `.env` + cPanel toggle) | Microsecond in-memory reads with zero network hops or background daemons. |
| **2** | **PHP OPcache** + **Managed Redis / Valkey** *(if offered by host)* | Low (toggle in cPanel/DirectAdmin + `.env`) | Fast in-memory store shared cleanly between web requests and CLI cron jobs. |
| **3** | **PHP OPcache** + **Memcached (`memcached`)** | Low (enable extension + `.env`) | Fast object cache available on many managed shared hosts. |
| **4** | **PHP OPcache** + **File Cache (`file`)** on NVMe/SSD | Built-in default | Best zero-extension fallback; avoids hammering MySQL on every cache read. |
| **5** | **PHP OPcache** + **Database Cache (`database`)** | Built-in | Safe if your host enforces strict inode limits or slow network storage, but adds DB load. |
| **6 (Slowest)** | **`array` / `null` (Disabled)** | Dev only | **Avoid in production** — discards every cached item at the end of each request. |

### Use Case B — Single VPS / CloudPanel / Dedicated Server *(Root Access)*
| Rank | Cache Stack | Why Choose It |
| :---: | :--- | :--- |
| **1 (Best Overall)** | **Tuned OPcache** + **Valkey or Redis** *(via C `phpredis` ext)* + `artisan optimize` + **InnoDB Buffer Pool** | Handles cache, sessions, atomic locks, rate limiters, and queues cleanly across web + CLI cron workers. **Valkey** (Linux Foundation BSD-3 fork) is a 100% drop-in Redis replacement with improved multi-core I/O. |
| **2** | **Tuned OPcache** + **DragonflyDB** *(or Memcached)* | Multi-threaded, shared-nothing in-memory engine speaking both Redis and Memcached protocols with fork-less snapshots. |
| **3** | **Tuned OPcache** + **Laravel `failover`** (`redis` → `file`) | Near-Redis speed with automatic zero-downtime fallback to disk during daemon restarts (Laravel 12.35+). |
| **4** | **Tuned OPcache** + **APCu (`apc`)** | Lowest single-get latency on a single server, though web PHP-FPM and CLI cron do not share the same APCu memory pool. |
| **5** | **Tuned OPcache** + **`file` on Linux `tmpfs` RAM Disk** | Near-RAM speed for `CACHE_DRIVER=file` without running a separate cache daemon. |
| **6** | **Tuned OPcache** + **NVMe `file`** → **`database`** → **`array`/`null`** | Progressive fallbacks. |

### Use Case C — Multi-Server / Load-Balanced VA Cluster
1. **Valkey / Redis Cluster (or DragonflyDB)** — Shared state across every web node, queue worker, and session.
2. **Memcached Pool** — Fast distributed object cache (non-persistent; no queues).
3. **AWS DynamoDB (`dynamodb`)** — Managed cloud key-value cache with native TTL.
4. **Shared MySQL/MariaDB (`database`)** — Consistent across nodes without an extra daemon, at higher DB load.
> **Warning:** Do **not** use `apc` or local `file` cache on multi-server clusters—each node will hold stale, out-of-sync data.

### Use Case D — Public Pages & Static Assets *(Edge & Reverse Proxy)*
1. **Edge CDN (Cloudflare / QUIC.cloud / Fastly)** — Fastest globally for CSS/JS/images and public pages.
2. **Server Full-Page Cache (LiteSpeed LSCache / Nginx `fastcgi_cache` / Varnish)** — Serves cached public HTML without booting PHP.
> **Critical phpVMS / Afterburner Bypass Rule:** Always exclude logged-in sessions and dynamic routes (`/afterburner`, `/admin/*`, `/api/afterburner/v1/*`, `/login`) from full-page HTML caching. Public shareable tickets (`/afterburner/pass/*`) and static assets can be safely cached.

---

## 2. Zero-Install Quick Wins (Check What You Already Have!)

Both the **Afterburner Mini Installer** and **Admin → Self-Test** automatically check which faster drivers are **already installed and live** on your server.

> **Important `.env` Variable Name:** phpVMS v7 traditionally reads `CACHE_DRIVER=...`, while newer Laravel 11/12/13 configs read `CACHE_STORE=...`. Check your `config/cache.php` (or follow the exact variable name printed by the Afterburner Self-Test!).

### Option 1: Switch to APCu (Zero Server Install — Shared Hosting & VPS)
If Self-Test shows **APCu is already enabled**:
```dotenv
CACHE_DRIVER=apc
# If your config/cache.php uses CACHE_STORE:
# CACHE_STORE=apc
```
Then clear config cache:
```bash
php artisan optimize:clear
```

### Option 2: Switch to Already-Running Valkey / Redis / DragonflyDB
If Self-Test detects a live Valkey, Redis, or DragonflyDB server responding to `PING`:
```dotenv
CACHE_DRIVER=redis
# CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
```
> **Session Guardrail:** If you also set `SESSION_DRIVER=redis`, make sure `SESSION_CONNECTION` is **empty or `default`**—never `mysql`—to prevent `Redis connection [mysql] not configured` errors.

### Option 3: Switch to Already-Running Memcached
If Self-Test detects a live Memcached daemon:
```dotenv
CACHE_DRIVER=memcached
# CACHE_STORE=memcached
MEMCACHED_HOST=127.0.0.1
MEMCACHED_PORT=11211
```

### Option 4: Switch from `database` / `null` / `array` to `file` (Zero Install)
If no in-memory engine is available and your site is using `database`, `array`, or `null`:
```dotenv
CACHE_DRIVER=file
# CACHE_STORE=file
```

### Option 5: Enable PHP OPcache (Biggest Single Speedup on Any Host)
* **Shared Hosting (cPanel / DirectAdmin / Plesk):** Open **Select PHP Version → Extensions** and check **`opcache`** (and **`apcu`** if listed).
* **VPS (`php.ini` / `conf.d/10-opcache.ini`):**
```ini
opcache.enable=1
opcache.memory_consumption=192
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=16229
opcache.revalidate_freq=60
; On VPS with automated PHP-FPM reload on deploy, you can set validate_timestamps=0
opcache.validate_timestamps=1
```
* **Security Warning (CVE-2026-150691):** If running PHP `< 8.3.38`, keep `opcache.jit=off` (or upgrade to **PHP 8.3.38+**).

### Option 6: Compile Laravel Config & Route Caches (Every Host)
After editing `.env` or updating Afterburner, run:
```bash
php artisan optimize
```
*(Run `php artisan optimize:clear` after any module update or `.env` change.)*

---

## 3. Full Reference of All Caching Layers Checked by Afterburner
1. **PHP Bytecode & Runtime:** Zend OPcache (hit rate, free memory, `validate_timestamps`), OPcache JIT (+ `CVE-2026-150691` guard below PHP `8.3.38`), and PHP `realpath_cache_size`.
2. **Laravel Data Cache Drivers:** `octane` (Swoole/OpenSwoole/FrankenPHP), `apc` (APCu), `redis` (distinguishes **Valkey**, **DragonflyDB**, **Garnet**, **Redis**, and `phpredis` C ext vs `Predis`), `memcached`, `failover`, `file` (distinguishes Linux `tmpfs` RAM disk vs SSD/NVMe), `database`, `dynamodb`, `storage`, `array`, and `null`.
3. **Laravel Compiled Caches:** Config cache, Route cache, and Event cache (`php artisan optimize`).
4. **Session Driver Guardrail:** Verifies `SESSION_DRIVER` + `SESSION_CONNECTION` safety and recommends zero-install session speedups.
5. **Edge / Web Server / Database Layer:** Detects Cloudflare, QUIC.cloud, Fastly, LiteSpeed LSCache, Nginx, Apache, and MySQL/MariaDB `innodb_buffer_pool_size`.


---

## 4. Best-Scenario Tuning Matrix (Database + PHP-FPM Workers + OPcache + Data Cache)

| Scenario | Database Engine & InnoDB Tuning | PHP-FPM Workers (`www.conf`) | PHP OPcache (`php.ini`) | Data Cache (`CACHE_DRIVER`) |
| :--- | :--- | :--- | :--- | :--- |
| **512 MB – 1 GB Low-RAM VPS / Shared** | **MariaDB 10.11/11.4** • `innodb_buffer_pool_size=128M–256M` • `max_connections=60` | `pm=ondemand` • `pm.max_children=5–10` • `pm.process_idle_timeout=10s` • `memory_limit=128M` | `memory_consumption=128` • `interned_strings_buffer=16` • `max_accelerated_files=16229` • `validate_timestamps=1` (`revalidate_freq=60`) | **SSD `file`** (≤512MB) or **APCu** (`apc.shm_size=32M–64M`) |
| **2 GB – 4 GB VPS / CloudPanel (Sweet Spot)** | **MariaDB 10.11/11.4** • `innodb_buffer_pool_size=512M–1536M` • `innodb_flush_log_at_trx_commit=2` • `max_connections=120` | `pm=dynamic` • `pm.max_children=18–45` • `start_servers=4` • `min_spare=2`, `max_spare=8` • `memory_limit=256M` | `memory_consumption=192–256` • `interned_strings_buffer=32` • `max_accelerated_files=20000` • `validate_timestamps=1` (`revalidate_freq=60`) | **Valkey / Redis** (`phpredis`) or **APCu** (`64M`) |
| **8 GB+ High-Traffic Dedicated VPS** | **MariaDB / MySQL 8.4** • `innodb_buffer_pool_size=3G–4G+` • `innodb_log_file_size=25% BP` • `innodb_flush_log_at_trx_commit=2` | `pm=static` (or `dynamic`) • `pm.max_children=60–110` • `pm.max_requests=500` • `memory_limit=256M` | `memory_consumption=256–512` • `interned_strings_buffer=64` • `max_accelerated_files=50000` • `validate_timestamps=0` *(reload PHP-FPM on deploy)* | **Valkey / Redis** (`phpredis`) or **DragonflyDB** |
| **Multi-Server / Load-Balanced Cluster** | Shared **MariaDB / MySQL** (70% RAM to InnoDB BP on dedicated DB node) | Per-node `pm=dynamic` sized to node RAM | Per-node tuned OPcache (`php.ini`) | **Valkey / Redis Cluster**, **Memcached**, or **DynamoDB** *(never `apc` or local `file`)* |

### Key Gotchas Checked Automatically by Afterburner Self-Test
1. **Never set OPcache memory in PHP-FPM pool files:** `opcache.memory_consumption` and `opcache.interned_strings_buffer` are allocated when PHP starts—always place them in **`php.ini`** (e.g., `/etc/php/8.3/fpm/conf.d/10-opcache.ini`), not as `php_admin_value` in a pool `.conf`.
2. **PHP-FPM Worker Formula (Avoid Swapping):**
   ```text
   pm.max_children = ((Total RAM - OS/DB/Cache Reserve) / Average PHP Worker MB) × 0.80
   ```
   Check your real worker size on Linux with:
   `ps -eo rss,comm | grep php-fpm | awk '{sum+=$1; n++} END {print sum/n/1024 " MB"}'`
3. **Avoid SQLite for Production Multi-Pilot VAs:** SQLite allows only one writer at a time and can cause lock timeouts when multiple pilots file PIREPs or join Wingman lobbies concurrently. Use **MariaDB** (lowest RAM footprint) or **MySQL 8.0/8.4**.
4. **Watch APCu Evictions on Low-RAM Hosts:** If `apcu_sma_info()` shows >90% memory used or frequent full-cache evictions (`expunges`), either raise `apc.shm_size=64M` or switch to `CACHE_DRIVER=file` on NVMe/SSD.

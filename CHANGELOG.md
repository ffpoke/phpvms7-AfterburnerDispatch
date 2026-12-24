# Afterburner Dispatch Suite — Full Changelog

Complete release history for **Afterburner Dispatch Suite** (formerly RouteRequest) for phpVMS v7.
For a condensed overview and setup instructions, see [README.md](README.md).

---

# Afterburner: The Wingman Update — v5.0.0-beta.17.5 (Beta 17.5 — Frontend Hardening & Anti-Tampering)

### What's New & Hardened in v5.0.0-beta.17.5 (Released Dec 23, 2026)
- **Minified External JS Assets with Verified SHA-384 SRI Hashes (`Resources/assets/js/`, `RouteServiceProvider.php`, `RouteRequestController::serveJsAsset`):**
  - Added allowlisted public JS asset delivery route `GET /afterburner/assets/{file}` (`Content-Type: application/javascript`, `X-Content-Type-Options: nosniff`, `Cache-Control: public, max-age=86400, immutable`, `ETag` 304 support) so minified JS loads cleanly on every phpVMS 7 host with zero symlinks or `vendor:publish`.
  - Shipped **`ab-security.min.js`** (`sha384-kEWICKwGV1T549ay1fuZ5dsnUnbWoOOvCgNyyGIJEtLXZl/Nqri+6AvkiOi4qZwb`) providing frozen `window.AfterburnerSec` (`abEsc`, `abSafeUrl`, `abSafeSvg`, and HTTPS-only `abLoadExternalScript` with `crossOrigin="anonymous"` + `referrerPolicy="no-referrer"`).
  - Extracted, minified, and hardened the Mobile Pairing & Thermal Boarding Pass / Auto-Gate logic into **`ab-boarding-pair.min.js`** (`sha384-lOBXj1T4BsDZMjAwQ5yxuVMaYT2/fIP0gOkx349dhyXMfs9bXFH2jbfcRW549krO`), decoupled from Blade syntax via `#ab-fe-config` data attributes.
- **DOM-XSS `innerHTML` & SVG Sanitization (`frontend/index.blade.php`, `admin/index.blade.php`, `boarding_pass_thermal.blade.php`):**
  - Escaped dynamic API/user response strings across frontend & admin `innerHTML` sinks via `abEsc()`, validated public share links via `abSafeUrl()`, and sanitized generated barcode SVGs via `abSafeSvg()`.
  - Hardened external `bwip-js@4.11.4` and `qrcode-generator@2.0.4` script tags with `crossorigin="anonymous"`, `referrerpolicy="no-referrer"`, and optional `.env` SRI pin hooks (`AB_BWIP_SRI` / `AB_QR_SRI`).

---

# Afterburner: The Wingman Update — v5.0.0-beta.17.4 (Beta 17.4)

### What's Fixed & New in v5.0.0-beta.17.4 (Released Dec 23, 2026)
- **Fixed "Could not issue boarding pass." Autoload Bug (`Providers/AppServiceProvider.php`):**
  - Added `BoardingPassService`, `PairTokenService`, `CacheHealthService`, `SceneryService`, and `SkyAdventuresBridge` to `AppServiceProvider`'s `boot()` and `register()` `require_once` loader (with `is_file()` guards) so 1-Click Updater upgrades never fail with `Class not found` before `composer dump-autoload`.
- **Auto-Pick Departure Gate for Boarding Passes (`BoardingPassService::autoPickGate()`, `RouteRequestController`, `frontend/index.blade.php`):**
  - Leaving the **Gate** field blank (new default: `Auto (OSM/VA)`) or clicking the new **🎲 Auto** button automatically picks a real departure gate for the airport via `WingmanGateService` (checking your local `afterburner_airport_gates` table first, then `AfterburnerServer`'s 30-day cached **OpenStreetMap** gate directory).
  - Fixed empty-string form inputs in `BoardingPassService::createPass()` so leaving modal fields blank properly auto-fills from the pilot's active bid, and surfaced exact server error messages in the modal if issuing ever fails.

---

# Afterburner: The Wingman Update — v5.0.0-beta.17.3 (Beta 17.3)

### What's New in v5.0.0-beta.17.3 (Released Dec 22, 2026)
- **Database Engine, PHP-FPM Worker & Deep OPcache Scenario Diagnostics (`Support/CacheHealthService.php` + `CACHING-GUIDE.md`):**
  - **Database Type & Tuning Inspector:** Detects **MariaDB**, **MySQL**, **Percona**, **PostgreSQL**, and **SQLite** (flagging SQLite concurrency warnings for production VAs), and inspects `innodb_buffer_pool_size`, `max_connections`, `innodb_flush_log_at_trx_commit`, and `table_open_cache` against host RAM.
  - **PHP-FPM Workers & SAPI Inspector:** Detects `fpm-fcgi`, LiteSpeed `LSAPI`, `apache2handler` (`mod_php` warning), and `cgi-fcgi`; queries live worker telemetry via native PHP 8.3 `fpm_get_status()` (`pm` mode, active/idle workers, `max-children-reached`, `listen-queue`), checks `memory_limit`, and calculates the safe `pm.max_children` formula for the server's RAM.
  - **Deep OPcache & APCu Low-RAM Health:** Audits `opcache.memory_consumption`, `interned_strings_buffer`, `max_accelerated_files`, `validate_timestamps`, hit rate %, wasted %, `cache_full`, `oom_restarts`, and APCu `apcu_sma_info()` / `expunges` thrashing on low-RAM hosts.
  - **Best-Scenario Profile Card:** Auto-classifies the host (Shared/Managed, Low-RAM ≤1GB VPS, 2–4GB VPS/CloudPanel, or 8GB+ Dedicated) in both the **Mini Installer** and **Admin → Self-Test**, and adds the full tuning matrix to **`CACHING-GUIDE.md`**.

---

# Afterburner: The Wingman Update — v5.0.0-beta.17.2 (Beta 17.2)

### What's New in v5.0.0-beta.17.2 (Released Dec 22, 2026)
- **Full Multi-Layer Caching & Zero-Install Speedup Diagnostics (`Support/CacheHealthService.php` + `CACHING-GUIDE.md`):**
  - Added deep cache inspection to both the **Mini Installer Pre-Flight Check** and **Admin → System Self-Test**:
    - Probes **all** PHP & Laravel caching layers: **PHP OPcache** (hit rate, `validate_timestamps`, and **CVE-2026-150691** JIT guardrail on PHP `< 8.3.38`), `realpath_cache_size`, **Laravel Octane**, **APCu**, **Valkey / DragonflyDB / Garnet / Redis** (distinguishing `phpredis` C ext vs `Predis`), **Memcached**, **Laravel `failover`**, **`file` on `tmpfs` RAM disk vs SSD**, **`database`**, **AWS DynamoDB**, **`storage`**, **`array`/`null`**, **Laravel compiled caches (`php artisan optimize`)**, **Session Driver Redis-MySQL guardrail**, **Web Server / Edge CDN** (Cloudflare, QUIC.cloud, LiteSpeed LSCache, Varnish, Nginx, Apache), and **InnoDB Buffer Pool**.
    - **Zero-Install Quick-Win Detector:** Automatically detects if a faster driver (**APCu**, live **Valkey/Redis/DragonflyDB**, live **Memcached**, **OPcache**, or **File** over DB/Null) is **already installed and ready on the host** with zero server installs, auto-detects `CACHE_DRIVER` vs `CACHE_STORE` from `config/cache.php`, and outputs the exact 1-line `.env` upgrade.
  - Added **`CACHING-GUIDE.md`** to the GitHub repository & module packages with fastest-to-slowest rankings by use case (Shared Hosting, Single VPS/CloudPanel, Multi-Server Cluster, Edge/Public Pages) and direct links from both the Mini Installer and Self-Test UI.

---

# Afterburner: The Wingman Update — v5.0.0-beta.17.1 (Beta 17.1)

### What's New in v5.0.0-beta.17.1 (Released Dec 21, 2026)
- **Universal Encrypted MySQL Pairing Token Store (`Support/PairTokenService.php`):**
  - Migrated one-time Aztec/QR mobile pairing tokens out of Laravel Cache (which writes plaintext files on shared hosts using `CACHE_DRIVER=file` or breaks on `CACHE_DRIVER=null`) into a dedicated, auto-migrated **`afterburner_pair_tokens`** MySQL/MariaDB table.
  - Stores only the **SHA-256 hash** of each 128-bit token and encrypts the pilot's phpVMS `X-API-Key` at rest with **`Crypt::encryptString()`** (AES-256-CBC + HMAC).
  - Performs atomic single-use redemption via a conditional SQL `UPDATE` inside a transaction, immediately wipes consumed rows, auto-purges stale tokens (>5 min), and attaches **`Cache-Control: no-store, no-cache, must-revalidate, private`** + **`Pragma: no-cache`** headers to both `/mobile-pair-payload` and `/api/afterburner/v1/pair/exchange`.

---

# Afterburner: The Wingman Update — v5.0.0-beta.17 (Beta 17)

### What's New in v5.0.0-beta.17 (Released Dec 21, 2026)
- **Updated Boarding Pass Custom Branding Notice & Reminder Telemetry (`BoardingPassService.php`, `InstallTelemetry.php`, `AfterburnerServer v4.0.0-beta.14`):**
  - Updated the name-only boarding pass banner across Web and Android Companion to: *"Contact your VA administrator for custom branding."*
  - Added throttled (1/24h, fail-open) `boarding_pass_custom_branding` telemetry to `AfterburnerServer` (`routerequest_branding_reminders`) so the developer can track VAs using name-only passes and remind them about custom branding.
- **Daily-Updated Disposable Email Guard on License Key Registration (`AfterburnerServer v4.0.0-beta.14`):**
  - Enforced valid, permanent administrator emails on `claim-free`, `claim-trial`, and `checkout/create`, blocking confirmed throwaway domains from `https://unspam.email/download/disposable-domains/disposable-email-domains-confirmed.txt` with automatic daily refresh via `CronDaily`.

---

# Afterburner: The Wingman Update — v5.0.0-beta.16.1 (Beta 16.1)

### What's New in v5.0.0-beta.16.1 (Released Dec 21, 2026)
- **Trademark & ToS-Safe Boarding Pass Registry (`Support/BoardingPassService.php`):**
  - Removed all 39 hardcoded real-world airline names, ICAO/IATA presets, and alliance trademarks from `BoardingPassService.php` so Afterburner ships zero third-party airline branding.
  - All boarding passes now cleanly use the VA/Airline name-only fallback (with the *"not in system — contact the module admin"* notice) and updated the modal placeholder to fictional examples (`FVA, SKY, JET`).
  - Paired with **Afterburner Companion (`v2.0.0-beta.16.1`)** which adds the `FLIGHT SIMULATION ONLY • NOT VALID FOR REAL-WORLD TRAVEL` footer to the Modern Mobile Wallet card.

---

# Afterburner: The Wingman Update — v5.0.0-beta.16 (Beta 16)

### What's New in v5.0.0-beta.16 (Released Dec 21, 2026)
- **Thermal Kiosk Boarding Pass (Web) & Modern Mobile Wallet Pass (Android Companion):**
  - Added `Support/BoardingPassService.php` with **39 built-in real-world airline templates** (ICAO/IATA color palettes & alliances) and a compliant **60-character IATA Resolution 792 (BCBP)** encoder (zero API keys or private credentials).
  - **Custom / Fictional VA Detection:** If an airline/VA is not in the built-in template registry, Afterburner displays a clear warning (*"Error: [Airline] is not in the airline template system. Contact the module admin to request an official template. Created using name only."*) and generates the pass cleanly with the **VA/Airline name only**.
  - **Public Shareable Thermal Ticket (`/afterburner/pass/{code}`):** Authentic horizontal airport thermal paper layout with perforated tear-off stub, live **PDF417** & **Aztec** `bwip-js` switcher, Print/PDF support, Open Graph preview tags, and 1-click Copy Share Link.
  - **Android Companion (`v2.0.0-beta.16` — Modern Mobile Wallet):** Added `BoardingPassWalletCard.kt` with Apple/Google Wallet styling, offline native **ZXing Aztec Code** rendering, custom-VA notice + name-only fallback, and Android system share sheet for the public thermal link.

---

# Afterburner: The Wingman Update — v5.0.0-beta.15 (Beta 15)

### What's New in v5.0.0-beta.15 (Released Dec 21, 2026)
- **Zero-Key Single-Use Aztec / QR Pairing Pass (`RouteRequestController.php`, `ApiController.php`, `api.php`, `frontend/index.blade.php`, `Android v2.0.0-beta.15`):**
  - **API Key Never Exposed in Barcode:** Replaced the raw `X-API-Key` inside the Aztec/QR code with a cryptographically random 128-bit single-use token (`ab://2|<va_url>|abp_...`) stored in Redis/Laravel Cache with a strict **3-minute (180s) TTL**.
  - **Atomic One-Time Exchange Endpoint (`POST /api/afterburner/v1/pair/exchange`):** Throttled (`15/min`) and backed by `Cache::pull()` so each pairing pass can only be redeemed once over HTTPS—screenshots or shoulder-surfed passes become immediately useless.
  - **Live Countdown & New Pass Button:** Removed the raw/masked API key from the Pair Mobile App modal and replaced it with a live `3:00` countdown timer and a **`↻ New Pass`** regenerate button.
  - **Android Companion (`v2.0.0-beta.15`):** Added `exchangePairToken()` in `AfterburnerApiClient.kt` to seamlessly redeem `ab://2|...` Aztec/QR passes and `v2` pairing JSON while retaining backward compatibility with older VA servers.

---

# Afterburner: The Wingman Update — v5.0.0-beta.14 (Beta 14)

### What's New in v5.0.0-beta.14 (Released Dec 21, 2026)
- **IATA BCBP-Style Airline Aztec Code Pairing Pass (`frontend/index.blade.php` & `Android v2.0.0-beta.14`):**
  - Upgraded the **Pair Mobile App** modal to generate a realistic airline boarding-pass **Aztec Code** (ISO 24778, central bullseye finder) by default via client-side `bwip-js` (`v4.11.4`), framed as a Crew EFB Pairing Pass in flat deep-navy (`#0f172a`) on pure white (`#ffffff`).
  - Includes a 1-click **`Aztec (Airline Pass)` / `QR Code (Fallback)`** toggle with automatic offline fallback to QR and **Copy Pairing JSON**.
  - Updated **Afterburner Companion (`v2.0.0-beta.14`)** scanner UI to **Scan Aztec / QR Boarding Pass**, utilizing ML Kit's native `FORMAT_AZTEC` + `FORMAT_QR_CODE` + `FORMAT_DATA_MATRIX` reader with Flashlight and `1× / 2×` Zoom controls.

---

# Afterburner: The Wingman Update — v5.0.0-beta.13 (Beta 13)

### What's New in v5.0.0-beta.13 (Released Dec 21, 2026)
- **On-Demand OpenStreetMap Gate, Stand & Ramp Database (`WingmanGateService.php` + `AfterburnerServer v4.0.0-beta.13`):**
  - Automatically queries `AfterburnerServer`'s 30-day cached OpenStreetMap Overpass directory (`GET /gates/{icao}`) when a VA has no local gates in `afterburner_airport_gates`, providing real-world Passenger Gates, Remote Stands, Cargo, FBO/Private, GA Ramps, and Helipads with exact coordinates (`© OpenStreetMap contributors`).
- **Compact High-Contrast Pairing QR & Blurry-Camera Support (`RouteRequestController.php`, `frontend/index.blade.php`, `Android v2.0.0-beta.13`):**
  - Shortened the QR pairing payload to `ab://1|<va_url>|<api_key>` (~65% smaller → ~2.5× larger dots for low-res/blurry cameras) rendered in flat deep-navy (`#0f172a`) on pure white with a 4-module quiet zone inside a branded outer frame, while preserving full JSON for **Copy Pairing JSON**.
  - Android Companion scanner now locks ML Kit to `QR / Aztec / Data Matrix` at `1280×720` with **Flashlight/Torch** and **`1× / 2×` Zoom** buttons.
- **Web & Android Accessibility Pack (WCAG 2.2 AA) + Beta 12 Hotfixes:**
  - Added ARIA `tablist`/`tab`/`aria-selected` + Left/Right arrow-key navigation, `role="dialog"` + `Escape`-to-close modals, `aria-live="polite"` status regions, `@media (prefers-reduced-motion: reduce)`, `:focus-visible` rings, and saved **Solid Cards** + **Large Text (115%)** pilot toggles.
  - Fixed remaining low-contrast `Snow / Storm` and `btn-outline-secondary` buttons on frosted themes, and persisted Billing Location selections in `localStorage` for 1-Click Renewal compatibility.

---

# Afterburner: The Wingman Update — v5.0.0-beta.12 (Beta 12)

### What's New in v5.0.0-beta.12 (Released Dec 21, 2026)
- **California SB 122 Dynamic SaaS Sales/Use Tax Integration (Square & PayPal APIs):**
  - Added a **Billing Location (Tax Compliance)** bar in **Admin → License & Storefront** that forwards billing country/state (and conditional CA street/city/ZIP) to `AfterburnerServer`.
  - Wired `AfterburnerServer v4.0.0-beta.12` (`Support/TaxService.php`) to query the official free **CDTFA Tax Rate REST API** (`services.maps.cdtfa.ca.gov/api/taxrate/GetRateByAddress`, 24h Redis cached) and dynamically pass exact California tax to **Square** (`order.taxes`) and **PayPal Orders v2** (`amount.breakdown.tax_total` + `DIGITAL_GOODS` items), auto-activating on **January 1, 2027 (PT)** while keeping non-CA and international buyers at `$0.00` tax.

---

# Afterburner: The Wingman Update — v5.0.0-beta.11 (Beta 11)

### What's Fixed in v5.0.0-beta.11 (Released Dec 20, 2026)
- **Fixed Scenery Lookup "No scenery data found." Bug (`SceneryService.php` & `SceneryIndexService.php`):** Added missing `use Illuminate\Support\Facades\Cache;` import required by host cooldown backoff during parallel catalog probing, and added explicit HTTP error reporting in the Scenery modal queue so server errors never silently display as empty results.
- **High-Contrast `Check Route Scenery` Buttons:** Upgraded the mobile, desktop, and Wingman Lobby Scenery buttons from pale `btn-outline-info` to solid high-contrast teal (`#0e7490`) with crisp white text for frosted/translucent themes.
- **Flightsim.to Clean Manual Links:** Excluded `flightsim.to` from automatic `utm_source` / referral tagging per Flightsim.to's response (no API or affiliate program; manual airport page linking only).
- **Legacy DRM Client ZIP Included:** Bundled both `Afterburner-phpvms-module-v5.0.0-beta.11-DRM-Client.zip` and `AfterburnerDispatch-phpvms7-module-v5.0.0-beta.11-php83-DRM-Client.zip` for seamless 1-Click Updater upgrades from older releases.

---

# Afterburner: The Wingman Update — v5.0.0-beta.10 (Beta 10)

### What's New in v5.0.0-beta.10 (Released Dec 20, 2026)
- **Multiplayer Notification Bubble (`1`, `2`, `3`…) on Web & Android Companion:**
  - Automatically displays a live red notification badge on the **Multiplayer & Wingman** tab (and Android TopAppBar **MP** button) whenever new/unchecked VA, Partner VA, or Alliance multiplayer sessions are open, clearing to a subtle neutral count once viewed.
- **Partner VA Alliance System (`Partner VAs Only` Scope):**
  - Added mutual Partner VA invite codes (`PARTNER-XXX-XXXXX`) in **Admin → Dispatch Settings** (`AfterburnerServer` `afterburner_va_partners` table) so trusted VAs can link and unlink at any time.
  - Added **`Partner VAs Only`** scope alongside `This VA Only` and `Cross-VA Alliance` across Web, Server, and Android Companion so Partner VA lobbies are shared exclusively among linked VAs.
- **Android Companion (`v2.0.0-beta.10`) `SceneryLookupTab` Parity:**
  - Wired **`✓ Owned` / `+ Owned`** airport toggle chips and outbound storefront click tracking (`trackSceneryClick()`) directly into `SceneryLookupTab`.

---

# Afterburner: The Wingman Update — v5.0.0-beta.9 (Beta 9)

### What's New in v5.0.0-beta.9 (Released Dec 20, 2026)
- **Storefront Attribution & Outbound Click Telemetry:**
  - Automatically appends `utm_source=afterburner&utm_medium=referral` to all outbound storefront links (alongside hot-swappable Server Affiliate Vault tags) so every storefront sees Afterburner directly in their analytics.
  - Added zero-PII per-storefront outbound click tracking (`POST /scenery/click` → `AfterburnerServer`) with a live per-storefront breakdown in `AfterburnerServer` Admin (`30d/90d/180d/1y`).
  - Unified all verifier User-Agents to `AfterburnerSceneryVerifier/5.0` with automatic per-host `429/403/503` cooldown backoff.
- **Parallel Public Catalog Probing (`Http::pool()`) + Live Price & Sale Badges:**
  - Concurrently probes public Shopify suggest catalogs (iniBuilds, Contrail, SamScene) merged with ToS-safe direct storefront search links, surfacing **`ON SALE -X%`**, strikethrough regular prices, and **`FREEWARE`** badges.
- **Pilot Scenery Workflow Upgrades (Web + Android Companion):**
  - **Owned Scenery Checklist (`afterburner_pilot_owned_scenery`):** 1-click **`✓ Owned` / `+ Mark Owned`** toggle per airport.
  - **1-Click Full-Trip Scenery Check:** Launch DEP + ARR scenery lookup directly from any active Wingman Lobby.
  - **Pilot Report Dead Link / Submit Missing Scenery:** Quick `⚑ Report / Submit` button wired directly into `reportOverrideToServer()`.

---

# Afterburner: The Wingman Update — v5.0.0-beta.8 (Beta 8)

### What's New in v5.0.0-beta.8 (Released Dec 19, 2026)
- **Personal / Private Owner (`PVT`) Operator Support (Web, Server & Android Companion):**
  - Added **Personal / Private Owner (`PVT`)** to the top of the Real Airline / Operator picker (and `MasterAirlines.php`) so GA, Cherokee Arrow, Cessna, Cirrus, private jet, and owner-flown helicopter pilots don't have to pick a commercial charter company.
  - Wingman automatically bypasses *"Airline Not At Airport"* warnings for `PVT` flights and defaults unspecified parking zones to the **GA / Light Ramp** (or **Private Jet / FBO** / **Helipad** based on aircraft).
- **Android Companion (`v2.0.0-beta.8`) — Pixel 10 Pro XL & Portrait Phone Layout Overhaul:**
  - Replaced the cramped split-screen New Route Request box on portrait phones with a clean **`+ New Route`** button that opens a full-height modal dialog, giving `My Requests` / `Community Queue` 100% of the screen.
  - Removed `29307 apts` from the Top App Bar for cleaner header breathing room (still shown in Settings).
  - Converted flight leg actions (`Fly/Bid`, `PaxStudio`, `SimBrief`, `WX`, `Navigraph`) into a horizontally scrollable row of crisp outlined chips so nothing crowds or clips.
  - Added a 1-tap **`Personal (PVT)`** chip inside the New Route Request operator picker (and preserved all `beta.7-fix1` Kotlin compile fixes).

---

# Afterburner: The Wingman Update — v5.0.0-beta.7 (Beta 7)

### What's New in v5.0.0-beta.7 (Released Dec 19, 2026)
- **Updated Signed Feature Drop Timetable (`DropSchedule.php` → `2026.12.19-v5.0.0-wingman`):**
  - Re-encrypted and Ed25519-signed the baked-in Feature Drop Timetable across both **Afterburner** and **AfterburnerServer** (`43` total tracked features).
  - Added all 10 **Wingman Update** features to the live timetable: **Companion App & REST API v1**, **Weather Scout**, **SayIntentions.AI & RavenEFB (Free-Tier Included)**, **Wingman VA Group Flights & Smart Airline Gates**, **Multi-Network ATC Stand Guard & Ready-to-Fly Auto-Update**, **Pilot Quarterly/Annual Recaps**, **Cross-VA Pilot Passport & Alliance Lobbies**, **Crew Pairing & Charter Builder**, **Per-VA Free Wingman Transfers & Auto Type Requests**, and **SkyAdventures & PaxStudio Minimal Crew Hub**.

---

# Afterburner: The Wingman Update — v5.0.0-beta.6 (Beta 6)

### What's New in v5.0.0-beta.6 (Released Dec 19, 2026)
- **Split Multi-Select ATC Network(s) + Optional Sim Multiplayer Server:** Separated ATC networks (**VATSIM**, **IVAO**, **SayIntentions.AI**, **POSCON**, **PilotEdge**, **BeyondATC**) into multi-select pills with clean labels so pilots can combine setups (e.g. `SayIntentions.AI + MSFS West USA`) alongside a dedicated **Sim Multiplayer Server** dropdown (`None`, `MSFS West/East USA`, `MSFS North/West Europe`, `MSFS SE Asia`, `JoinFS / X-Plane`).
- **Linked "Offline Only" Toggle:** Moved **Offline Only (No Online ATC)** right into the ATC Network header; checking it automatically unchecks and disables all online ATC networks and the Sim Multiplayer dropdown, and added crisp high-contrast checkbox borders for frosted/translucent themes.
- **Fixed Gate & Rating Result Banner Container (`#rr_wm_slot_banner`):** Ensures `Check Gate & Rating`, `Free Transfer`, and `Ready to Fly` always display their live banners directly inside the Create Lobby card.

---

# Afterburner: The Wingman Update — v5.0.0-beta.5 (Beta 5)

### What's New in v5.0.0-beta.5 (Released Dec 19, 2026)
- **Clean Scrollbar-Free Tab Strips (Admin & Pilot UI):** Replaced native browser scrollbars with sleek **`‹` / `›` chevron scroll buttons**, auto-hiding at start/end boundaries, mouse-wheel horizontal scrolling, touch-swiping, and zero stray vertical scrollbars.
- **High-Contrast Wingman Multiplayer Toolbar:** Upgraded `Create Lobby`, `Check Gate & Rating`, `Free Transfer`, `+ Plane`, and `Join Code` to crisp, high-contrast solid buttons with `flex-wrap` so every control is unmistakable on light, dark, and frosted/translucent phpVMS themes.
- **Updated What's New Banner:** Refreshed the pilot banner to **Dec 19, 2026 — The Wingman Update (v5.0.0-beta.5)**.
- **Shortened Release Filenames + Backwards-Compatible Updater:** Dropped `Dispatch`, `php83`, and `7` from release filenames (`Afterburner-phpvms-module-v5.0.0-beta.5-DRM-Client.zip`) while keeping internal module folders (`AfterburnerDispatch/`) unchanged and updating `UpdateManager.php` / `MiniInstallerService.php` regexes to accept both new and legacy filenames.
- **Updated GitHub Documentation & User Guides:** Refreshed `README.md`, `ADMIN-GUIDE.md`, `PILOT-GUIDE.md`, and `API-GUIDE.md` for The Wingman Update.

---

# Afterburner Dispatch: The Wingman Update — v5.0.0-beta.4 (Beta 4)

### What's New in v5.0.0-beta.4 (Released Dec 19, 2026)
- **Airline Terminal Matching & Airport Parking Sections (`Support/WingmanGateService.php`):**
  - Added **phpVMS Airline Dropdown** + **Custom / Standard ICAO Checkbox & List** so pilots can pick their airline for accurate terminal/gate matching.
  - Added **Airport Section / Parking Zone Selector** with automatic aircraft-type detection + pilot override: **Passenger Gate**, **Remote Stand**, **Cargo Area**, **Private Jet / FBO**, **Helipad**, and **GA Ramp**.
  - Added **Airline-Not-At-Airport Warning Popup** with a VA Admin checkbox (`wingman_warn_airline_not_at_airport`) so **Fictional VAs** can disable the warning in the backend.
- **Pre-Flight Auto-Update on "Ready to Fly" (Web + Companion App):** Tapping **Ready to Fly** on an online-network lobby automatically re-checks live online ground traffic and active METAR runway right before pushback and reassigns the pilot's stand if occupied.
- **Expanded Online ATC Network Compatibility:** Added **POSCON**, **PilotEdge**, and **BeyondATC** alongside **VATSIM**, **IVAO**, **SayIntentions.AI**, and **MSFS Multiplayer**, respecting all published API rate limits (>=20s cache; IVAO 15s minimum) and zero unauthorized scraping.
- **Updated Legal Terms & Agreement (`TERMS.md`, `PRIVACY.md`):** Added explicit **Facilitation Only — No Hosting** legal disclaimer clarifying Afterburner does not host multiplayer, voice, or ATC servers and that live ATC instructions always supersede Afterburner suggestions.

---

# Afterburner Dispatch: The Wingman Update — v5.0.0-beta.3 (Beta 3)

### What's New in v5.0.0-beta.3 (Released Dec 19, 2026)
- **Official Release Name — Afterburner Dispatch: The Wingman Update (Wingman):** Rebranded across Web UI, Admin Panel, REST API, and Legal docs.
- **Smart Airport Gates, Stands & Ramps + Seniority + Weather Runway (`Support/WingmanGateService.php`):**
  - Airline-aware Passenger Gates, Remote Stands, and Cargo/GA Ramps (`afterburner_airport_gates`) with weather-selected active departure runway from cached NOAA METAR wind.
  - **Multi-Network ATC-Safe Occupancy Check:** Dropdown for online networks (**VATSIM**, **IVAO**, **SayIntentions.AI**, **MSFS**, **PilotEdge**) + **Offline Only** checkbox. Whenever any online network is active, checks **VATSIM v3**, **IVAO Whazzup v2**, and **SayIntentions.AI Active Flights** before assigning stands so ATC/online traffic is never disrupted.
  - **Pilot-Hours Seniority:** Higher-hour pilots automatically receive the closest open stand to the main taxiway leading to the active runway.
  - **Taxi Time ON/OFF Toggle:** Configurable default in VA Admin + per-lobby toggle.
- **Multiplayer Rating Check, Warning & Auto-Type Request:** Warns unrated pilots in Multiplayer and optionally auto-submits a Type Rating Request to VA staff when enabled in VA Admin.
- **Per-VA Free Transfer for Group / Shared Flights:** Admin checkboxes for Master Enable, **Without Plane**, and **With Plane** (strictly honoring SkyAdventures maintenance/ferry aircraft locks).
- **Discord Wingman Callout Webhooks & Ready-Check Toggle (`Preflight` ↔ `Ready for Pushback`).**
- **Tidy Horizontally Scrollable Tab Bars:** Both Admin and Pilot navigation tabs now stay on one clean scrollable row with active-tab auto-centering.

---

# Afterburner Formation — Dispatch Suite v5.0.0-beta.2 (Grand Beta 2)

### What's New in v5.0.0-beta.2 (Released Dec 19, 2026)
- **Official Codename — Afterburner Formation:** Stamped across Web UI, API, and Release Manifests.
- **SkyAdventures & PaxStudio Minimal Crew Hub (100% Read-Only ToS-Compliant):**
  - Expanded `SkyAdventuresBridge.php` (Tours, Series, Events/Fly-Ins/Fly-Outs) and added `PaxStudioBridge.php` (same developer, `MANFahrer-GF`).
  - Displays minimal header metadata only with mandatory **Sign Up in SkyAdventures ↗** and **Open in PaxStudio ↗** handoff links, Afterburner-owned `Want to Join / Looking for Crew` tables (`afterburner_sa_interest`, `afterburner_pax_interest`), and 1-click Group Flight / Shared Cockpit lobby prefill (including `OPEN` DEP/ARR support for Fly-In / Fly-Out events).
- **VA-Local Pilot Quarterly (Q1–Q4) & Annual Recap (`/api/afterburner/v1/pilot/recap`):** Zero PII leaves the VA; pilots can view their routes dispatched, Formation lobbies joined, and favorite airport by quarter and year.
- **Security & ToS Hardening:** Enforced Captain/Host authorization on `linkCopilotPirep`, `https://`-only voice link sanitization, rate limits (`throttle`) on lobby/interest routes, lobby close/report moderation controls, and updated `TERMS.md` / `PRIVACY.md` for mandatory Shared Web Telemetry (`30d/90d/180d/1y`).

---

# Afterburner Dispatch Suite v5.0.0-beta.1 — Grand Beta 1: Multiplayer Wingman Lobbies, Shared Cockpit & Cross-VA Alliance Bridge

### What's New in v5.0.0-beta.1 (Released Dec 18, 2026)
- **Group Flight Lobbies ("Wingman Dispatch") (`Support/MultiplayerLobbyService.php`, Web Tab & REST API `/api/afterburner/v1/multiplayer/lobbies`):**
  - 1-click lobby creation with 6-character join codes (`AB-XXXX`), automatic non-overlapping gate assignment (`G1`, `G2`, `G3`...) to prevent MSFS 2024 ramp overlaps, and a live ACARS status strip (`Preflight`, `Boarding`, `Taxi`, `Airborne`, `Landed`).
- **Shared Cockpit Matchmaker (`PF` / `PM`) & Co-Pilot PIREP Linking:**
  - Captains post Shared Cockpit sessions with sync utility tags (`FS Copilot`, `YourControls`, `SmartCopilot`, `Native`), First Officers claim the `PM` seat, and Captains can link their ACARS PIREP ID to the crew (`POST /multiplayer/lobbies/{code}/link-pirep`) for 1-click staff credit.
- **Cross-VA Alliance Bridge:**
  - Connects seamlessly to `AfterburnerServer v4.0.0-beta.1` so pilots from different Afterburner VAs can fly together in the same Alliance lobby while filing PIREPs back to their own VA.

---

# Afterburner Dispatch Suite v4.20.1 — Option A VA-Relayed Companion Telemetry

### What's New in v4.20.1 (Released Dec 18, 2026)
- **VA-Relayed Companion Telemetry (`POST /api/afterburner/v1/telemetry/heartbeat`, `Support/InstallTelemetry.php`):**
  - Accepts opt-in, zero-PII diagnostic heartbeats from `AfterburnerCompanion v1.3.2+` (app version, Android API level, ABI, theme mode, and feature adoption flags).
  - Re-hashes the app's random install UUID on the VA side (`sha256`), throttles to at most 1 relay per 24 hours per device, and fails open so it never impacts VA performance or WAF limits.

---

# Afterburner Dispatch Suite v4.20.0 — Milestone B: Multi-Leg Crew Pairing, Dynamic Charter Briefs & Dec 2026 Scenery Pins

### What's New in v4.20.0 (Released Dec 18, 2026)
- **Multi-Leg Crew Pairing Builder (`Support/CrewPairingService.php`, Web Tab & REST API `POST /dispatch/crew-pairing`):**
  - Chains 2 to 5 consecutive legs starting from the pilot's current airport (`curr_airport_id`) inside a chosen block-time budget, optionally returning to base, enriched with live cached arrival METAR flight categories and 1-click batch submission as Route Requests.
- **Dynamic Charter & Specialty Mission Briefs (`POST /dispatch/charter-brief`):**
  - Generates realistic Cargo AOG, Air Ambulance / Medevac, Helicopter, and VIP Charter dispatch briefs (payload, priority, and FBO handling notes) with 1-click attach to Route Request remarks.
- **Wind & Weather Guardrail (`GET /api/afterburner/v1/routes/estimate`):**
  - Attaches live cached DEP/ARR METAR categories and surface wind/IFR warnings alongside Great-Circle distance, block time, and aircraft range.
- **Dec 2026 Curated Scenery Pins (`Support/SceneryService.php`):**
  - Added curated featured MSFS 2024 pins for **Gaya Simulations Monterey Regional (`KMRY`)**, **iniBuilds London Heathrow (`EGLL`) V2**, and **iniBuilds Los Angeles Intl (`KLAX`) V2**.

---

# Afterburner Dispatch Suite v4.19.3 — Low-RAM Streaming METARs, Mobile Quick-Generate & PHP 8.3.38 Recommendation

### What's New in v4.19.3 (Released Dec 18, 2026)
- **Streaming Low-RAM Bulk METAR Parser (`Support/WeatherService.php`):** Switched `loadBulkMetarIndex()` from in-memory `gzdecode()` + `explode()` to streaming `gzopen()`/`gzgets()` filtered directly to your VA's airports, cutting peak PHP-FPM memory from ~40–60 MB down to ~2–3 MB on 2 GB VPS servers.
- **1-Click Quick-Generate API (`POST /api/afterburner/v1/admin/requests/{id}/quick-generate`):** Lets staff generate outbound (and optional return) phpVMS flights directly from `AfterburnerCompanion v1.3.1`.
- **PHP 8.3.38 Security Recommendation (`admin/index.blade.php` & Mini Installer):** Recommends upgrading to **PHP 8.3.38** (Dec 17, 2026 critical security release fixing 15 CVEs) while keeping `8.3.37` as the enforced minimum so existing servers can install smoothly before upgrading PHP.

---

# Afterburner Dispatch Suite v4.19.2 — Companion Admin Grants, Operator Autocomplete & Staff Dispatch APIs

### What's New in v4.19.2 (Released Dec 15, 2026)
- **Companion App Admin Grants (`ClientSettings`, `AdminController`, `admin/index.blade.php`, `ApiController`):** Added `companion_admin_pilots` (comma-separated Pilot IDs, idents, user IDs, or emails) in Admin Dispatch Settings so VA admins can grant Staff Dispatch Queue access in `AfterburnerCompanion` directly from AfterburnerDispatch (in addition to phpVMS `admin` role users).
- **Real Airline / Operator Autocomplete Bundle (`GET /api/afterburner/v1/operators/bundle`):** Serves `RealWorldAirlines::all()` with specialty tags (`cargo`, `helicopter`, `air_ambulance`) and `ETag` (`304 Not Modified`) caching.
- **Full Staff Dispatch Console APIs & FR24/FA Links (`ApiController.php`):** Enriched `GET /admin/queue` with `status_label`, `realworld_airline`, `fr24_routes_url`, `fa_route_url`, `fa_airport_url`, and parsed `fa_links` from pilot notes; added `DELETE /admin/requests/{id}`, Type-Rating request approvals (`/admin/typerating-requests`), Scenery Submission approvals (`/admin/scenery-submissions`), and `/pilot/prefs` sync.

---

# Afterburner Dispatch Suite v4.19.0 — Milestone A: Server-Side Weather Engine & Weather Scout

### What's New in v4.19.0 (Released Dec 14, 2026)
- **Server-Side Weather Engine (`Support/WeatherService.php`):**
  - Routes all AviationWeather.gov METAR lookups through phpVMS with a custom `User-Agent`, 15-minute per-ICAO cache, HTTP `204` handling, and automatic `429`/5xx backoff (zero browser CORS or IP-ban issues).
  - Downloads AviationWeather.gov's official bulk `metars.cache.csv.gz` once every 20 minutes (1 single HTTP request) to scan VA airports for **Crosswind Challenges (>=18 kt)**, **IMC / Low Visibility**, **Snow / Storm**, and **Smooth VFR**.
- **REST API v1 Weather Endpoints (`Http/Routes/api.php`, `ApiController.php`):**
  - `GET /api/afterburner/v1/weather/metar?ids=KCLT,KPWK` — decoded METARs + plain-English summaries for up to 12 stations.
  - `GET /api/afterburner/v1/weather/scout?category=all|crosswind|imc|snow_icing|vfr&limit=25` — live VA airport Weather Scout feed.
  - Added `weather_scout_active: true` to `GET /api/afterburner/v1/me`.
- **Web Pilot Weather Scout Tab (`frontend/index.blade.php`, `RouteRequestController.php`, `web.php`):**
  - Added a **Weather Scout** tab on `/afterburner` with category filters, flight category badges (`VFR`/`MVFR`/`IFR`/`LIFR`), raw/decoded METAR cards, and 1-click **Request Route Here** pre-fill.

---

# Afterburner Dispatch Suite v4.18.21 — Pilot Live Flight Detection API for Mobile Navigraph Handoff

### What's New in v4.18.21 (Released Dec 14, 2026)
- **Lightweight Live Flight Endpoint (`GET /api/afterburner/v1/pilot/live-flight`):** Detects active `PirepState::IN_PROGRESS` ACARS flights for the authenticated pilot (within the last 3 hours) and returns flight ident, departure/arrival ICAO, status label, and distance progress (`distance_nm` / `planned_distance_nm`).
- **Included in `/me` Payload:** Returns `live_flight` alongside pilot profile & entitlements so mobile clients detect an active flight immediately on app launch.

---

# Afterburner Dispatch Suite v4.18.20 — REST API v1 Multi-Leg Hydration & Mobile Parity

### What's New in v4.18.20 (Released Dec 14, 2026)
- **Hydrated Multi-Dest & Round-Trip Flight Legs (`Http/Controllers/Api/ApiController.php`):**
  - Batch-loads all generated `Flight` models in `GET /api/afterburner/v1/requests` (single query, zero N+1) and includes `generated_flights_detail` (`id`, `ident`, `dpt_airport_id`, `arr_airport_id`, `bid_url`, `paxstudio_url`, `simbrief_url`) plus `unique_airports` so mobile clients display every generated leg instead of only the last leg.
- **Optional ANY-Destination Requests & PaxStudio Flag (`ApiController.php`):**
  - Updated `POST /api/afterburner/v1/requests` to accept blank/null `arr_airport_id` (matching the web form's optional Ending Airport / Multi-Destination workflow) and added `paxstudio_active` to `GET /api/afterburner/v1/me` for strict mobile feature gating.

---

# Afterburner Dispatch Suite v4.18.19 — Hotfix: Standalone Encrypted `ClientSettings.abx` Constant Sync

### What's Fixed in v4.18.19 (Released Dec 14, 2026)
- **Standalone Encrypted `Support/Vault/ClientSettings.abx` Sync:** Re-encrypted and Ed25519-signed `Vault/ClientSettings.abx` (`ABX2` XChaCha20-Poly1305 + Ed25519) inside the Standalone `ABPKG3-ZSTD` release package to include `public const bool SAYINTENTIONS_UNDER_CONSTRUCTION = true;`, eliminating the `Undefined constant ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION` error on Standalone installs.

---

# Afterburner Dispatch Suite v4.18.18 — Hotfix: OPcache-Safe SayIntentions Constant Guard & Per-File OPcache Invalidation

### What's Fixed in v4.18.18 (Released Dec 14, 2026)
- **Guarded `ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION` Lookup (`Support/SayIntentionsService.php`):** Added a `defined()` fallback (failing closed to `true`) so upgrading from `<=v4.18.15` while PHP-FPM still holds stale `ClientSettings.php` bytecode in OPcache cannot throw an `Undefined constant` fatal error.
- **Preloaded `SayIntentionsService` & Added Per-File `opcache_invalidate()` (`Providers/AppServiceProvider.php`, `Support/UpdateManager.php`):** Registered `SayIntentionsService` in `AppServiceProvider`'s deterministic preload list and added `UpdateManager::invalidateModuleOpcache()` to invalidate every extracted `.php` file individually alongside `opcache_reset()`.

---

# Afterburner Dispatch Suite v4.18.17 — Realigned Feature Drop Schedule

### What's New in v4.18.17 (Released Dec 13, 2026)
- **Feature Drop Schedule Realignment (`Support/DropSchedule.php`):**
  - Updated and re-signed `DropSchedule` (`2026.12.13-v4.18.17`) with realigned UTC unlock dates across Basic, Executive, and Flagship tiers.

---

# Afterburner Dispatch Suite v4.18.16 — SayIntentions.AI (SAPI) & RavenEFB Scaffold (Under Construction — Waiting Approval)

### What's New in v4.18.16 (Released Dec 13, 2026)
- **SayIntentions.AI (SAPI) & RavenEFB Scaffold (`Support/SayIntentionsService.php`, `Support/ClientSettings.php`):**
  - Added `ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION = true` hard lock so zero outbound SAPI calls can run until SayIntentions.AI approves your Distribution Key.
  - Enforced ToS-compliant architecture: **Free Tier included**, per-pilot personal `api_key` required, zero cross-pilot caching, and `X-Developer-Key` read strictly from private server `.env` (`SAYINTENTIONS_DEVELOPER_KEY`, never committed to GitHub).
- **REST API v1 & UI Integration (`ApiController.php`, `api.php`, `frontend/index.blade.php`, `admin/index.blade.php`):**
  - Added `integrations.sayintentions` status metadata to `GET /api/afterburner/v1/me` and a dedicated `GET /api/afterburner/v1/integrations/sayintentions/status` endpoint for the Android Companion app.
  - Added a **SayIntentions / RavenEFB 🚧** pilot tab and admin status card displaying the **Under Construction — Waiting Approval** state along with a working outbound **Open RavenEFB** (`https://raven.sayintentions.ai/`) button.

---

# Afterburner Dispatch Suite v4.18.15 — Pair Mobile App QR Code Modal (Client-Side Zero-Leak QR)

### What's New in v4.18.15 (Released Dec 12, 2026)
- **Pair Mobile App QR Code Modal (`Resources/views/frontend/index.blade.php`, `Http/Routes/web.php`, `RouteRequestController.php`):**
  - Added a **Pair Mobile App** button to the pilot `/afterburner` navigation bar.
  - Fetches the pairing JSON (`va_name`, `va_url`, `api_base`, `api_key`, `pilot_id`) on-demand via authenticated `POST /afterburner/mobile-pair-payload` so the pilot's `X-API-Key` is never embedded in initial page HTML.
  - Renders the QR code **100% locally in the browser** via `qrcode-generator@2.0.4` SVG (no third-party QR image servers ever see the API key), with a **Copy Pairing JSON** fallback, masked key reveal toggle, and automatic DOM wipe on modal close.

---

# Afterburner Dispatch Suite v4.18.14 — Afterburner REST API v1 (Mobile & Companion App Foundation)

### What's New in v4.18.14 (Released Dec 11, 2026)
- **Afterburner REST API v1 (`Http/Routes/api.php`, `Http/Controllers/Api/ApiController.php`, `Providers/RouteServiceProvider.php`):** Added 15 mobile-ready JSON endpoints under `/api/afterburner/v1/*` authenticated via phpVMS v7's native `api.auth` (`X-API-Key`) middleware:
  - Public VA discovery handshake (`GET /status`)
  - Pilot profile, active DRM entitlements & scenery preferences (`GET /me`)
  - Compact airport bundle with `ETag` / `304 Not Modified` caching for Android SQLite/Room (`GET /airports/bundle`)
  - Pilot route requests & community queue (`GET /requests`, `POST /requests`, `DELETE /requests/{id}`, `POST /requests/{id}/upvote`)
  - Great-Circle distance/block-time estimator + range guardrail (`GET /routes/estimate`) & duplicate route check (`GET /routes/check-duplicate`)
  - Zero-scrape `v7` scenery lookup + VA pins (`POST /scenery/lookup`) & live VATSIM/IVAO ATC overlay (`GET /atc/overlay`)
  - Guided Pilot/Aircraft Travel (`POST /travel/options`, `POST /travel/execute`)
  - Admin-only Staff Quick-Dispatch queue & status updates (`GET /admin/queue`, `POST /admin/requests/{id}/status`)
- **Developer Documentation (`API-GUIDE.md`):** Added complete REST API v1 reference, `curl` examples, and Multi-VA Android QR pairing JSON schema.

---

# Afterburner Dispatch Suite v4.18.13 — Zero-Scraping Scenery Lookup, 5 KDFW Fixes & WIP (Functional) Banners

### What's New in v4.18.13 (Released Dec 11, 2026)
- **Option 1 — Zero-Scraping Architecture (`SceneryService.php`, `CACHE_SCHEMA_VERSION = 7`):** Eliminated all 17 commercial storefront/HTML scraping HTTP requests per airport lookup. Only the official public **X-Plane Scenery Gateway API** (`1` call per uncached airport, cached 30 days) is queried server-side; all major payware/freeware storefronts (`Flightsim.to`, `iniBuilds`, `Contrail`, `OrbxDirect`, `simMarket`, `Aerosoft`, `Just Flight`, `X-Plane.org`, `Flight1`, `SimShack`, `Fly Away Simulation`, `SamScene3D`) and **GSX Pro profiles** (`Flightsim.to` & `iniBuilds`) open as fast, ToS-safe direct outbound search links (with `AfterburnerServer` affiliate tags applied dynamically).
- **Fixed 5 Scenery Classification & Display Bugs:**
  1. Fixed `MSFS-2024` / `MSFS-2020` hyphen matching in `detectSimTargetsFromText()`.
  2. Added clean `DIRECT STORE SEARCH` badges for outbound links (removing misleading `COMPATIBLE` / `Rating: N/A` / `Community2024` boilerplate).
  3. Resolved real airport names from phpVMS's local `airports` table instead of displaying `ICAO — ICAO`.
  4. Separated `Night Lighting` out of `Bridges & Harbors` into its own Extra Scenery category.
  5. Improved Extra Scenery deduplication by normalized title stem.
- **Work in Progress (Functional) Status Banners:** Added clear **🚧 Work in Progress (Functional)** badges and notices in both the **Frontend Pilot Scenery Lookup** tab and **Admin Scenery Pins** section while keeping all scenery lookup, pinning, submission, and cache controls 100% functional.

---

# Afterburner Dispatch Suite v4.18.12 — Hotfix: `DropSchedule::getTimetable()` TypeError in Admin View

### What's Fixed in v4.18.12 (Released Dec 10, 2026)
- **Fixed `TypeError` on `/admin/afterburner` (`Resources/views/admin/index.blade.php`):** Corrected the `DropSchedule::getTimetable()` call inside the VA On-Demand Feature Toggles preview card to pass `(string $tier, null, array $overrideMeta)` instead of boolean arguments.

---

# Afterburner Dispatch Suite v4.18.11 — VA On-Demand Feature Toggles Scaffolding (Under Construction)

### What's New in v4.18.11 (Released Dec 10, 2026)
- **VA On-Demand Feature Toggles (`🚧 Under Construction`):** Added backend scaffolding (`ClientSettings::VA_FEATURE_TOGGLES_UNDER_CONSTRUCTION`, `applyVaFeatureToggles`, and `POST /settings/va-feature-toggles`) plus a preview panel in **Admin → Dispatch Settings & Discord** displaying every feature your VA has access to. Switches are safely locked in **Under Construction** mode for this build until finalized and unlocked.

---

# Afterburner Dispatch Suite v4.18.10 — ToS-Safe Flightsim.to Direct Outbound Search Links

### What's New in v4.18.10 (Released Dec 10, 2026)
- **Zero Server-Side Scraping of `flightsim.to` (`SceneryService.php`):** Removed all automated server-side HTTP probes against `flightsim.to` (airport scenery, city extra scenery, and GSX profiles) and replaced them with direct, ToS-compliant outbound search links that open `flightsim.to` in the pilot's browser.

---

# Afterburner Dispatch Suite v4.18.9 — 30-Day Airport Scenery Cache TTL

### What's New in v4.18.9 (Released Dec 10, 2026)
- **30-Day Airport Scenery Cache Stale Window (`SceneryService.php`):** Increased the airport scenery cache TTL and nightly stale-refresh threshold from **14 days** to **30 days**, cutting outbound lookup volume by more than half.

---

# Afterburner Dispatch Suite v4.18.8 — Mini Installer Companion Checks, Bridge Requirements & In-Module GitHub Docs

### What's New in v4.18.8 (Released Dec 9, 2026)
- **Upgraded Mini Installer (`AfterburnerDispatch-v4.18.8-Mini-Installer-DRM.zip`):**
  - Added live **Companion Modules Pre-Flight Check** distinguishing **Required** (`DisposableBasic` — must be installed & enabled to continue) from **Optional** modules (`ManualPirepControl` free, `PaxStudio` paid, `SkyAdventures` paid) with direct links to where to get each free/paid module.
  - Added a **Companion Bridge Requirements** panel detailing exact prerequisites for the **PaxStudio + Guided Travel Bridge** (`v2.22.0+`, Flagship Tier, `DisposableBasic`, `ManualPirepControl` with Manual PIREPs OFF) and **SkyAdventures Bridge** (including `sa_settings.fleet_enabled` safety check).
  - Added optional `.zip.zst` download support in the Mini Installer when `ext-zstd` is detected (with permanent `.zip` fallback).
  - Added direct **GitHub Documentation & Optional Configuration Guide** links right inside the Mini Installer.
- **In-Module GitHub Documentation & Optional Setup Card (`admin/index.blade.php` & `ADMIN-GUIDE.md`):**
  - Added a quick-access GitHub documentation bar inside **Admin → Dispatch Settings & Discord** linking to `README.md`, `ADMIN-GUIDE.md`, the new **Optional Features & Companion Bridge Configuration** section, `PILOT-GUIDE.md`, and `Releases`.

---

# Afterburner Dispatch Suite v4.18.7 — Dedicated Always-Unlocked Great-Circle Map Timetable Entry & ABPKG3-ZSTD UI Labels

### What's New in v4.18.7 (Released Dec 8, 2026)
- **Re-Signed `DropSchedule.php` (`2026.12.08-v4.18.7`):** Added a dedicated always-unlocked row for **Pilot Interactive Great-Circle Map (315px)** (`gc_map_free` — Free / Basic, Executive & Flagship = `always`) at the top of the Baked-In Feature Drop Timetable, cleanly separated from **Pilot Block-Time Preview** (`gc_map_pilot`, Free Tier unlocks `Jan 6, 2027 00:00 UTC`).
- **Standalone `ABPKG3-ZSTD` UI & Pre-Flight Labels:** Updated the Standalone Encryption Readiness card and `testStandaloneZipUrl()` Pre-Flight banner to accurately report **`ABPKG3-ZSTD Verified (SHA-256 + Ed25519 + ABEND3)`** instead of `Legacy ZIP` / `ABPKG2`.

---

# Afterburner Dispatch Suite v4.18.6 — Live Zstd ABPKG3 & Optional DRM `.zip.zst` Support + Native phpVMS `CronNightly` Fix

### What's New in v4.18.6 (Released Dec 7, 2026)
- **Live Zstd-Compressed Standalone `ABPKG3` Package (`compression: "zstd"`):** Standalone updates now leverage solid Zstd level-19 compression inside the signed `ABPKG3` hybrid container (`SHA-256` + `Ed25519` + `ABEND3`) for smaller downloads and ~3–4× faster decompression on `ext-zstd` VPS hosts.
- **Optional DRM Client `.zip.zst` Support (Never Forced):** `UpdateManager.php` automatically prefers `AfterburnerDispatch-phpvms7-module-vX.Y.Z-php83-DRM-Client.zip.zst` on GitHub Releases when `ext-zstd` is installed, and seamlessly falls back to the permanent universal `.zip` asset everywhere else.
- **Native phpVMS `CronNightly` Hook Fix (`AppServiceProvider.php` & System Self-Test):** Bound `CronAutoMaintenanceListener::handleDaily` to phpVMS v7's actual `\App\Events\CronNightly` event (with `\App\Events\CronDaily` fallback) and updated System Self-Test so **Native phpVMS Cron Hooks** reports **`PASS`** cleanly.

---

# Afterburner Dispatch Suite v4.18.5 — Type Rating Requests UI Alignment, Pilot Code Badges & First Standalone ABPKG3 Release

### What's New in v4.18.5 (Released Dec 6, 2026)
- **Pilot Type Rating Requests Admin UI Overhaul (`admin/index.blade.php` & `AdminController.php`):**
  - Added each pilot's official phpVMS **Pilot Code (`ident`)** badge next to their name.
  - Fixed Bootstrap 3 / Paper Dashboard visibility for **Pending / Approved / Denied** status labels, the header pending count badge, and the auto-subfleet warning label.
  - Fixed double-escaped `&amp;` on the **Approve & Add Subfleet** button and aligned all columns (`vertical-align: middle`) with clean inline action buttons.
- **First Standalone `ABPKG3` Package Release:** Packaged Standalone `v4.18.5` in the new **`ABPKG3`** hybrid format (readable JSON header + 102-byte rear trailer with SHA-256 checksum, Ed25519 signature, and `ABEND3` completion marker) for filename-independent 1-click drop-folder installs.

---

# Afterburner Dispatch Suite v4.18.4 — PHP 8.3.37+ (8.3 Branch) Enforcement, Signed Drop-Folder Updaters & ABPKG3 Bridge

### What's New in v4.18.4 (Released Dec 6, 2026)
- **Strict PHP `8.3.37+` (8.3 Branch Only, `<8.4.0`) Enforcement:** Upgraded minimum runtime requirement across `composer.json`, `module.json`, controllers, `UpdateManager`, and System Self-Test to enforce PHP `8.3.37` security fixes while keeping on the PHP 8.3 branch.
- **DRM Client Strict Filename + Dual Integrity Verification (`UpdateManager.php`):**
  - Enforces strict DRM Client release filename (`AfterburnerDispatch-phpvms7-module-vX.Y.Z-php83-DRM-Client.zip`) for both GitHub and local fallback installs.
  - Verifies GitHub Releases API `assets[].digest` SHA-256 checksum on download plus Ed25519-signed `AB-META` rear ZIP comments before extraction.
  - Added configurable **Fallback Update Drop Folder** (`update_drop_folder`, default `storage/app/afterburner_updates`) in Admin Settings with 1-click **Fallback Folder Install** if GitHub is unreachable.
- **Standalone `ABPKG3` Hybrid Header + Rear Trailer Bridge (`UpdateManager.php`):**
  - Delivered as `ABPKG2` so live `v4.18.3` Standalone installs upgrade smoothly while gaining full `ABPKG3` support (readable JSON header + 102-byte rear trailer with SHA-256, Ed25519 signature, and `ABEND3` incomplete-upload detector).
  - Added configurable **Standalone Update Drop Folder** (`standalone_update_folder` in Admin Settings or `AB_STANDALONE_UPDATE_DIR` in `.env`) for filename-independent `.abpkg` installs.
- **Zero Hot-RAM / OPcache Preloading Overhead:** Designed for low-RAM VPS environments (~1 GB free RAM or less); no OPcache preloading added.
- **Companion Mini Installer (`AfterburnerDispatch-v4.18.4-Mini-Installer-DRM.zip`):** Lightweight bootstrapper with Pre-Flight Server & Service Check and 1-click upgrade to the full DRM Client.

---

# Afterburner Dispatch Suite v4.18.3 — Larger Free Great-Circle Map (315px), Live IVAO + VATSIM ATC Overlays, 21-Day Release Bar & Zstd-Ready Backend

### What's New in v4.18.3 (Released Dec 6, 2026)
- **Larger Great-Circle Map (315px) Unlocked for Free Tier (`frontend/index.blade.php`):** Increased map height 1.5x (`210px` → `315px`) and unlocked the interactive Great-Circle Map for all pilots including Free Tier.
- **Block-Time Preview Schedule Updated (`DropSchedule.php` — `2026.12.06-v4.18.3`):** Set Free Tier (Basic) unlock date for Block-Time Preview to **Jan 6, 2027 00:00 UTC**.
- **Live IVAO & VATSIM ATC Map Overlays (Paid Editions Only):** Added live **IVAO Whazzup v2** controller feed alongside **VATSIM** in `VatsimOverlayService` with independent VATSIM (green) and IVAO (blue) map toggles; locked out of Free Tier.
- **21-Day "What's New" Release Announcement Bar (Frontend & Backend):** Displays release date (`Dec 6, 2026`) and new features across both pilot and admin screens for 21 days (auto-expires `Dec 27, 2026`) with per-user dismiss.
- **Zstd-Ready Backend (`UpdateManager.php` & System Self-Test):** Added `ext-zstd` runtime detection (`UpdateManager::getCompressionCapabilities()` + Admin Self-Test `Zstd Backend Readiness` check) while keeping standard `.zip` / `ABPKG2` active for universal shared-hosting compatibility.

---

# Afterburner Dispatch Suite v4.18.2 — Scenery Lookup UI Parity & Options Key Fix

### What's New in v4.18.2
- **Fixed Scenery Lookup Tab `0 results` Bug (`frontend/index.blade.php`):** Resolved a frontend/backend key mismatch where the Scenery Lookup tab only checked `sObj.sceneries || sObj.items` and ignored `sObj.options` returned by `SceneryService.php`.
- **Unified Scenery Lookup UI (`rrRenderSceneryAirportsHtml`):** Replaced the simplified card loop in the Scenery Lookup tab with the full Route Request renderer (`rrRenderSceneryAirportsHtml`), displaying Default Sim / Handcrafted badges, Native / Compatible badges, Payware / Freeware pricing, Ratings, Official & third-party storefront links, install notes, **Extra Scenery (City, Area & Environment)**, and per-sim **GSX Profiles** while retaining the X-Plane Gateway banner and **Request Route From/To** quick actions.
- **Preserved Signed `DropSchedule.php` (`2026.12.04-v4.18.1`):** Left the Ed25519-signed & XChaCha20-Poly1305-encrypted drop schedule untouched to maintain full cryptographic integrity.

---

# Afterburner Dispatch Suite v4.18.1 — Admin DropSchedule Update (`1,333` Operators) & Mobile Layout Fixes

### What's New in v4.18.1
- **Updated & Re-Signed `DropSchedule.php` (`2026.12.04-v4.18.1`):** Fixed the stale `155 Operators` label in the Baked-In Feature Drop Timetable to **`1,333 Operators — Airlines, Cargo, BizJets, Helicopters & Air Ambulance`**, updated the schedule version badge from `2026.11.26-v4.1.1`, and added the new **`scenery_lookup_tab`** feature row.
- **Admin Panel Mobile Responsive Fixes (`admin/index.blade.php`):**
  - Fixed horizontal overflow and right-edge text clipping on the Feature Drop Timetable (`overflow-x: auto`, touch scrolling, and proper text wrapping in the Feature column).
  - Fixed mobile wrapping on the Admin footer and updated the Subfleet Creator search placeholder (`1,170+` → `1,333 operators`).

---

# Afterburner Dispatch Suite v4.18.0 — Dedicated Pilot Scenery Lookup Tab, 11 Storefronts (incl. Flight1) & Override Storefront Reporting

### What's New in v4.18.0
- **New Pilot "Scenery Lookup" Tab (`frontend/index.blade.php`, Tier 2/3 & Standalone):**
  - Fast 1-airport-at-a-time lookup with simulator-aware 5–8 char heliport/air-ambulance ID support (`MSFS`/`X-Plane` 3–8 chars vs `P3D` 3–5 chars).
  - Auto-loads pilot's saved Simulator Preferences & Freeware/Payware preference with live override toggles, GSX Pro Profiles switch, and X-Plane Scenery Gateway status.
  - **1-Click Route Quick Actions:** `Request Route From ICAO` and `Request Route To ICAO` buttons jump straight to the Route Request form with the airport pre-filled.
  - **Override-Only "Installed" Checklist & Community Upvotes:** Pilots can mark VA-pinned scenery overrides as **Installed** (saved per pilot) and **Upvote** recommended overrides.
  - **Submit Missing Scenery Link:** Pilots can submit missing scenery URLs to the Admin approval queue; approving pins the scenery locally AND automatically forwards the storefront host/URL to `AfterburnerServer` for central storefront discovery review.
- **5 New Live Scenery Storefronts (`SceneryService.php`, Schema v6):** Added **Flight1**, **Aerosoft**, **Just Flight**, **SimShack**, and **Fly Away Simulation** (11 total live storefronts).

---

# Afterburner Dispatch Suite v4.17.0 — 1:1 Operator Parity, Specialty Filter IN/OUT, Heliport Sim Guard & Type Rating Auto-Subfleet Creation

### What's New in v4.17.0
- **Exact 1:1 `MasterAirlines` ↔ `fleet_presets.dat` Parity (`1,333` Total Vault Operators):**
  - Added 6 active operators (`DER`, `EDG`, `FBZ`, `FTR`, `MHO`, `OMD`) to `fleet_presets.dat` and removed 9 defunct/mismatched codes (`AWG`, `CLH`, `NBT`, `LIA`, `HES`, `FDN`, `ACE`, `CLA`, `HPN`) from `MasterAirlines.php` and `RealWorldAirlines.abx`.
  - Consolidated multi-tagged operators (`DOC`/`FIH` → `[Air Ambulance Helicopter-Only]`, `WCO` → `[Cargo Helicopter-Only]`).
- **Simulator-Aware 5–8 Char Heliport & Air Ambulance Support (`SceneryService.php`, `CreateRouteRequest.php`):**
  - Automatically unlocks phpVMS 7.0.12/7.0.13 5–8 character airport/heliport IDs **only** when the pilot's selected simulator(s) support heliports & air ambulance (`MSFS 2024`, `MSFS 2020`, `X-Plane 12`, `X-Plane 11`); legacy Prepar3D installs stay strictly at `max:5`.
- **3-State Specialty Filter IN / OUT Pills (Pilot Form & Admin Subfleet Creator):**
  - Clickable **Cargo / Helicopter / Air Ambulance** pills cycle **Any → ONLY (Filter IN) → HIDE (Filter OUT)** in both the Pilot Route Request dropdown and Admin Subfleet Creator.
- **Type Rating Request Workflow Upgrades (`AdminController.php`, `RouteRequestController.php`, `DiscordNotifier.php`, `admin/index.blade.php`):**
  - Wired Discord webhook notifications for new Type Rating requests and Staff Approve/Deny decisions, plus an inline **Staff Note** input box in Admin.
  - Added automatic missing-subfleet detection: if a requested Type Rating has **no linked subfleet type in phpVMS 7**, Admin displays a clear warning (`Approving will auto-create & link it`) and approving automatically creates and links the subfleet using sequential `-1`/`-2` dash-numbering (`resolveUniqueSubfleetType()`).

---

# Afterburner Dispatch Suite v4.16.11 — Cargo-Only Operator Tagging

### What's New in v4.16.11
- **Cargo-Only Tagging (`fleet_presets.dat` & `RealWorldAirlines.abx`):** Tagged all **165** dedicated all-cargo / freighter operators with **`[Cargo-Only]`**, matching the `[Helicopter-Only]` and `[Air Ambulance-Only]` conventions across both the pilot dropdown and Admin Subfleet Creator.

---

# Afterburner Dispatch Suite v4.16.10 — Verified 100% FAA JO 7360.1K Parity & Air Ambulance-Only Tagging

### What's New in v4.16.10
- **100% Strict `FAA JO 7360.1K` Verification:** Audited all 1,327 operators and `RouteEstimatorService::DEFAULT_RANGES_NM` against all 2,707 official designators in `FAA JO 7360.1K` — **0** non-7360.1K aircraft types remain.
- **Air Ambulance-Only Tagging (`fleet_presets.dat` & `RealWorldAirlines.abx`):** Tagged all **20** dedicated Air Ambulance / HEMS operators (`AGM`, `BNO`, `CMD`, `DFL`, `DOC`, `EAT`, `EMD`, `FDS`, `FIH`, `GDY`, `HTT`, `LIF`, `LPR`, `LRQ`, `MDC`, `MEJ`, `MTS`, `PUL`, `RGA`, `SWE`) with **`[Air Ambulance-Only]`**, matching the `[Helicopter-Only]` convention.

---

# Afterburner Dispatch Suite v4.16.9 — Letters U–Z Sweep Complete (Full A–Z FAA JO 7340.2R & JO 7360.1K Parity)

### What's New in v4.16.9
- **Letters `U`–`Z` Fleet Vault Expansion (`1327` Total Verified Operators — Full A–Z Complete!):**
  - Parsed all 575 Letter `U`–`Z` ICAO designators from `FAA JO 7340.2R` and added **35** verified active commercial, cargo, regional, charter, and helicopter operators (**10 `U`**, **7 `V`**, **9 `W`**, **6 `X`**, **1 `Y`**, **2 `Z`**).
  - Synced `Support/Vault/RealWorldAirlines.abx` directly from `MasterAirlines.php`.

---

# Afterburner Dispatch Suite v4.16.8 — Letter T Sweep (FAA JO 7340.2R + Strict JO 7360.1K)

### What's New in v4.16.8
- **Letter `T` Fleet Vault Expansion (`1292` Total Operators):**
  - Parsed all 355 Letter `T` ICAO designators from `FAA JO 7340.2R` and added **29** verified active commercial, cargo, regional, charter, and helicopter operators (`TAG`, `TAI`, `TBJ`, `TBN`, `TBZ`, `TCO`, `TEU`, `TEZ`, `TFX`, `TGA`, `TGU`, `TGY`, `TIV`, `TIW`, `TJS`, `TLK`, `TMG`, `TMS`, `TMT`, `TON`, `TQQ`, `TSG`, `TUP`, `TUR`, `TUX`, `TVP`, `TVR`, `TWY`, `TYJ`).
  - Synced `Support/Vault/RealWorldAirlines.abx` directly from `MasterAirlines.php`.

---

# Afterburner Dispatch Suite v4.16.7 — Letter S Sweep (FAA JO 7340.2R + Strict JO 7360.1K)

### What's New in v4.16.7
- **Letter `S` Fleet Vault Expansion (`1263` Total Operators):**
  - Parsed all 534 Letter `S` ICAO designators from `FAA JO 7340.2R` and added **29** verified active commercial, cargo, regional, charter, air-ambulance, and helicopter operators (`SAR`, `SAX`, `SBU`, `SDM`, `SET`, `SEW`, `SHA`, `SHH`, `SHI`, `SHP`, `SHS`, `SIN`, `SJD`, `SJE`, `SLQ`, `SNC`, `SND`, `SNG`, `SOA`, `SPD`, `SPM`, `SSJ`, `SUS`, `SUT`, `SVU`, `SVW`, `SWE`, `SYB`, `SYR`).
  - Removed defunct **Silver Airways (`SIL`)** and **iAero Airways (`SWQ`)** from `RealWorldAirlines.abx`, excluded merged **Sunwing (`SWG`)**, and added `SH36` (Shorts 360, `635 NM`) to `RouteEstimatorService::DEFAULT_RANGES_NM`.

---

# Afterburner Dispatch Suite v4.16.6 — Letters Q & R Sweep (FAA JO 7340.2R + Strict JO 7360.1K)

### What's New in v4.16.6
- **Letters `Q` & `R` Fleet Vault Expansion (`1234` Total Operators):**
  - Parsed all 350 Letter `Q` (39) & `R` (311) ICAO designators from `FAA JO 7340.2R` and added **27** verified active commercial, cargo, regional, charter, air-ambulance, and offshore helicopter operators (**5 `Q`**: `QFX`, `QGA`, `QJE`, `QQE`, `QSM`; **22 `R`**: `RAN`, `RAX`, `RBD`, `RBF`, `RBG`, `RCR`, `RDA`, `REA`, `REX`, `RGA`, `RGN`, `RHT`, `RKA`, `RLB`, `RLH`, `RLU`, `RLX`, `ROJ`, `RUC`, `RVF`, `RVP`, `RYL`).
  - Synced `Support/Vault/RealWorldAirlines.abx` directly from `MasterAirlines.php`.

---

# Afterburner Dispatch Suite v4.16.5 — Letter P Sweep (FAA JO 7340.2R + Strict JO 7360.1K)

### What's New in v4.16.5
- **Letter `P` Fleet Vault Expansion (`1207` Total Operators):**
  - Parsed all 297 Letter `P` ICAO designators from `FAA JO 7340.2R` and added **29** verified active commercial, cargo, regional, charter, and offshore helicopter operators (`PBD`, `PBR`, `PEG`, `PER`, `PEV`, `PFY`, `PFZ`, `PHA`, `PHE`, `PHM`, `PIC`, `PJS`, `PNC`, `PNK`, `PNX`, `PRF`, `PRO`, `PRS`, `PRX`, `PSC`, `PTA`, `PTN`, `PTW`, `PUL`, `PVA`, `PVD`, `PVG`, `PWA`, `PWF`).
  - Excluded **Plus Ultra (`PUE`)** (suspended operations Nov 2026) and synced `Support/Vault/RealWorldAirlines.abx` directly from `MasterAirlines.php`.

---

# Afterburner Dispatch Suite v4.16.4 — Letter O Sweep (FAA JO 7340.2R + Strict JO 7360.1K)

### What's New in v4.16.4
- **Letter `O` Fleet Vault Expansion (`1,178` Total Operators):**
  - Parsed all 135 Letter `O` ICAO designators from `FAA JO 7340.2R` and added **13** verified active commercial, cargo, charter, and offshore helicopter operators: **Discover Airlines (`OCN`)**, **Afcom Cargo (`OAH`)**, **Overland Airways (`OLA`)**, **Fly OYA International (`OYA`)**, **Rimbun Air (`OEY`)**, **Omni Táxi Aéreo (`OMI`)**, **OAS Helicopters (`OHS`)**, **Omni-Blu Aviation (`OMB`)**, **Oyonnair (`OYO`)**, **Fireblade Aviation (`OPM`)**, **Ortac (`ORT`)**, **25only Aviation (`ONY`)**, and **Soma Jets (`OZK`)**.
  - Synced `Support/Vault/RealWorldAirlines.abx` directly from `MasterAirlines.php`.

---

# Afterburner Dispatch Suite v4.16.3 — Official FAA JO 7340.2R & JO 7360.1K Parity + Sequential Subfleet Dash-Numbering

### What's New in v4.16.3
- **Official FAA Order JO 7340.2R Operator Sync (`fleet_presets.dat` & `RealWorldAirlines.abx`):**
  - Migrated reassigned ICAO codes (`CGA→COG`, `DAO→DMQ`, `EGJ→CVU`, `IVR→BRY`, `GSW→CSW`, `THV→TIV`, `APK→APO`), removed all 9 codes absent from `JO 7340.2R` (`MTJ`, `DJI`, `HBI`, `MXU`, `NHA`, `VXR`, `XOJ`, `AHO`, `SQC`), added **`AirBorneo Airways (BNE)`**, and synced all **86** official telephony callsigns and carrier names.
- **100% Strict FAA Order JO 7360.1K Aircraft Type Parity (`fleet_presets.dat`, `RouteEstimatorService.php`, `frontend/index.blade.php`):**
  - Replaced non-standard `GL8T` → **`GL7T`** (Bombardier Global 8000) everywhere and stripped all 6 non-7360.1K shorthand aliases (`A21X`, `A220`, `E175`, `MD80`, `PA28`, `Q400`) from `RouteEstimatorService::DEFAULT_RANGES_NM` (replaced `PA28` with official `P28A`).
- **Sequential Dash-Numbering for phpVMS 7 Subfleet Creation (`SubfleetCreatorService.php`):**
  - Added `resolveUniqueSubfleetType()` so multiple aircraft/subfleets sharing the same Type Rating or base subfleet code are automatically numbered sequentially (`-1`, `-2`, `-3`, ...) in `subfleets.type` instead of colliding or being skipped.

---

# Afterburner Dispatch Suite v4.16.2 — Strict ICAO Doc 8643 & IATA SSIM Appendix A Type-Code Standardization + Full Range Sync

### What's New in v4.16.2
- **Strict ICAO Doc 8643 Aircraft Type Standardization (`fleet_presets.dat`):**
  - Fixed all non-standard ICAO aircraft designators across all 1,171 operators: `SB34` → `SF34` (Saab 340), `G200` → `GALX` (Gulfstream G200), `C909` → `AJ27` (COMAC C909/ARJ21), and `E175` → `E75L` (Embraer E175 long wing).
- **Strict IATA SSIM Appendix A Standardization (`fleet_presets.dat` & `SubfleetCreatorService.php`):**
  - Normalized freighter and subtype IATA codes to official SSIM Appendix A: `B763` freighter → `76Y`, `A333` freighter → `33Y`, `A337` BelugaXL → `33B`, `B734` freighter → `73P`, `B737` freighter → `73T`, `B738` freighter → `73U`, `B744` freighter → `74Y`, `B748` pax/cargo → `74H`/`74N`, `AT45` → `AT5`, `AT72/75/76` pax/cargo → `AT7`/`ATY`, `AJ27` → `C27`, `E75L` → `E7W`, `PC12` → `PL2`, `PC6T` → `PL6`.
  - Stripped airline-internal cabin layout codes (`7D1`, `77K`, `33R`, `35P`, `78D`, etc.) and non-SSIM ad-hoc business jet 3-letter codes (`C5X`, `CL3`, `G65`, `P24`, etc.).
- **100% Range Guardrail & Block-Time Sync (`RouteEstimatorService.php` & `frontend/index.blade.php`):**
  - Expanded `RouteEstimatorService::DEFAULT_RANGES_NM` from 66 entries to all **251** ICAO Doc 8643 aircraft codes in the vault (including helicopters, turboprops, regional jets, business jets, narrowbodies, and widebodies) and synced cruise-speed classes in both PHP and pilot-side JavaScript.

---

# Afterburner Dispatch Suite v4.16.1 — Guaranteed MasterAirlines Auto-Sync Clean-Up

### What's New in v4.16.1
- **Guaranteed `MasterAirlines` ↔ Pilot Dropdown Sync (`RealWorldAirlines.php` & `RealWorldAirlines.abx`):**
  - Both DRM Client and Standalone editions now check for a co-located `Modules\AfterburnerServer\Support\MasterAirlines` class first and read directly from `MasterAirlines::all()`, guaranteeing zero drift whenever `MasterAirlines.php` is updated.
  - Updated DRM Client `RealWorldAirlines.php` cache key to be version-scoped (`routerequest_drm_airlines_4.16.1_*`) with a 15-minute TTL so remote VAs automatically bust stale caches on every upgrade.
  - Re-verified Standalone `RealWorldAirlines.abx` fallback is 100% synced from `MasterAirlines.php` (1,219 operators, zero stale `FCB` entries).

---

# Afterburner Dispatch Suite v4.16.0 — Pilot Type Rating Requests

### What's New in v4.16.0
- **Pilot Type Rating Request Workflow (`SchemaHelper.php`, `RouteRequestController.php`, `AdminController.php`):**
  - Added a simple **Request a Type Rating** form inside the pilot **My Signed-Off Type Ratings** tab so pilots can pick any active Type Rating they don't yet hold, add optional notes, submit a request, and track/cancel pending requests.
  - Added a **Type Rating Requests** tab in the Admin panel with 1-click **Approve & Grant** (automatically attaches the Type Rating to `typerating_user` in phpVMS 7) and **Deny** actions.
  - Auto-creates the `afterburner_typerating_requests` table via `SchemaHelper.php` on first load.

---

# Afterburner Dispatch Suite v4.15.8 — Mobile Route Card Scenery Button

### What's New in v4.15.8
- **Mobile Layout Scenery Button (`frontend/index.blade.php`):** Added the full-width **Check Route Scenery** button (`rrOpenRouteSceneryModal`) to the mobile **My Requested Routes** cards so mobile pilots have the same 1-tap scenery lookup as the desktop table.

---

# Afterburner Dispatch Suite v4.15.7 — FlightAware Tier 1 Lookup-Only & Passed UTC Date Fix

### What's New in v4.15.7
- **Passed UTC Drop Dates Auto-Flip to `Included` (`DropSchedule.php`):** Fixed `getTimetable()` so any scheduled UTC date that has already passed (e.g. `Dec 1, 2026` at `00:00 UTC`) automatically renders as `Included` instead of showing the past date.
- **FlightAware Lookup Only on Free Tier 1 (`AdminController.php`, `admin/index.blade.php`, `DropSchedule.php`):** Enabled FlightAware URL route/altitude **Lookup Only** on Tier 1 (Basic) and updated the Feature Drop Timetable Tier 1 column for `FlightAware Route & Altitude Auto-Matcher` to display `Lookup Only`.

---

# Afterburner Dispatch Suite v4.15.6 — Standalone RealWorldAirlines.abx Full Sync with MasterAirlines.php

### What's New in v4.15.6
- **Standalone Pilot Dropdown Sync (`Support/Vault/RealWorldAirlines.abx`):**
  - Rebuilt `RealWorldAirlines.abx` directly from the authoritative `AfterburnerServer/Support/MasterAirlines.php` (`1219` verified operators), fixing stale entries such as `Cobalt Air (FCB)` → `Cobalt Air (CNS)` and bringing all A–N AvCodes operators into the Standalone pilot **Real Airline / Operator** dropdown.

---

# Afterburner Dispatch Suite v4.15.5 — Animated Queued Scenery Updates & Shared-Hosting Rate Limiter

### What's New in v4.15.5
- **Shared-Hosting CPU Protection (`SceneryService.php`, `RouteRequestController.php`):**
  - Split each airport lookup into 3 queued steps (`Airport Scenery`, `Extra Scenery`, `GSX Profiles`) with a **global scrape lock** (`1` active live scrape at a time) and **1-per-60s per-pilot Force Refresh cooldown**.
  - Enforced sliding-window rate limits: **max 9 req/sec** total in queue, **max 6 non-cached req/sec**, **max 30 req / 30s**, and **max 45 req / min**.
- **Animated Progress Bar (`frontend/index.blade.php`):**
  - Both the Pilot Route Scenery panel and modal display an animated striped progress bar (`0% → 100%`) paced at up to **6 steps/sec** for cached hits and **3 steps/sec** for live scrapes, buffering all results until **100% completion**.

---

# Afterburner Dispatch Suite v4.15.4 — GSX Profile Checkbox & Simulator Compatibility Gating

### What's New in v4.15.4
- **GSX Profile Checkbox (`frontend/index.blade.php`, `RouteRequestController.php`, `SceneryService.php`):**
  - Added a **Check GSX Profiles** checkbox in the Dispatch Simulator & Scenery Options bar.
  - Automatically grays out, unchecks, and disables the checkbox whenever no GSX-compatible simulator (**MSFS 2024 PC**, **MSFS 2020 PC**, **Prepar3D v6**, or **Prepar3D v5**) is checked (e.g., Xbox/PS5 console or X-Plane only).
  - When enabled and checked, probes Flightsim.to and iniBuilds Store for verified airport GSX profiles and displays them in a dedicated **GSX Profiles** section in the route scenery panel and modal.

---

# Afterburner Dispatch Suite v4.15.3 — Live Multi-Storefront Extra Scenery Discovery (Payware & Freeware)

### What's New in v4.15.3
- **Dynamic Multi-Storefront Extra Scenery Discovery (`SceneryService.php`):**
  - Resolves each airport's metro/city name and dynamically scrapes **SamScene3D**, **iniBuilds**, **Contrail**, **OrbxDirect**, **simMarket**, **Flightsim.to (Freeware)**, and **X-Plane.org Store** for city, landmark, bridge, harbor, and environment add-ons alongside airport ICAO lookups.
  - Expanded curated regional/global Extra Scenery with **Orbx Landmarks**, **Drzewiecki Design Landmarks**, **Seafront Simulations Vessels**, **South Oak Co. FS Birds**, **We Love VFR** (Freeware), **Mamudesign Powerlines & Solar Farms** (Freeware), and **simHeaven X-WORLD** (X-Plane Freeware).
- **Bug Fix & Preference Filtering (`SceneryService.php` & `frontend/index.blade.php`):**
  - Fixed `lookupForAirports()` to pass `extra_scenery` through to the route modal, added `scenery_pref` (`freeware_only` / `payware_preferred`) filtering for Extra Scenery, and added a green `FREEWARE` badge in the Extra Scenery UI block.

---

# Afterburner Dispatch Suite v4.15.2 — TERMS.md Regional/Export Compliance & Extra Scenery Support

### What's New in v4.15.2
- **Legal & Regional Availability Update (`TERMS.md`):** Added Section 8 detailing supported countries/regions aligned with MSFS 2020/2024, Prepar3D v5/v6, and X-Plane 11/12 commercial markets, alongside U.S. OFAC/EAR export compliance terms.
- **MSFS 2020 PC vs Xbox Split (`SceneryService.php`):** Separated `msfs2020_pc` (`MSFS 2020 (PC)`) and `msfs2020_console` (`MSFS 2020 (Xbox)`) so MSFS 2020 PC-exclusive scenery is cleanly distinguished from Xbox Marketplace-only add-ons.
- **Extra Scenery (City, Area & Environment) on Routes (`SceneryService.php` & `frontend/index.blade.php`):** Added a dedicated **Extra Scenery** section when viewing route airports, featuring city/area packs (including **SamScene3D Boston Modern City**, USA Modern Cities, New York, Tokyo) and **South Oak Co. FS Birds** regional wildlife packs.

---

# Afterburner Dispatch Suite v4.15.1 — Dec 1, 2026 (00:00 UTC) Drop Feature Clean-Up

### What's New in v4.15.1
- **Pre-Release Polish for Dec 1, 2026 (`00:00 UTC`) Drop Features (`gc_map_pilot`, `range_guardrail_basic`, `subfleet_sync_basic`):**
  - **Great-Circle Map (`gc_map_pilot`):** Added antimeridian longitude unwrapping in `generateGreatCirclePoints()` so transpacific routes render clean arcs without wrapping horizontally across the map; gated red/dashed range-exceeded styling on `RR_CAN_RANGE_BASIC`.
  - **Range Guardrail (`range_guardrail_basic`):** Switched guardrail title rendering from `.innerHTML` to `.textContent` to eliminate raw HTML injection from type-rating names, and included `maxRange` in `checkKey` so switching Type Ratings on the same route re-evaluates cleanly.
  - **Bulk Subfleet Sync (`subfleet_sync_basic`):** Updated stale unlock-date 403 messages in `AdminController.php` to match the signed `DropSchedule.php` schedule (`Flagship: Dec 1, 2026`, `Executive: Jan 15, 2027`, `Basic: Mar 15, 2027`).

---

# Afterburner Dispatch Suite v4.15.0 — Full ICAO Letter N Completion & Clean-Up Milestone (1,171 Verified Operators)

### What's New in v4.15.0
- **Full ICAO Letter `N` Sweep Complete (`NAC`–`NZR`) — `1,171 / 1,171` Verified Operators w/ First-Class Callsigns:**
  - Added the final 11 newly verified active Letter `N` operators from AvCodes `NSI`–`NZR` (including 5 ICAO-only operators): **Northern Thunderbird Air (`NTA`, `THUNDERBIRD`)**, **Hokkaido Air System (`NTH`, `NORTH AIR`)**, **Air Moana (`NTR` / `NM`, `NATIREVA`)**, **United Nigeria Airlines (`NUA` / `UN`, `UNITED NIGERIA`)**, **Nomad Aviation Europe (`NUB`, `VALLETTA`)**, **Nomad Aviation (`NUM` / `NA*`, `NOMADJET`)**, **Novoair (`NVQ` / `VQ`, `NOVO AIR`)**, **Airwing (`NWG`, `NORWING`)**, **Network Aviation / QantasLink (`NWK`, `NETLINK`)**, **Nordwind Airlines (`NWS` / `N4`, `NORDLAND`)**, and **NyxAir (`NYX` / `OJ`, `NYX AIR`)**.
  - Excluded military/ANSP/associations/aeroclubs/flight-schools/NGOs/blocked (`NSP`, `NSY`, `NTK`, `NVA`, `NVC`, `NVP`, `NVY`, `NWO`, `NYB`, `NZC`) and unlaunched/defunct (`NWB`, `NYH`).
- **v4.15.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`1,165` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `KHH`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.15.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `1,125+` to `1,170+` airlines.

---

# Afterburner Dispatch Suite v4.14.2 — AvCodes ICAO Sweep: NIS–NSH (1,145 → 1,160 Verified Operators)

### What's New in v4.14.2
- **Global Fleet Vault Expansion (`1,160 / 1,160` Operators Verified w/ First-Class Callsigns):**
  - Added 15 newly verified active operators from AvCodes ICAO Designators `NIS`–`NSH` (including 11 ICAO-only operators and 2 `[Helicopter-Only]` offshore/utility operators): **NetJets Europe (`NJE`, `FRACTION`)**, **Northern Jet Management (`NJM`, `NORTHERN JET`)**, **National Jet Systems / QantasLink (`NJS`, `NATIONAL JET`)**, **NetJets UK (`NJU`, `ARTISAN`)**, **Abakan Air (`NKP` / `S5*`, `ABAKAN AIR`)**, **Nesma Airlines / Flyplus Airlines (`NMA` / `NE`, `NESMA`)**, **Fonnafly `[Helicopter-Only]` (`NOF`, `FONNA`)**, **NovaJet (`NOJ`, `NOVAJET`)**, **Bristow Norway `[Helicopter-Only]` (`NOR`, `NORSKE`)**, **Norwegian Air Shuttle AOC (`NOZ`, `NORDIC`)**, **Supernova Airlines (`NPG` / `P7`, `NOVA`)**, **Air Napier (`NPR`, `AIR NAPIER`)**, **West Atlantic UK (`NPT`, `NEPTUNE`)**, **SATENA (`NSE` / `9R*`, `SATENA`)**, and **Sterling Aviation (`NSH`, `NORTH-SHORE`)**.
  - Excluded military/police/government/OEM/research/drones (`NLE`, `NOA`, `NOH`, `NOU`, `NOW`, `NPO`, `NPP`, `NRN`, `NRW`), dedicated flight schools/colleges (`NIT`, `NSF`), blocked (`NNA`–`NNZ`), duplicate `NJJ`, and defunct (`NLA`, `NLH`).
  - Paired with `AfterburnerServer v3.14.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.14.1 — AvCodes ICAO Sweep: NAC–NIN (1,129 → 1,145 Verified Operators)

### What's New in v4.14.1
- **Global Fleet Vault Expansion (`1,145 / 1,145` Operators Verified w/ First-Class Callsigns):**
  - Added 16 newly verified active operators from AvCodes ICAO Designators `NAC`–`NIN` (including 12 ICAO-only operators and 5 `[Helicopter-Only]` offshore/HEMS/utility operators): **National Airways Ethiopia (`NAE` / `9Y*`, `NATIONAL`)**, **North Caribou Air (`NCB`, `NORTH CARIBOU`)**, **Chrono Aviation (`NDL`, `NEEDLE`)**, **NetJets Business Aviation China (`NEJ`, `NET BUSINESS`)**, **Northeastern Aviation (`NEW`, `NORTHEASTERN`)**, **North Flying (`NFA`, `NORTH FLYING`)**, **Nordicflite (`NFE`, `NORDIC BLUE`)**, **Max Air Nigeria (`NGL` / `VM`, `MAXAIR NIGERIA`)**, **Nantucket Shuttle (`NHA`, `SHUTTLEFLIGHT`)**, **Northern Helicopter `[Helicopter-Only]` (`NHC`, `NORTHERN`)**, **NHV Denmark `[Helicopter-Only]` (`NHD`, `NEMO`)**, **Nord Helikopter `[Helicopter-Only]` (`NHE`, `NORD`)**, **NHV / Noordzee Helikopters Vlaanderen `[Helicopter-Only]` (`NHX`, `EVO`)**, **NHV Helicopters UK `[Helicopter-Only]` (`NHZ`, `GOLD`)**, **Aero Contractors (`NIG` / `N2`, `AEROLINE`)**, and **Niger Airlines (`NIN` / `6N`, `NIGER AIRLINES`)**.
  - Excluded military/government/coast guard (`NAF`, `NAG`, `NAM`, `NCG`, `NDF`, `NEB`, `NGR`, `NHK`), dedicated flight schools/universities (`NAK`, `NDU`), and corporate/flight-planning/non-profit/blocked entries (`NAV`, `NCZ`, `NFX`, `NGF`, `NIL`).
  - Paired with `AfterburnerServer v3.14.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.14.0 — Full ICAO Letter M Completion & Clean-Up Milestone (1,129 Verified Operators)

### What's New in v4.14.0
- **Full ICAO Letter `M` Sweep Complete (`MAA`–`MZY`) — `1,129 / 1,129` Verified Operators w/ First-Class Callsigns:**
  - Added the final 13 newly verified active Letter `M` operators from AvCodes `MTF`–`MZY` (including 7 ICAO-only operators): **Metrojet (`MTJ`, `METROJET`)**, **RAF-Avia (`MTL` / `MT*`, `MITAVIA`)**, **Mountain Air Cargo (`MTN`, `MOUNTAIN`)**, **Marathon Airlines (`MTO` / `O8`, `MARATHON`)**, **Jet Rescue Air Ambulance (`MTS`, `MEDSERVICE`)**, **Maersk Air Cargo UK (`MUK`, `BLUE STAR`)**, **Premier Private Jets (`MVP`, `ALLSTAR`)**, **Malawi Airlines (`MWI` / `3W*`, `MALAWIAN`)**, **Maximus Air Cargo (`MXU`, `CARGO MAX`)**, **Maya Island Air (`MYD` / `2M`, `MYLAND`)**, **Mann Yadanarpon Airlines (`MYP` / `7Y`, `MANN YADANARPON`)**, **My Indo Airlines (`MYU` / `3Y`, `INDO`)**, and **SmartLynx Airlines Estonia (`MYX`, `TALLINN CAT`)**.
  - Excluded universities/flight schools (`MTH`, `MTU`, `MVK`, `MZY`), state/government (`MVG`), and blocked (`MZC`).
- **v4.14.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`1,123` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `KHH`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.14.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `1,070+` to `1,125+` airlines.

---

# Afterburner Dispatch Suite v4.13.3 — AvCodes ICAO Sweep: MMB–MTD (1,106 → 1,116 Verified Operators)

### What's New in v4.13.3
- **Global Fleet Vault Expansion (`1,116 / 1,116` Operators Verified w/ First-Class Callsigns):**
  - Added 10 newly verified active operators from AvCodes ICAO Designators `MMB`–`MTD` (including 4 ICAO-only operators): **Alsie Express / Air Alsie (`MMD` / `6I`, `MERMAID`)**, **Hunnu Air (`MML` / `MR`, `TRANS MONGOLIA`)**, **Malta MedAir (`MMO` / `MT`, `MALIT`)**, **Air Montenegro (`MNE` / `4O`, `MOUNT EAGLE`)**, **Medsky Airways (`MNS` / `BM`, `MEDSKY`)**, **FlyMontserrat (`MNT` / `5M`, `MONTSERRAT`)**, **Martinaire (`MRA`, `MARTEX`)**, **Minsheng International Jet (`MSF`, `MINSHENG`)**, **Aeromás (`MSM`, `AEROMAS EXPRESS`)**, and **EgyptAir Cargo (`MSX`, `EGYPTAIR CARGO`)**.
  - Excluded military/royal/government/police/OEM/associations/blocked entries (`MMF`, `MMI`, `MMP`, `MNN`, `MNY`, `MOG`, `MOK`, `MRH`, `MRN`, `MRS`, `MSH`, `MSP`) and dedicated flight schools/universities/aeroclubs (`MMY`, `MOD`, `MSY`).
  - Paired with `AfterburnerServer v3.13.3` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.13.2 — AvCodes ICAO Sweep: MER–MMA (1,091 → 1,106 Verified Operators — 1,100+ Milestone!)

### What's New in v4.13.2
- **Global Fleet Vault Expansion (`1,106 / 1,106` Operators Verified w/ First-Class Callsigns — 1,100+ Milestone!):**
  - Added 15 newly verified active operators from AvCodes ICAO Designators `MER`–`MMA` (including 8 ICAO-only operators and 1 `[Helicopter-Only]` offshore/utility operator): **Solenta Aviation Mozambique (`MFJ` / `FW*`, `SEGURO`)**, **Multiflight (`MFT`, `YORKAIR`)**, **Asia Pacific Airlines (`MGE` / `P9*`, `MAGELLAN`)**, **Mavi Gök Airlines (`MGH` / `4M*`, `MAVI`)**, **Mongolian Airways (`MGW` / `XF`, `GREAT MONGOLIAN`)**, **Maritime Helicopters `[Helicopter-Only]` (`MHF`, `AIR MARITIME`)**, **MHS Aviation (`MHV`, `SNOWCAP`)**, **MinRes Air (`MIN` / `ML*`, `MINRES`)**, **Empire Aviation Group (`MJE`, `EMJET`)**, **Mjet (`MJF`, `EM-EXPRESS`)**, **MJets Thailand (`MJJ`, `SPEEDY`)**, **Mack Air (`MKB`, `GREENTAIL`)**, **Avion Express Malta (`MLH` / `4X`, `SOUTH WIND`)**, **Comlux Malta (`MLM`, `LUXMALTA`)**, and **Maleth Aero (`MLT` / `DB`, `MALETH`)**.
  - Excluded military/government/research/OEM/software/blocked entries (`MET`, `MFP`, `MHY`, `MIG`, `MIL`, `MIP`, `MJN`), dedicated flight schools/aeroclubs (`MFC`, `MGB`, `MLL`), and duplicates (`MGY` Madagascar Airlines, `MLN` Corporate Air).
  - Paired with `AfterburnerServer v3.13.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.13.1 — AvCodes ICAO Sweep: MAA–MEM (1,074 → 1,091 Verified Operators)

### What's New in v4.13.1
- **Global Fleet Vault Expansion (`1,091 / 1,091` Operators Verified w/ First-Class Callsigns):**
  - Added 17 newly verified active operators from AvCodes ICAO Designators `MAA`–`MEM` (including 12 ICAO-only operators): **Air Arabia Maroc (`MAC` / `3O`, `ARABIA MAROC`)**, **Mauritania Airlines (`MAI` / `L6`, `MAURITANIA AIRLINES`)**, **Morningstar Air Express (`MAL`, `MORNINGSTAR`)**, **Maritime Air Charter (`MAM`, `MARITIMER`)**, **Air Mediterranean (`MAR` / `MV`, `HELLASMED`)**, **Manta Air (`MAV` / `NR`, `SEA WING`)**, **Mustique Airways (`MAW`, `MUSTIQUE`)**, **Max Aviation (`MAX`, `MAX-AVIATION`)**, **Malta Air (`MAY`, `BLUE MED`)**, **AIRJET Angola (`MBC`, `MABECO`)**, **Chrono Jet (`MBK`, `MATBLACK`)**, **Airmedic (`MDC`, `AIRMEDIC`)**, **Swiftair Hellas (`MDF`, `MED-FREIGHT`)**, **Air Madagascar (`MDG` / `MD`, `AIR MADAGASCAR`)**, **Sundt Air (`MDT`, `MIDNIGHT`)**, **AirMed International (`MEJ`, `MEDJET`)**, and **Meridian Air Cargo (`MEM`, `MERIDIAN CHERRY`)**.
  - Excluded military/government/OEM/MRO/survey/blocked entries (`MAB`, `MAG`, `MAJ`, `MAO`, `MBE`, `MBR`, `MBT`, `MCE`, `MCF`, `MCZ`).
  - Paired with `AfterburnerServer v3.13.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.13.0 — Full ICAO Letter L Completion & Clean-Up Milestone (1,074 Verified Operators)

### What's New in v4.13.0
- **Full ICAO Letter `L` Sweep Complete (`LAA`–`LZT`) — `1,074 / 1,074` Verified Operators w/ First-Class Callsigns:**
  - Added the final 15 newly verified active Letter `L` operators from AvCodes `LSO`–`LZT` (including 10 ICAO-only operators): **Lufttransport (`LTR`, `LUFT TRANSPORT`)**, **Luminair (`LUA`, `LUMINAIR`)**, **Albinati Aeronautics (`LUC`, `ALBINATI`)**, **Elevate Jet (`LVT`, `ELEVATE`)**, **Levu Air Cargo (`LVU` / `6V`, `LEVU`)**, **Libyan Wings (`LWA` / `YL`, `LIBYAN WINGS`)**, **Luxwing (`LWG` / `BN`, `LUXWING`)**, **Luxaviation (`LXA`, `RED LION`)**, **CAE Aviation (`LXC`, `LUXVAN`)**, **Luxaviation Germany (`LXG`, `LUXAVIATION`)**, **Luxaviation Malta (`LXM`, `LUXMALTA`)**, **Sky Prime Malta (`LXR`, `SKY PRIME`)**, **LaneXang Airways International (`LXW` / `5A`, `LANEXANG`)**, **Lynden Air Cargo PNG (`LYB`, `HIGHLAND`)**, and **SmartLynx Airlines Malta (`LYX` / `2N*`, `MALTA CAT`)**.
  - Excluded military/blocked (`LSV`, `LYF`, `LZC`), dedicated flight training/aeroclubs (`LTA`, `LUE`), secondary `LXP` LATAM Chile code (already consolidated under `LAN`), and defunct/paused carriers (`LTU`, `LUV`, `LVB`, `LXO`, `LZF`).
- **v4.13.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`1,068` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `KHH`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.13.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `1,030+` to `1,070+` airlines.

---

# Afterburner Dispatch Suite v4.12.2 — AvCodes ICAO Sweep: LHG–LSN (1,042 → 1,059 Verified Operators)

### What's New in v4.12.2
- **Global Fleet Vault Expansion (`1,059 / 1,059` Operators Verified w/ First-Class Callsigns):**
  - Added 17 newly verified active operators from AvCodes ICAO Designators `LHG`–`LSN` (including 11 ICAO-only operators and 1 `[Helicopter-Only]` scheduled helicopter airline): **Alidaunia `[Helicopter-Only]` (`LID`, `ALIDA`)**, **Rocky Mountain Holdings / Air Methods (`LIF`, `LIFECARE`)**, **Fly Lili (`LIL`, `LILI`)**, **L.J. Aviation (`LJY`, `ELJAY`)**, **Lao Skyway (`LLL` / `LK`, `LAVIE`)**, **Classic Jet (`LLT`, `CLASSIC JET`)**, **Luxaviation Portugal (`LMJ`, `MASTERJET`)**, **AlMasria Universal Airlines (`LMU` / `UJ`, `ALMASRIA`)**, **LATAM Cargo Ecuador (`LNF` / `C9`, `CARGO ECUADOR`)**, **Luxaviation UK (`LNX`, `LONEX`)**, **Easy Charter (`LOL` / `RD*`, `EASY CHARTER`)**, **Lotnicze Pogotowie Ratunkowe (`LPR`, `RATOWNIK`)**, **Avianca Costa Rica (`LRC` / `LR`, `LACSA`)**, **Luxembourg Air Ambulance (`LRQ`, `LUX RESCUE`)**, **Liberty Jet Management (`LRT`, `LIBERTY JET`)**, **Air Liaison (`LSJ` / `LI`, `LIAISON`)**, and **Luxaviation San Marino (`LSM`, `TITAN`)**.
  - Excluded military/royal/OEM/MRO/blocked entries (`LHM`, `LHT`, `LIR`, `LLO`, `LMG`, `LNG`, `LNN`, `LOP`, `LOS`, `LPD`).
  - Paired with `AfterburnerServer v3.12.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.12.1 — AvCodes ICAO Sweep: LAA–LHE (1,031 → 1,042 Verified Operators)

### What's New in v4.12.1
- **Global Fleet Vault Expansion (`1,042 / 1,042` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `LAA`–`LHE` (including 7 ICAO-only operators and 1 `[Helicopter-Only]` operator): **Libyan Airlines (`LAA` / `LN`, `LIBAIR`)**, **Legend Airlines (`LAL`, `LEGEND AIRLINES`)**, **Layang-Layang Aerospace (`LAY`, `LAYANG`)**, **Liz Aviation (`LAZ` / `L0`, `LIZAIR`)**, **SPARFELL Luftfahrt (`LDX`, `LAUDA RUSH`)**, **Leadair Unijet (`LEA`, `LEADAIR`)**, **Aviatsa (`LEM`, `LEMPIRA`)**, **Laser Airlines (`LER` / `QL`, `LASER`)**, **Aerolíneas Ejecutivas (`LET`, `MEXEJEC`)**, **National Airways Corporation Helicopters `[Helicopter-Only]` (`LFI`, `AEROMED`)**, and **China Central Airlines (`LHA` / `GI`, `AIR CENTRAL`)**.
  - Excluded military/government/OEM/research/corporate/FBO/ground-handling/blocked entries (`LAC`, `LAD`, `LAF`, `LBF`, `LBQ`, `LBY`, `LCS`, `LCY`, `LCZ`, `LEE`, `LEG`, `LEK`, `LFO`, `LGE`, `LGI`, `LGS`, `LGZ`, `LHB`), dedicated flight schools/clubs (`LDG`, `LFA`, `LFK`), and defunct carriers (`LBE`, `LGJ`).
  - Paired with `AfterburnerServer v3.12.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.12.0 — Full ICAO Letter K Completion & Clean-Up Milestone (1,031 Verified Operators)

### What's New in v4.12.0
- **Full ICAO Letter `K` Sweep Complete (`KAA`–`KZU`) — `1,031 / 1,031` Verified Operators w/ First-Class Callsigns:**
  - Added the final 14 newly verified active Letter `K` operators from AvCodes `KME`–`KZU` (including 9 ICAO-only operators and 1 `[Helicopter-Only]` operator): **Kam Air (`KMF` / `RQ*`, `KAMGAR`)**, **Kamaka Air (`KMK`, `KAMAKA`)**, **Kostroma Air Enterprise (`KMW`, `KOSTROMA`)**, **Kunming Airlines (`KNA` / `KY`, `KUNMING AIR`)**, **GB Helicopters `[Helicopter-Only]` (`KNM`, `KINGDOM`)**, **Flightpath Charter Airways (`KNT`, `KINETIC`)**, **Kenai Aviation (`KNW`, `REDOUBT`)**, **SetAir (`KOC`, `SETAIR`)**, **Aeroitalia Regional (`KON`, `AIR CONNECT`)**, **Air Koryo (`KOR` / `JS`, `AIR KORYO`)**, **Fly Alliance (`KPO`, `KRYPTO`)**, **Transaviabaltika (`KTB`, `TRANSBALTIKA`)**, **AirAsia Cambodia (`KTC` / `KT`, `RED NAGA`)**, and **MJets Air (`KXP` / `WW*`, `XPRESS KARGO`)**.
  - Excluded military/government/universities/OEM/corporate/blocked entries (`KNN`, `KNY`, `KPH`, `KRC`, `KRF`, `KRH`, `KRT`, `KRV`, `KSF`, `KSU`, `KSV`, `KTL`, `KTU`, `KUG`, `KZC`), duplicate `KOW` Baker Aviation (consolidated under existing `BAJ`), and defunct carriers (`KOM`, `KOS`, `KPA`, `KPS`).
- **v4.12.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`1,025` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `KHH`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.12.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `1,000+` to `1,030+` airlines.

---

# Afterburner Dispatch Suite v4.11.1 — AvCodes ICAO Sweep: KAA–KME (1,000 → 1,017 Verified Operators)

### What's New in v4.11.1
- **Global Fleet Vault Expansion (`1,017 / 1,017` Operators Verified w/ First-Class Callsigns):**
  - Added 17 newly verified active operators from AvCodes ICAO Designators `KAA`–`KME` (including 9 ICAO-only operators and 1 `[Helicopter-Only]` operator): **KaiserAir (`KAI` / `KI*`, `KAISER`)**, **Ikar / Pegas Fly (`KAR` / `EO`, `KRASJET`)**, **Armenian Helicopters `[Helicopter-Only]` (`KAV`, `ARMHELI`)**, **K5-Aviation (`KAY`, `KAYAK`)**, **Comlux KZ (`KAZ`, `KAZLUX`)**, **Kenn Borek Air (`KBA`, `BOREK AIR`)**, **Mingalar (`KBZ` / `K7`, `JADE AIR`)**, **Keewatin Air (`KEW`, `BLIZZARD`)**, **KF Cargo (`KFA` / `FK`, `FLIGHTCRAFT`)**, **STAjets (`KFB`, `MISSION`)**, **Skyfirst (`KFE`, `MORITO`)**, **Kalitta Charters (`KFS` / `K9*`, `KALITTA`)**, **Asman Airlines (`KGN` / `MN`, `MANAS BIRD`)**, **Khabarovsk Airlines (`KHF`, `KHABAROVSK`)**, **Alexandria Airlines (`KHH` / `DQ`)**, **Kalitta Charters II (`KII` / `K5*`, `DRAGSTER`)**, and **Cambodia Airways (`KME` / `KR`, `GIANT IBIS`)**.
  - Excluded dedicated flight colleges/universities (`KAG`, `KDA`, `KFC`), military/coast guard/police/corporate/leasing/support/blocked entries (`KAN`, `KBV`, `KCE`, `KCZ`, `KIN`, `KIP`, `KIW`, `KJD`, `KLA`, `KLE`, `KMC`), duplicate `KDZ` Flightworks, and defunct `KHC` Kitty Hawk Airways.
  - Paired with `AfterburnerServer v3.11.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.11.0 — Full ICAO Letter J Completion & 1,000-Operator Milestone! (1,000 Verified Operators)

### What's New in v4.11.0
- **Full ICAO Letter `J` Sweep Complete (`JAB`–`JZR`) — `1,000 / 1,000` Verified Operators Milestone!:**
  - Added the final 17 newly verified active Letter `J` operators from AvCodes `JMT`–`JZR` (including 13 ICAO-only operators): **JoinJet (`JNJ`, `JOINJET`)**, **JetNetherlands (`JNL`, `JETNETHERLANDS`)**, **Journey Aviation (`JNY`, `ROCK STAR`)**, **Jonair Affärsflyg (`JON`, `JONAIR`)**, **DHL de Guatemala (`JOS` / `L3`, `DHL GUATEMALA`)**, **Alerion Aviation (`JPB`, `PALM BEACH`)**, **Prime Jet (`JPT`, `PRIMETIME`)**, **Jet Pool Network (`JPV`, `JETPOOL`)**, **JetRight Air Management (`JRT`, `JETRIGHT`)**, **Jung Sky (`JSY`, `JUNG SKY`)**, **JetHouse (`JTH`, `HOUSE`)**, **Jet Linx Aviation (`JTL` / `JL*`, `JET LINX`)**, **Jubba Airways (`JUB` / `3J`, `JUBBA`)**, **Jump Air (`JUP`, `JUMP AIR`)**, **USA Jet Airlines (`JUS` / `UJ*`, `JET USA`)**, **Jayawijaya Dirgantara (`JWD`, `WIJAYA AIR`)**, and **Jet Access Aviation (`JXA`, `JET ACCESS`)**.
  - Excluded military/government/fuel/nav-data/corporate/blocked/vintage entries (`JNN`, `JPA`, `JPN`, `JPR`, `JRO`, `JSN`, `JTN`, `JUR`, `JZC`).
- **v4.11.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`995` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.11.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `970+` to `1,000+` airlines.

---

# Afterburner Dispatch Suite v4.10.1 — AvCodes ICAO Sweep: JAB–JMT (971 → 983 Verified Operators)

### What's New in v4.10.1
- **Global Fleet Vault Expansion (`983 / 983` Operators Verified w/ First-Class Callsigns):**
  - Added 12 newly verified active operators from AvCodes ICAO Designators `JAB`–`JMT` (including 11 ICAO-only operators and 1 `[Helicopter-Only]` scheduled helicopter airline): **Jet Aviation Flight Services (`JAS`, `JET SETTER`)**, **Helijet International `[Helicopter-Only]` (`JBA`, `HELIJET`)**, **Jetbee Czech (`JBC`, `JETBEE`)**, **Jet Story (`JDI`, `JEDI`)**, **JD Airlines (`JDL` / `JG`, `JINGDONG`)**, **Jetflite (`JEF`, `JETFLITE`)**, **Jet Executive International Charter (`JEI`, `JET EXECUTIVE`)**, **Jetfly Aviation (`JFA`, `MOSQUITO`)**, **Jetkontor (`JKH`, `JETKONTOR`)**, **Jhonlin Air Transport (`JLB`, `JHONLIN`)**, **EJME Portugal (`JME`, `JETMAN`)**, and **Business Wings (`JMP`, `JUMP RUN`)**.
  - Excluded military/government/university/corporate/blocked entries (`JCB`, `JCZ`, `JDC`, `JDS`, `JFR`, `JFY`, `JKA`, `JMM`) and defunct carriers (`JAB`, `JIT`).
  - Paired with `AfterburnerServer v3.10.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.10.0 — Full ICAO Letter I Completion & Clean-Up Milestone (971 Verified Operators)

### What's New in v4.10.0
- **Full ICAO Letter `I` Sweep Complete (`IAB`–`IZG`) — `971 / 971` Verified Operators w/ First-Class Callsigns:**
  - Added the final 4 newly verified active Letter `I` operators from AvCodes `ITI`–`IZG` (including 1 `[Helicopter-Only]` operator): **Burundaiavia `[Helicopter-Only]` (`IVR`, `RURUN`)**, **Island Wings Limited (`IWL`, `ISLAND WINGS`)**, **iXAir Business Jets (`IXR`, `X-BIRD`)**, and **Zagros Airlines (`IZG`, `ZAGROS`)** (alongside existing vault entries `ITY` ITA Airways, `IWY` interCaribbean Airways, and `IYE` Yemenia).
  - Excluded flight training (`ITL` Italfly), corporate (`ITN` Industrias Titan), trip support (`ITP`), defense contractor (`IVJ` Flight International), and blocked (`IZC`).
- **v4.10.0 Clean-Up & Parity Verification:**
  - Disambiguated IFL Group's two FAA certificates into **IFL Group (Part 135) (`IFL`, `EIFEL`)** and **Gulf & Caribbean Cargo (IFL Group) (`TSU`, `TRANS-AUTO`)** across both the Fleet Vault and `MasterAirlines.php`.
  - Confirmed 100% first-class `callsign` schema coverage (`966` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.10.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `945+` to `970+` airlines.

---

# Afterburner Dispatch Suite v4.9.2 — AvCodes ICAO Sweep: IHP–ITI (957 → 967 Verified Operators)

### What's New in v4.9.2
- **Global Fleet Vault Expansion (`967 / 967` Operators Verified w/ First-Class Callsigns):**
  - Added 10 newly verified active operators from AvCodes ICAO Designators `IHP`–`ITI` (including 5 ICAO-only operators and 2 `[Helicopter-Only]` HEMS/SAR/offshore operators): **International Jet Management (`IJM`, `JET MANAGEMENT`)**, **InterJet West (`IJW` / `K8*`, `JET WEST`)**, **Avincis Aviation Iberia `[Helicopter-Only]` (`ING`, `INAER GALICIA`)**, **Avincis Aviation España `[Helicopter-Only]` (`INR`, `INAER HELICOPTERS`)**, **Iran Air (`IRA` / `IR`, `IRANAIR`)**, **Iran Airtour (`IRB` / `B9`, `AIRTOUR`)**, **Iran Aseman Airlines (`IRC` / `EP`, `ASEMAN`)**, **Mahan Air (`IRM` / `W5`, `MAHAN AIR`)**, **CSA Air (`IRO`, `IRON AIR`)**, and **Saha Airlines (`IRZ`, `SAHA`)**.
  - Excluded dedicated flight schools/universities/aeroclubs (`ILU`, `INV`, `IQP`, `ISM`, `ISU`) and military/government/associations/blocked entries (`INP`, `IPF`, `IRL`, `IRN`, `ITC`).
  - Paired with `AfterburnerServer v3.9.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.9.1 — AvCodes ICAO Sweep: IAB–IHO (946 → 957 Verified Operators)

### What's New in v4.9.1
- **Global Fleet Vault Expansion (`957 / 957` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `IAB`–`IHO` (including 5 ICAO-only operators): **IrAero (`IAE` / `IO`, `IRAERO`)**, **Iliamna Air Taxi (`IAR` / `V8*`, `ILIAMNA`)**, **Challenge Airlines IL (`ICL` / `5C`, `CAL`)**, **Indonesia Air Transport (`IDA`, `INTRA`)**, **IDC Aviation (`IDC`, `ISLAND DEV`)**, **FAI rent-a-jet (`IFA`, `RED ANGEL`)**, **IFL Group (`IFL`, `EIFEL`)**, **iFly Greece (`IFM`, `ICOPTER`)**, **SkyTaxi (`IGA` / `TE*`, `IGUANA`)**, **Georgian Airlines (`IGT` / `GH`, `SKY IKA`)**, and **748 Air Services (`IHO` / `HJ`, `UMOJA`)**.
  - Excluded military/coast guard/government/space/international agencies (`IAF`, `IAM`, `IAT`, `ICC`, `ICG`, `ICO`, `ICS`, `IDD`, `IDT`, `IEI`, `IES`, `IFC`, `IGY`), dedicated flight schools (`IAG`, `IBD`, `IFG`, `IFJ`, `IFX`, `IGS`), and blocked `ICZ`.
  - Paired with `AfterburnerServer v3.9.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.9.0 — Full ICAO Letter H Completion & Clean-Up Milestone (946 Verified Operators)

### What's New in v4.9.0
- **Full ICAO Letter `H` Sweep Complete (`HAA`–`HZY`) — `946 / 946` Verified Operators w/ First-Class Callsigns:**
  - Added the final 5 newly verified active Letter `H` operators from AvCodes `HUN`–`HZY` (including 2 `[Helicopter-Only]` operators): **Firehawk Helicopters `[Helicopter-Only]` (`HWK`, `FIREHAWK`)**, **Storm Heliworks `[Helicopter-Only]` (`HWS`, `STORM`)**, **HiSky Moldova (`HYM` / `H7`, `SKY MOLDOVA`)**, **Hyperion Aviation (`HYP`, `HYPERION`)**, and **Hayways (`HYY` / `Y5`, `HAYWAYS`)** (alongside existing vault entries `HVN`, `HXA`, `HYS`, and `HYT`).
  - Excluded military (`HVK` Turkish Air Force), corporate/utility (`HYD` Hydro-Québec), blocked (`HZC`), duplicate (`HZR` secondary LOT Polish Airlines code), and defunct entries (`HUN`, `HUV`).
- **v4.9.0 Clean-Up & Parity Verification:**
  - Disambiguated Haute Aviation AOCs into **Haute Aviation Austria (`BOM`, `BATMAN`)** and **Haute Aviation Switzerland (`HUE`, `HAUTE`)** across both the Fleet Vault and `MasterAirlines.php`.
  - Confirmed 100% first-class `callsign` schema coverage (`941` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `HAI`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.9.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `920+` to `945+` airlines.

---

# Afterburner Dispatch Suite v4.8.2 — AvCodes ICAO Sweep: HLH–HUN (930 → 941 Verified Operators)

### What's New in v4.8.2
- **Global Fleet Vault Expansion (`941 / 941` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `HLH`–`HUN` (including 8 ICAO-only operators and 3 `[Helicopter-Only]` offshore/scheduled helicopter operators): **Hello Jets (`HLJ` / `H3`, `HELLOJETS`)**, **Hinterland Aviation (`HND` / `OI`, `HINTERLAND`)**, **CHC Helicopters Netherlands `[Helicopter-Only]` (`HNL`, `MAPLELEAF`)**, **Valletta Airlines (`HOT`, `SUNNY SKY`)**, **Heron Luftfahrt (`HRN`, `HERONAIR`)**, **Chartright Air (`HRT`, `CHARTRIGHT`)**, **Heli Service International `[Helicopter-Only]` (`HSO`, `HELISERVICE`)**, **Latitude Air Ambulance (`HTT`, `HEART BEAT`)**, **HELITY Copter Airlines `[Helicopter-Only]` (`HTY`, `HELITY`)**, **Hungary Airlines (`HUA` / `2G`, `HUNGARY`)**, and **Haute Aviation (`HUE`, `HAUTE`)**.
  - Excluded dedicated flight schools/universities (`HNX`, `HRD`, `HRE`, `HSF`), military/government/OEM/non-profit/blocked entries (`HMF`, `HNA`, `HNN`, `HNW`, `HON`, `HQO`, `HRF`, `HRZ`, `HUF`), and defunct carriers (`HRM`, `HSK`, `HUN`).
  - Paired with `AfterburnerServer v3.8.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.8.1 — AvCodes ICAO Sweep: HAA–HLH (922 → 930 Verified Operators)

### What's New in v4.8.1
- **Global Fleet Vault Expansion (`930 / 930` Operators Verified w/ First-Class Callsigns):**
  - Added 8 newly verified active operators from AvCodes ICAO Designators `HAA`–`HLH` (including 6 ICAO-only operators and 3 `[Helicopter-Only]` offshore/VIP charter operators): **Hai Au Aviation (`HAI`)**, **CHC Denmark `[Helicopter-Only]` (`HBI`, `HELIBIRD`)**, **Hebridean Air Services (`HBR`, `HEBRIDEAN`)**, **HeliDubai `[Helicopter-Only]` (`HDB`, `HELIDEE`)**, **Hera Flight (`HER`, `HERA`)**, **Hi Fly Malta (`HFM` / `3L`, `MOONRAKER`)**, **Hi Fly Portugal (`HFY` / `5K*`, `SKY FLYER`)**, and **CHC Helikopter Service `[Helicopter-Only]` (`HKS`, `HELIBUS`)**.
  - Excluded military/police/government/OEM/university/corporate/blocked entries (`HAF`, `HBT`, `HCZ`, `HDM`, `HDQ`, `HEP`, `HGD`, `HGE`, `HKB`, `HKG`, `HKW`, `HLA`, `HLE`) and non-operational `HES` Holiday Europe.
  - Paired with `AfterburnerServer v3.8.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.8.0 — Full ICAO Letter G Completion & Clean-Up Milestone (922 Verified Operators)

### What's New in v4.8.0
- **Full ICAO Letter `G` Sweep Complete (`GAB`–`GZR`) — `922 / 922` Verified Operators w/ First-Class Callsigns:**
  - Added the final 7 newly verified active Letter `G` operators from AvCodes `GOS`–`GZR`: **GP Aviation (`GPX` / `IV`, `IVORY`)**, **Phoenix Air Group (`GRB` / `PH*`, `GRAY BIRD`)**, **Gestair Aviation Malta (`GSM`, `GESTAIR MALTA`)**, **Avianca Guatemala / AVIATECA (`GUG` / `GU`, `AVIATECA`)**, **Gum Air (`GUM`, `GUM AIR`)**, **Green Africa Airways (`GWG` / `Q9`, `GREEN AFRICA`)**, and **Gazpromavia (`GZP` / `4G*`, `GAZPROM`)** (alongside existing vault entries `GPD`, `GRL`, `GTI`, `GTR`, `GUN`, and `GXA`).
  - Excluded dedicated flight school (`GSP` Global Flight School), government/police/research/utility/blocked entries (`GOV`, `GPL`, `GRD`, `GRM`, `GRZ`, `GSI`, `GZC`), and ceased `GST` Global SuperTanker Services.
- **v4.8.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`918` assigned ICAO telephony callsigns + `DSB`, `FNA`, `GNJ`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.8.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `890+` to `920+` airlines.

---

# Afterburner Dispatch Suite v4.7.2 — AvCodes ICAO Sweep: GGA–GOP (903 → 915 Verified Operators)

### What's New in v4.7.2
- **Global Fleet Vault Expansion (`915 / 915` Operators Verified w/ First-Class Callsigns):**
  - Added 12 newly verified active operators from AvCodes ICAO Designators `GGA`–`GOP` (including 7 ICAO-only operators and 1 `[Helicopter-Only]` offshore/EMS operator): **Great North Airlines (`GGN` / `ZX`, `GREAT NORTH`)**, **Trans Island Airways (`GGT`, `THUNDERBALL`)**, **Air Ghana (`GHN` / `GO`, `AIR GHANA`)**, **GainJet Ireland (`GJI`, `GAINSTAR`)**, **Airhub Airlines (`GJM` / `RE`, `AIRHUB`)**, **Global Jet Aruba (`GJW`, `PLATA`)**, **Gama Aviation Cayman (`GKY`, `GAMA CAYMAN`)**, **Avianca Ecuador (`GLG` / `2K`, `GALAPAGOS`)**, **Gama Aviation UK (`GMA`, `GAMA`)**, **Gulf Med Aviation Services `[Helicopter-Only]` (`GMD`, `GULF MED`)**, **Ghadames Air (`GMS` / `NJ`, `GHADAMES`)**, and **GainJet Aviation (`GNJ`)**.
  - Excluded military/government/corporate/OEM/ground-handling/blocked entries (`GGE`, `GGW`, `GHF`, `GHI`, `GHK`, `GHV`, `GKA`, `GLF`, `GLH`, `GMC`, `GMH`, `GMN`, `GNN`, `GNY`, `GOC`).
  - Paired with `AfterburnerServer v3.7.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.7.1 — AvCodes ICAO Sweep: GAB–GGA (890 → 903 Verified Operators — 900+ Milestone!)

### What's New in v4.7.1
- **Global Fleet Vault Expansion (`903 / 903` Operators Verified w/ First-Class Callsigns — 900+ Milestone!):**
  - Added 13 newly verified active operators from AvCodes ICAO Designators `GAB`–`GGA` (including 8 ICAO-only operators): **GlobeAir (`GAC`, `DREAM TEAM`)**, **LIAT Air (`GAO` / `5L`, `SOAR`)**, **PAL Express (`GAP` / `2P`, `AIRPHIL`)**, **Global Reach Aviation (`GAV`, `GRAVITY`)**, **Global Aviation Operations / LIFT (`GBB` / `GE`, `GLOBE`)**, **Global Airways Lithuania (`GBL`, `LITGLOBE`)**, **Comair Flight Services (`GCM`, `GLOBECOM`)**, **Grand China Air (`GDC` / `CN`, `GRAND CHINA`)**, **Goldeck-Flug (`GDK`, `GOLDECK`)**, **LifeFlight Australia (`GDY`, `GUARDIAN`)**, **Geosky Airlines (`GEL` / `D4`, `SKY GEORGIA`)**, **Gestair (`GES`, `GESTAIR`)**, and **Grafair Flight Management (`GFM`, `PARROT`)**.
  - Excluded military/police/coast guard (`GAF`, `GAM`, `GCI`, `GDB`, `GDQ`, `GFD`), flight school (`GAG`), ground handling/lessors/corporate/blocked (`GBH`, `GCC`, `GCZ`, `GDN`, `GFE`), and ceased (`GAB`, `GDR`).
  - Paired with `AfterburnerServer v3.7.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.7.0 — Full ICAO Letter F Completion & Clean-Up Milestone (890 Verified Operators)

### What's New in v4.7.0
- **Full ICAO Letter `F` Sweep Complete (`FAB`–`FZW`) — `890 / 890` Verified Operators w/ First-Class Callsigns:**
  - Added the final 5 newly verified active Letter `F` operators from AvCodes `FWY`–`FZW` (including 2 `[Helicopter-Only]` VIP charter operators): **Flexjet Vertical Lift `[Helicopter-Only]` (`FXC`, `FLEX COPTER`)**, **FlexFlight (`FXT` / `W2`, `FLEXFLIGHT`)**, **Associated Aircraft Group `[Helicopter-Only]` (`FXW`, `FLEXWING`)**, **Fly Cham (`FYC` / `XH`, `CHAM SKY` — 3 dual-class A320 layouts)**, and **FLYINGGROUP / Flying Service (`FYG`, `FLYING GROUP`)** (alongside existing vault entry `FZA` Fuzhou Airlines).
  - Excluded dedicated flight school (`FYS` European Flyers), blocked (`FZC`), virtual airline (`FYY` Fly Angola), aerial photo/ag (`FYR`, `FZM`), and defunct operators (`FYW`, `FZW`).
- **v4.7.0 Clean-Up & Parity Verification:**
  - Removed legacy duplicate/misassigned **`FZW`** entry (fastjet Zimbabwe is officially **`FJW`**; `FZW` is defunct Flyafrica Zimbabwe).
  - Confirmed 100% first-class `callsign` schema coverage (`887` assigned ICAO telephony callsigns + `DSB`, `FNA`, `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.7.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `845+` to `890+` airlines.

---

# Afterburner Dispatch Suite v4.6.3 — AvCodes ICAO Sweep: FOE–FXA (871 → 886 Verified Operators)

### What's New in v4.6.3
- **Global Fleet Vault Expansion (`886 / 886` Operators Verified w/ First-Class Callsigns):**
  - Added 15 newly verified active operators from AvCodes ICAO Designators `FOE`–`FXA` (including 11 ICAO-only operators): **FLYONE Romania (`FOE` / `OE`, `FIRST EAGLE`)**, **Quikjet Airlines (`FQA` / `QO`, `QUIK LIFT`)**, **Fleet Air International (`FRF`, `FAIRFLEET`)**, **Freight Runners Express (`FRG`, `FREIGHT RUNNERS`)**, **FROST Air (`FRO`, `FROST`)**, **Revv Aviation (`FRV`, `REV AIR`)**, **Fly7 Finland (`FSF`, `ROCKY`)**, **AB Jets (`FTD`, `FORTITUDE`)**, **Mountain Aviation (`FTH`, `FOOTHILLS`)**, **Tropic Ocean Airways (`FTO` / `TI`, `WAGNER`)**, **Fly Tyrol (`FTY`, `FLY TYROL`)**, **ValueJet Nigeria (`FVJ` / `VK`, `VALUEJET`)**, **Falcon Aviation Services (`FVS`, `FALCON AVIATION`)**, **Fair Wind Air Charter (`FWD`, `FAIR WIND`)**, and **Flightworks (`FWK`, `FLIGHTWORKS`)**.
  - Excluded dedicated flight schools/universities (`FSM`, `FTT`, `FTU`, `FUH`, `FUJ`), military/government/OEM/corporate/FBO/software entries (`FOP`, `FOR`, `FOW`, `FPA`, `FPC`, `FPR`, `FRA`, `FRD`, `FRE`, `FRU`, `FSN`, `FTK`, `FWR`), and suspended `FPI` flyPersia.
  - Paired with `AfterburnerServer v3.6.3` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.6.2 — AvCodes ICAO Sweep: FFS–FOC (855 → 871 Verified Operators)

### What's New in v4.6.2
- **Global Fleet Vault Expansion (`871 / 871` Operators Verified w/ First-Class Callsigns):**
  - Added 16 newly verified active operators from AvCodes ICAO Designators `FFS`–`FOC` (including 6 ICAO-only operators and 1 `[Helicopter-Only]` HEMS operator): **Conair Group (`FGD`, `FIREGUARD`)**, **FTL Airlines (`FGO` / `C0*`, `RED CARGO`)**, **Freebird Airlines Europe (`FHM` / `MI`, `EUROBIRD`)**, **FlyJaya (`FHS` / `KS`, `SURYA`)**, **FLYONE (`FIA` / `5F`, `FIA AIRLINES`)**, **FLYONE Armenia (`FIE` / `3F`, `ARMRIDER`)**, **FinnHEMS `[Helicopter-Only]` (`FIH`, `FINNHEMS`)**, **Fiji Link (`FJA`, `LINK FIJI`)**, **Fanjet Express (`FJE` / `7F`, `FANJET`)**, **Flexjet Operations Malta (`FJO`, `FLEX EUROPE`)**, **fastjet Zimbabwe (`FJW` / `FN`, `ZIMBIRD`)**, **Fly Khiva (`FKH` / `2U`, `FLY KHIVA`)**, **Flexjet Operations UK (`FLJ`, `FLEX AIR`)**, **Flightlink (`FLZ` / `YS`, `FLIGHTLINK`)**, **Sky Mali (`FML` / `ML`, `EAGLE BIRD`)**, and **Norlandair (`FNA`)**.
  - Excluded dedicated flight schools/academies (`FFY`, `FLU`, `FMC`, `FMF`, `FMG`), military/police/government/regulators/OEM/blocked entries (`FFS`, `FFU`, `FGN`, `FHV`, `FLC`, `FMY`, `FNF`, `FNG`, `FNN`, `FNY`, `FOC`), and ceased/marketplace entries (`FFV` Fly540, `FLG` FlyBig, `FHR` hoper marketplace, `FNE` Farnair Europe).
  - Paired with `AfterburnerServer v3.6.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.6.1 — AvCodes ICAO Sweep: FAB–FFS (848 → 855 Verified Operators)

### What's New in v4.6.1
- **Global Fleet Vault Expansion (`855 / 855` Operators Verified w/ First-Class Callsigns):**
  - Added 7 newly verified active operators from AvCodes ICAO Designators `FAB`–`FFS` (including 3 ICAO-only operators): **Florida Air Cargo (`FAS` / `FL*`, `FLORIDA CARGO`)**, **Air Taxi India (`FAT`, `AIR TAXI`)**, **FlyBird Aircraft Management (`FBM`, `NUBIA`)**, **Federal Airlines (`FDR` / `7V`, `FEDAIR`)**, **AMREF Flying Doctors (`FDS`, `FLYDOC`)**, **Freedom Airline Express (`FDT` / `4F`, `FREEDOM EAGLE`)**, and **Southern Airways Express (`FDY` / `9X`, `FRIENDLY`)**.
  - Excluded dedicated training schools/universities (`FAP`, `FBY`, `FCV`, `FDL`, `FFC`, `FFE`, `FFN`), military/government/OEM/FBO/software/blocked entries (`FAF`, `FAG`, `FAM`, `FBE`, `FBO`, `FCG`, `FCK`, `FCZ`, `FDO`, `FDP`, `FEN`, `FFD`, `FFL`, `FFP`, `FFS`), and ceased/integrated operators (`FAH`, `FBS`, `FEI`).
  - Paired with `AfterburnerServer v3.6.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.6.0 — Full ICAO Letter E Completion & Clean-Up Milestone (848 Verified Operators)

### What's New in v4.6.0
- **Full ICAO Letter `E` Sweep Complete (`EAA`–`EZZ`) — `848 / 848` Verified Operators w/ First-Class Callsigns:**
  - Added the final 7 newly verified active Letter `E` operators from AvCodes `ETF`–`EZZ` (including 5 ICAO-only operators): **Aerolíneas Estelar (`ETR` / `ES`, `ESTELAR`)**, **Pan Européenne Air Service (`EUP`, `SAVOY`)**, **EFS European Flight Service (`EUW`, `EUROWEST`)**, **Execaire Aviation / I.M.P. Group (`EXA`, `EXECAIRE`)**, **ExecuJet South Africa (`EXD`, `PLATINUM EXEC`)**, **Ezy Airlines (`EZT`, `THAI EZY`)**, and **ETF Airways (`EZZ` / `2E*`, `ENTERPRISE`)**.
  - Excluded dedicated flight schools/colleges (`ETP`, `EVR`, `EYT`, `EZB`) and military/regulators/research/OEM/blocked entries (`ETF`, `EUC`, `EVM`, `EVX`, `EVY`, `EXB`, `EXM`, `EXO`, `EZC`).
- **v4.6.0 Clean-Up & Parity Verification:**
  - Removed ceased **Aer Lingus UK (`EUK`)** (ceased operations March 31, 2026) from both the Fleet Vault and `MasterAirlines.php`.
  - Confirmed 100% first-class `callsign` schema coverage (`846` assigned ICAO telephony callsigns + `SVI` & `DSB` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.6.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `820+` to `845+` airlines.

---

# Afterburner Dispatch Suite v4.5.2 — AvCodes ICAO Sweep: EJV–ETF (831 → 842 Verified Operators)

### What's New in v4.5.2
- **Global Fleet Vault Expansion (`842 / 842` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `EJV`–`ETF` (including 7 ICAO-only operators and 1 `[Helicopter-Only]` offshore/SAR operator): **247 Aviation (`EMC`, `NIGHTINGALE`)**, **EagleMed (`EMD`, `EAGLEMED`)**, **Enugu Air (`ENU` / `EE`, `ENUGU`)**, **Donghai Airlines (`EPA` / `DZ`, `DONGHAI AIR`)**, **QE Europe / Qatar Executive Europe (`EQE`, `EUROJET`)**, **ECAir (`EQR` / `EJ`, `EQUATORIAL CONGO`)**, **Bristow U.S. `[Helicopter-Only]` (`ERH`, `ERA`)**, **Sky Quest (`ERY`, `ERIE SHORE`)**, **Estafeta Carga Aérea (`ESF` / `E7`, `ESTAFETA`)**, **ASG Business Aviation (`ESW`, `W-BUSINESS`)**, and **Reynolds Jet (`ETA`, `TIME MACHINE`)**.
  - Excluded dedicated training schools/universities (`EMN`, `EPC`, `EPI`, `ERU`), military/ANS/OEM/corporate/blocked entries (`EMB`, `ENF`, `ENN`, `ENS`, `EPT`, `ERC`), and virtual distribution platform `ELE` Euroairlines.
  - Paired with `AfterburnerServer v3.5.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.5.1 — AvCodes ICAO Sweep: EAA–EJU (820 → 831 Verified Operators)

### What's New in v4.5.1
- **Global Fleet Vault Expansion (`831 / 831` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `EAA`–`EJU` (including 5 ICAO-only operators): **Electra Airways (`EAF` / `3E`, `ELECTRA`)**, **Emerald Airlines UK (`EAG`, `EMERALD CITY`)**, **Eastern Airlines (`EAL` / `2D*`, `EASTERN`)**, **Air - Transport Europe (`EAT`, `TRANS EUROPE`)**, **Elit'Avia Malta (`EAU` / `MA*`, `ELITE`)**, **Excellent Air (`ECA`, `EXCELLENT AIR`)**, **Air Charter Scotland (`EDC` / `3A`, `SALTIRE`)**, **Express Freighters Australia / Qantas Freight (`EFA` / `QE`, `QANTAS`)**, **Easy Fly Express (`EFX` / `8E*`, `EASY EXPRESS`)**, **Executive Jet Management (`EJM`, `JET SPEED`)**, and **ExecuJet Middle East (`EJO`, `MIDJET`)**.
  - Excluded dedicated flight schools/aeroclubs (`EAD`, `EAP`, `EAX`, `EFC`, `EGM`), military/police/OEM/fuel/blocked entries (`EBS`, `ECZ`, `EDL`, `EEE`, `EEF`, `EGY`, `EJT`), and ceased `EAQ` Eastern Australia Airlines (ceased Aug 8, 2025).
  - Paired with `AfterburnerServer v3.5.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.5.0 — Full ICAO Letter D Completion & Clean-Up Milestone (820 Verified Operators)

### What's New in v4.5.0
- **Full ICAO Letter `D` Sweep Complete (`DAB`–`DZR`) — `820 / 820` Verified Operators w/ First-Class Callsigns:**
  - Added the final 8 newly verified active Letter `D` operators from AvCodes `DRO`–`DZR` (including 5 ICAO-only operators): **ALROSA (`DRU` / `6R`, `MIRNY`)**, **Air Arabia Dammam (`DSB` / `4P`, launched 2026)**, **Dassault Falcon Service (`DSO`, `DASSAULT`)**, **Star Aviation Algeria (`DST`, `STAR AVIATION`)**, **Divi Divi Air (`DVR` / `3R`, `DIVI AIR`)**, **Empire Aviation San Marino (`DWC`, `SMOOTH`)**, **DAS Private Jets (`DWW`, `PRIVATE JET`)**, and **Yazd Airways (`DZD`, `YAZD AIRWAYS`)** (alongside existing vault entries `DTA`, `DTH`, `DTL`, `DTR`, and `DWI`).
  - Excluded dedicated university/training (`DSU` Delta State University), royal/government (`DUB` Dubai Air Wing), blocked (`DZC`), ceased (`DRY` Deraya Air Taxi), and pre-revenue unmanned cargo drone (`DXE` Dronamics).
- **v4.5.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` schema coverage (`818` assigned ICAO telephony callsigns + `SVI` & `DSB` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.5.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `790+` to `820+` airlines.

---

# Afterburner Dispatch Suite v4.4.2 — AvCodes ICAO Sweep: DIG–DRO (800 → 812 Verified Operators)

### What's New in v4.4.2
- **Global Fleet Vault Expansion (`812 / 812` Operators Verified w/ First-Class Callsigns):**
  - Added 12 newly verified active operators from AvCodes ICAO Designators `DIG`–`DRO` (including 7 ICAO-only operators and 1 `[Helicopter-Only]` HEMS operator): **PassionAir (`DIG` / `OP`, `DAC AIR`)**, **Flyyo / Aerro Direkt (`DIR` / `4D`, `DIREKT WINGS`)**, **Air Djibouti (`DJI` / `DJ`, `DELTA JULIET`)**, **Dreamline Aviation (`DLX`, `DREAMLINE`)**, **Air Independence (`DLY`, `DAILY`)**, **GetJet Airlines Latvia (`DML` / `GJ*`, `DREAMLAND`)**, **Panorama Jets / Helidosa (`DMR`, `HELIDOSA`)**, **Diamond Sky (`DMS`, `DIAMOND`)**, **Norsk Luftambulanse `[Helicopter-Only]` (`DOC`, `HELIDOC`)**, **Best Jets International (`DOW`, `DOWNTOWN`)**, **Air Congo (`DRC` / `4H`, `LEO PARC`)**, and **Omni Air Transport (`DRL`, `DRILLER`)**.
  - Excluded dedicated training schools/flying clubs (`DMN`, `DON`, `DRF`), military/government/police/OEM/lessor/blocked entries (`DLN`, `DMD`, `DNN`, `DNY`, `DOD`, `DOG`, `DOI`, `DOJ`, `DOR`, `DOS`, `DPC`, `DPH`, `DPL`, `DPS`), and suspended/insolvent `DNA` Dan Air Romania (Nov 2026).
  - Paired with `AfterburnerServer v3.4.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.4.1 — AvCodes ICAO Sweep: DAB–DIG (790 → 800 Verified Operators — 800 Milestone!)

### What's New in v4.4.1
- **Global Fleet Vault Expansion (`800 / 800` Operators Verified w/ First-Class Callsigns — 800 Milestone!):**
  - Added 10 newly verified active operators from AvCodes ICAO Designators `DAB`–`DIG` (including 8 ICAO-only operators and 1 `[Helicopter-Only]` offshore/EMS operator): **4 Airways (`DAK`, `DUCK AIRWAYS`)**, **Daallo Airlines (`DAO` / `D3`, `DALO AIRLINES`)**, **Compagnie Africaine d'Aviation / flyCAA (`DBP` / `BU`, `AFRICAN`)**, **DC Aviation Al-Futtaim (`DCF`, `DESERT STAR`)**, **DC Aviation (`DCS`, `TWIN STAR`)**, **DC Aviation Malta (`DCW`, `MALTA STAR`)**, **Aeropartner (`DFC`, `DARK BLUE`)**, **Avincis Aviation Sweden (`DFL`, `MEDIFLIGHT`)**, **Dasnair (`DGX`, `DASNA`)**, and **DAP Helicópteros `[Helicopter-Only]` (`DHE`, `HELIDAP`)**.
  - Excluded military/police/OEM/software/corporate/blocked entries (`DAB`, `DAF`, `DAR`, `DCM`, `DCN`, `DCX`, `DCZ`, `DEF`, `DEV`, `DGC`, `DGP`, `DHC`).
  - Paired with `AfterburnerServer v3.4.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.4.0 — Full ICAO Letter C Completion & Clean-Up Milestone (790 Verified Operators)

### What's New in v4.4.0
- **Full ICAO Letter `C` Sweep Complete (`CAA`–`CZZ`) — `790 / 790` Verified Operators w/ First-Class Callsigns:**
  - Added the final 2 newly verified active Letter `C` operators from AvCodes `CYE`–`CZZ`: **ATI Jet (`CYO`, `COYOTE` — 25 Learjet aircraft)** and **Cally Air (`CYX`, `CANAAN` — CRJ900, CRJ1000 & B737-300)** (alongside existing vault entries `CYF` TUS Airways, `CYP` Cyprus Airways, and `CYZ` China Postal Airlines; `CZA`–`CZZ` are all blocked; excluded flight-training/tiny/inactive `CYE`, `CYN`, `CYS`, `CYT`).
- **v4.4.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` field coverage (`789` assigned ICAO telephony callsigns + `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.4.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `725+` to `790+` airlines.

---

# Afterburner Dispatch Suite v4.3.5 — AvCodes ICAO Sweep: CTA–CYE (774 → 788 Verified Operators)

### What's New in v4.3.5
- **Global Fleet Vault Expansion (`788 / 788` Operators Verified w/ First-Class Callsigns):**
  - Added 14 newly verified active operators from AvCodes ICAO Designators `CTA`–`CYE` (including 9 ICAO-only operators): **Cutter Aviation (`CTF`, `CUTTER FLIGHT`)**, **Tianjin Air Cargo (`CTJ` / `HT`, `TIANJIN CARGO`)**, **Central Air Southwest (`CTL`, `CENTRAL COMMUTER`)**, **Cargo Three (`CTW` / `C3*`, `THIRD CARGO`)**, **Cubana de Aviación (`CUB` / `CU`, `CUBANA`)**, **Coulson Aviation (`CUL`, `COULSON`)**, **Air Chathams (`CVA` / `3C`, `CHATHAM`)**, **Cavok Air (`CVK`, `CARGO LINE`)**, **CanWest Air (`CWA`, `CAN WEST`)**, **Wing Aviation (`CWG`, `CLEAR WING`)**, **Air Marshall Islands (`CWM`, `AIR MARSHALL`)**, **Crown Airlines (`CWN` / `FQ`, `CROWN AIRLINES`)**, **Woodgate Aviation (`CWY`, `CAUSEWAY`)**, and **Comlux Aruba (`CXB`, `STARLUX`)**.
  - Excluded dedicated training schools (`CXK` ATP Flight School), military/government/OEM/corporate/museum entries (`CTM`, `CVF`, `CVR`, `CWH`, `CWL`, `CWP`), and duplicate `CVU` (already covered under `EGJ` Grand Canyon Airlines).
  - Paired with `AfterburnerServer v3.3.5` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.3.4 — AvCodes ICAO Sweep: COJ–CTA (759 → 774 Verified Operators)

### What's New in v4.3.4
- **Global Fleet Vault Expansion (`774 / 774` Operators Verified w/ First-Class Callsigns):**
  - Added 15 newly verified active operators from AvCodes ICAO Designators `COJ`–`CTA` (including 12 ICAO-only operators): **SC Aviation (`COL`, `COLONY`)**, **Phenix Jet Cayman (`CPJ`, `DRAGON EYE`)**, **Caspian Airlines (`CPN`, `CASPIAN`)**, **Corporate Air (`CPT`, `AIR SPUR`)**, **Air Corporate (`CPV`, `AIRCORPORATE`)**, **Cronos Airlines (`CRA` / `C8*`, `CRONOS`)**, **Camair-Co (`CRC` / `QC*`, `CAMAIRCO`)**, **Jet OUT (`CRE`, `CREAM CITY`)**, **Costa Rica Green Airways (`CRG`, `GREENAIR`)**, **Carson Air (`CRN`, `CARSON`)**, **Acropolis Aviation (`CRV`, `ACROPOLIS`)**, **21 Air (`CSB` / `2I*`, `CARGO SOUTH`)**, **CSI Aviation (`CSI`, `SANDIA`)**, **Castle Aviation (`CSJ`, `CASTLE`)**, and **Shoreline Aviation (`CST`, `SHORELINE`)**.
  - Excluded dedicated training schools/simulators (`CQC`, `CSR`) and military/government/NGO/corporate-only/software/blocked entries (`CON`, `COR`, `COW`, `CPK`, `CPU`, `CRF`, `CRR`, `CRY`).
  - Paired with `AfterburnerServer v3.3.4` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.3.3 — AvCodes ICAO Sweep: CIG–COJ (751 → 759 Verified Operators)

### What's New in v4.3.3
- **Global Fleet Vault Expansion (`759 / 759` Operators Verified w/ First-Class Callsigns):**
  - Added 8 newly verified active operators from AvCodes ICAO Designators `CIG`–`COJ` (including 7 ICAO-only operators): **Cinnamon Air (`CIN` / `C7`, `CINNAMON`)**, **Caverton Helicopters (`CJR`, `CAVERTON AIR`)**, **Centreline AV (`CLF`, `CLIFTON`)**, **Clemens Aviation (`CLS`, `CLEMENS`)**, **Clay Lacy Aviation (`CLY`, `LACY`)**, **CALSTAR Air Medical Services (`CMD`, `CALSTAR MED`)**, **CAMEX Adria Airlines (`CMM`, `CAMEX ADRIA`)**, and **Sunwest Aviation (`CNK`, `CHINOOK`)**.
  - Excluded dedicated flight schools/aeroclubs (`CNA` Canavia Flight School, `CLP`, `COH`), military/regulators/banks/OEMs/lessors (`CIL`, `CIV`, `CKJ`, `CLB`, `CMB`, `CMC`, `CME`, `CMF`, `CNV`, `CNP`), and ceased/merged `CNM` Air China Inner Mongolia (re-integrated into Air China Oct 2025).
  - Paired with `AfterburnerServer v3.3.3` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.3.2 — AvCodes ICAO Sweep: CEF–CIG (739 → 751 Verified Operators — 750+ Milestone!)

### What's New in v4.3.2
- **Global Fleet Vault Expansion (`751 / 751` Operators Verified w/ First-Class Callsigns — 750+ Milestone!):**
  - Added 12 newly verified active operators from AvCodes ICAO Designators `CEF`–`CIG` (alongside existing vault entries `CGN` Air Changan and `CHB` China West Air; including 8 ICAO-only operators and 3 `[Helicopter-Only]` charter/SAR/offshore operators): **CEGA Aviation (`CEG`, `CEGA`)**, **Central Helicopter Service `[Helicopter-Only]` (`CEH`, `CENTRAL HELI`)**, **Ceiba Intercontinental (`CEL` / `C2`, `CEIBA LINE`)**, **Cosmopolitan Air Operations (`CER`, `COSMER`)**, **Cargo Air (`CGF`, `CLEVER`)**, **Air Guilin (`CGH` / `GT`, `WELKIN`)**, **Bristow Ireland `[Helicopter-Only]` (`CGI`, `COASTGUARD IRELAND`)**, **SolitAir Cargo (`CGS` / `SH*`, `GLOBAL SOUTH`)**, **Colorful Guizhou Airlines (`CGZ` / `GY`, `COLORFUL`)**, **China Ocean Helicopter `[Helicopter-Only]` (`CHC`, `CHINA HELICOPTER`)**, **Channel Island Aviation (`CHN`, `CHANNEL`)**, and **Sirius-Aero (`CIG` / `SA*`, `SIRIUS AERO`)**.
  - Excluded dedicated flight schools/colleges/aeroclubs (`CBN`, `CDQ`, `CDT`, `CGE`, `CGV`, `CHF`), civil aviation authorities/military/air forces/coast guards/OEMs (`CAA`, `CAP`, `CBA`, `CBD`, `CBY`, `CCG`, `CCJ`, `CCS`, `CCZ`, `CDR`, `CEF`, `CFC`, `CFD`, `CFI`, `CFR`, `CFU`, `CGD`), and defunct/rebranded entries (`CDI` renamed to Loong Air, `CBX` ceased operations).
  - Paired with `AfterburnerServer v3.3.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.3.1 — AvCodes ICAO Sweep: CAA–CEF (728 → 739 Verified Operators)

### What's New in v4.3.1
- **Global Fleet Vault Expansion (`739 / 739` Operators Verified w/ First-Class Callsigns):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `CAA`–`CEF` (including 7 ICAO-only operators and 1 `[Helicopter-Only]` charter operator): **Cardig Air (`CAD` / `7D`, `CARDIG AIR`)**, **Air Caraïbes Atlantique (`CAJ`, `CAR LINE`)**, **Southwest Aircraft Charter (`CAK`, `CACTUS`)**, **Copenhagen Airtaxi (`CAT`, `AIRCAT`)**, **CAT Aviation (`CAZ`, `EUROCAT`)**, **SkyShare (`CBC`, `SKY SHARE`)**, **JH Transportation (`CBE`, `CRUCIBLE`)**, **GX Airlines / Guangxi Beibu Gulf Airlines (`CBG` / `GX`, `GREEN CITY`)**, **Dalian Airlines (`CCD`, `XIANGJIAN`)**, **Cedar Executive (`CDX`, `CEDAREX`)**, and **HeliAviation `[Helicopter-Only]` (`CDY`, `CADDY`)**.
  - Excluded dedicated training schools/universities/aeroclubs (`CBN`, `CDQ`, `CDT`), civil aviation authorities/air forces/OEMs/blocked entries (`CAA`, `CAP`, `CBA`, `CBD`, `CBY`, `CCG`, `CCJ`, `CCS`, `CCZ`, `CDR`, `CEF`), and defunct/rebranded entries (`CDI` renamed to Loong Air, `CBX` ceased operations).
  - Paired with `AfterburnerServer v3.3.1` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.3.0 — Full ICAO Letter B Completion & Clean-Up Milestone (728 Verified Operators)

### What's New in v4.3.0
- **Full ICAO Letter `B` Sweep Complete (`BAA`–`BZZ`) — `728 / 728` Verified Operators w/ First-Class Callsigns:**
  - Added the final 8 newly verified active Letter `B` operators from AvCodes `BTA`–`BZZ` (including 7 ICAO-only operators): **Baron Aviation Services (`BVN`, `SHOW-ME`)**, **ACM Air Charter (`BVR`, `BAVARIAN`)**, **Berjaya Air (`BVT` / `J8`, `BERJAYA`)**, **Blue Wing Airlines (`BWI`, `BLUE TAIL`)**, **Redding Aero Enterprises (`BXR`, `BOXER`)**, **Berry Aviation (`BYA`, `BERRY`)**, **Zenith Aviation (`BZE`, `ZENSTAR`)**, and **Fresh Air Aviation (`BZY`, `BREEZY`)** (alongside existing vault entries `BTI`, `BTK`, `BTN`, `BTQ`, `BTZ`, `BUC`, `BWA`, and `BYD`).
  - Excluded dedicated training schools/colleges (`BTM`, `BYF`, `BZQ`) and military/OEM/corporate/blocked entries (`BTB`, `BTU`, `BTX`, `BUG`, `BUS`, `BWY`, `BZC`, `BZZ`).
- **v4.3.0 Clean-Up & Parity Verification:**
  - Confirmed 100% first-class `callsign` field coverage (`727` assigned ICAO telephony callsigns + `SVI` unassigned), zero duplicate normalized names, zero malformed cabin layouts, zero dedicated training schools, and 100% 3-letter ICAO parity with **`AfterburnerServer v3.3.0`**.
  - Updated Subfleet Creator & Standardizer operator filter placeholder from `680+` to `725+` airlines.

---

# Afterburner Dispatch Suite v4.2.5 — AvCodes ICAO Sweep: BNI–BSW (707 → 720 Verified Operators)

### What's New in v4.2.5
- **Global Fleet Vault Expansion (`720 / 720` Operators Verified w/ First-Class Callsigns):**
  - Added 13 newly verified active operators from AvCodes ICAO Designators `BNI`–`BSW` (including 6 ICAO-only operators and 1 `[Helicopter-Only]` offshore/SAR charter operator): **Berniq Airways (`BNL` / `NB`, `MANARA`)**, **Babcock Scandinavian AirAmbulance (`BNO`, `NORSE`)**, **TAB Cargo (`BOL` / `2L*`, `BOL`)**, **Haute Aviation (`BOM`, `BATMAN`)**, **Braspress Air Cargo (`BPC` / `3B*`, `BRASPRESS`)**, **BASe Airlines (`BPS` / `RP`, `BASE`)**, **AXIS Aviation Austria (`BQB`, `ICE`)**, **Bridges Air Cargo (`BRD` / `5B`, `BRIDGES`)**, **Star Air Cargo (`BRH`, `BRIGHTSTAR`)**, **2Excel Aviation (`BRO`, `BROADSWORD`)**, **Buraq Air (`BRQ` / `UZ`, `BURAQAIR`)**, **British International Helicopter Services `[Helicopter-Only]` (`BRT`, `BRITISH`)**, and **AeroStan (`BSC` / `KW*`, `BIG SHOT`)**.
  - Excluded dedicated training schools/universities/aeroclubs (`BPH`, `BPX`, `BRW`, `BSM`, `BSO`, `BSU`) and military/police/OEM/corporate entries (`BOE`, `BOG`, `BPO`, `BRI`, `BRK`, `BRS`).
  - Paired with `AfterburnerServer v3.2.5` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.2.4 — AvCodes ICAO Sweep: BJF–BNH (702 → 707 Verified Operators)

### What's New in v4.2.4
- **Global Fleet Vault Expansion (`707 / 707` Operators Verified w/ First-Class Callsigns):**
  - Added 5 newly verified active operators from AvCodes ICAO Designators `BJF`–`BNH` (including 2 ICAO-only operators): **Beijing Airlines (`BJN`, `AIR JINGHUA`)**, **BankAir (`BKA`, `BANKAIR`)**, **Aero / USAC Airways 695 (`BLK` / `5E`, `AERO BLACK`)**, **TUIfly Nordic (`BLX` / `6B*`, `BLUESCAN`)**, and **Bemidji Aviation (`BMJ` / `CH*`, `BEMIDJI`)**.
  - Excluded dedicated training schools (`BKH`, `BKN`, `BLD`, `BLT`, `BNF`), government/corporate/ground-handling/OEMs (`BKB`, `BLG`, `BLI`, `BMW`, `BMX`, `BNG`), and defunct entries (`BKK`, `BLF`).
  - Paired with `AfterburnerServer v3.2.4` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.2.3 — AvCodes ICAO Sweep: BED–BJC (691 → 702 Verified Operators — 700+ Milestone!)

### What's New in v4.2.3
- **Global Fleet Vault Expansion (`702 / 702` Operators Verified w/ First-Class Callsigns — 700+ Milestone!):**
  - Added 11 newly verified active operators from AvCodes ICAO Designators `BED`–`BJC` (including 9 ICAO-only operators and 2 `[Helicopter-Only]` offshore charter operators): **SD Aviation (`BEJ`, `BEEJET`)**, **Fly Air41 Airways (`BER`, `BERLIN`)**, **Air Nunavut (`BFF`, `AIR BAFFIN`)**, **Airbus Transport International (`BGA` / `4Y*`, `BELOUGA`)**, **Bridger Aerospace (`BGR`, `BRIDGER`)**, **Bangkok Helicopter Services (`BHD`, `BANGKOK DUSIT`)**, **Bristow Helicopters UK `[Helicopter-Only]` (`BHL`, `BRISTOW`)**, **Bristow Helicopters Nigeria `[Helicopter-Only]` (`BHN`, `BRISTOW HELICOPTERS`)**, **Bighorn Airways (`BHR`, `BIGHORN`)**, **Alphaland Aviation (`BIC` / `0A`, `BALESIN`)**, and **Bioflight (`BIO`, `BIOFLIGHT`)**.
  - Excluded dedicated training schools (`BFM`, `BFS`, `BFT`, `BGB`), military/government/corporate-only (`BEM`, `BEN`, `BFA`, `BFD`, `BFW`, `BGF`, `BIN`), and defunct/consolidated entries (`BHO`, `BHZ`).
  - Paired with `AfterburnerServer v3.2.3` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.2.2 — AvCodes ICAO Sweep: BAA–BEC (684 → 691 Verified Operators)

### What's New in v4.2.2
- **Global Fleet Vault Expansion (`691 / 691` Operators Verified w/ First-Class Callsigns):**
  - Added 7 newly verified active operators from AvCodes ICAO Designators `BAA`–`BEC` (including 6 ICAO-only operators and 1 `[Helicopter-Only]` offshore charter operator): **Baker Aviation (`BAJ`, `BAKER AVIATION`)**, **Abu Dhabi Aviation (`BAR`, `BARAKAH`)**, **Eastern Air Express (`BBQ`, `EASTERN EXPRESS`)**, **Bel Air Aviation `[Helicopter-Only]` (`BBX`, `BLUEBEL`)**, **Blue Bird Aviation Kenya (`BBZ`, `COBRA`)**, **Deer Jet Beijing (`BDJ`, `CROWN JET`)**, and **Badr Airlines (`BDR` / `J4`, `BADR AIR`)**.
  - Excluded military/government/regulators/OEMs/training schools (`BAF`, `BAH`, `BAN`, `BAX`, `BBA`, `BBN`, `BCG`, `BDF`, `BDG`, `BDI`, `BDN`, `BEC`) and ceased/grounded operators (`BAV`, `BBB`).
  - Paired with `AfterburnerServer v3.2.2` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.2.1 — Full Vault Callsigns + Subfleet Creator & Fixer Callsign Support

### What's New in v4.2.1
- **First-Class `callsign` Field Across Entire Fleet Vault (`684 / 684` Operators):**
  - Added a dedicated `callsign` property to every operator record in `fleet_presets.dat` (`ABFV01` & `ABFV02`), populating all verified ICAO telephony callsigns (`683` active callsigns + `SVI` with no assigned ICAO telephony), and normalized Buffalo Airways (`BFL`) IATA to `J0*`.
  - All future operators added to the vault will include this dedicated `callsign` field natively.
- **Subfleet Creator & Subfleet Fixer (Standardizer) Callsign Integration:**
  - Exposed `callsign` on every operator returned by `SubfleetCreatorService::getOperatorDirectory()` (both DRM Client and Standalone `.abx` vault).
  - Added editable **Callsign** inputs in both **Mode 1 (Subfleet Creator)** and **Mode 2 (Existing Subfleet Standardizer & Cabin Layout Fixer)**, auto-populated on preset selection and wired directly to live preview / re-apply syntax.
  - Added **`{OP_CALLSIGN}`**, **`{CALLSIGN}`**, and **`{AIRLINE_CALLSIGN}`** syntax tokens (supporting `:upper` / `:lower` modifiers) for both subfleet `type` and `name` templates.
  - Enabled searching/filtering presets by **callsign** (e.g. `Speedbird`, `Shamrock`, `Springbok`) and displayed callsigns in operator dropdowns, preset revision strips, and the Step-by-Step Cabin Fare Wizard header.
- **Matched Companion Release:** Paired with **`AfterburnerServer v3.2.1`**.

---

# Afterburner Dispatch Suite v4.2.0 — Full ICAO Letter A Completion & Vault Clean-Up Milestone (684 Verified Operators)

### What's New in v4.2.0
- **Full ICAO Letter `A` Sweep Complete (`AAA`–`AZZ`) + Full 0–Z IATA Sweep (`684 / 684` Deduplicated Verified Operators):**
  - Added the final 4 active verified Letter `A` operators from AvCodes `AZO`–`AZZ`: **Silk Way Airlines (`AZQ` / `ZP*`)**, **Aviacon Zitotrans (`AZS` / `ZR*`)**, **Air Zimbabwe (`AZW` / `UM`)**, and **Aztec Airways (`AZY` / `AJ`)** (alongside existing vault entries `AZO`, `AZP`, `AZU`, and `AZV`; excluded inactive `AZT` Azimut S.A. and defunct `AZZ` Azza Transport).
- **Major Vault Clean-Up & Deduplication Pass:**
  - Consolidated legacy duplicate `AKLAK_AIR` into official ICAO **`AKK`** (`Aklak Air`).
  - Merged legacy pre-rebrand `VLH` fleet configurations (`A220-300`, `A319 V1/V2`, `A320neo`) into official current ICAO **`LHX`** (`Lufthansa City Airlines`) and removed `VLH`.
  - Corrected 3 stale/colliding IATA codes to match current AvCodes data: **`WSG`** Wasaya Airways (`WT` → `WP`), **`HARBOUR_AIR`** Harbour Air Seaplanes (`H3` → `YB`), and **`PAG`** Perimeter Aviation (`4B` → `JV`).
  - Confirmed zero duplicate normalized operator names, zero empty/malformed cabin definitions, and zero dedicated training schools across all `684` entries.
- **Version Bump & Server Parity:** Bumped Dispatch Suite to **`v4.2.0`**, paired with **`AfterburnerServer v3.2.0`** (`MasterAirlines.php` deduplicated and synced to 100% vault parity).

---

# Afterburner Dispatch Suite v4.1.35 — AvCodes ICAO Sweep: ATV–AZJ / Letter A Complete! (666 → 682 Verified Operators)

### What's New in v4.1.35
- **Global Fleet Vault Expansion (`682 / 682` Operators Verified, Current Data Only — Letter `A` ICAO Sweep Complete!):**
  - Added 16 newly verified active operators from AvCodes ICAO Designators `ATV`–`AZJ` (including 7 ICAO-only operators and 2 `[Helicopter-Only]` on-demand charter operators): **Avanti Air (`ATV` / `4A*`)**, **Smartavia (`AUL` / `5N`)**, **FLYONE Asia (`AUV` / `7Q`)**, **Avia Traffic Company (`AVJ` / `YK`)**, **Air Vanuatu (`AVN` / `NF`)**, **Avianca Express (`AVR` / `EX`)**, **Aerowest (`AWH`)**, **Airwork New Zealand (`AWK`)**, **Arab Wings (`AWS`)**, **Sylt Air (`AWU` / `7E`)**, **Anguilla Air Services (`AXL` / `Q3`)**, **Air X Charter (`AXY`)**, **Ascend Airways Malaysia (`AYG` / `AU*`)**, **Arcus Air (`AZE`)**, **Air Zermatt `[Helicopter-Only]` (`AZF`)**, and **ASG Helicopter Services `[Helicopter-Only]` (`AZH`)**.
  - Excluded dedicated training schools/academies/aeroclubs (`AUB`, `AUE`, `AVL`, `AVQ`, `AVX`, `AWY`, `AXP`, `AYA`, `AYR`), military/regulators/R&D (`AUH`, `AUU`, `AWX`, `AYB`), and ceased/merged `ATX` AirSWIFT (merged into Cebgo Jul 1, 2026).
  - Paired with `AfterburnerServer v3.1.29` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.1.34 — AvCodes ICAO Sweep: AOP–ATU (654 → 666 Verified Operators)

### What's New in v4.1.34
- **Global Fleet Vault Expansion (`666 / 666` Operators Verified, Current Data Only — No Dedicated Training Schools):**
  - Added 12 newly verified active operators from AvCodes ICAO Designators `AOP`–`ATU` (including 8 ICAO-only operators): **Airpac Airlines (`APC`)**, **Alpine Airlines (`APN`)**, **Naljets (`APX`)**, **Arik Air (`ARA` / `W3`)**, **LATAM Airlines Colombia (`ARE` / `4C`)**, **Airlec Air Espace (`ARL`)**, **Aeronexus Corporate (`ARN` / `RN*`)**, **Airco Aircraft Charters (`ARQ`)**, **Aruba Airlines (`ARU` / `AG`)**, **Air Spray (`ASB`)**, **AirSprint (`ASP`)**, and **CTR Atmospherica Jets (`ATJ`)**.
  - Excluded dedicated training schools (`AOS` Aeros Flight Training, `ASI` AeroGuard), military/OEMs/associations (`ASF`, `ASY`, `ATA`, `ATR`), and surrendered-AOC `ATL` Atlas Air Service (May 2026).
  - Paired with `AfterburnerServer v3.1.28` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.1.33 — On-Demand Helicopter Charter Backfill (647 → 654 Verified Operators)

### What's New in v4.1.33
- **Global Fleet Vault Expansion (`654 / 654` Operators Verified, Current Data Only — No Dedicated Training Schools):**
  - **On-Demand Helicopter Charter Backfill (7 operators):** Added **Air-Glaciers `[Helicopter-Only]` (`AGV`)**, **Ascent Helicopters `[Helicopter-Only]` (`AHC`)**, **Aspen Helicopters (`AHF`, mixed helicopter & fixed-wing)**, **AEROHELI International `[Helicopter-Only]` (`AIW`)**, **Airlift A.S. `[Helicopter-Only]` (`ALI`)**, **Bristow Group `[Helicopter-Only]` (`BTZ` / `L9*`)**, and **Sky Shuttle Helicopters `[Helicopter-Only]` (`EMU` / `E3`)**.
  - **Strict No-Training-Schools Audit:** Verified zero dedicated flight training schools across the entire 654-operator vault (excluded `AHT` HTA Helicopteros EASA flight school and all dedicated flight academies).
  - Paired with `AfterburnerServer v3.1.27` (`MasterAirlines.php` synced).

---

# Afterburner Dispatch Suite v4.1.32 — AvCodes ICAO Sweep: AJS–AOP + Scheduled Helicopter-Only Backfill (634 → 647 Verified Operators)

### What's New in v4.1.32
- **Global Fleet Vault Expansion (`647 / 647` Operators Verified, Current Data Only):**
  - **Scheduled Helicopter-Only Operators Backfill (`[Helicopter-Only]`):** Added **Heli Securite (`HLI` / `HS`)** and **Héli Air Monaco (`MCM` / `YO`)** (both operating active 2026 scheduled Riviera helicopter routes; Sky Shuttle `EMU` suspended scheduled flights Sep 1, 2026).
  - **AvCodes ICAO `AJS`–`AOP` Additions (11 operators):** Added **Aklak Air (`AKK`)**, **Air Kiribati (`AKL` / `IK`)**, **Alkan Air (`AKN`)**, **Alliance Executive Jets (`ALE`)**, **Ameriflight (`AMF`)**, **ATSA Airlines (`AMP` / `4A`)**, **Armenia Airways (`AMW` / `6A`)**, **Aero Nomad Airlines (`ANK` / `KA`)**, **Andes Líneas Aéreas (`ANS` / `O4`)**, **Air North (`ANT` / `4N`)**, and **Avcon Jet (`AOJ`)**.
  - Paired with `AfterburnerServer v3.1.26` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.31 — AvCodes ICAO Sweep: AEP–AJS (625 → 634 Verified Operators)

### What's New in v4.1.31
- **Global Fleet Vault Expansion (`634 / 634` Operators Verified, Current Data Only):**
  - Added 9 newly verified active operators from AvCodes ICAO Designators `AEP`–`AJS` (including 5 ICAO-only operators): **Alaska Central Express (`AER` / `KO`)**, **Aegean Executive (`AEW`)**, **Ariana Afghan Airlines (`AFG` / `FG`)**, **Angel MedFlight (`AGM`)**, **ASL B.V. (`AGR`)**, **SkyAir / Sky Capital Airlines (`AHW` / `S8*`)**, **American Jet (`AJB`)**, **Astonjet (`AJD`)**, and **Allied Air (`AJK` / `4W*`)**.
  - Paired with `AfterburnerServer v3.1.25` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.30 — AvCodes ICAO Sweep: AAA–AEP (610 → 625 Verified Operators)

### What's New in v4.1.30
- **Global Fleet Vault Expansion (`625 / 625` Operators Verified, Current Data Only):**
  - Added 15 newly verified active operators from AvCodes ICAO Designators `AAA`–`AEP` (including 7 ICAO-only operators): **Luxaviation Belgium (`AAB`)**, **ABS Jets (`ABP`)**, **Airblue (`ABQ` / `PA`)**, **ASL Airlines Ireland (`ABR` / `5H`)**, **FlyGabon / Afrijet (`ABS` / `J7`)**, **ASL Airlines UK (`ABV`)**, **Nantucket Airlines (`ACK`)**, **AerCaribe Cargo (`ACL` / `JK`)**, **Azul Conecta (`ACN` / `2F*`)**, **Astral Aviation (`ACP` / `8V*`)**, **Antonov Airlines (`ADB`)**, **Aero-Dienst (`ADN`)**, **Air Arabia Abu Dhabi (`ADY` / `3L`)**, **Airest (`AEG`)**, and **Amelia International (`AEH` / `NL`)**.
  - Paired with `AfterburnerServer v3.1.24` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.29 — AvCodes Full 0–Z Sweep Complete (591 → 610 Verified Operators)

### What's New in v4.1.29
- **Global Fleet Vault Expansion (`610 / 610` Operators Verified, Current Data Only — 600+ Milestone & Full 0–9 / A–Z Sweep Complete!):**
  - Added 19 newly verified current operators from AvCodes IATA Designators beginning with `Z`: **Norse Atlantic UK (`UBT` / `Z0`)**, **Philippines AirAsia (`APG` / `Z2`)**, **Avion Express Brasil (`AEB` / `Z3*`)**, **CAMEX Airlines (`CMS` / `Z7*`)**, **Sky Angkor Airlines (`SWM` / `ZA`)**, **Air Albania (`ABN` / `ZB`)**, **EWA Air (`EWR` / `ZD`)**, **Eastar Jet (`ESR` / `ZE`)**, **AZUR air (`AZV` / `ZF`)**, **ZIPAIR Tokyo (`TZP` / `ZG`)**, **Shenzhen Airlines (`CSZ` / `ZH`)**, **Regional Express / Rex (`RXA` / `ZL`)**, **Zambia Airways (`AZB` / `ZN`)**, **Paranair (`AZP` / `ZP`)**, **German Airways (`GER` / `ZQ`)**, **Solinair (`SOP` / `ZS`)**, **Titan Airways (`AWC` / `ZT*`)**, **Aerus (`RFD` / `ZV`)**, and **Air Wisconsin (`AWI` / `ZW`)** (excluding non-airline/IT/bus entries `ZJ` ARINC Direct and `ZK` HZMB Shuttle Bus).
  - Paired with `AfterburnerServer v3.1.23` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.28 — AvCodes Current Data Sync (563 → 591 Verified Operators)

### What's New in v4.1.28
- **Global Fleet Vault Expansion (`591 / 591` Operators Verified, Current Data Only):**
  - Added 28 newly verified current operators from AvCodes IATA Designators beginning with `X` & `Y`: **TUIfly Germany (`TUI` / `X3*`)**, **Air Europa Express (`OVA` / `X5*`)**, **Challenge Air Cargo Malta (`CHZ` / `X6`)**, **Challenge Airlines BE (`CHG` / `X7`)**, **Avion Express (`NVD` / `X9`)**, **Corendon Airlines (`CAI` / `XC`)**, **Thai AirAsia X (`TAX` / `XJ`)**, **Air Corsica (`CCM` / `XK`)**, **LATAM Airlines Ecuador (`LNE` / `XL`)**, **Texel Air (`XLR` / `XL*`)**, **Zimex Aviation (`IMX` / `XM*`)**, **Mexicana de Aviación (`MXA` / `XN`)**, **SunExpress (`SXS` / `XQ*`)**, **Corendon Airlines Europe (`CXI` / `XR`)**, **flynas (`KNE` / `XY`)**, **Aeroitalia (`AEZ` / `XZ`)**, **Air Century (`CEY` / `Y2`)**, **NordStar Airlines (`TYA` / `Y7`)**, **Suparna Airlines (`YZR` / `Y8`)**, **Yamal Airlines (`LLM` / `YC`)**, **Ascend Airways (`SYG` / `YD`)**, **YTO Cargo Airlines (`HYT` / `YG`)**, **Air Premia (`APZ` / `YP`)**, **TAR Aerolíneas (`LCT` / `YQ`)**, **Grand Canyon Airlines (`EGJ` / `YR`)**, **Yeti Airlines (`NYT` / `YT`)**, **euroAtlantic Airways (`MMZ` / `YU`)**, and **Mesa Airlines (`ASH` / `YV`)** (alongside existing vault entries `JSX`, `VXP`, `VOI`, `CRQ`, `ANE`, and `RPA`).
  - Paired with `AfterburnerServer v3.1.22` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.27 — AvCodes Current Data Sync (536 → 563 Verified Operators)

### What's New in v4.1.27
- **Global Fleet Vault Expansion (`563 / 563` Operators Verified, Current Data Only):**
  - Added 27 newly verified current operators from AvCodes IATA Designators beginning with `V` & `W`: **Carpatair (`KRP` / `V3`)**, **Aerovías DAP (`DAP` / `V5`)**, **Volotea (`VOE` / `V7`)**, **Aleutian Airways / Sterling Airways (`SRY` / `VC`)**, **Clic Air (`EFY` / `VE`)**, **AJet (`TKJ` / `VF`)**, **VietJet Air (`VJC` / `VJ`)**, **Lufthansa City Airlines (`LHX` / `VL`)**, **Vietnam Airlines (`HVN` / `VN`)**, **Cabo Verde Airlines (`TCV` / `VR`)**, **Air Tahiti (`VTA` / `VT`)**, **Vietravel Airlines (`VAG` / `VU`)**, **Thai Vietjet Air (`TVJ` / `VZ`)**, **Wizz Air Malta (`WMT` / `W4`)**, **Wizz Air UK (`WUK` / `W9`)**, **RwandAir (`RWD` / `WB`)**, **Modern Logistics (`MWM` / `WD`)**, **White Airways (`WHT` / `WI`)**, **JetSMART Argentina (`JES` / `WJ`)**, **Edelweiss Air (`EDW` / `WK`)**, **National Jet Express (`JTE` / `WO*`)**, **Swiftair (`SWT` / `WT`)**, **Western Air (`WST` / `WU`)**, **FlyNamibia (`FLN` / `WV`)**, **CityJet (`BCY` / `WX`)**, **Oman Air (`OMA` / `WY`)**, and **Red Wings Airlines (`RWZ` / `WZ`)** (alongside existing vault entries `VOZ`, `VIV`, `VIR`, `VLG`, `WZZ`, `CJT`, `KLC`, `WIF`, `WIA`, `SWA`, `WSG`, `WEN`, and `WJA`).
  - Paired with `AfterburnerServer v3.1.21` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.26 — AvCodes Current Data Sync (505 → 536 Verified Operators)

### What's New in v4.1.26
- **Global Fleet Vault Expansion (`536 / 536` Operators Verified, Current Data Only):**
  - Added 31 newly verified current operators from AvCodes IATA Designators beginning with `T` & `U`: **West Atlantic Sweden (`SWN` / `T2`)**, **Turkmenistan Airlines (`TUA` / `T5`)**, **Twin Jet (`TJT` / `T7`)**, **TUI fly Belgium (`JAF` / `TB`)**, **Air Tanzania (`ATC` / `TC`)**, **Braathens Regional Airways (`BRX` / `TF*`)**, **Raya Airways (`RMY` / `TH`)**, **Tailwind Airlines (`TWI` / `TI*`)**, **Airnorth (`ANO` / `TL*`)**, **LAM Mozambique Airlines (`LAM` / `TM`)**, **Air Tahiti Nui (`THT` / `TN`)**, **Transavia France (`TVF` / `TO`)**, **Tunisair (`TAR` / `TU`)**, **Tibet Airlines (`TBA` / `TV`)**, **T'way Air (`TWB` / `TW`)**, **Air Caraïbes (`FWI` / `TX`)**, **Air Calédonie (`TPC` / `TY`)**, **Buddha Air (`BHA` / `U4`)**, **SkyUp MT (`SEU` / `U5`)**, **Ural Airlines (`SVR` / `U6`)**, **TUS Airways (`CYF` / `U8`)**, **Myanmar National Airlines (`UBA` / `UB`)**, **LATAM Cargo Chile (`LCO` / `UC`)**, **SriLankan Airlines (`ALK` / `UL`)**, **HK Express (`HKE` / `UO`)**, **Bahamasair (`BHS` / `UP`)**, **Urumqi Air (`CUH` / `UQ`)**, **Uganda Airlines (`UGD` / `UR`)**, **Utair Aviation (`UTA` / `UT`)**, **Air Austral (`REU` / `UU`)**, and **Air Europa (`AEA` / `UX`)** (alongside existing vault entries `THA`, `GPD`, `THY`, `TAP`, `TGW`, `TSC`, `EZY`, `UAL`, and `AUK`).
  - Paired with `AfterburnerServer v3.1.20` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.25 — AvCodes Current Data Sync (488 → 505 Verified Operators)

### What's New in v4.1.25
- **Global Fleet Vault Expansion (`505 / 505` Operators Verified, Current Data Only — 500+ Milestone!):**
  - Added 17 newly verified current operators from AvCodes IATA Designators beginning with `S`: **Azores Airlines (`RZO` / `S4`)**, **Star Air (`SDG` / `S5`)**, **Sunrise Airways (`KSZ` / `S6`)**, **S7 Airlines (`SBI` / `S7`)**, **South African Airways (`SAA` / `SA`)**, **Aircalin (`ACI` / `SB`)**, **Shandong Airlines (`CDG` / `SC`)**, **Tassili Airlines (`DTH` / `SF`)**, **SpiceJet (`SEJ` / `SG`)**, **Thai Lion Air (`TLM` / `SL`)**, **SAS Connect (`SZS` / `SL*`)**, **Air Cairo (`MSC` / `SM`)**, **SATA Air Açores (`SAT` / `SP`)**, **Sundair (`SDR` / `SR`)**, **Corsair International (`CRL` / `SS`)**, **Aeroflot (`AFL` / `SU`)**, and **Somon Air (`SMR` / `SZ`)** (alongside existing vault entries `SDA`, `SAS`, `BEL`, `SIA`, `SVA`, and `SCX`; skipped non-airline/IT/ULD/no-ICAO entries `S0`, `S1` Lufthansa Systems, `S3` SATCO, `SB*`, `SH`, `SO*`, `SW` Swiss Airtainer, and `SX*`).
  - Paired with `AfterburnerServer v3.1.19` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.24 — AvCodes Current Data Sync (473 → 488 Verified Operators)

### What's New in v4.1.24
- **Global Fleet Vault Expansion (`488 / 488` Operators Verified, Current Data Only):**
  - Added 15 newly verified current operators from AvCodes IATA Designators beginning with `R`: **Jordan Aviation (`JAV` / `R5`)**, **DAT LT (`DNU` / `R6*`)**, **7Air Cargo (`TXG` / `R7`)**, **Nepal Airlines (`RNA` / `RA`)**, **Atlantic Airways (`FLI` / `RC`)**, **Aero K Airlines (`EOK` / `RF`)**, **Hong Kong Air Cargo (`HKC` / `RH`)**, **Royal Jordanian (`RJA` / `RJ`)**, **Ryanair UK (`RUK` / `RK`)**, **Eswatini Air (`SZL` / `RN`)**, **TAROM (`ROT` / `RO`)**, **Buzz / Ryanair Sun (`RYS` / `RR*`)**, **Air Seoul (`ASV` / `RS`)**, **Jiangxi Air (`CJX` / `RY`)**, and **SANSA Airlines (`LRS` / `RZ*`)** (alongside existing vault entries `ROU` Air Canada rouge and `RXI` Riyadh Air; excluded non-airline/ULD/IT/no-ICAO entries `R1` Zapways, `R7*`/`R9` Unilode, `RL` Shenzhen Ruihang Travel, and grounded `RU`/`ABW` AirBridgeCargo).
  - Paired with `AfterburnerServer v3.1.18` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.23 — AvCodes Current Data Sync (448 → 473 Verified Operators)

### What's New in v4.1.23
- **Global Fleet Vault Expansion (`473 / 473` Operators Verified, Current Data Only):**
  - Added 25 newly verified current operators from AvCodes IATA Designators beginning with `P` & `Q`: **Air Peace (`APO` / `P4`)**, **Wingo (`RPB` / `P5`)**, **PAL Airlines (`PVL` / `PB`)**, **Pegasus Airlines (`PGT` / `PC`)**, **Bangkok Airways (`BKP` / `PG`)**, **Pakistan International Airlines (`PIA` / `PK`)**, **Canaryfly (`CNF` / `PM`)**, **China West Air (`CHB` / `PN`)**, **Polar Air Cargo (`PAC` / `PO`)**, **SkyUp Airlines (`SQP` / `PQ`)**, **Philippine Airlines (`PAL` / `PR`)**, **Air Niugini (`ANG` / `PX`)**, **LATAM Airlines Paraguay (`LAP` / `PZ`)**, **Maldivian (`DQA` / `Q2`)**, **Volaris Costa Rica (`VOC` / `Q6`)**, **DHL Air Austria (`DHA` / `Q7*`)**, **Citilink Indonesia (`CTV` / `QG`)**, **Ibom Air (`IAN` / `QI`)**, **Akasa Air (`AKJ` / `QP`)**, **Alliance Airlines (`UTY` / `QQ`)**, **Smartwings (`TVS` / `QS`)**, **Avianca Cargo (`TPA` / `QT`)**, **Lao Airlines (`LAO` / `QV`)**, **Qingdao Airlines (`QDA` / `QW`)**, and **Indonesia AirAsia (`AWQ` / `QZ`)** (alongside existing vault entries `XAK`, `POE`, `PDT`, `MLA`, `QFA`, `JZA`, `QTR`, `QXE`, and `BCS`; excluded Bamboo Airways `BAV` which grounded its final aircraft in Nov 2026).
  - Paired with `AfterburnerServer v3.1.17` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.22 — AvCodes Current Data Sync (425 → 448 Verified Operators)

### What's New in v4.1.22
- **Global Fleet Vault Expansion (`448 / 448` Operators Verified, Current Data Only):**
  - Added 23 newly verified current operators from AvCodes IATA Designators beginning with `N` & `O`: **Volaris El Salvador (`VOS` / `N3`)**, **Nolinor Aviation (`NRL` / `N5`)**, **National Airlines (`NCR` / `N8`)**, **Northern Air Cargo (`NAC` / `NC`)**, **Neos (`NOS` / `NO`)**, **Nile Air (`NIA` / `NP`)**, **Hebei Airlines (`HBH` / `NS`)**, **Binter Canarias (`IBB` / `NT`)**, **Japan Transocean Air (`JTA` / `NU`)**, **Air Macau (`AMU` / `NX`)**, **SF Airlines (`CSS` / `O3`)**, **Olympic Air (`OAL` / `OA`)**, **Boliviana de Aviación (`BOV` / `OB`)**, **Oriental Air Bridge (`ORC` / `OC`)**, **Batik Air Malaysia (`MXD` / `OD`)**, **MIAT Mongolian Airlines (`MGL` / `OM`)**, **Nauru Airlines (`RON` / `ON`)**, **Chongqing Airlines (`CQN` / `OQ`)**, **TUI fly Netherlands (`TFL` / `OR`)**, **Croatia Airlines (`CTN` / `OU`)**, **SalamAir (`OMS` / `OV`)**, **Omni Air International (`OAE` / `OY*`)**, and **Asiana Airlines (`AAR` / `OZ`)** (alongside existing vault entries `FCM`, `ANA`, `PGA`, `ANZ`, `JIA`, `SKW`, and `AUA`; skipped AirJapan `AJX` brand suspended Mar 2026 and non-airline/drone entries).
  - Paired with `AfterburnerServer v3.1.16` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.21 — AvCodes Current Data Sync (401 → 425 Verified Operators)

### What's New in v4.1.21
- **Global Fleet Vault Expansion (`425 / 425` Operators Verified, Current Data Only):**
  - Added 24 newly verified current operators from AvCodes IATA Designators beginning with `L` & `M`: **Lynden Air Cargo (`LYC` / `L2`)**, **LATAM Cargo Colombia (`LAE` / `L7`)**, **Air Hong Kong (`AHK` / `LD*`)**, **Contour Airlines (`VTE` / `LF`)**, **Luxair (`LGL` / `LG`)**, **Jin Air (`JNA` / `LJ`)**, **LEVEL (`LVL` / `LL`)**, **LATAM Airlines Peru (`LPE` / `LP`)**, **Jet2.com (`EXS` / `LS`)**, **Aero Mongolia (`MNG` / `M0`)**, **LATAM Cargo Brasil (`LTG` / `M3`)**, **Poste Air Cargo (`MSA` / `M4`)**, **Amerijet International (`AJT` / `M6`)**, **MasAir (`MAA` / `M7`)**, **MNG Airlines (`MNB` / `MB`)**, **Middle East Airlines (`MEA` / `ME`)**, **Xiamen Airlines (`CXA` / `MF`)**, **Air Mauritius (`MAU` / `MK`)**, **Peach Aviation (`APJ` / `MM`)**, **Calm Air (`CAV` / `MO`)**, **Martinair Holland (`MPH` / `MP`)**, **China Eastern Airlines (`CES` / `MU`)**, **AirBorneo / MASwings (`BNE` / `MY`)**, and **Amakusa Airlines (`AHX` / `MZ`)** (alongside existing vault entries `LAN`, `GEC`, `DLH`, `LOG`, `LOT`, `LDA`, `SWR`, `ELY`, `KEN`, `MAS`, `ENY`, `MSR`, and `MXY`).
  - Paired with `AfterburnerServer v3.1.15` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.20 — AvCodes Current Data Sync (370 → 401 Verified Operators)

### What's New in v4.1.20
- **Global Fleet Vault Expansion (`401 / 401` Operators Verified, Current Data Only — 400+ Milestone!):**
  - Added 31 newly verified current operators from AvCodes IATA Designators beginning with `J` & `K`: **Azerbaijan Airlines (`AHY` / `J2`)**, **JetSMART Colombia (`JEC` / `J6`)**, **Jazeera Airways (`JZR` / `J9`)**, **JetSMART Chile (`JAT` / `JA`)**, **Japan Air Commuter (`JAC` / `JC`)**, **Beijing Capital Airlines (`CBJ` / `JD`)**, **Fuji Dream Airlines (`FDA` / `JH`)**, **Jambojet (`JMA` / `JM`)**, **Jettime (`JTD` / `JP*`)**, **Jetstar Airways (`JST` / `JQ`)**, **Lion Air (`LNI` / `JT*`)**, **Air Serbia (`ASL` / `JU`)**, **Bearskin Airlines (`BLS` / `JV`)**, **interCaribbean Airways (`IWY` / `JY`)**, **JetSMART Peru (`JAP` / `JZ`)**, **Air Cambodia (`KHV` / `K6`)**, **Drukair (`DRK` / `KB`)**, **Air Astana (`KZR` / `KC`)**, **Western Global Airlines (`WGN` / `KD*`)**, **Key Lime Air (`LYM` / `KG`)**, **Aloha Air Cargo (`AAH` / `KH`)**, **AirZeta (`AIH` / `KJ`)**, **KlasJet (`KLJ` / `KJ*`)**, **LEAV Aviation (`NGN` / `KK`)**, **KM Malta Airlines (`KMM` / `KM`)**, **China United Airlines (`CUA` / `KN`)**, **ASKY Airlines (`SKK` / `KP`)**, **Kenya Airways (`KQA` / `KQ`)**, **Kuwait Airways (`KAC` / `KU`)**, **Cayman Airways (`CAY` / `KX`)**, and **Nippon Cargo Airlines (`NCA` / `KZ`)** (alongside existing vault entries `BFL`, `TAM`, `JAL`, `CKS`, `KAL`, and `KLM`).
  - Paired with `AfterburnerServer v3.1.14` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.19 — AvCodes Current Data Sync (352 → 370 Verified Operators)

### What's New in v4.1.19
- **Global Fleet Vault Expansion (`370 / 370` Operators Verified, Current Data Only):**
  - Added 18 newly verified current operators from AvCodes IATA Designators beginning with `I`: **IndiaOne Air (`IOA` / `I7`)**, **Central Airlines / Zhongzhou Airlines (`HLF` / `I9`)**, **Iraqi Airways (`IAW` / `IA`)**, **FLY91 (`GOA` / `IC`)**, **Batik Air Indonesia (`BTK` / `ID`)**, **Solomon Airlines (`SOL` / `IE`)**, **IFL Group (`TSU` / `IF*`)**, **IBC Airways (`CSQ` / `II`)**, **Spring Japan (`SJO` / `IJ`)**, **NAM Air (`LKN` / `IN`)**, **Pelita Air (`PAS` / `IP`)**, **Vietjet Qazaqstan / Qazaq Air (`QAZ` / `IQ`)**, **Tigerair Taiwan (`TTW` / `IT`)**, **Super Air Jet (`SJV` / `IU`)**, **Wings Air (`WON` / `IW`)**, **Air India Express (`AXB` / `IX`)**, **Yemenia (`IYE` / `IY`)**, and **Arkia Israeli Airlines (`AIZ` / `IZ`)** (alongside existing vault entries `IBS` Iberia Express and `IBE` Iberia).
  - Paired with `AfterburnerServer v3.1.13` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.18 — AvCodes Current Data Sync (328 → 352 Verified Operators)

### What's New in v4.1.18
- **Global Fleet Vault Expansion (`352 / 352` Operators Verified, Current Data Only):**
  - Added 24 newly verified current operators from AvCodes IATA Designators beginning with `H`: **Sky Airline (`SKU` / `H2`)**, **HiSky Europe (`HYS` / `H4`)**, **VistaJet GmbH (`VJH` / `H5*`)**, **European Air Charter (`BUC` / `H6`)**, **Sky Airline Peru (`SKX` / `H8`)**, **Himalaya Airlines (`HIM` / `H9`)**, **Greater Bay Airlines (`HGB` / `HB`)**, **Air Senegal (`SZN` / `HC`)**, **Air Do (`ADO` / `HD`)**, **One Air (`HGO` / `HE`)**, **Air Côte d'Ivoire (`VRE` / `HF`)**, **Qanot Sharq (`QNT` / `HH`)**, **Tasman Cargo Airlines (`TMN` / `HJ*`)**, **Air Seychelles (`SEY` / `HM`)**, **Heston Airlines (`HST` / `HN*`)**, **Juneyao Air (`DKH` / `HO`)**, **PopulAir / Amapola Flyg (`APF` / `HP`)**, **Compass Cargo Airlines (`ADZ` / `HQ`)**, **Air Horizont (`HAT` / `HT*`)**, **Hainan Airlines (`CHH` / `HU`)**, **Transavia (`TRA` / `HV`)**, **Hong Kong Airlines (`CRK` / `HX`)**, **Uzbekistan Airways (`UZB` / `HY`)**, and **Aurora Airlines (`SHU` / `HZ`)** (alongside existing vault entry `NWL` North-Wright Airways).
  - Paired with `AfterburnerServer v3.1.12` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.17 — AvCodes Current Data Sync (312 → 328 Verified Operators)

### What's New in v4.1.17
- **Global Fleet Vault Expansion (`328 / 328` Operators Verified, Current Data Only):**
  - Added 16 newly verified current operators from AvCodes IATA Designators beginning with `G`: **GullivAir (`GBG` / `G2`)**, **China Express Airlines (`HXA` / `G5`)**, **Global Crossing Airlines / GlobalX (`GXA` / `G6*`)**, **GoJet Airlines (`GJS` / `G7`)**, **Air Arabia (`ABY` / `G9`)**, **Garuda Indonesia (`GIA` / `GA`)**, **ABX Air (`ABX` / `GB`)**, **Gulf Air (`GFA` / `GF`)**, **Sky Lease Cargo (`KYE` / `GG`)**, **Loong Air (`CDC` / `GJ`)**, **Jetstar Japan (`JJP` / `GK`)**, **ULS Airlines Cargo (`KZU` / `GO*`)**, **SKY express (`SEH` / `GQ`)**, **Aurigny Air Services (`AUR` / `GR`)**, **Tianjin Airlines (`GCR` / `GS`)**, and **GetJet Airlines (`GJT` / `GW*`)** (alongside existing vault entries `GLO`, `AAY`, `GRL`, and `GUN`).
  - Paired with `AfterburnerServer v3.1.11` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.16 — AvCodes Current Data Sync (297 → 312 Verified Operators)

### What's New in v4.1.16
- **Global Fleet Vault Expansion (`312 / 312` Operators Verified, Current Data Only):**
  - Added 15 newly verified current operators from AvCodes IATA Designators beginning with `F`: **flyadeal (`FAD` / `F3`)**, **Aerotranscargo (`ATG` / `F5`)**, **Fly2Sky (`VAW` / `F6`)**, **FlySafair (`SFR` / `FA`)**, **Bulgaria Air (`LZB` / `FB`)**, **Thai AirAsia (`AIQ` / `FD`)**, **Freebird Airlines (`FHY` / `FH`)**, **Fiji Airways (`FJI` / `FJ`)**, **Shanghai Airlines (`CSH` / `FM`)**, **fastjet Zimbabwe (`FZW` / `FN`)**, **FlyArystan (`AYN` / `FS`)**, **Airfast Indonesia (`AFE` / `FS*`)**, **Fuzhou Airlines (`FZA` / `FU`)**, **Ibex Airlines (`IBX` / `FW`)**, and **Firefly (`FFM` / `FY`)** (alongside existing vault entries `XLK`, `FLE`, `FFT`, `ICE`, `RYR`, `FDX`, and `FDB`).
  - Paired with `AfterburnerServer v3.1.10` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.15 — AvCodes Current Data Sync (270 → 297 Verified Operators)

### What's New in v4.1.15
- **Global Fleet Vault Expansion (`297 / 297` Operators Verified, Current Data Only):**
  - Added 27 newly verified current operators from AvCodes IATA Designators beginning with `D` & `E`: **DHL Air (UK) (`DHK` / `D0`)**, **DHL Aero Expreso (`DAE` / `D5`)**, **AirAsia X (`XAX` / `D7`)**, **Norwegian Air Sweden (`NSZ` / `D8`)**, **Nok Air (`NOK` / `DD`)**, **Cebgo (`SRQ` / `DG`)**, **Marabu Airlines (`MBU` / `DI`)**, **Sunclass Airlines (`VKG` / `DK`)**, **Arajet (`DWI` / `DM`)**, **easyJet Switzerland (`EZS` / `DS`)**, **TAAG Angola Airlines (`DTA` / `DT`)**, **SCAT Airlines (`VSV` / `DV`)**, **DAT (`DTR` / `DX`)**, **Norwegian Air Shuttle (`NAX` / `DY`)**, **Air Haifa (`HFA` / `E2`)**, **Enter Air (`ENT` / `E4*`)**, **Eurowings Europe (`EWL` / `E6`)**, **Iberojet / Evelop (`EVE` / `E9`)**, **Wamos Air (`PLM` / `EB`)**, **easyJet Europe (`EJU` / `EC`)**, **Aer Lingus UK (`EUK` / `EG`)**, **ANA Wings (`AKX` / `EH`)**, **Empire Airlines (`CFS` / `EM`)**, **Air Dolomiti (`DLA` / `EN`)**, **DHL Air Bahrain (`DHX` / `ES*`)**, **Chengdu Airlines (`UEA` / `EU`)**, and **Eurowings (`EWG` / `EW`)** (alongside existing vault entries `CFG`, `SRR`, `DAL`, `EAI`, `EIN`, `UAE`, `ETH`, and `ETD`).
  - Paired with `AfterburnerServer v3.1.9` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.14 — AvCodes Current Data Sync (251 → 270 Verified Operators)

### What's New in v4.1.14
- **Global Fleet Vault Expansion (`270 / 270` Operators Verified, Current Data Only):**
  - Added 19 newly verified current operators from AvCodes IATA Designators beginning with `C`: **Trade Air (`TDR` / `C3`)**, **CommuteAir (`UCA` / `C5`)**, **My Freighter Airlines (`MFX` / `C6`)**, **Cargolux Italia (`ICV` / `C8`)**, **Air China (`CCA` / `CA`)**, **Air China Cargo (`CAO` / `CA*`)**, **Air Atlanta Icelandic (`ABD` / `CC`)**, **Corendon Dutch Airlines (`CND` / `CD`)**, **Chalair Aviation (`CLG` / `CE`)**, **China Postal Airlines (`CYZ` / `CF`)**, **China Cargo Airlines (`CKK` / `CK`)**, **North-Western Cargo International Airlines (`CNW` / `CO`)**, **MSC Air Cargo / AlisCargo Airlines (`LSI` / `CP*`)**, **Chair Airlines (`CSW` / `CS`)**, **Air Atlanta Europe (`AAE` / `CT`)**, **SkyWest Charter (`SCW` / `CW`)**, **Cyprus Airways (`CYP` / `CY`)**, **China Southern Airlines (`CSN` / `CZ`)**, and **China Southern Cargo (`CSG` / `CZ*`)** (alongside existing vault entries `TOK`, `CAL`, `CFE`, `CMP`, `CSV`, `CLX`, and `CPA`; excluding non-airline/ULD/data entries `C1` Techtimes, `C6*` Unilode, and `CR`/`ABC` OAG).
  - Paired with `AfterburnerServer v3.1.8` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.13 — AvCodes Current Data Sync (229 → 251 Verified Operators)

### What's New in v4.1.13
- **Global Fleet Vault Expansion (`251 / 251` Operators Verified, Current Data Only):**
  - Added 22 newly verified current operators from AvCodes IATA Designators beginning with `B`: **La Compagnie (`DJT` / `B0`)**, **Belavia (`BRU` / `B2`)**, **Bhutan Airlines (`BTN` / `B3`)**, **Beond (`BYD` / `B4`)**, **BBN Airlines Turkey (`BBT` / `B5`)**, **UNI Air (`UIA` / `B7`)**, **Fly Erbil (`FBL` / `BB`)**, **Seaborne Airlines (`SBS` / `BB*`)**, **Skymark Airlines (`SKY` / `BC`)**, **French bee (`FBU` / `BF`)**, **Biman Bangladesh Airlines (`BBC` / `BG`)**, **Royal Brunei Airlines (`RBA` / `BI`)**, **Nouvelair Tunisie (`LBT` / `BJ`)**, **Okay Airways (`OKA` / `BK*`)**, **Air Botswana (`BOT` / `BP`)**, **SkyAlps (`SWU` / `BQ`)**, **US-Bangla Airlines (`UBG` / `BS`)**, **Caribbean Airlines (`BWA` / `BW`)**, **Air Busan (`ABL` / `BX`)**, **TUI Airways (`TOM` / `BY`)**, **Blue Bird Airways (`BBG` / `BZ`)**, and **Blue Dart Aviation (`BDA` / `BZ*`)** (alongside existing vault entries `JBU`, `BAW`, `EVA`, and `BTI`; excluding non-operator/rail entries `B1` Bravo Passenger Solution and `BE` Brightline Trains Florida).
  - Paired with `AfterburnerServer v3.1.7` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.12 — AvCodes Current Data Sync (213 → 229 Verified Operators)

### What's New in v4.1.12
- **Global Fleet Vault Expansion (`229 / 229` Operators Verified, Current Data Only):**
  - Added 16 newly verified current operators from AvCodes IATA Designators beginning with `0` & `A`: **BBN Airlines Indonesia (`BBL` / `0B`)**, **Reeve Air Alaska (`RVV` / `0L`)**, **Sky Vision Airlines (`SVI` / `0S`)**, **VASCO (`VFC` / `0V`)**, **Aegean Airlines (`AEE` / `A3`)**, **Azimuth Airlines (`AZO` / `A4`)**, **Aerosucre (`KRE` / `A4*`)**, **Air Travel (`OTC` / `A6`)**, **Awesome Cargo (`WIN` / `A7*`)**, **Georgian Airways (`TGZ` / `A9`)**, **Mandarin Airlines (`MDA` / `AE`)**, **Air Algérie (`DAH` / `AH`)**, **AirAsia (`AXM` / `AK`)**, **Advanced Air (`WSN` / `AN`)**, **Nine Air (`JYH` / `AQ`)**, and **Africa World Airlines (`AFW` / `AW*`)** (alongside existing vault entries `EFW`, `HOP`, `AAL`, `ACA`, `AZU`, `AFR`, `AIC`, `AMX`, `ARG`, `ASA`, `RAM`, `AVA`, `FIN`, and `ITY`).
  - Paired with `AfterburnerServer v3.1.6` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.11 — AvCodes Current Data Sync (184 → 213 Verified Operators)

### What's New in v4.1.11
- **Global Fleet Vault Expansion (`213 / 213` Operators Verified, Current Data Only):**
  - Added 29 newly verified current operators from AvCodes IATA Designators beginning with `8` & `9` (alongside existing vault entries `BRG`, `TIN`, `WRF`, `EDV`, and `TOS`; excluding non-operator rail/maritime/freight entries such as `9B*` AccesRail, `9F` Eurostar, `8S*` Shun Tak, and `7K` HKTAS).
  - Paired with `AfterburnerServer v3.1.5` (`MasterAirlines.php` synced for current operators).

---

# Afterburner Dispatch Suite v4.1.10 — AvCodes Current Data Sync (172 → 184 Verified Operators)

### What's New in v4.1.10
- **Global Fleet Vault Expansion (`184 / 184` Operators Verified, Current Data Only):**
  - Added 12 newly verified current operators from AvCodes IATA Designators beginning with `6` & `7`: **Smartwings Slovensko (`TVQ` / `6D`)**, **Israir Airlines (`ISR` / `6H`)**, **Solaseed Air (`SNJ` / `6J`)**, **Air Anka (`TAH` / `6K`)**, **Iberojet (`OBS` / `6O`)**, **AeroUnion (`TNO` / `6R*`)**, **Longtail Aviation (`LGT` / `6T`)**, **Jeju Air (`JJA` / `7C`)**, **Star Flyer (`SFJ` / `7G`)**, **Silk Way West Airlines (`AZG` / `7L`)**, **Smartwings Hungary (`TVL` / `7O`)**, and **Ameristar Jet Charter (`AJI` / `7Z*`)** (alongside existing vault entries `IGO` and `RYA`; excluding non-operator/rail entries like `7T*` Trenitalia).
  - Paired with `AfterburnerServer v3.1.4` (`MasterAirlines.php` synced for these current operators).

---

# Afterburner Dispatch Suite v4.1.9 — AvCodes Current Data Sync (164 → 172 Verified Operators)

### What's New in v4.1.9
- **Global Fleet Vault Expansion (`172 / 172` Operators Verified, Current Data Only):**
  - Added 8 newly verified current operators from AvCodes IATA Designators beginning with `4` & `5`: **Boutique Air (`BTQ` / `4B`)**, **Airlink (`LNK` / `4Z`)**, **Cebu Pacific Air (`CEB` / `5J`)**, **ASL Airlines France (`FPO` / `5O`)**, **First Air / Canadian North (`AKT` / `5T`)**, **Wizz Air Abu Dhabi (`WAZ` / `5W`)**, **Cemair (`KEM` / `5Z`)**, and **Red Sea Airlines (`RSX` / `4S`)** (alongside existing vault entries `SLI`, `VTS`, `UPS`, and `GTI`).
  - Pairs with `AfterburnerServer v3.1.3` (`MasterAirlines.php` synced for current operators; excluding rail/non-operator entries like Renfe Viajeros and unverified/controlled-duplicate slots).

---

# Afterburner Dispatch Suite v4.1.8 — AvCodes Current Data Sync (156 → 164 Verified Operators)

### What's New in v4.1.8
- **Global Fleet Vault Expansion (`164 / 164` Operators Verified, Current Data Only):**
  - Added 8 verified current operators from the IATA Designators beginning with `2` & `3` pages on AvCodes: **Air Astra (`AWA` / `2A`)**, **CMA CGM Air Cargo (`CMA` / `2C`)**, **Helvetic Airways (`OAW` / `2L`)**, **Southwind Airlines (`STW` / `2S`)**, **World2Fly (`WFL` / `2W`)**, **Sichuan Airlines (`CSC` / `3U`)**, **AeroLogic (`BOX` / `3S`)**, and **ASL Airlines Belgium (`TAY` / `3V`)**.
  - Paired with `AfterburnerServer v3.1.2` (`MasterAirlines.php` updated for `AWA` and `STW`).

---

# Afterburner Dispatch Suite v4.1.7 — Matched Server v3.1.1 Operator Dropdown Sync (CNS & FNS)

### What's New in v4.1.7
- **Synchronized Release with `AfterburnerServer v3.1.1`:**
  - Pairs with `AfterburnerServer v3.1.1` where **`Cobalt Air (FCB)` → `Cobalt Air (CNS)`** and **`Finesse Executive Ltd (FNS)`** are updated in `MasterAirlines.php` alongside the `156 / 156` verified fleet vault (`CNS` & `FNS`).
  - Clean forward version bump (`v4.1.6` → `v4.1.7`) for Standalone ABPKG2 direct updates.

---

# Afterburner Dispatch Suite v4.1.6 — Cobalt Air ICAO Fix (CNS / CHRONOS) & Finesse Executive Ltd (FNS) Added (156 Operators)

### What's New in v4.1.6
- **Global Fleet Vault Update (`156 / 156` Operators Verified):**
  - Replaced placeholder key **`FCB`** with official FAA ICAO **`CNS`** (**Cobalt Air**, call sign **`CHRONOS`**, sister company to **PlaneSense `APS`** sharing the Pilatus PC-12 NGX and PC-24 fleet).
  - Added **Finesse Executive Ltd** (**`FNS`**, call sign **`FINESSE`**, UK executive aviation operator) to the **Business & Private Aviation** fleet vault (`155` → `156` verified operators).

---

# Afterburner Dispatch Suite v4.1.5 — Standalone GitHub PAT Persistence Fix & Version Bump

### What's New in v4.1.5
- **Standalone GitHub Personal Access Token (Classic) Save Fix:**
  - Added `'github_pat_classic'` to the `$allowed` save whitelist inside Standalone `ClientSettings.abx` so saving a GitHub PAT (classic) from **Admin → Companion Modules & Moves** persists encrypted to the local database and immediately unlocks 1-click updates for **`MANFahrer-GF/PaxStudio`** and **`MANFahrer-GF/SkyAdventures`**.
- **Version Bump (`v4.1.4` → `v4.1.5`):**
  - Clean forward version bump across Standalone ABPKG2, DRM Client, and GitHub Repo Mirror so Standalone's downgrade/same-version updater guard installs smoothly over `v4.1.4`.

---

# Afterburner Dispatch Suite v4.1.4 — Ed25519-Signed Per-Key Feature Overrides, Auto-Upgrade & Global/Per-VA Force Locks

### What's New in v4.1.4
- **Cryptographically Signed Server Feature Overrides (`DrmEntitlements.php` & `DropSchedule.php`):**
  - Reads `feature_overrides` and `global_feature_locks` **exclusively from the Ed25519-verified `signed_payload`** (rejecting unsigned or replayed overrides).
  - Supports tiered feature families (`range_guardrail`, `subfleet_sync`, `subfleet_creator`) with **`Limited`** vs. **`Full`** manual unlock selection alongside individual locked features, for both paid and custom self-created keys.
  - **Automatic Schedule Promotion (`max(Schedule, Override)`):** If a Flagship or Executive key receives a manual `Limited` unlock, it automatically upgrades to `Full` on the UTC date its scheduled `Full` unlock arrives.
  - **Two-Layer Force Locks (Global vs. Per-VA):** Global maintenance locks (`Temporarily Locked — Under Update`) take top priority over per-VA locks (`Locked (Server Override)`), allowing lossless 1-click restoration on `AfterburnerServer` without altering individual VA overrides.
  - **Admin Release Timetable Badges:** Displays distinct badges for Global Maintenance Locks, Per-VA Server Locks, and Manual Server Unlocks while keeping Standalone builds permanently **`✓ Unlocked`**.

---

# Afterburner Dispatch Suite v4.1.3 — Per-Admin GitHub Personal Access Token (Classic) for Private Companion Auto-Updates (DRM + Standalone)

### What's New in v4.1.3
- **Bring-Your-Own GitHub Personal Access Token (Classic) for Private Repos (DRM Client & Standalone):**
  - Added an encrypted-at-rest **GitHub PAT (Classic)** setting (`ClientSettings::getGitHubPat()`, Laravel `Crypt`-encrypted in DB with `.env` `AB_GITHUB_PAT` fallback) inside **Admin → Companion Modules & Moves**.
  - When configured by the VA admin, `CompanionModuleManager` authenticates against `api.github.com` (`Authorization: Bearer <PAT>`) and downloads private release assets via the GitHub REST API (`Accept: application/octet-stream`), unlocking 1-click updates for **`MANFahrer-GF/PaxStudio`** and **`MANFahrer-GF/SkyAdventures`** without ever bundling or leaking developer tokens.
  - When not configured, private repositories gracefully fall back to direct **GitHub Releases (Manual Update)** links.
- **Documentation:** Updated `ADMIN-GUIDE.md` with step-by-step GitHub Personal Access Token (classic) setup instructions for both DRM Client and Standalone installations.

---

# Afterburner Dispatch Suite v4.1.2 — PaxStudio & SkyAdventures Companion Card + Private GitHub Repo Handling

### What's New in v4.1.2
- **Companion Modules Panel (`Admin → Companion Modules & Moves`):**
  - Added **PaxStudio** (`MANFahrer-GF/PaxStudio`) to the Companion Modules card alongside **DisposableBasic**, **ManualPirepControl**, and **SkyAdventures** (`MANFahrer-GF/SkyAdventures`) with live installation & version detection from `modules/PaxStudio/module.json`.
  - Marked both **`MANFahrer-GF/PaxStudio`** and **`MANFahrer-GF/SkyAdventures`** as **Private GitHub Repositories**: skips unauthenticated GitHub API checks, disables the non-functional 1-Click Auto-Update button, and provides a direct **`Open GitHub Releases (Manual Update)`** link to each repository's Releases page.
  - Cleaned up remaining legacy `RouteRequest` wording inside the Companion Modules card and `CompanionModuleManager`.

---

# Afterburner Dispatch Suite v4.1.1 — 100% Verified Global Fleet Vault (155 Operators: Commercial, Cargo, BizJet & Worldwide Bush) + Admin Storefront & Timetable Polish

### What's New in v4.1.1
- **100% Verified Global Fleet Vault (155 Operators / 155 Verified — Zero Unverified Operators Remaining!):**
  - **Final 10 Business & Private Aviation Operators Verified (52 Models / 52 Configs, Manually Checked Nov 26, 2026):**
    - **NetJets (`EJA` — 12 Models):** Phenom 300 (6), Citation XLS (7), Citation Ascend (7, May 2026 EIS), Sovereign (8), Latitude (7), Praetor 500 (7), Longitude (8), Challenger 350/3500 (8), Challenger 650 (11), Global 5500 (13), Global 6000 (13), and Global 7500/8000 (14).
    - **Flexjet (`LXJ` — 8 Fixed-Wing Models):** Phenom 300 (7), Praetor 500 (8), Praetor 600 (9), Challenger 350/3500 (9), Gulfstream G450 (12), G500 (13, June 2026 EIS), G650 (15), and G700 (15).
    - **VistaJet (`VJT` — 7 Core Bombardier Models):** Challenger 350/3500 (8), Challenger 605 (12), Challenger 850 (14), Global 5000 (12), Global 6000 (14), Global 7500 (14), and Global 8000 (14).
    - **Wheels Up (`WUP` — 3 Models):** King Air 350i (8), Phenom 300/300E (7), and Challenger 300/350 (9) *(legacy Citation CJ3, Excel/XLS & Citation X retired Apr 2026)*.
    - **JSX (`JSX` — 3 Models):** ERJ-135 (30), ERJ-145 (30), and ATR 42-600 (30).
    - **PlaneSense (`APS` — 2 Models):** Pilatus PC-12 NGX (8) and Pilatus PC-24 (8) *(71 active aircraft as of Oct 2026)*.
    - **Tradewind Aviation (`GPD` — 2 Models):** Pilatus PC-12 NGX (8) and Citation CJ3 (7).
    - **FlyExclusive (`JRE` — 6 Models):** C208B Grand Caravan (8), Citation CJ3+ (7), Citation XLS (8), Citation Sovereign (9), Citation X (8), and Challenger 350 (8) *(Citation Encore+ removed)*.
    - **Nicholas Air (`JTZ` — 7 Models):** Pilatus PC-12 (6), Phenom 100 (4), Citation CJ3+ (6), Phenom 300E (7), Citation Latitude (9), Challenger 350 (9), and Gulfstream G600 (13).
    - **Cobalt Air (`FCB` — 2 Models):** Pilatus PC-12 NGX (8) and Pilatus PC-24 (8).
  - **33 Worldwide Bush, Floatplane & Remote-Utility Operators Added (100% Verified, Manually Checked Nov 26, 2026):**
    - **Alaska & Pacific Northwest (7):** Bering Air (`BRG`/`8E`), Grant Aviation (`GUN`/`GV`), Everts Air Alaska (`VTS`/`5V`), Wright Air Service (`WRF`/`8V`), 40-Mile Air (`MLA`/`Q5`), Kenmore Air (`KEN`/`M5`), and Ryan Air Alaska (`RYA`/`7S`).
    - **Northern Canada & Floatplanes (13):** Air Tindi (`TIN`/`8T`), Buffalo Airways (`BFL`/`J4`), Wasaya Airways (`WSG`/`WT`), North-Wright Airways (`NWL`/`HW`), Air Creebec (`CRQ`/`YN`), Air Inuit (`AIE`/`3H`), Perimeter Aviation (`PAG`/`4B`), Air Borealis (`LBR`, `iata: ""`), Northway Aviation (`NAL`, `iata: ""`), Thunder Airlines (`THU`, `iata: ""`), Harbour Air Seaplanes (`icao: ""`, `iata: "H3"`), Aklak Air (`icao: ""`, `iata: "6L"`), and Seair Seaplanes (`icao: ""`, `iata: ""`) *(Reference Notes included for all missing/asymmetric ICAO & IATA codes)*.
    - **Asia-Pacific, Indian Ocean, Africa, Arctic & Caribbean (13):** Susi Air (`SQS`/`SI`), Trans Maldivian Airways (`TMW`/`M8`), PNG Air (`TOK`/`CG`), Auric Air (`AUK`/`UI`), Coastal Aviation (`CSV`/`CQ`), Safarilink Aviation (`XLK`/`F2`), AirKenya Express (`XAK`/`P2`), Air Greenland (`GRL`/`GL`), Widerøe (`WIF`/`WF`), Loganair (`LOG`/`LM`), Winair (`WIA`/`WM`), Tropic Air (`TOS`/`9N`), and Sounds Air (`SDA`/`S8`).
- **Admin License & Storefront Center + Release Timetable Polish:**
  - Updated `DropSchedule.php` to **`2026.11.26-v4.1.1`** (Ed25519 re-signed), kept Option A 2026–2027 drop dates, refined feature naming, added the `Verified Global Real-World Fleet Vault (155 Operators)` row, and fixed Standalone builds to display **`✓ Unlocked`** on all timetable rows.
  - Updated Admin License & Storefront Center header (`v4.1.1`) and replaced all legacy `.zip` / `.rrx` / `.rrpkg` / `RRPKG` / `RouteRequest` labels with **`.abpkg`** / **`.abx`** / **`ABPKG2`** / **`AfterburnerDispatch`**.
  - Fixed the local rollback snapshot UTC timestamp bug (`1795672832UTCC` → clean `26 Nov 2026 06:00 UTC`) in `UpdateManager.php`.
  - Updated `SubfleetCreatorService.php` so all 155 verified presets (including regional, bizjet, and bush operators with empty ICAO/IATA codes) surface cleanly in the operator directory.

---

# Afterburner Dispatch Suite v4.1.1-beta.9 — Verified Global Cargo Finale + ch-aviation Audit Sweep (GTI, CKS, CJT, SRR, BCS, BMA — 122 Operators / 112 Verified)

### What's New in v4.1.1-beta.9
- **Verified Global Cargo Finale (16 Models / 18 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 122 Operators / 112 Verified):**
  - **Atlas Air (`GTI` — Rev 1, 7 Models / 9 Configs):** B737-800BCF, B767-300F, B777F, B747-400F, and B747-8F Cargo + official passenger charter fleet: B767-300ER HD (240), B747-400 VIP Plus (189), B747-400 VIP HD (374), and B747-400 HD (453) *(Polar Air Cargo `PAC` excluded; `A350F` excluded until 2029+)*.
  - **Kalitta Air (`CKS` — Rev 1, 3 Models / 3 Configs):** B747-400F, B777F, and B777-300ERSF Cargo *(launch operator; Kalitta Charters II `KII` excluded)*.
  - **Cargojet (`CJT` — Rev 1, 3 Models / 3 Configs):** B757-200PCF, B767-200F, and B767-300F Cargo *(wet-leased `B737-400SF` excluded)*.
  - **Maersk Air Cargo (`SRR` — Rev 1, 3 Models / 3 Configs):** B767-200F, B767-300F, and B777F Cargo.
- **Global `ch-aviation.com` Audit Sweep & Revisions:**
  - Added `ch-aviation.com` to `sources` across all **112 verified operators** after auditing all active fleets against late-2026 retirement and delivery records.
  - **DHL Aviation (`BCS` — Rev 2):** Added **`B777-200LRMF Cargo`** (`DHL Umbrella (DHK)`) following DHL Air UK's Nov 10, 2026 entry into service (6 models / 6 configs).
  - **Hawaiian Airlines (`HAL`):** Confirmed Oct 2026 Neighbor Island `B737-800` bridge flights operate under Alaska branding (`ASA` / `AS`, already covered in `ASA`); Hawaiian-branded `B737-800` transition begins 2028 — `HAL` mainline retained unchanged.

### Removed — Pre-Service Cleanup
- **BermudAir (`BMA` — Rev 2):** Removed **`E190F Cargo`** until active (pending regulatory approval per `ch-aviation.com`; active `E175` and `E190` retained).

---

# Afterburner Dispatch Suite v4.1.1-beta.8 — Verified Latin America Finale & Major Global Cargo Fleets (AZU, GLO, ARG, CLX, BCS, UPS, FDX — 122 Operators / 108 Verified)

### What's New in v4.1.1-beta.8
- **Verified Latin America Finale & Global Cargo Batch 1 (41 Models / 46 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 122 Operators / 108 Verified):**
  - **Azul (`AZU` — Rev 1, 8 Models / 10 Configs):** ATR 72-600 (70), E195 (118), E195-E2 (136), A320neo V1/V2 (174/165), A321neo (214), A330-200 V1/V2 (271/238), A330-900neo (298), and A321P2F Cargo *(Azul Conecta `ACN` excluded)*.
  - **GOL (`GLO` — Rev 1, 4 Models / 6 Configs):** B737-700 (138), B737-800 Dom/Intl (186/176), B737 MAX 8 Dom/Intl (186/176), and B737-800BCF Cargo *(Note: `Intl` 176-seat configs represent blocked middle seats in rows 1–5 for Premium Economy [`20W/156Y`] on the physical 186-seat deck; wet-leased Wamos Air `A330-243` excluded)*.
  - **Aerolíneas Argentinas (`ARG` — Rev 1, 6 Models / 7 Configs):** E190 (96), B737-700 (128), B737-800 (170), B737 MAX 8 V1/V2 (170/174), A330-200 (272), and B737-800BCF Cargo.
  - **Cargolux (`CLX` — Rev 1, 3 Models / 3 Configs):** B747-400F Cargo, B747-400ERF Cargo, and B747-8F Cargo.
  - **DHL Aviation (`BCS` — Rev 1, 5 Models / 5 Configs):** A300-600RF Cargo, A330-200F Cargo, A330-300P2F Cargo, B767-300F Cargo, and B777F Cargo *(Reference Note: `B757-200PCF` removed following EAT Leipzig's Nov 26, 2026 fleet retirement per ch-aviation; `B767-300F` and `B777F` retained under `BCS` as DHL Aviation simulator-livery umbrella referencing sibling DHL AOCs `DHK`/`BOX`, while `SIA`'s 5 `9V-DHA–E` `B777F` dual-livery frames remain under `SIA`)*.
  - **UPS Airlines (`UPS` — Rev 1, 5 Models / 5 Configs):** A300-600F Cargo, B757-200PF Cargo, B767-300F Cargo, B747-400F Cargo, and B747-8F Cargo *(Removed: `MD-11F`, permanently retired Q4 2025)*.
  - **FedEx Express (`FDX` — Rev 1, 10 Models / 10 Configs):** A300-600RF, B757-200SF, B767-300F, B777F, MD-11F, C208B Super Cargomaster, C408 SkyCourier, ATR 42-300F, ATR 72-200F, and ATR 72-600F Cargo *(Reference Note: FedEx Feeder turboprops are FedEx-owned aircraft painted in full FedEx Express livery and operated by regional feeder contractors — cataloged under `FDX` per simulator livery/callsign convention)*.

---

# Afterburner Dispatch Suite v4.1.1-beta.7 — Verified Latin America Flagship Fleets (LAN, TAM, AVA, CMP — 122 Operators / 101 Verified)

### What's New in v4.1.1-beta.7
- **Verified Latin America Fleet Batch 1 (28 Models / 33 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 122 Operators / 101 Verified):**
  - **LATAM Chile (`LAN` — Rev 1, 8 Models / 10 Configs):** A319 (144), A320 (180), A320neo (180), A321 (224), B767-300ER (233), B787-8 V1/V2 (247/271), B787-9 V1/V2 (307/303), and B767-300F Cargo *(Reference Note: LATAM Cargo `B767-300F/BCF` freighters cataloged under `LAN` per simulator livery/callsign convention; wet-leased Wamos Air excluded)*.
  - **LATAM Brasil (`TAM` — Rev 1, 9 Models / 9 Configs):** E195-E2 (136; entered service Oct 2026), A319 (144), A320 (180), A320neo (180), A321 (224), A321neo (224), B767-300ER (233), B777-300ER (410), and B787-9 (303).
  - **Avianca (`AVA` — Rev 1, 6 Models / 7 Configs):** A319 (150), A320 (186), A320neo (180), B787-8 V1/V2 (291/291), A330-200F Cargo, and A330-300P2F Cargo *(Reference Note: Avianca Cargo `A330-200F` and `A330-300P2F` freighters cataloged under `AVA` per simulator livery/callsign convention)*.
  - **Copa Airlines (`CMP` — Rev 1, 5 Models / 7 Configs):** B737-700 (124), B737-800 V1/V2 (160/166), B737 MAX 8 (166), B737 MAX 9 V1/V2 (166/174), and B737-800BCF Cargo *(Wingo `RPB` excluded)*.

---

# Afterburner Dispatch Suite v4.1.1-beta.6 — Verified Oceania Fleets (QFA, QLK, VOZ, VXR, ANZ — 122 Operators / 97 Verified)

### What's New in v4.1.1-beta.6
- **Verified Oceania Fleet Batch (24 Models / 38 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 122 Operators / 97 Verified):**
  - **Qantas (`QFA` — Rev 1, 8 Models / 13 Configs):** A321XLR V1/V2 (200/197), B737-800 V1/V2 (174/168), A330-200 V1-V3 & LR (271/255/267/251), A330-300 (301), A380-800 (485), B787-9 (236), A321P2F Cargo, and A330-200P2F Cargo *(Reference Note: Qantas Freight `A321P2F` and `A330-200P2F` freighters are operated by wholly owned subsidiary Express Freighters Australia [`EFA`] in Qantas Freight livery and cataloged under `QFA` to match simulator livery/callsign conventions; `A220-300` moved to `QLK`; wet-leased Finnair `A330-300` and Atlas `B747-400F` excluded)*.
  - **QantasLink (`QLK` — NEW, Rev 1, 5 Models / 6 Configs):** A220-300 (137), A319 (150), A320 (180), Dash 8-400 V1/V2 (74/78), and Fokker 100 (100) *(wet-leased Alliance Airlines `E190`s excluded)*.
  - **Virgin Australia (`VOZ` — Rev 1, 3 Models / 5 Configs):** B737-700 (134), B737-800 V1/V2/V3 (182/176/170), and B737 MAX 8 (182) *(wet-leased Qatar Airways `B777-300ER`s excluded)*.
  - **Virgin Australia Regional (`VXR` — NEW, Rev 1, 1 Model / 1 Config):** E190-E2 (100: 8J/92Y).
  - **Air New Zealand (`ANZ` — Rev 1, 7 Models / 13 Configs):** Dash 8-300 (50), ATR 72-600 (68), A320 Dom (171), A320neo (165), A321neo Dom/Intl (217/214), B777-300ER V1-V3 (342/294/368), and B787-9 V1-V4 (272/275/302/214 incl. 2026 Retrofit & Oct 2026 iMTOW).

---

# Afterburner Dispatch Suite v4.1.1-beta.5 — Verified South & Southeast Asia Fleets (THA, MAS, AIC, IGO — 120 Operators / 92 Verified)

### What's New in v4.1.1-beta.5
- **Verified Asia-Pacific Fleet Batch 3 (30 Models / 44 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 120 Operators / 92 Verified):**
  - **Thai Airways (`THA` — Rev 1, 8 Models / 13 Configs):** A320 (156), A321neo (175), A330-300 33R/33C (294/264), A350-900 359/35D (321/334), B777-200ER 77E (292), B777-300ER 77Y/77B (303/348), B787-8 V1/V2 (256/266), and B787-9 789/78W (298/292).
  - **Malaysia Airlines (`MAS` — Rev 1, 7 Models / 8 Configs):** B737-800 (174), B737 MAX 8 (174), A330-200 (287), A330-300 (290), A330-900neo (297), A350-900 V1/V2 (286/300), and A330-200F Cargo.
  - **Air India (`AIC` — Rev 1, 9 Models / 14 Configs):** A319 (122), A320 (150), A320neo V1/V2 (164/180), A321 (182), A321neo (189), A350-900 (316), B777-300ER V1/V2 (347/328), B787-8 V1-V3 (256/259/250), and B787-9 V1/V2 (299/296).
  - **IndiGo (`IGO` — Rev 1, 6 Models / 9 Configs):** ATR 72-600 (78), A320 (180), A320neo V1/V2 (180/186), A321neo V1/V2/Stretch (222/232/220), A321XLR (195), and A321P2F Cargo.

---

# Afterburner Dispatch Suite v4.1.1-beta.4 — Verified Korea & Taiwan Flagship Fleets (KAL, EVA, CAL, SJX — 120 Operators / 88 Verified)

### What's New in v4.1.1-beta.4
- **Verified Asia-Pacific Fleet Batch 2 (35 Models / 48 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 120 Operators / 88 Verified):**
  - **Korean Air (`KAL` — Rev 1, 17 Models / 22 Configs):** A220-300 (140), A321neo (182), B737-800 (138), B737-900 (188), B737-900ER (173), B737 MAX 8 (158), A330-300 V1-V3 (272/276/284), A350-900 (311), A380-800 (407), B747-8I (368), B777-300 (338), B777-300ER V1-V3 (277/291/328 incl. HL8216+ Premium Class), B787-9 V1/V2 (269/278), B787-10 (325), B747-400ERF Cargo, B747-8F Cargo, and B777F Cargo.
  - **EVA Air (`EVA` — Rev 1, 6 Models / 9 Configs):** A321 (184), A330-300 (309), B777-300ER 77A/77B/77M (333/353/323), B787-9 789/78P (304/278), B787-10 (342), and B777F Cargo.
  - **China Airlines (`CAL` — Rev 1, 8 Models / 13 Configs):** A321neo V1/V2 (180/235), B737-800 V1/V2 (158/161), A330-300 V1/V2 (307/313), A350-900 359/35C/V3 (306/300/331), B777-300ER (358), B787-9 (288), B747-400F Cargo, and B777F Cargo.
  - **STARLUX (`SJX` — Rev 1, 4 Models / 4 Configs):** A321neo (188), A330-900neo (297), A350-900 (306), and A350-1000 (350).

---

# Afterburner Dispatch Suite v4.1.1-beta.3 — Verified East & Southeast Asia Flagship Fleets (SIA, TGW, CPA, ANA, JAL — 120 Operators / 84 Verified)

### What's New in v4.1.1-beta.3
- **Verified Asia-Pacific Fleet Batch 1 (44 Models / 72 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 120 Operators / 84 Verified):**
  - **Singapore Airlines (`SIA` — Rev 1, 7 Models / 9 Configs):** B737 MAX 8 (154), A350-900 MH/LH/ULR (303/253/161), A380-800 (471), B777-300ER (264), B787-10 (337), B747-400F Cargo, and B777F Cargo *(Reference Note: 5 CMI `B777F` freighters `9V-DHA–E` in DHL/Singapore Airlines Cargo dual livery are cataloged under `SIA` to match simulator livery/callsign conventions — cross-referenced for future `BCS` DHL Aviation audit to prevent duplication)*.
  - **Scoot (`TGW` — Rev 1, 6 Models / 7 Configs):** E190-E2 (112), A320 (180), A320neo (186), A321neo (236), B787-8 V1/V2 (335/329), and B787-9 (375).
  - **Cathay Pacific (`CPA` — Rev 1, 8 Models / 16 Configs):** A321neo 32Q/32P (202/195), A330-300 33A/33B/33E/33J/33K/33P (251–317), A350-900 35G (280), A350-1000 35J (334), B777-300 77P (438), B777-300ER 77A/77K/77J Aria Suites (294/368/361), B747-400ERF Cargo, and B747-8F Cargo.
  - **ANA (`ANA` — Rev 1, 15 Models / 24 Configs):** A320neo (146), A321 (194), A321neo (194), B737-800 (166), A380-800 Flying Honu (520), B767-300ER 76E/76P (202/270), B777-200/200ER/300 Dom (405/392/514), B777-300ER V1/V2 (212), B787-8 788/78M/78P (184/240/335), B787-9 V1/V2/The Room FX/Dom/78G (215/246/206/395/375), B787-10 781/78K (294/429), B767-300F Cargo, and B777F Cargo.
  - **Japan Airlines (`JAL` — Rev 1, 8 Models / 16 Configs):** A350-900 X11/X12 (369/391), A350-1000 X35 (239), B737-800 V32/V40 (165/144), B767-300ER A25/A27/A44 (252/261/199), B777-300ER W84 (244), B787-8 E03/E12/E21 (206/186/291), B787-9 E71/E91/E92 (195/203/239), and B767-300BCF Cargo.

---

# Afterburner Dispatch Suite v4.1.1-beta.2 — Verified Middle East & Africa Fleets + Wet-Lease Cleanup (FDB, RXI, ELY, MSR, RAM, RXP, ETH — 120 Operators / 79 Verified)

### What's New in v4.1.1-beta.2
- **Verified Middle East & Africa Fleet Batch (42 Models / 56 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 120 Operators / 79 Verified):**
  - **flydubai (`FDB` — Rev 1, 3 Models / 5 Configs):** B737-800 (166), B737 MAX 8 V1/V2/V3 (166/174/186), and B737 MAX 9 (172).
  - **Riyadh Air (`RXI` — Rev 1, 1 Model / 1 Config):** B787-9 (290: 4F/24J/39P/223Y).
  - **El Al (`ELY` — Rev 1, 6 Models / 9 Configs):** B737-800 V1/V2 (166/189), B737-900ER (175), B777-200ER V1/V2 (313/279), B787-8 (238), B787-9 V1/V2 (271/293), and B737-800BCF Cargo.
  - **EgyptAir (`MSR` — Rev 1, 11 Models / 12 Configs):** A320neo (142), A321neo (182), B737-800 V1/V2 (144/154), B737 MAX 8 (160), A330-200/300 (268/301), A350-900 (340), B777-300ER (346), B787-9 (309), A330-200P2F Cargo, and B737-800SF Cargo.
  - **Royal Air Maroc (`RAM` — Rev 1, 6 Models / 10 Configs):** B737-800 (159), B737 MAX 8 V1-V3 (156/176/189), E190 (96), B787-8 V1/V2 (274/237), B787-9 V1/V2 (302/320), and B767-300BCF Cargo.
  - **Royal Air Maroc Express (`RXP` — NEW, Rev 1, 1 Model / 1 Config):** ATR 72-600 (70: 12J/58Y).
  - **Ethiopian Airlines (`ETH` — Rev 1, 14 Models / 18 Configs):** A350-900 V1/V2 (343/337), A350-1000 (395), B777-200LR (315), B777-300ER V1/V2 (393/361), B787-8 (270), B787-9 (315), B737-700 (118), B737-800 (154), B737 MAX 8 V1/V2 (160/185), Dash 8-400 V1/V2 (71/78), Twin Otter 300-G (19), B777F Cargo, B767-300BCF Cargo, and B737-800SF Cargo.

### Removed — Wet-Lease & Third-Party Operator Cleanup
*Policy Update: Wet-leases and third-party operated regional/ACMI aircraft are now excluded from mainline fleet presets (handled natively via PaxStudio wet-lease workflows).*
- **Qatar Airways (`QTR` — Rev 2):** Removed `B787-8 V2 (267)` (Oman Air wet-lease).
- **Riyadh Air (`RXI`):** Excluded leased `B787-9 (288)` (`HZ-RXX`); mainline-only `B787-9 (290)` retained.
- **flydubai (`FDB`):** Excluded wet-leased `B737-800F Cargo` (SolitAir).
- **American Airlines (`AAL` — Rev 2):** Removed 5 third-party American Eagle regional configs (`CRJ-700`, `CRJ-900`, `E145`, `E170`, `E175` — available under `ENY`, `JIA`, `PDT`, `SKW`, `RPA`).
- **Delta Air Lines (`DAL` — Rev 2):** Removed 10 third-party Delta Connection regional configs (`CRJ-550`, `CRJ-700 65S/69E/69S`, `CRJ-900 70/76`, `E170`, `E175 70S/ES4/ES5` — available under `SKW`, `EDV`, `RPA`).
- **United Airlines (`UAL` — Rev 2):** Removed 5 third-party United Express regional configs (`CRJ-200`, `CRJ-550`, `E145XR`, `E170`, `E175`).
- **Alaska Airlines (`ASA` — Rev 2):** Removed 2 third-party regional configs (`E175 QXE`, `E175 SKW` — available under `QXE`, `SKW`).

---

# Afterburner Dispatch Suite v4.1.1-beta.1 — Verified Middle East Big Four Fleets (UAE, QTR, ETD, SVA — 119 Operators / 72 Verified)

### What's New in v4.1.1-beta.1
- **Verified Middle East Big Four Fleet Batch (36 Models / 74 Configs, Manually Checked & Press-Release Audited Nov 26, 2026 — Total 119 Operators / 72 Verified):**
  - **Emirates (`UAE` — Rev 1, 6 Models / 20 Configs):** A350-900 359G/359U ULR (312/298), A380-800 (9 configs: 388J/K/L/R/P/U/M/Y/V from 468 to 615 seats), B777-200LR 77LK Retrofit (276), B777-300ER (6 configs: 77WH/WR/WQ/WM/WS & 77WT Game Changer), B777F Cargo, and B777-300ERSF Cargo.
  - **Qatar Airways (`QTR` — Rev 1, 10 Models / 18 Configs):** A320 320H/320L (144/132), A321neo (236), A350-900 (283), A350-1000 V1/V2 (327/395), A380-800 (517), B777-200LR 77K/77L (272/276), B777-300ER 77P/77I/77N/7D1/7D3 (294–412), B787-8 V1/V2 (254/267), B787-9 (311), and B777F Cargo.
  - **Etihad Airways (`ETD` — Rev 1, 11 Models / 21 Configs):** A320 V1/V2 (136/158), A320neo (176), A321 (196), A321neo V1-V3 (198/208/223), A321LR (160), A350-1000 (371), A380-800 V1/V2 (486/496), B777-300ER V1-V3 (402/370/328), B787-9 V1-V4 (226/290/303/299), B787-10 V1/V2 (327/336), and B777F Cargo.
  - **Saudia (`SVA` — Rev 1, 9 Models / 15 Configs):** A320 32U/32N (110/144), A321 (165), A321neo (188), A321XLR (144), A330-300 333/33D/33R (298/288/330), B777-300ER 77Z/77H/77D/77A (290/381/405/413), B787-9 (298), B787-10 (357), and B777F Cargo.

---

# Afterburner Dispatch Suite v4.1.0 — Multi-Sim Scenery Engine, SkyAdventures Bridge, 30/90/180d Analytics & Complete European Fleet Database (119 Operators)

### What's New in v4.1.0 (Stable Release)
- **Final European LCC Fleet Batch (13 Models / 16 Configs, Manually Checked Nov 25, 2026 — Total 119 Operators / 68 Verified):**
  - **easyJet (`EZY` — Rev 1, 4 Models / 5 Configs):** A319 (156), A320 V1/V2 (180/186), A320neo (186), and A321neo (235).
  - **Ryanair (`RYR` — Rev 1, 2 Models / 2 Configs):** B737-800 (189) and B737 MAX 8200 (197).
  - **Lauda Europe (`LDA` — NEW, Rev 1, 1 Model / 1 Config):** A320 (180).
  - **Wizz Air (`WZZ` — Rev 1, 5 Models / 6 Configs):** A320 V1/V2 (180/186), A320neo (186), A321 (230), A321neo (239), and A321XLR (239).
  - **airBaltic (`BTI` — Rev 1, 1 Model / 2 Configs):** A220-300 V1 (148) and V2 `YL-AAV` to `X` (149).
- **Complete v4.1.0 Release Rollup (All Beta Highlights Included):**
  - **Verified Multi-Storefront Scenery Engine (`schema_v = 2`):** Strict ICAO-matched scraping across iniBuilds, Contrail, OrbxDirect, simMarket, Flightsim.to, X-Plane.org Store, and X-Plane Scenery Gateway API; official + 3rd-party storefront grouping; live out-of-5 site ratings; MSFS 2024/2020 handcrafted edition badges; explicit **Not Available** handling; **`🌍 Scenery`** button in *My Requested Routes*; and **`↻ Refresh Cache`** controls.
  - **SkyAdventures Bridge & PaxStudio Integration:** Tour leg prefill shortcuts, ferry-mission aircraft protection, and Admin-configurable auto-hide for duplicate SimBrief buttons when PaxStudio is installed.
  - **Expanded 30 / 90 / 180-Day Local VA Analytics & Host-Locked URL Transfers:** Subfleet/cabin health checks plus self-service URL transfer & testing slot requests.
  - **Full European Fleet Verification (29 European Carriers Verified Across `v4.1.0`):** Air France-KLM Group (`AFR`, `HOP`, `KLM`, `KLC`), Lufthansa Group (`DLH`, `VLH`, `GEC`, `SWR`, `AUA`, `BEL`, `ITY`), IAG Group (`IBE`, `IBS`, `ANE`, `EIN`, `EAI`, `VLG`), Virgin Atlantic (`VIR`), TAP Group (`TAP`, `PGA`), Nordic carriers (`SAS`, `SVS`, `FIN`, `FCM`), Turkish (`THY`), LOT (`LOT`), Icelandair (`ICE`), Condor (`CFG`), and European LCCs (`EZY`, `RYR`, `LDA`, `WZZ`, `BTI`).
  - **Standalone `VaultLoader` & Config-Cache Hardening:** 4-layer key resolver (`env()` → `$_ENV`/`$_SERVER`/`getenv()` → `config()` → `.env` fallback) for rock-solid operation under `php artisan config:cache` / `optimize`.

---

# Afterburner Dispatch Suite v4.1.0-beta.9 — Verified Turkish, LOT, Icelandair & Condor Fleets (THY, LOT, ICE, CFG — 118 Operators)

### What's New in v4.1.0-beta.9
- **Verified European & Transatlantic Fleet Batch (36 Models / 57 Configs, Manually Checked Nov 25, 2026 — Total 118 Operators):**
  - **Turkish Airlines (`THY` — Rev 1, 15 Models / 31 Configs):** A319 (132), A320 V1-V4 (159/162/180/186), A321 32R/32M/V1/V2 (180/178/194/220), A321neo V1/V2 (182/190), B737-800 78D/738 (151/154), B737-900ER 79D/739/79B (169/172/151), B737 MAX 8/9 (151/169), A330-200 332/33A/33M (250/279/252), A330-300 333/33S (289/305), A350-900 V1-V3 (329/316/340), B777-300ER V1/V2 (349/400), B787-9 (300), A330-200F Cargo, and B777F Cargo.
  - **LOT Polish Airlines (`LOT` — Rev 1, 8 Models / 11 Configs):** E175 V1/V2 (82/88), E190 (106), E195 V1/V2 (112/118), E195-E2 (136), B737-800 (186), B737 MAX 8 V1/V2 (186/189), B787-8 (252), and B787-9 (294).
  - **Icelandair (`ICE` — Rev 1, 8 Models / 10 Configs):** A321LR (187), B737 MAX 8 (160), B737 MAX 9 V1/V2 (178/176), B757-200 V1/V2 (183/184), B767-300ER (262), B767-300BCF Cargo, and Dash 8-200/400 (36/76).
  - **Condor (`CFG` — Rev 1, 5 Models / 5 Configs):** A320 (180), A320neo (180), A321 (220), A321neo (233), and A330-900neo (310: 30J/64P/216Y).

---

# Afterburner Dispatch Suite v4.1.0-beta.8 — Verified Virgin Atlantic, TAP & Nordic Group Fleets (VIR, TAP, PGA, SAS, SVS, FIN, FCM — 118 Operators)

### What's New in v4.1.0-beta.8
- **Verified European & Nordic Fleet Batch (28 Models / 34 Configs, Manually Checked Nov 25, 2026 — Total 118 Operators):**
  - **Virgin Atlantic (`VIR` — Rev 1, 4 Models / 6 Configs):** A330-300 (264), A330-900neo 32J/48J (262/232), A350-1000 44J/Leisure (335/397), and B787-9 (258).
  - **TAP Air Portugal (`TAP` — Rev 1, 8 Models / 10 Configs):** A319 (144), A320/A320neo (174), A321 (216), A321LR (171), A321neo V1/V2/V3 (216/218/221), A330-200 (267), and A330-900neo (298).
  - **TAP Express / Portugália (`PGA` — NEW, Rev 1, 2 Models / 2 Configs):** E190 (106) and E195 (118).
  - **SAS Scandinavian Airlines (`SAS` — Rev 1, 6 Models / 6 Configs):** A319 (150), A320 (168), A320neo (180), A321LR (157), A330-300 (270), and A350-900 (300).
  - **SAS Link (`SVS` — NEW, Rev 1, 1 Model / 1 Config):** E195 (122).
  - **Finnair (`FIN` — Rev 1, 5 Models / 6 Configs):** A319 (144), A320 (174), A321 (209), A330-300 AirLounge (279), and A350-900 V1/V2 AirLounge (278/321).
  - **Norra / Nordic Regional Airlines (`FCM` — NEW, Rev 1, 2 Models / 3 Configs):** ATR 72-500 V1/V2 (72/70) and E190 (100).

---

# Afterburner Dispatch Suite v4.1.0-beta.7 — Verified Brussels, ITA & Remaining IAG Group Fleets (BEL, ITY, IBE, IBS, ANE, EIN, EAI, VLG — 115 Operators)

### What's New in v4.1.0-beta.7
- **Verified European Group Fleet Batch (37 Models / 44 Configs, Manually Checked Nov 25, 2026 — Total 115 Operators):**
  - **Brussels Airlines (`BEL` — Rev 1, 4 Models / 5 Configs):** A319 (141), A320 (180), A320neo (180), and A330-300 V1 Boutique Hotel / V2 OO-SFJ/Q (295/285).
  - **ITA Airways (`ITY` — Rev 1, 9 Models / 10 Configs):** A220-100/300 (125/148), A319 (138), A320 V1/V2 (174/180), A320neo (180), A321neo 3-class (165), A330-200 (256), A330-900neo (291), and A350-900 (319).
  - **Iberia (`IBE` — Rev 1, 8 Models / 10 Configs):** A319 (141), A320 (180), A320neo (186), A321 (217), A321XLR (182), A330-200/300 (288/292), and A350-900 V1/Next Cabin/EC-OAV (348/352/334).
  - **Iberia Express (`IBS` — NEW, Rev 1, 2 Models / 2 Configs):** A320 (180) and A321neo (232).
  - **Air Nostrum / Iberia Regional (`ANE` — NEW, Rev 1, 2 Models / 2 Configs):** ATR 72-600 (72) and CRJ-1000 (100).
  - **Aer Lingus (`EIN` — Rev 1, 6 Models / 8 Configs):** A320 (174), A320neo (186), A321LR (184), A321XLR (184), A330-200 V1/V2 (266/273), and A330-300 V1/V2 (317/313).
  - **Emerald Airlines / Aer Lingus Regional (`EAI` — NEW, Rev 1, 1 Model / 1 Config):** ATR 72-600 (72).
  - **Vueling (`VLG` — Rev 1, 5 Models / 6 Configs):** A319 (144), A320 V1/V2 (180/186), A320neo (186), A321 (220), and A321neo (236).

---

# Afterburner Dispatch Suite v4.1.0-beta.6 — Verified Lufthansa Group Fleets (DLH, VLH, GEC, SWR, AUA — 112 Operators)

### What's New in v4.1.0-beta.6
- **Verified Lufthansa Group Fleet Batch (35 Models / 44 Configs, Manually Checked Nov 25, 2026 — Total 112 Operators):**
  - **Lufthansa (`DLH` — Rev 1, 13 Models / 19 Configs):** A319 (138), A320 V1/V2 (168/180), A320neo (180), A321 (205), A321neo (215), A330-300 (255), A340-300 (279), A350-900 359/35P Allegris/35S (293/267/318), A350-1000 Allegris (300), A380-800 V1/V2 2014/2026 cabins (509/499), B747-400 (371), B747-8 74H/74P Allegris (364/348), and B787-9 78S/789 Allegris (294/287).
  - **Lufthansa City Airlines (`VLH` — NEW, Rev 1, 3 Models / 4 Configs):** A220-300 (148), A319 V1/V2 (150/144), and A320neo (180).
  - **Lufthansa Cargo (`GEC` — Rev 1, 2 Models / 2 Configs):** B777F Cargo and A321F Cargo.
  - **SWISS (`SWR` — Rev 1, 10 Models / 11 Configs):** A220-100/300 (125/145), A320/A320neo (180), A321/A321neo (219/216), A330-300 Legacy & SWISS Senses (236/226), A340-300 (215), A350-900 SWISS Senses (243), and B777-300ER (320).
  - **Austrian Airlines (`AUA` — Rev 1, 7 Models / 8 Configs):** E195 (120), A320 V1/V2 (174/180), A320neo (180), A321 (206), B767-300ER (211), B777-200ER (330), and B787-9 (294).

---

# Afterburner Dispatch Suite v4.1.0-beta.5 — Verified Air France-KLM Group Fleets (AFR, HOP, KLM, KLC — 111 Operators)

### What's New in v4.1.0-beta.5
- **Verified Air France-KLM Group Fleet Batch (28 Models / 36 Configs, Manually Checked Nov 25, 2026 — Total 111 Operators):**
  - **Air France (`AFR` — Rev 1, 11 Models / 17 Configs):** A220-300 (148), A318 (131), A319 Euro (143), A320 Euro/Métro (174/178), A321 (212), A330-200 (224), A350-900 V1/V2/V3 2019/2023/2026 cabins (324/292/290), B777-200ER (328), B777-300ER Old/New La Première, 3-Class & Leisure COI (296/312/369/472), B777F Cargo, and B787-9 (279).
  - **Air France HOP (`HOP` — NEW, Rev 1, 2 Models / 3 Configs):** E170 (76) and E190 V1/V2 (100/110).
  - **KLM (`KLM` — Rev 1, 12 Models / 12 Configs):** A321neo (227), B737-700/800/900 (142/186/192), A330-200/300 (268/292), 2026 A350-900 (331), 2026 B777-200ER (286), B777-300ER (381), B787-9/10 (275/318), and B747-400ERF Cargo.
  - **KLM Cityhopper (`KLC` — NEW, Rev 1, 3 Models / 4 Configs):** E175 (88), E190 (100), and E195-E2 V1/V2 2021/2026 cabins (132/136).
- **Cleaned Public Beta History:** Folded all pre-release fixes cleanly into `v4.1.0-beta.4`.

---

# Afterburner Dispatch Suite v4.1.0-beta.4 — Verified Multi-Storefront Scenery Scraper, Default Sim Editions & My Requested Routes Scenery Button

### What's New in v4.1.0-beta.4
- **Verified Multi-Storefront Scenery Scraping (`schema_v = 2`):** Automatically invalidates legacy `v1` cache entries (replacing retired `flightsim.to/discover/{ICAO}` links) and scrapes/parses real ICAO-matched product URLs across **iniBuilds**, **Contrail**, **OrbxDirect**, **simMarket**, **Flightsim.to**, **X-Plane.org Store**, and the **X-Plane Scenery Gateway API**.
- **Official + 3rd-Party Storefront Grouping, Out-of-5 Ratings & "Not Available" Handling:** Groups 3rd-party storefront links alongside official developer links, displays out-of-5 ratings fetched directly from each respective site (zero server-hosted reviews), and explicitly marks unavailable sims as **Not Available** instead of showing placeholder links.
- **Default Sim / Handcrafted Editions:** Displays MSFS 2024 & MSFS 2020 Standard / Deluxe / Premium Deluxe / Aviator / World Update status and X-Plane 12/11 3D Gateway status alongside verified payware/freeware listings.
- **My Requested Routes Scenery Button + Live Cache Refresh:** Adds a **`🌍 Scenery`** button on every route in *My Requested Routes* (opening a modal across all origin/destination/multi-leg airports) plus **`↻ Refresh Cache`** controls in the pilot UI and Admin.
- **Auto-Hide SimBrief When PaxStudio Is Installed (Admin-Configurable):** Hides the duplicate `SimBrief` button in *My Requested Routes* by default when PaxStudio is installed (`show_simbrief_with_paxstudio = 0`), with an Admin → Settings toggle (**SimBrief Button w/ PaxStudio**) if you prefer showing both.
- **Standalone `VaultLoader` & Config-Cache Hardening:** Upgrades `VaultLoader` and `UpdateManager` with a 4-layer key resolver (`env()` → `$_ENV`/`$_SERVER`/`getenv()` → `config('afterburner.standalone_key')` → direct `.env` fallback) plus controller bootstrap guards so Standalone `.abx` modules never fail to load under `php artisan config:cache` / `optimize`.

---

# Afterburner Dispatch Suite v4.1.0-beta.1 — Multi-Sim Scenery & Reviews, SkyAdventures Bridge, 30/90/180d Analytics & Host-Locked URL Transfers

### What's New in v4.1.0-beta.1
- **Multi-Simulator Scenery Availability & Review Engine (`Support/SceneryService.php`):**
  - Supports **MSFS 2024 (PC)**, **MSFS 2024 (Xbox / PS5)**, **MSFS 2020 (PC / Xbox)**, **X-Plane 12**, **X-Plane 11**, **Prepar3D v6**, and **Prepar3D v5**.
  - Prioritizes **Native** scenery and explicitly flags **Compatible** fallbacks (`Source Sim → Target Sim`), with install instructions, store/download links, Freeware/Payware filters, and multi-leg ICAO deduplication.
  - Automatic first-use & upgrade **Pilot Simulator Onboarding** in Dispatch Options, local review caching (`afterburner_scenery_cache`) refreshed on `CronDaily`, **VA Admin "Recommended by VA" Scenery Pins**, and **In-VA Pilot Ratings & 1-Click Broken-Scenery Flags** synced to `AfterburnerServer` for developer relay.
- **SkyAdventures Bridge (`Support/SkyAdventuresBridge.php` & `CompanionModuleManager.php`):**
  - Companion detection & updates for `MANFahrer-GF/SkyAdventures`, active Tour leg prefill shortcuts in Dispatch, scenery preview on tour legs, `sa_ferry_missions.locked = 1` aircraft protection, and PaxStudio health warnings when experimental Fleet/Ferry mode is enabled.
- **Expanded `30d` / `90d` / `180d` Local VA Analytics (`Support/DispatchAnalyticsService.php`):** Adds 180-day trends plus Subfleet & Cabin Health (missing `subfleet_fare` cabins, >50-char names, SimBrief airframe coverage %).
- **Client URL Transfer & Testing Slot Request UI:** Request a live URL transfer or testing host directly from **License & Storefront** (14-day grace + 48-hour active auto-cutover via `AfterburnerServer v3.0.5-beta.1`).

---

# Afterburner Dispatch Suite v4.0.9 — Verified North America & British Airways Group Fleet Expansion (VXP, AMX, SLI, VOI, VIV, BMA, BAW, EFW, CFE + UAL/AAL Press-Room Updates)

### What's New in v4.0.9
- **33 New Verified Base Planes / 46 Configurations (`Manually checked Nov 25, 2026`, cross-checked across official fleet pages, official airline newsrooms, `aerolopa.com`, `seatmap.app`, `seatmaps.com`, and `flightq.app`):**
  - **British Airways Group (`BAW` / `EFW` / `CFE` — Rev 1, `NEW`):** Full 21-config fleet including 2026 retrofitted **A380-800 388 (`417`: 12F/106J/84P/215Y)**, A380-800 38A (`469`), A350-1000 (`331`), B777-200ER (`77M`/`77L`/`77S`/`77T`), B777-300ER `77H` (`256`), B787-8 `78E` (`204`), B787-9 (`789` & 2026 Club Suite `78N`), B787-10 (`781`/`781B`), mainline A319/A320/A320neo/A321neo, plus newly added **BA Euroflyer (`EFW`)** (`A320 20E` & `A321 21V`) and **BA CityFlyer (`CFE`)** (`E190`).
  - **Avelo Airlines (`VXP` — Rev 1, `NEW`):** B737-700 (`149`: 44W/105Y) and B737-800 (`189`: 57W/132Y) Extra Leg Room cabins.
  - **Aeroméxico (`AMX` — Rev 1, `NEW`) + Aeroméxico Connect (`SLI` — Rev 1, `NEW`):** B737-800 (`160` & `180` DOM), B737 MAX 8 (`166`), B737 MAX 9 (`181`), B787-8 (`243`), B787-9 (`274`), and newly added Connect E190 (`99`).
  - **Volaris (`VOI` — Rev 1, `NEW`):** Q3 2026 all-Airbus fleet: A320 (`174`/`179`/`180`), A320neo (`186`), A321 (`218`/`230`), and A321neo (`230`/`239`); retired A319 removed.
  - **Viva (`VIV` — Rev 1, `NEW`):** A320 (`180`), A320neo (`186`), A321 (`220`), and A321neo (`240`).
  - **BermudAir (`BMA` — Rev 1, `NEW`):** E175 (`70`), E190 (`96`), and newly announced E190F Cargo freighter.
- **Official Press-Room Audits (`UAL` Rev 3 & `AAL` Rev 2):**
  - **United Airlines (`UAL` — Rev 3, `UPD`):** Aligned Elevated `B787-9 V2 (222)` to official United Newsroom split (`64J / 35P / 33W / 90Y`).
  - **American Airlines (`AAL` — Rev 2, `UPD`):** Added retrofitted `A320 V2 (150)` (`16F / 33W / 101Y`) alongside `A320 V1 (150)` per official `news.aa.com`.
- **Encrypted Fleet Vault Expanded to 109 Operators (`ABFV02` AES-256-GCM-SIV):** 100% compatible with **`AfterburnerServer v3.0.4`** (no server reinstall required; decryption keys remain strictly server-contacted via Ed25519-signed `/entitlements`).

---

# Afterburner Dispatch Suite v4.0.8 — Standalone Self-Test ABX2 Vault Counter Fix

### What's New in v4.0.8
- **Fixed Standalone ABX2 Encrypted Vault Self-Test False Negative (`Support/VaultLoader.php`):**
  - Added `VaultLoader::getLoadedCount()` (eagerly invoking `self::loadAll()` to verify all encrypted `.abx` modules on demand) and `VaultLoader::getTotalCount()` so System Self-Test accurately reports `Decrypted: 13/13 .abx modules (XChaCha20-Poly1305 + Ed25519)` instead of `0/13`.
- **Version Sync Across All Editions (`v4.0.8`):** Keeps DRM Client, GitHub Repo Mirror, and Encrypted Standalone Bundle aligned.
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` (`ABFV02` AES-256-GCM-SIV vault) — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.7 — Subfleet Creator Row Selection Hotfix

### What's New in v4.0.7
- **Fixed Subfleet Creator "Please select at least one aircraft / variant first." Bug (`Resources/views/admin/index.blade.php`):**
  - Replaced destructive table re-renders (`tb.innerHTML`) on row checkbox toggles with in-place state & summary updates (preserving scroll position and focus).
  - Added live DOM-to-state checkbox synchronization (`rrSfcSyncSelectionFromDom()`) plus delegated change/click handlers inside `rrSfcProceedFromScreen1()`, ensuring any checked aircraft/variant row is always recognized when proceeding to Step 2 or creating subfleets.
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` (`ABFV02` AES-256-GCM-SIV vault) — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.6 — Standardize Existing Fixes & Verified Flair Airlines (FLE)

### What's New in v4.0.6
- **Standardize Existing Fixer Bug Fixes:**
  - Fixed `Call to undefined method ClientSettings::saveMany()` inside `SubfleetCreatorService::executeStandardize()` by routing syntax persistence through `ClientSettings::save()`.
  - Fixed `rrSfcStdRenderTokens()` in `Resources/views/admin/index.blade.php` calling `renderTemplate()` instead of `renderSyntax()`, so selecting a Real-World Operator Preset or clicking **Auto-Match** immediately populates `New type`, `New name`, `SimBrief ID`, and the live **Cabin Layout Fix** pills.
- **Verified Fleet Addition (`Manually checked Nov 24, 2026`, cross-checked via `flyflair.com`, `seatmap.app`, and `seatmaps.com`):**
  - **Flair Airlines (`FLE` — Rev 1, `NEW`):** Added `B737-800 V1 (186)`, `B737-800 V2 (189)`, and `B737 MAX 8 (189)` all-Economy layouts.
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` (DRM Client `ABFV02` AES-256-GCM-SIV vault) — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.5 — Per-Airline Seat Map Revisions, Update Banner & `seatmaps.com` Fleet Refinements

### What's New in v4.0.5
- **Per-Airline Seat Map Revision System & Top-of-Panel Update Banner (`SubfleetCreatorService` + Admin UI):**
  - Added a pinned **New & Recently Updated Seat Maps** banner at the top of Subfleet Creator Screen 1 with 1-click airline jump links.
  - Operator dropdown now displays **`[NEW • Rev X]`**, **`[UPDATED • Rev X]`**, and **`[Rev X]`** status badges (fully searchable by typing `NEW`, `UPDATED`, or `REV`).
  - Added a **Selected Airline Revision Strip** above the aircraft table showing revision number, verification date, sources (`official`, `seatmap.app`, `seatmaps.com`), and release notes, plus per-row **`[NEW]` / `[UPD]` / `[2027]`** tags.
- **5 Airline Fleet & Cabin Refinements Cross-Checked via `seatmaps.com`:**
  - **Delta Air Lines (`DAL` — Rev 3):** Added **`A321neo 3NP Interim (164)`** (`44F/54W/66Y`) and updated Comfort+ counts on `A321neo 3NE` (`20F/60W/114Y`), `A220-100` (`12F/20W/77Y`), and `A220-300` (`12F/43W/75Y`).
  - **Frontier Airlines (`FFT` — Rev 2):** Added 2026 First Class retrofit configs **`A320ceo FC (170)`** (`8F/162Y`) and **`A320neo FC (176)`** (`8F/168Y`).
  - **Allegiant Air (`AAY` — Rev 2):** Added Arriving 2027 **`B737 MAX 8 First 2027 (188)`** (`8F/180Y`).
  - **Breeze Airways (`MXY` — Rev 2):** Added premium-heavy **`A220-300 V2 (126)`** (`36F/90Y`).
  - **JetBlue Airways (`JBU` — Rev 2):** Aligned `A220-300` (`20W/120Y`) and `A321 Mint` (`16J/30W/113Y`) EvenMore counts to official row counts.
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.4 — Verified Canadian Fleet & Sun Country Expansion (SCX, ACA, JZA, ROU, WJA, WEN, POE, TSC)

### What's New in v4.0.4
- **33 New Verified Base Planes / 44 Configs (`Manually checked Nov 24, 2026`, cross-checked against official carrier fleet pages & `seatmap.app`):**
  - **Sun Country Airlines (`SCX`):** B737-800 (186 & 68-seat VIP Charter), B737-900ER (186), B737-800BCF Cargo (Amazon Air).
  - **Air Canada Group (`ACA`, `JZA`, `ROU`):** Full mainline fleet including A220-300, A320/A321/A321XLR, A330-300, B737 MAX 8 (169/189), B767-300F Cargo, B777-200LR/300ER, B787-8/9, **Arriving 2027 B787-10 (332)**, plus Air Canada Express (`JZA`) and Air Canada Rouge (`ROU`).
  - **WestJet Group (`WJA`, `WEN`):** B737 MAX 8 & B737-800 (L1/L2 174-seat refreshed cabins), B737-700 (132), B787-9 (320), and WestJet Encore Dash 8-400 (78).
  - **Porter Airlines (`POE`):** Embraer E195-E2 (132: 16 PorterReserve / 20 Stretch / 96 Classic) and Dash 8-400 (78: 6 PorterReserve / 72 Classic).
  - **Air Transat (`TSC`):** A321-200 (198), A321LR (199), A330-200 (345/332/330), and A330-300 (346/365).
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.3 — Verified US Fleet Expansion (SWA, ASA, HAL, JBU, AAY, FFT, MXY + 2027 DAL A35K)

### What's New in v4.0.3
- **30 New Verified Base Planes / 35 Configs (`Manually checked Nov 24, 2026`, cross-checked against `seatmap.app`):**
  - **Southwest Airlines (`SWA`):** 737-700 (137), 737-800 (175), 737 MAX 8 (175) with 2026 Extra Legroom cabins.
  - **Alaska Airlines (`ASA`) + Horizon Air (`QXE`):** 787-9 (300), 737 MAX 9 (178), 737-900ER (178), 737 MAX 8 (161), 737-800 (161), 737-800F/737-700F Cargo, 737-700 (124), E175 (`QXE`/`SKW`).
  - **Hawaiian Airlines (`HAL`):** A330-200 (278), A330-300F Cargo, A321neo (189), B717-200 (128).
  - **JetBlue Airways (`JBU`):** A220-300 (140), A320 (162), A321 Classic (200), A321 Mint (159), A321neo (200), A321neo Mint (160), A321LR Mint (138).
  - **Allegiant Air (`AAY`):** A319 (156), A320 (177/180), B737 MAX 8 (190).
  - **Frontier Airlines (`FFT`):** A320 (180), A320neo (186), A321 (230), A321neo (240).
  - **Breeze Airways (`MXY`):** A220-300 (137 — 12 Breeze Ascent / 125 Economy).
  - **Delta Air Lines (`DAL`) & United (`UAL`) Updates:** Added Delta's **Arriving 2027 A350-1000** (314 seats) and United's **767-300ER Standard** (203 seats); purged retired/decommissioned layouts.
- **100% Compatible with `AfterburnerServer v3.0.4`:** Uses the existing Cloud DRM `fleet_key` — no server reinstall required.

---

# Afterburner Dispatch Suite v4.0.2 — Cloud DRM Encrypted Fleet Vault & Verified US Big-3 Fleets

### What's New in v4.0.2
- **Cloud DRM-Keyed AES-256-GCM Fleet Vault (`Resources/data/fleet_presets.dat`):** All 104 airline & charter fleet presets are now AES-256-GCM encrypted on disk and decrypted strictly in memory using the `fleet_key` returned by your Cloud DRM `/entitlements` server.
- **62 Verified Base Planes / 84 Configs (`Manually checked Nov 24, 2026`):** Full official seat audits for **Delta Air Lines (`DAL`) + Delta Connection (`EDV`/`SKW`/`RPA`) + `75C` VIP Charter**, **American Airlines (`AAL`) + American Eagle (`ENY`/`JIA`/`PDT`)**, and **United Airlines (`UAL`) + United Express**.
- **Compact 50-Char Sim-Friendly Naming + `{CONFIG}` Column:** New default syntax `{OP_ICAO} {AIRCRAFT} {VARIANT} {CONFIG} ({PAX})` with editable airframe tags (`WL`, `No-WL`, `Scimitar`, `SL`, `NGX`), strict phpVMS `VARCHAR(50)` capping, and live 50-char warning badges in Screen 1.
- **DynamicFares Smart Cabin-Role Auto-Matching:** Automatically maps custom VA fare codes (`O`, `W`, `CGO`, etc.) by cabin role and fare type.

---

# Afterburner Dispatch Suite v4.0.1 — 104 Real-World Fleet & Cabin Presets (Stable Maintenance Release)
> [!NOTE]
> **STABLE DATA & MAINTENANCE RELEASE:** Expands the Automatic Subfleet Creator from 49 to **104 full real-world fleet & cabin presets** across every global region, cargo, and private/VIP aviation. Fully compatible with **AfterburnerServer v3.0.3** (no server update required).

### What's New in v4.0.1
* **+55 Detailed Real-World Fleet & Cabin Presets (104 Total in `SubfleetCreatorService.php`):**
  * **Europe (+12):** Virgin Atlantic (`VIR`, dual A339 & A35K configs), Aer Lingus (`EIN`), TAP Air Portugal (`TAP`), ITA Airways (`ITY`), Austrian Airlines (`AUA`), Brussels Airlines (`BEL`), LOT Polish Airlines (`LOT`), Icelandair (`ICE`), Condor (`CFG`), Wizz Air (`WZZ`), Vueling (`VLG`), and airBaltic (`BTI`).
  * **North America (+9):** Horizon Air (`QXE`), PSA Airlines (`JIA`), Piedmont Airlines (`PDT`), Avelo Airlines (`VXP`), BermudAir (`BMA`), Air Transat (`TSC`), Flair Airlines (`FLE`), Volaris (`VOI`), and VivaAerobus (`VIV`).
  * **Middle East & Africa (+7):** Riyadh Air (`RXI` 4-class B789), Saudia (`SVA`), flydubai (`FDB`), Ethiopian Airlines (`ETH`), Royal Air Maroc (`RAM`), El Al (`ELY`), and EgyptAir (`MSR`).
  * **Asia-Pacific & Oceania (+10):** STARLUX (`SJX`), Air New Zealand (`ANZ`), EVA Air (`EVA`), China Airlines (`CAL`), Thai Airways (`THA`), Malaysia Airlines (`MAS`), Air India (`AIC`), IndiGo (`IGO`), Virgin Australia (`VOZ`), and Scoot (`TGW`).
  * **Latin America (+6):** LATAM Chile (`LAN`), LATAM Brasil (`TAM`), Avianca (`AVA`), Azul (`AZU`), GOL (`GLO`), and Aerolíneas Argentinas (`ARG`).
  * **Dedicated Cargo (+6):** Cargolux (`CLX`), Lufthansa Cargo (`GEC`), DHL Aviation (`BCS`), Kalitta Air (`CKS`), Cargojet (`CJT`), and Maersk Air Cargo (`SRR`) — all registered for full `★` preset badges.
  * **Private, Fractional & VIP (+5):** Wheels Up (`WUP`), PlaneSense (`APS`), Tradewind Aviation (`GPD`), Nicholas Air (`JTZ`), and FlyExclusive (`JRE`).

---

# Afterburner Dispatch Suite v4.0.0 — Full Stable Release (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!NOTE]
> **PRODUCTION STABLE RELEASE:** `Afterburner Dispatch Suite v4.0.0` (paired with **AfterburnerServer v3.0.3**) graduates from the `v4.0.0-beta` series as a fully polished, feature-complete release. All existing `route_requests` and `routerequest_*` database tables are preserved intact.

### Highlights of v4.0.0 Stable
* **Complete Afterburner Dispatch Suite Rebrand & Polish:** Unified branding across the admin suite, pilot portal, email notifications, guides, `module.json`/`composer.json`, and `X-Afterburner-*` API headers (with full server backward compatibility for legacy `X-RouteRequest-*` headers and `RR-*` license keys).
* **Automatic Subfleet Creator & Standardizer:** Synced with all **439 active real-world airlines**, **385 `ICAO → IATA` mappings**, **49 detailed real-world fleet & cabin presets**, smart Cargo/Private/Commercial category starters, custom `type`/`name` syntax tokens, SimBrief Airframe ID mapping per variant, and a step-by-step cabin fare wizard with strict fare matching and inline **+ Create Fare Code**.
* **Dispatch Power Suite:** Community Route Queue & Pilot Upvoting, Live Duplicate Route Detection, Interactive Great-Circle Map & Auto-Block-Time Estimator, Aircraft Range Guardrail + Live FR24/FlightAware Check, Bulk Subfleet Sync with Saved Presets & Undo, Old Route Time Fixer, Guided Travel Dispatch, Scheduled Batch Route Digest (`CronDaily`), 30/90-Day Dispatcher Analytics, and **🩺 1-Click System Self-Test**.
* **Hardened Security & 1-Click Updates:** Ed25519-signed `DropSchedule` (`2026.11.26-v4.0.0`), OPcache-safe 1-click updates (`opcache_reset()` + `optimize:clear`), and **13/13 `ABX2`** (`XChaCha20-Poly1305` + Ed25519) encrypted Standalone vault modules delivered via **`ABPKG2` (`.abpkg`)** bundles.

---

# Afterburner Dispatch Suite v4.0.0 — 439-Airline Directory Sync & 49 Real-World Fleet Presets
> [!CAUTION]
> **FEATURE-FREEZE STABILIZATION & DATA PRE-RELEASE (TIER 3 FLAGSHIP):** Syncs the Automatic Subfleet Creator with all 439 active real-world airlines from Request New Route, adds 49 detailed real-world fleet/cabin presets, and cleans up defunct 2025–2026 carriers (paired with **AfterburnerServer v3.0.2**).

### What's New in v4.0.0
* **Cleaned & Expanded Real-World Airline Directory (439 Active Operators):** Added 37 active airlines (including BermudAir, Argentum Airways, Air Arabia Dammam `DSB`, Malta Air, Buzz, Lauda Europe, Marabu, T'way Air, AirJapan, Jetstar Japan, Tigerair Taiwan, LATAM Cargo, Avianca Cargo, Maersk Air Cargo, CMA CGM Air Cargo, and more), removed 7 ceased 2025–2026 carriers (Spirit, Silver, PLAY, Wizz Air Abu Dhabi, Eastern Airways, Blue Islands, SmartLynx) plus the unmatched Platoo entry, and fixed the duplicate `EJO` ICAO on Emirates Executive (`UAE`).
* **Subfleet Creator 2-Layer Operator Sync & Live Search (`SubfleetCreatorService.php`):** All 439 operators from Request New Route are now searchable and grouped by category directly in the Subfleet Creator with automatic `ICAO → IATA` (`{OP_IATA}`) lookup (~280 commercial carriers; blank/editable for private/charter operators).
* **49 Detailed Real-World Fleet & Cabin Presets + Smart Category Starters:** Expanded from 6 to **49 full real-world fleet presets** across North America, Europe, Middle East, Asia-Pacific, Latin America, Cargo (`FDX`, `UPS`, `GTI`), and Private/VIP (`EJA`, `VJT`, `LXJ`, `FCB`, `JSX`), with smart Cargo, Private/VIP, and Commercial starter fleets for all remaining operators.

---

# Afterburner Dispatch Suite v4.0.0 — Feature-Freeze Pre-Release
> [!CAUTION]
> **FEATURE-FREEZE PRE-RELEASE (TIER 3 FLAGSHIP):** This build completes the `v4.0.0` feature set and freezes new features ahead of `v4.0.0` Stable (paired with **AfterburnerServer v3.0.1**).

### What's New in v4.0.0
* **Custom SimBrief Airframe ID Mapping per Variant (`simbrief_airframe_sync`):** Assign exact custom SimBrief Airframe IDs (`simbrief_type`, up to 40 chars) per aircraft/variant in both the Automatic Subfleet Creator and the Existing Subfleet Standardizer.
* **30/90-Day Dispatcher Analytics & Route Demand Snapshot (`dispatch_analytics_panel` — `Support/DispatchAnalyticsService.php`):** Compact metrics strip in `/admin/afterburner` showing request volume, completion rate, average fulfillment turnaround time, top requested airports, and top requested Type Ratings.
* **1-Click System Self-Test (`system_self_test`):** New **🩺 Self-Test** button in `/admin/afterburner` that verifies PHP 8.3.36+, `libsodium` XChaCha20/Ed25519, `DropSchedule` integrity, **13/13** `ABX2` vault decryption (Standalone) or live `AfterburnerServer` handshake (DRM Client), native phpVMS cron hooks, and `/modules/AfterburnerDispatch` write permissions.
* **OPcache Reset on 1-Click Update:** Automatically invokes `opcache_reset()` before `optimize:clear` during 1-click updates so newly added routes register immediately without stale cache errors.
* **First Encrypted `.abpkg` (`ABPKG2`) Update Bundle for AfterburnerDispatch Standalone** + synced `DropSchedule` (`2026.11.26-v4.0.0`) with **AfterburnerServer v3.0.1**.

---

# Afterburner Dispatch Suite v4.0.0 (formerly RouteRequest)
> [!CAUTION]
> **MAJOR REBRAND PRE-RELEASE (TIER 3 FLAGSHIP):** `RouteRequest` is now **Afterburner Dispatch Suite** (`modules/AfterburnerDispatch`, `Modules\AfterburnerDispatch`), paired with **AfterburnerServer v3.0.0** (`modules/AfterburnerServer`). Existing database tables (`route_requests`, `routerequest_*`) are preserved 100% intact for zero data loss.

### What's New in v4.0.0
* **Full Module & Namespace Rebrand:** Migrated to `modules/AfterburnerDispatch` (`Modules\AfterburnerDispatch`), `/afterburner` pilot portal, `/admin/afterburner` dispatch panel, and `ffpoke/phpvms7-AfterburnerDispatch`.
* **Seamless Key & Data Continuity:** Keeps all existing Fantasy Air database tables intact, accepts `AB_STANDALONE_KEY` with automatic fallback to `RR_STANDALONE_KEY`, and upgrades Standalone vault files to `.abx` (`ABX2` `XChaCha20-Poly1305` + Ed25519) with `.abpkg` (`ABPKG2`) 1-click updater ready for `v4.0.0+`.
* **Paired with AfterburnerServer v3.0.0:** Issues `AB-FLG-` / `AB-EXEC-` / `AB-BSC-` license keys (while keeping existing `RR-*` keys valid) and serves both `/api/afterburner-drm` and legacy `/api/routerequest-drm`.

---

---

## Legacy Pre-v4.0 History (v1.0.0 – v3.2.0)

### Version 4.0.0 — Automatic Subfleet Creator, Step-by-Step Cabin Fare Wizard & Subfleet Standardizer (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Automatic Subfleet Creator by VA Airline & Real-World Operator (`Support/SubfleetCreatorService.php`):** Pick your destination phpVMS VA Airline separately from the Real-World Operator (`DAL`, `UAL`, `AAL`, `ACA`, `JZA`, `SWA`, or Custom), customize `type` and `name` syntax with auto-collapsing tokens (`{OP_ICAO}`, `{ICAO}`, `{IATA}`, `{VARIANT}`, `{PAX}`), auto-match phpVMS Type Ratings by ICAO (with per-row override), and attach default Ranks & Fuel Type.
* **Step-by-Step Per-Plane Cabin Fare Mapping Wizard (Strict Match + Inline Create Fare Code):** Walks 1 aircraft/variant at a time with pre-filled cabin seat counts, existing phpVMS Fare dropdowns, editable Fare Codes, strict matching against your `fares` table (warns on unmatched codes), and an inline **+ Create New Fare Code** creator.
* **Existing Subfleet Standardizer / Cleanup Mode (`subfleet_creator_bulk`):** Safely rename existing subfleets' `type` and `name` by ID with collision checking while preserving all flights, aircraft, and PIREPs.
* **Updated Encrypted `DropSchedule.php` (`2026.11.25-v3.2.0`) & 12/12 `RRX2` Standalone Vault:** Adds `subfleet_creator_single` (1 aircraft/variant at a time on Tier 1) and `subfleet_creator_bulk` (Executive/Flagship), synced with `AfterburnerServer v2.2.5`, and encrypts `SubfleetCreatorService.rrx` into the `RRPKG2` Standalone vault.

### Version 3.2.0-beta.5 — Targeted Performance Optimization & Code Cleanup (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Fixed & Memoized `ClientSettings` (`Support/ClientSettings.php`):** Added `digest_enabled`, `digest_window_hours`, `digest_recipient_email`, and `last_digest_sent_at` to the `ClientSettings` persistence whitelist so Scheduled Batch Route Digest settings save cleanly, and added per-request static memoization to cut repeated settings DB queries to 1 per request.
* **Eliminated N+1 Query in `checkDuplicate()` (`RouteRequestController.php`):** Replaced per-row upvote count queries with a single batched `WHERE IN ... GROUP BY` query.
* **Per-Request Memoization in `DrmEntitlements::current()` (DRM Client):** Caches resolved entitlements in static memory for the duration of the HTTP request to avoid redundant cache/DB lookups.
* **Master Server Performance Overhaul (`AfterburnerServer v2.2.4`):** Memoized & cached `ensureLicensesTableExists()` / `ensureInstallsTableExists()` (eliminating ~25 `INFORMATION_SCHEMA` queries per API call), memoized `PaymentGatewayService::getSettings()` with clean empty-string clearing for `routerequest_min_version`, and removed redundant `require_once` blocks.

### Version 3.2.0-beta.4 — Duplicate Guard, Canned Notes, Native Cron Force-Update & RRPKG2 XChaCha20 (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Live Duplicate Route Detection & Community Merge (`duplicate_route_guard`):** Checks active schedules and open requests in real time as pilots select `DEP → ARR`, linking directly to existing flights or offering 1-click Community Queue upvoting.
* **Admin Dispatcher Canned Responses & Presets (`dispatch_canned_notes`):** One-click status + admin note presets inside `/admin/afterburner` for rapid dispatch turnaround.
* **Built-In phpVMS Cron Hooks (`Listeners/CronAutoMaintenanceListener.php`):** Native `CronHourly` automatic force-update (DRM Client, atomic cache lock, zero ACARS impact) when `AfterburnerServer v2.2.3` enforces a minimum version floor, plus native `CronDaily` Scheduled Batch Route Digest execution.
* **Upgraded Encrypted Standalone (`RRPKG2` + `RRX2` `XChaCha20-Poly1305` — Standalone Only):** Upgrades the encrypted Standalone package and all 11/11 `.rrx` vault modules to 24-byte-nonce `XChaCha20-Poly1305` + Ed25519 signatures (keyed with your existing `RR_STANDALONE_KEY`).
* **Staggered-Flagship `DropSchedule.php` (`2026.11.24-v3.2.0`):** Synchronized across `RouteRequest v4.0.0` and `AfterburnerServer v2.2.3` (including `portal_key_diagnostics`).

### Version 3.2.0-beta.3 — Community Route Queue, Scheduled Batch Digest & UI Polish (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Community Route Queue & Pilot Upvoting (`community_queue`):** New **🔥 Community Queue** tab on `/routerequest` where pilots can upvote open requests (`+1` toggle, 1 vote per pilot, cannot upvote own request). Dispatchers see **`▲ N`** upvote pills and a **🔥 Top Upvoted** sort toggle in `/admin/afterburner`.
* **Scheduled Batch Route Digest (`daily_dispatch_digest` — `Support/DispatchDigestService.php` & `php artisan afterburner:send-digest`):** Compiles open queue counts, top upvoted routes, completed routes, and charters expiring within 7 days into a single Discord `#staff-dispatch` embed and/or admin email—complete with **👁 Preview Digest**, **📨 Send Digest Now**, and a copyable cPanel cron command in Dispatch Settings.
* **Pilot Frontend & Admin Panel Formatting Cleanup:** Tighter card padding, unified table header/cell alignment, cleaner filter toolbar, and sharper badge hierarchy while strictly preserving VA theme font inheritance.
* **Updated Encrypted `DropSchedule.php` (`2026.11.23-v3.2.0`) & 11/11 Encrypted `.rrx` Standalone Vault:** Adds `community_queue` and `daily_dispatch_digest` to the Ed25519-signed encrypted timetable (paired with `AfterburnerServer v2.2.1`) and encrypts `DispatchDigestService.rrx` into the Standalone `.rrpkg` vault.

### Version 3.2.0-beta.2 — Encrypted Standalone Vault (.rrx + .rrpkg) (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Option 1 — Native `libsodium` Encrypted `.rrx` Standalone Vault (`Support/VaultLoader.php` — Standalone Only):** 10 core Standalone business-logic modules are encrypted with RFC 8439 ChaCha20-Poly1305 (`RR_STANDALONE_KEY`) and Ed25519-signed into `Support/Vault/*.rrx`, decrypted in memory on boot, with automatic cleanup of legacy plaintext `.php` files.
* **Option 4 — Signed & Encrypted `.rrpkg` Standalone Distribution (Standalone Only):** First fully encrypted `.rrpkg` Standalone release (`RRPKG1` Ed25519 + ChaCha20-Poly1305 envelope), with forward-compatible `RRPKG2` (`XChaCha20-Poly1305`) decoder support added to `UpdateManager.php`.
* **Synchronized Cloud DRM Client (`v4.0.0`):** Version-aligned with zero Standalone encryption/updater code, paired with `AfterburnerServer v2.2.0` (`DropSchedule 2026.11.22-v3.2.0`).

### Version 3.2.0-beta.1 — Flagship Pre-Release (Current Beta — PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
> [!CAUTION]
> **EXPERIMENTAL PRE-RELEASE (TIER 3 FLAGSHIP ONLY):** Features in this beta build are under active testing. Use **↩ Revert to Last Stable Release** in `/admin/afterburner` anytime to roll back to Stable `v3.1.0`.

* **Ed25519-Signed & ChaCha20-Poly1305 Encrypted `DropSchedule.php` (`2026.11.22-v3.2.0`):** Feature unlock dates are now encrypted with RFC 8439 ChaCha20-Poly1305 and cryptographically signed with Ed25519—any tampering invalidates the signature and fails closed to Tier 1 Basic.
* **Subfleet Range & Runway Guardrail in Admin Generator (`subfleet_dispatch_guard`):** Cross-checks selected subfleets against route Great-Circle distance and minimum runway length (with automatic `runways` / `disposable_runways` DB lookup when present) inside `/admin/afterburner`.
* **Customer Portal Telemetry & License Health (`portal_telemetry_view` in `AfterburnerServer v2.2.0`):** Displays live heartbeat status, last ping timestamp, installed RouteRequest/PHP/PaxStudio versions, route usage, and Ed25519 DropSchedule integrity inside `/afterburner-portal`.
* **Final Unencrypted Standalone Build + Option 1/4 `.rrpkg` Receiver:** `v4.0.0` is the final unencrypted Standalone release and pre-wires the Standalone-only `.rrpkg` encrypted updater decoder (`RR_STANDALONE_KEY` in `.env`) for encrypted `v4.0.0+` builds.

### Version 3.1.0 — Full Stable Release (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Unified Split Flight Chips + Collapsible Multi-Dest Drawer (`frontend/index.blade.php`):** Paired `[✈ Fly/Bid] [✦ PaxStudio] [🗺 SimBrief]` chips and a `▾ Show All X Flights` toggle for requests with >4 flights, with pure VA theme font inheritance (clean `v3.0.4` look).
* **SimBrief OFP Instant Dispatch Bridge (`simbrief_bridge`):** 1-click pre-filled SimBrief dispatch link on every completed route.
* **Live VATSIM ATC Map Overlay (`Support/VatsimOverlayService.php`):** 2-minute server-cached active VATSIM ATC pins toggleable directly on the Great-Circle Map.
* **PaxStudio + Flagship + DisposableBasic Guided Travel & Admin Move Queue (`Support/TravelDispatchService.php`):** Interactive Aircraft Picker (Cheapest/Closest, Last Used First, Not In Use Recently), Pilot Pay balance check, **Ask Admin to Move Me** flow with Discord `#staff-dispatch` alerts, and **Allow / Deny** controls in `/admin/afterburner` when Manual PIREP filing is disabled via `ManualPirepControl`.
* **Companion Modules 1-Click Installer & Auto-Updater (`Support/CompanionModuleManager.php`):** Detects and 1-click installs/updates **`DisposableBasic`** (`FatihKoz/DisposableBasic`) and **`ManualPirepControl`** (`parkho/ManualPirepControl`) with Zip-Slip protection and live `DisposableBasic` rate readout.
* **Admin Queue Filters, Live Search, Bulk Cleanup & Auto-Expiring Charters (`admin/index.blade.php` & `AdminController.php`):** Filter pills (`All`, `Pending`, `Completed`, `Round-Trip`), live search, 1-click 30-day resolved cleanup, and optional **Auto-Expire Charter (7–90 Days)** `end_date` selector in the Flight Generator.
* **Dual-Layer `RR-META` ZIP Header + `module.json` Edition & Downgrade Guard (`Support/UpdateManager.php`):** Strict edition separation between DRM Client and Afterburner Standalone, 1-click **↩ Revert to Last Stable Release** for pre-releases, and Standalone-only `.zip` URL updater with **🔍 Test ZIP URL** and local rollback snapshots.
* **Proprietary Source-Available License, California/US SaaS Terms & Privacy Policy (`LICENSE`, `TERMS.md`, `PRIVACY.md`):** Updated legal suite for **Alexander Leard d/b/a Regal Artistic Avenue** (California, USA) with CalOPPA & voluntary CCPA/CPRA protections, plus fail-open non-PII install/activation telemetry on DRM Client.
* **Synchronized Baked-In `DropSchedule.php` (`2026.11.21-v3.1.0`):** Aligned across `RouteRequest v4.0.0` and `AfterburnerServer v2.2.0`.

### Version 3.0.7 — Great-Circle Map & Admin Auto-Est Cache Lookup Fix (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Fixed Interactive Great-Circle Map & Admin `⚡ Auto-Est` Lookup (`frontend/index.blade.php` & `admin/index.blade.php`):** Exposed `getAirportById()` on both `RRAfterburnerCache` and `RRAfterburnerAdminCache`, added an `rr-cache-ready` event hook so the Leaflet Great-Circle map renders immediately once coordinates load, and cached `select2:select` airport coordinates as a fallback.

### Version 3.0.6 — Type Ratings & Form Readability Polish (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Upgraded Signed-Off Type Ratings Tab (`Resources/views/frontend/index.blade.php`):** Replaced tiny `.small` badges with large, high-contrast `14px` sans-serif Type Rating pills (`[CODE] Aircraft Name`) on a frosted white surface (`rgba(255,255,255,0.92)`).
* **Consistent Frontend Data Typography:** Extended the readable sans-serif data font and larger badge sizing to the Great-Circle Map stats, Range Guardrail alerts, and form inputs so custom display fonts never shrink operational text.

### Version 3.0.5 — Frontend Readability & Display-Font Polish (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **High-Legibility Frontend History Table (`Resources/views/frontend/index.blade.php`):** Applied a crisp system sans-serif data font to flight chips, ICAO codes, timestamps, and Dispatch Response notes so custom geometric display fonts (such as *Possibility Bold*) remain on headers/tabs without cramping dense flight data.
* **Paired Split Flight Chips + Collapsible Multi-Dest Drawer:** Combined each flight's `Fly / Bid` and `✦ PaxStudio` links into unified split chips and automatically collapses requests with more than 4 flights behind a **▾ Show All X Flights** toggle.
* **Frosted High-Contrast Surface:** Added a frosted white backing (`rgba(255,255,255,0.90)`) and styled green callout boxes for Dispatch Responses so text stays sharp over transparent VA background images.

### Version 3.0.4 — Bugfix & Admin UI Polish Release (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Fixed Old Route Time Estimator Fixer (`Support/RouteEstimatorService.php`):** Replaced invalid `al.code` SQL column select with phpVMS v7's native `al.iata`, added `deleted_at` soft-delete filtering, and added structured JSON error handling.
* **License & Storefront UI Polish (`Resources/views/admin/index.blade.php`):** Hides key-entry and Square/PayPal storefront cards on Standalone and Unlimited Flagship installs, prevents showing Tier 2 Executive as an upgrade to Flagship users, darkened `.text-muted` contrast across admin cards, and updated the header badge to `PHP 8.3.36+`.

### Version 3.0.3 — Immutable Baked-In Drop Schedule (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Immutable `DropSchedule` (`Support/DropSchedule.php`):** Baked all tier drop dates directly into `final class DropSchedule` typed PHP constants in both `RouteRequest` and `AfterburnerServer v2.2.0` (no DB settings, no `.env` overrides, no admin editors — cannot be altered without a module update).
* **Clock-Spoof Resistant Auto-Unlock:** Client enforces baked-in drop dates against the Master Server's Ed25519-signed UTC timestamp (`signed_at`) intersected with server entitlements, so features auto-unlock automatically at 00:00 UTC on their scheduled dates.
* **Read-Only Admin Timetable:** Added a read-only **📅 Baked-In Feature Drop Timetable** inside `/admin/afterburner` (**🔑 License & Storefront** tab).

### Version 3.0.2 — Security Hardening Release (PHP 8.3.36+ Enforced / 8.3.37+ Recommended)
* **Zip-Slip Protection (`Support/UpdateManager.php`):** Added strict pre-extraction ZIP entry validation blocking path traversal (`..`), absolute paths, null bytes, and POSIX symlinks (`0xA000`) in both the RouteRequest and PaxStudio 1-click updaters, plus isolated staging extraction for PaxStudio.
* **Leaflet 1.9.4 Subresource Integrity (SRI):** Added official `sha256` SRI hashes (`integrity="sha256-..."`) to `leaflet.css` and `leaflet.js` CDN tags in `Resources/views/frontend/index.blade.php`.
* **Patched PHP 8.3 Enforcement:** Enforced minimum **PHP 8.3.36** in `composer.json`, `module.json`, controllers, and `UpdateManager` (with an in-panel **PHP 8.3.37+** upgrade recommendation banner).

### Version 3.0.1 — Afterburner Edition (PHP 8.3+)
* Wired automated server-side date-gated trickle-down feature flags (`Dec 15, 2026`, `Jan 15, 2027`, `Feb 15, 2027`) signed inside Ed25519 entitlements (`AfterburnerServer v2.2.0`).
* Added complete bundled **`PILOT-GUIDE.md`** and **`ADMIN-GUIDE.md`** documentation.

### Version 3.0.0 — Afterburner Edition (PHP 8.3+)
* Added **Interactive Great-Circle Map & Auto-Block-Time Estimator**, **Aircraft Range Guardrail + On-Demand FR24/FlightAware Check**, **Easy Bulk Subfleet Sync (Checkbox Pills + Saved Presets + Undo Last Batch)**, **Old Route Time Estimator Fixer**, **7-Day Free Executive Trial**, **Self-Service Domain Transfer & Billing Portal** (`/afterburner-portal`), and **Installed Fleet Version Telemetry** (`AfterburnerServer v2.0.0`).

### Version 2.9.0 — Afterburner Edition (PHP 8.3+)
* Converted all drawers into organized, persistent tabs across Admin, Pilot Frontend, and Master DRM Server (`AfterburnerServer v1.7.0`).

### Version 2.8.0 — Afterburner Edition (PHP 8.3+)
* Added the **Bulk Subfleet-to-Route Auto-Sync Engine** (`Support/SubfleetSyncService.php`) with Dry-Run Preview and custom single/multi-airline restrictions.

### Version 2.7.0 — Afterburner Edition (PHP 8.3+)
* Added **Ed25519 Signed Entitlements (`libsodium`)** and **Server-Gated Discord Webhook Dispatch** (`AfterburnerServer v1.6.0`).

### Version 2.6.0 — Afterburner Edition (PHP 8.3+)
* Added **`✓ Mark Completed (No More Routes)`**, **Two-Layer Duplicate Route Checker + Bypass**, and **PaxStudio Compatibility Floor (`v2.22.0`) & 1-Click Auto-Updater** (`AfterburnerServer v1.5.0`).

### Version 2.5.0 — Afterburner Edition (PHP 8.3+)
* Added **Discord Webhook Notifications**, **7-Day Subscription Renewal Banner**, **Pilot Cooldown & Max Open Limits**, and **Smart Promo Codes** (`AfterburnerServer v1.4.0`).

### Version 2.4.0 — Afterburner Edition (PHP 8.3+ Only)
* Dropped PHP 8.1/8.2 support; upgraded strictly to PHP 8.3+ (`strict_types=1`, typed constants, `#[\Override]`, `json_validate()`).

### Version 1.0.0 — 2.3.0
* Core Pilot Route Request portal, Quick Request widget, Admin Schedule Generator, Local `IndexedDB` Afterburner engine, GitHub 1-Click Self-Updater, 3-Tier Cloud DRM, and in-admin Square/PayPal Storefront.

---

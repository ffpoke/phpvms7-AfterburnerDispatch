# Afterburner Dispatch Suite v4.18.17 for phpVMS v7

**Made by Alexander Leard of Fantasy Air VA & Regal Artistic Avenue**  
Official Repository: [`ffpoke/phpvms7-AfterburnerDispatch`](https://github.com/ffpoke/phpvms7-AfterburnerDispatch)

> [!IMPORTANT]
> **PHP 8.3.37+ (PHP 8.3 Branch, `<8.4.0`) Strictly Required**  
> Requires **PHP 8.3.37+** on the 8.3 branch with `bcmath`, `curl`, `fileinfo`, `intl`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `sodium`, `xml`, and `zip`. Optional **`ext-zstd`** acceleration is supported automatically where installed and never required.

**Documentation & Policies:**
* **[Admin & Dispatch User Guide](ADMIN-GUIDE.md)** — Dispatch queue, Bulk Subfleet Sync, Subfleet Creator, Companion Bridges, and optional feature setup.
* **[Pilot User Guide](PILOT-GUIDE.md)** — Submitting route requests, 315px Great-Circle Map, Scenery Lookup, and Range Guardrails.
* **[Full Changelog](CHANGELOG.md)** — Complete release history from `v1.0.0` through `v4.18.17`.
* **[Terms of Service](TERMS.md)** | **[Privacy Policy](PRIVACY.md)** | **[License](LICENSE)**

---

## Core Features

* **Pilot Route Request Portal & 315px Great-Circle Map:** Interactive Leaflet.js map (always unlocked for all tiers), live NM distance, block-time estimator, Live VATSIM & IVAO ATC overlays (paid editions), aircraft range guardrails, and Community Route Queue with pilot upvoting.
* **Dedicated Pilot Scenery Lookup Tab:** On-demand airport scenery discovery with 30-day caching, official X-Plane Scenery Gateway API, ToS-safe outbound Flightsim.to links, GSX Pro profile hints, and VA Admin "Recommended by VA" pins.
* **Admin Dispatch Queue & Multi-Destination Generator:** Zero-reload flight creation, FlightAware route/altitude auto-matcher, two-layer duplicate checker, auto-expiring charters, canned dispatcher responses, and scheduled `CronNightly` batch digests.
* **Bulk Subfleet Sync & Verified Real-World Fleet Vault:** 1,333 verified real-world operators (FAA JO 7340.2R / JO 7360.1K parity), step-by-step Cabin Fare Wizard, Subfleet Standardizer, saved sync presets, and 1-click batch undo.
* **Signed 1-Click & Drop-Folder Updaters:** Ed25519 + SHA-256 verified updates from GitHub Releases (`.zip` universal + optional `.zip.zst` when `ext-zstd` is active) with a configurable local fallback drop folder (`storage/app/afterburner_updates`).

---

## Companion Modules & Bridges

| Module | Requirement | License / Source |
| :--- | :--- | :--- |
| **DisposableBasic** | **Required** | Free — [GitHub (`FatihKoz/DisposableBasic`)](https://github.com/FatihKoz/DisposableBasic) |
| **ManualPirepControl** | Optional | Free (MIT) — [GitHub (`parkho/ManualPirepControl`)](https://github.com/parkho/ManualPirepControl) |
| **PaxStudio (`v2.22.0+`)** | Optional | Paid (Private Repo) — [phpVMS Forum](https://forum.phpvms.net/t/add-on-paxstudio-the-professional-dispatch-loadsheet-module-for-phpvms-7/14212) |
| **SkyAdventures** | Optional | Paid (Private Repo) — [GitHub Releases (`MANFahrer-GF/SkyAdventures`)](https://github.com/MANFahrer-GF/SkyAdventures/releases) |

See **[Optional Features & Companion Bridge Configuration](ADMIN-GUIDE.md#optional-features--companion-bridge-configuration)** in `ADMIN-GUIDE.md` for bridge requirements, Discord Webhooks, GitHub PAT setup, and optional tuning.

---

## License Editions & Feature Matrix (3-Tier Cloud DRM)

| Feature / Quota | Tier 1: Basic (Free) | Tier 2: Executive (Paid) | Tier 3: Flagship (Paid) |
| :--- | :--- | :--- | :--- |
| **Pricing (USD)** | **FREE** (1-Click Claim) | **$2.99/mo** or **$39.99 Unlimited** *(7-Day Trial)* | **$4.99/mo** or **$59.99 Unlimited** |
| **Max Routes / Request** | **12 routes** (3 return pairs) | **15 routes** (4 return pairs) | **15 routes** (4 return pairs) |
| **Weekly Route Cap** | **28 routes / rolling 7 days** | Unlimited | Unlimited |
| **315px Great-Circle Map** | **Always Unlocked** | **Always Unlocked** | **Always Unlocked** |
| **Live VATSIM & IVAO Overlays** | Locked | Unlocked | Unlocked |
| **FlightAware Matcher & Discord** | Lookup-Only / Locked | Unlocked | Unlocked |
| **Bulk Subfleet Sync & Creator** | Scheduled / Single | Multi-Subfleet & Bulk | **Full Suite + Presets & Undo** |
| **PaxStudio & SkyAdventures Bridges** | — | — | **Flagship Exclusive** |
| **Old Route Time Fixer & Pre-Release** | — | — | **Flagship Exclusive** |

---

## Installation & Updating

### First-Time Installation (Recommended: Mini Installer)
1. Download **`AfterburnerDispatch-v4.18.11-Mini-Installer-DRM.zip`** (or the full **`AfterburnerDispatch-phpvms7-module-v4.18.17-php83-DRM-Client.zip`**) from [GitHub Releases](https://github.com/ffpoke/phpvms7-AfterburnerDispatch/releases).
2. Extract into `/modules/AfterburnerDispatch` so `module.json` sits at `/modules/AfterburnerDispatch/module.json`. *(Never leave `_BAK` folders inside `/modules/`.)*
3. Clear cache in **Admin → Maintenance** (`php artisan optimize:clear`) and open **`/admin/afterburner`**.
4. If using the Mini Installer, verify all server & required companion checks (`DisposableBasic`) pass, then click **Install Full Afterburner Dispatch Client**.
5. Open **`🔑 License & Storefront`** to claim a Free Tier 1 key, start a 7-Day Executive Trial, or activate a paid license.

### Updating
* **1-Click Updater:** Open `/admin/afterburner`, click **↻ Check for Updates**, then click **⚡ 1-Click Install Update**.
* **Fallback Drop Folder:** Upload the strict-filename release archive into `storage/app/afterburner_updates/` and click **Install from Drop Folder**.

---

## Recent Releases (Condensed)

| Version | Highlights |
| :--- | :--- |
| **`v4.18.17`** *(Dec 13, 2026)* | Realigned encrypted & Ed25519-signed feature drop schedule (`DropSchedule` `2026.12.13-v4.18.17`) across Basic, Executive, and Flagship tiers. |
| **`v4.18.16`** *(Dec 13, 2026)* | Scaffolded **SayIntentions.AI (SAPI) & RavenEFB** integration (**🚧 Under Construction — Waiting Distribution Key Approval**) on the Free tier: added `SayIntentionsService`, `ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION`, REST API `/integrations/sayintentions/status` & `/me` metadata, pilot & admin status panels, and direct **Open RavenEFB** handoff. |
| **`v4.18.15`** *(Dec 12, 2026)* | Added **Pair Mobile App QR Code Modal** on `/afterburner` with on-demand CSRF-protected payload fetch (`POST /afterburner/mobile-pair-payload`), 100% client-side SVG QR rendering (`qrcode-generator@2.0.4`), masked key reveal, Copy JSON fallback, and automatic DOM wipe on close. |
| **`v4.18.14`** *(Dec 11, 2026)* | Launched **Afterburner REST API v1** (`/api/afterburner/v1/*`, 15 endpoints using phpVMS `X-API-Key` / `api.auth` middleware) + `API-GUIDE.md` to power Android/mobile companion apps with ETag offline airport caching, route requests, zero-scrape scenery lookup, VATSIM/IVAO ATC overlay, guided travel, and staff quick-dispatch. |
| **`v4.18.13`** *(Dec 11, 2026)* | Zero-Scraping ToS-safe Scenery Lookup (`CACHE_SCHEMA_VERSION = 7`, official X-Plane Gateway API + direct outbound storefront/GSX links), fixed 5 `KDFW` scenery bugs (`MSFS-2024` hyphen regex, airport name fallback, `Night Lighting` category, Extra Scenery deduplication, clean `DIRECT STORE SEARCH` badges), and added **🚧 Work in Progress (Functional)** status banners in Frontend & Admin. |
| **`v4.18.12`** *(Dec 10, 2026)* | Hotfix: Fixed `DropSchedule::getTimetable()` argument signature (`array $overrideMeta`) in the VA Feature Toggles admin preview card. |
| **`v4.18.11`** *(Dec 10, 2026)* | Added **VA On-Demand Feature Toggles** scaffolding & admin preview UI (currently locked in **Under Construction** mode). |
| **`v4.18.10`** *(Dec 10, 2026)* | Replaced all server-side `flightsim.to` scraping with direct, ToS-safe outbound browser search links. |
| **`v4.18.9`** *(Dec 10, 2026)* | Bumped airport scenery cache & stale-refresh window from 14 days to **30 days**. |
| **`v4.18.8`** *(Dec 9, 2026)* | Upgraded Mini Installer with Required/Optional Companion Module checks, Bridge requirements & GitHub docs; added in-module GitHub docs card; synced `TERMS.md`. |
| **`v4.18.7`** *(Dec 8, 2026)* | Re-signed `DropSchedule.php` (`2026.12.08-v4.18.7`) with dedicated always-unlocked `gc_map_free` row; updated Standalone `ABPKG3-ZSTD` UI & Pre-Flight labels. |
| **`v4.18.6`** *(Dec 7, 2026)* | Live **Zstd `ABPKG3`** Standalone packaging, optional DRM `.zip.zst` updater support, and native phpVMS `CronNightly` hook fix. |
| **`v4.18.4 – v4.18.5`** *(Dec 6, 2026)* | Enforced PHP `8.3.37+` (8.3 branch), added signed drop-folder updater, `ext-zstd` readiness check, and Type Rating Requests UI polish. |
| **`v4.18.0 – v4.18.3`** *(Dec 5–6, 2026)* | Dedicated Pilot Scenery Lookup tab, 315px free Great-Circle Map, and Live IVAO + VATSIM ATC overlays. |
| **`v4.0.0 – v4.17.0`** | Full Afterburner Dispatch rebrand, 1,333-operator FAA-verified Fleet Vault, Subfleet Creator & Standardizer, Type Rating Requests, and SkyAdventures Bridge. |

> For every individual release note from `v1.0.0` to `v4.18.17`, see **[`CHANGELOG.md`](CHANGELOG.md)** or **[GitHub Releases](https://github.com/ffpoke/phpvms7-AfterburnerDispatch/releases)**.

---

## Credits & Attribution

**Made by Alexander Leard of Fantasy Air VA & Regal Artistic Avenue**

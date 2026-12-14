# Afterburner Dispatch v4.0.0 — Admin & Dispatch User Guide

**Made by Alexander Leard of Fantasy Air VA & Regal Artistic Avenue**

This guide covers every administrative tab inside **`/admin/afterburner`** (Client Module) and **`/admin/afterburner-server`** (Master DRM Server).

---

## Part A: Client Admin Panel (`/admin/afterburner`)

The Admin interface is organized into **4 persistent tabs** (your active tab is remembered across reloads):

### Tab 1: 📋 Route Requests (Dispatch Queue & Flight Generator)
* **Opening the Flight Generator:** Click **Generate Flight(s)** on any Pending or In Progress request to expand its inline generator drawer.
* **FlightAware Auto-Matcher (Tier 2+):** If the pilot included a FlightAware URL, click **⚡ Auto-Fill from FlightAware** to pull real-world route strings and cruise altitudes.
* **Auto-Estimate Block Time (Tier 2+):** Click **⚡ Auto-Est** next to *Flight Time (Hours & Minutes)* to calculate Great-Circle distance and fill realistic block time automatically.
* **Two-Layer Duplicate Route Checker:** Before saving, Afterburner Dispatch checks both the current request and your global phpVMS `flights` table for `DEP → ARR` (and `ARR → DEP` if Return Flight is checked). If a duplicate exists, you'll see the existing flight number and route string. Check **⚠ Bypass Duplicate Check (Different Routing)** only if you intentionally want an alternate routing.
* **Multi-Destination Zero-Reload Creation:**
  * Click **⚡ + Create Flight(s) & Add Another Destination** to create the flight via AJAX, auto-increment the next flight number, and clear Arrival Airport for the next leg.
  * When finished (or if you hit the 12/12 or 15/15 per-request cap, which pulses the button green), click **✓ Mark Completed (No More Routes)** to finalize the request, notify the pilot by email & Discord `#new-schedules`, and collapse the drawer.
* **PaxStudio & Afterburner Dispatch 1-Click Updaters:** Banners appear at the top of this tab whenever a new Afterburner Dispatch or PaxStudio release is available (or if installed PaxStudio is older than the `v2.22.0` compatibility floor).

### Tab 2: ✈ Subfleet Sync & Route Tools
1. **Easy Bulk Subfleet-to-Route Auto-Sync:**
   * **Step 1:** Filter and click the checkbox pills for one or multiple newly added subfleets (no `Ctrl+Click` needed).
   * **Step 2:** Choose a **Route Match Rule** (*Shared Type Rating*, *Same Subfleet Type Code*, or *All Flights*) and an **Airline Restriction** (*Subfleet's Own Airline*, *Custom Single/Multiple VA Airlines*, or *All VA Airlines*).
   * **Step 3:** Click **🔍 Dry-Run Preview** to see exact flight counts, per-subfleet breakdowns, and up to 20 sample matched routes before making any changes.
   * **Step 4:** Click **⚡ 1-Click Sync Now** to bulk-attach via chunked `INSERT IGNORE` (never deletes existing subfleet assignments).
   * **⭐ Saved Presets & ↩ Undo Last Sync (Tier 3 Flagship):** Save frequently used sync rules as named presets, or click **↩ Undo Last Sync** to cleanly remove *only* the exact links inserted by your last batch.
2. **⏱ Old Route Time Estimator Fixer (Tier 3 Flagship):**
   * Scans your existing phpVMS `flights` table for missing (`0h 00m` / `< 15 min`) or unrealistic flight times, previews the exact `Old Time → New Est. Time` changes, and repairs them in 1 click.

### Tab 3: ⚙ Dispatch Settings & Discord
* **Pilot Limits (All Tiers):** Set **Max Open Requests Per Pilot** (`0` = unlimited) and **Pilot Request Cooldown (Minutes)** (`0` = disabled) to prevent request spam.
* **Discord Webhooks (Tier 2+):** Paste your `#staff-dispatch` and `#new-schedules` Discord Webhook URLs and click **⚡ Test Discord Webhooks** to verify delivery.
* **Custom Aircraft Range Overrides (Optional JSON):** Override built-in ICAO ranges for custom fleet variants (e.g. `{"A321": 4000, "B738": 3100}`).

### Tab 4: 🔑 License & Storefront
* **Zero-`.env` Activation:** Paste a license key and click **Save & Verify Key**, click **✓ 1-Click Free Tier 1 Key**, or click **⚡ Start 7-Day Free Executive Trial** (1 per domain).
* **Instant Upgrades:** Enter an optional Smart Promo Code and check out via **Square** or **Business PayPal** for automatic in-place key activation.
* **Self-Service Portal Link:** Direct link to `/afterburner-portal` to transfer your license between staging and live domains (once every 30 days) or print payment receipts.

---

## Part B: Master DRM Server (`/admin/afterburner-server` — v2.0.1)

* **Pinned Top Strips:** Live 4-card **Revenue & License Telemetry KPI Bar** and **📡 Fleet Version Telemetry** (tracking installed Afterburner Dispatch, PaxStudio, and PHP versions across active client VAs), plus the manual **✉ Run Expiry Reminders** button.
* **Tab 1 — 🔑 Licenses & Issue:** Issue manual keys, change tiers/billing cycles, reset Basic weekly quotas, or revoke keys.
* **Tab 2 — 🏷 Smart Promo Codes:** Create percentage or fixed-USD promo codes restricted by Tier, Plan, Max Uses, and Expiry Date (`100%`-off promos auto-fulfill instantly without gateway redirect).
* **Tab 3 — 🧾 Recent Orders:** Audit completed, pending, and failed Square/PayPal orders and applied promo discounts.
* **Tab 4 — ⚙ Pricing, Square, PayPal & PaxStudio APIs:** Configure USD pricing, test live/sandbox Square & PayPal connections with 1-click **Test API** buttons, and configure your PaxStudio GitHub PAT / Compatibility Floor (`v2.22.0`).

## What's New for Admins in v4.0.0
* **Queue Filters, Live Search & Bulk Cleanup:** Filter requests by `All`, `Pending`, `Completed`, or `Round-Trip`, search instantaneously by pilot/ICAO/operator, and prune resolved requests older than 30 days in 1 click.
* **Auto-Expiring Charter Routes:** Select an optional `Auto-Expire Charter` window (`7` to `90` days) inside the Flight Generator drawer to automatically set `end_date` on generated outbound/return charter flights.
* **🧩 Companion Modules & Moves Tab:** 1-click install or update `DisposableBasic` and `ManualPirepControl` (with Zip-Slip protection), inspect live `DisposableBasic` JumpSeat/Transfer rates, and **✓ Allow** or **✕ Deny** incoming Pilot Move Requests (with automatic Discord `#staff-dispatch` alerts).
* **Dual-Layer ZIP Update Protection:** Every official release archive carries a native `RR-META` ZIP header and `module.json` edition tag to block accidental cross-edition flashes or downgrades.
* **Licensing & Privacy:** Review `LICENSE`, `TERMS.md`, and `PRIVACY.md` (California & US small-business compliance for Alexander Leard d/b/a Regal Artistic Avenue).

## Private GitHub Companion Auto-Updates (Personal Access Token — Classic) — v4.1.3
Both **DRM Client** and **Standalone** editions support 1-click updates for private companion repositories (**`MANFahrer-GF/PaxStudio`** and **`MANFahrer-GF/SkyAdventures`**) using **your own** GitHub Personal Access Token (classic), so no developer credentials are ever bundled or leaked.

1. Sign in to the GitHub account that has collaborator/access rights to `MANFahrer-GF/PaxStudio` and/or `MANFahrer-GF/SkyAdventures`.
2. Navigate to **GitHub → Settings → Developer settings → Personal access tokens → Tokens (classic)** and click **Generate new token (classic)**.
3. Select the **`repo`** (*Full control of private repositories*) scope and generate your `ghp_...` token.
4. In phpVMS 7 Admin, open **Afterburner Dispatch → Companion Modules & Moves**, paste your token into **Private GitHub Repository Access — Personal Access Token (Classic)**, and click **Save GitHub PAT**.
   * **Optional `.env` Method (Recommended for Standalone):** You may alternatively add `AB_GITHUB_PAT=ghp_...` directly to your phpVMS `.env` file.
5. **Security & Privacy:** Your token is encrypted at rest using Laravel's `APP_KEY` inside your own phpVMS database, is masked in the Admin UI, and is **never** transmitted to AfterburnerServer or any third party.


---

## Optional Features & Companion Bridge Configuration

### 1. Required vs. Optional Companion Modules
| Module | Requirement | Cost / License | Where to Get It |
| :--- | :--- | :--- | :--- |
| **DisposableBasic** (`FatihKoz/DisposableBasic`) | **Required** | Free (Open-Source) | [GitHub — FatihKoz/DisposableBasic](https://github.com/FatihKoz/DisposableBasic) |
| **ManualPirepControl** (`parkho/ManualPirepControl`) | Optional | Free (MIT) | [GitHub — parkho/ManualPirepControl](https://github.com/parkho/ManualPirepControl) / [phpVMS Forum](https://forum.phpvms.net/t/add-on-manual-pirep-control-admin-switch-for-phpvms-7/14284) |
| **PaxStudio** (`MANFahrer-GF/PaxStudio`) | Optional | **Paid** (Private Repo) | [phpVMS Forum Listing](https://forum.phpvms.net/t/add-on-paxstudio-the-professional-dispatch-loadsheet-module-for-phpvms-7/14212) / [GitHub Releases](https://github.com/MANFahrer-GF/PaxStudio/releases) |
| **SkyAdventures** (`MANFahrer-GF/SkyAdventures`) | Optional | **Paid** (Private Repo) | [GitHub Releases](https://github.com/MANFahrer-GF/SkyAdventures/releases) (Contact **MANFahrer-GF** on phpVMS Forum / Discord for license & repo access) |

### 2. Companion Bridge Requirements
* **PaxStudio + Guided Travel Bridge:**
  1. **Afterburner Dispatch Tier 3 (Flagship)** or **Standalone** edition.
  2. **PaxStudio `v2.22.0+`** installed and enabled under `Admin → Addons/Modules`.
  3. **DisposableBasic** installed and enabled (configure JumpSeat & Aircraft Transfer pricing in *Admin → Addons → Disposable Basic*).
  4. **ManualPirepControl** installed and enabled with *Allow Manual PIREP Filing* turned **OFF** (*Admin → Settings → PIREPs*) to enforce Guided Pilot & Aircraft Move checks.
* **SkyAdventures Bridge:**
  1. **SkyAdventures** installed, enabled, and migrated (`sa_tours` tables present).
  2. If SkyAdventures experimental **Fleet / Ferry Mode** (`sa_settings.fleet_enabled = 1`) is enabled, **PaxStudio** must also be active to prevent unguarded aircraft dispatch.
* **1-Click Private Repo Updates (Optional):** Save a GitHub Classic PAT (`repo` scope) under *Admin → Companion Modules & Moves* (or set `AB_GITHUB_PAT=ghp_...` in `.env`).

### 3. Configuring Optional Module Features
* **Discord Webhooks (Tier 2+):** Open *Admin → Dispatch Settings & Discord*, paste your Staff Queue Webhook URL and/or Public `#new-schedules` Webhook URL, click **Save Settings**, and verify with **Test Discord Webhooks**.
* **Scheduled Batch Route Digest:** In *Dispatch Settings & Discord*, enable the digest toggle, choose your window (e.g., `24` hours), and enter the staff recipient email. Runs automatically via phpVMS `CronNightly`.
* **Fallback Update Drop Folder:** Set `Fallback Update Drop Folder` (DRM Client) or `Standalone Update Drop Folder` (Standalone) in *Dispatch Settings & Discord* (default: `afterburner_updates` → `storage/app/afterburner_updates`). Standalone also supports `AB_STANDALONE_UPDATE_DIR=/custom/path` in `.env`.
* **Optional Zstd Acceleration (`php8.3-zstd`):** Not required—standard `.zip` works on every host. On VPS servers with `ext-zstd` installed, Afterburner automatically selects smaller, faster `.zip.zst` (DRM) and `ABPKG3-ZSTD` (Standalone) payloads.
* **Live VATSIM & IVAO ATC Map Overlays (Paid Editions):** Automatically enabled on Tier 2 (Executive), Tier 3 (Flagship), and Standalone. Pilots toggle VATSIM (green) and IVAO (blue) markers directly below the 315px Great-Circle Map.
* **Custom Subfleet Naming & Range Overrides:** Adjust `{OP_ICAO}.{ICAO}.{VARIANT}` syntax in *Subfleet Sync & Route Tools* and per-aircraft range overrides JSON in *Dispatch Settings & Discord*.

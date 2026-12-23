# Afterburner: The Wingman Update (`v5.0.0-beta.17.3`) — Admin & Dispatch User Guide

**Made by Alexander Leard of Fantasy Air VA & Regal Artistic Avenue**

This guide covers every administrative tab inside **`/admin/afterburner`** (Client Module) and **`/admin/afterburner-server`** (Master DRM Server).

---

## Part A: Client Admin Panel (`/admin/afterburner`)

The Admin interface uses a clean, scrollbar-free horizontal tab strip with **`‹` / `›`** navigation arrows and mouse-wheel scrolling across **6 persistent tabs**:

### Tab 1: 📋 Route Requests (Dispatch Queue & Flight Generator)
* **Opening the Flight Generator:** Click **Generate Flight(s)** on any Pending or In Progress request to expand its inline generator drawer.
* **FlightAware Auto-Matcher (Tier 2+):** If the pilot included a FlightAware URL, click **⚡ Auto-Fill from FlightAware** to pull real-world route strings and cruise altitudes.
* **Two-Layer Duplicate Checker:** Alerts staff before creating duplicate routes, with an explicit override option when needed.
* **Batch Actions & Mark Completed:** Approve, generate outbound/return flights, or mark requests completed in 1 click.

### Tab 2: 🎓 Type Rating Requests
* Review pilot-submitted **Type Rating / Subfleet Requests**, including requests **auto-submitted from Wingman Multiplayer** when an unrated pilot checks or joins a group flight (if enabled in Settings).
* Approve or decline with one click—approved requests automatically assign the subfleet/type rating cleanly.

### Tab 3: ✈ Subfleet Sync & Route Tools
* **Subfleet Creator & Presets:** Generate standardized subfleets using custom naming syntax (`{OP_ICAO} {AIRCRAFT} {VARIANT} {CONFIG} ({PAX})`).
* **Bulk Subfleet Sync Power Suite (Tier 3 Flagship):** Synchronize subfleets across routes and run the **Old Route Time Estimator Fixer** cleanly.

### Tab 4: ⚙ Dispatch Settings & Discord
* **Discord Webhooks:** Configure both **Staff** and **Public** Discord webhooks. When a Public webhook is set, new **Wingman Group Flight / Shared Cockpit** lobbies automatically post a **Wingman Callout** embed.
* **Wingman Multiplayer, Taxi & Free Transfer Controls (`v5.0.0-beta.17.3`):**
  * **Include Taxi Time (Default ON):** Adds estimated taxi minutes from the assigned gate/stand to the weather-selected active runway.
  * **Auto-Submit Type Rating Request from Multiplayer:** Automatically files a pending Type Rating Request when an unrated pilot tries to fly an aircraft in a Wingman lobby.
  * **Enable Free Transfer for Group / Shared Flights:** Master switch allowing pilots to reposition to a Wingman lobby's departure airport for free.
  * **Allow Free Transfer Without Plane / With Plane:** Granular checkboxes per VA. *With Plane* automatically blocks aircraft locked by SkyAdventures maintenance/ferry missions.
  * **Show Airline Not At Airport Warning Popup:** Enabled by default for real-world VAs; **uncheck this if you operate a Fictional VA** so pilots aren't warned when selecting custom/fictional airlines at any airport.
* **Scheduled Digests, SimBrief w/ PaxStudio Toggle & Companion Admin Pilots:** Manage daily/weekly digests, PaxStudio/SimBrief button visibility, fallback update drop folder, and Staff Queue access in the Android Companion App.

### Tab 5: 🧩 Companion Modules & Moves
* **Required Companion:** `DisposableBasic` (must be installed & enabled).
* **Optional Companions:** `ManualPirepControl`, `PaxStudio` (`MANFahrer-GF/PaxStudio`), and `SkyAdventures` (`MANFahrer-GF/SkyAdventures`).
* **Private GitHub Repo 1-Click Updates:** Add your personal GitHub PAT (classic) to enable 1-click updates for `PaxStudio` and `SkyAdventures` directly from the Admin panel.
* **Guided Pilot & Aircraft Moves (Flagship + PaxStudio):** Review and process pilot/aircraft repositioning requests when manual PIREPs are disabled.

### Tab 6: 🔑 License & Storefront
* **License Status & 1-Click Updater:** View your active tier, domain slot status, and run 1-click GitHub Release updates (`Afterburner-phpvms-module-vX.Y.Z-DRM-Client.zip` or `.zip.zst`) or fallback drop-folder installs.
* **Required Shared Web Telemetry:** Active installations transmit zero-PII operational telemetry (`30d / 90d / 180d / 1y` retention) for licensing integrity and Quarterly/Annual Recaps.

---

## Part B: Master DRM Server (`/admin/afterburner-server`)
* **License & Domain Slot Manager:** Issue/manage Basic, Executive, and Flagship licenses, live/testing domain slots, grace periods, and domain transfers.
* **Scenery & Telemetry Analytics (`30d / 90d / 180d / 1y`):** View fleet versions, PHP versions, simulator demand, Companion App metrics, and **Quarterly Mini Recaps (`Q1`–`Q4`) + Annual Year-in-Review** with a **1-Tap Copy for Discord** button.
* **Cross-VA Pilot Passport & Alliance Lobby Broker:** Facilitates cross-VA coordination metadata (Afterburner does not host multiplayer, voice, or ATC servers).

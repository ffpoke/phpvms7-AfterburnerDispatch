# Afterburner REST API v1 Guide (`v5.0.0-beta.17.3`)

Built directly into the **AfterburnerDispatch** phpVMS v7 module (`v5.0.0-beta.17.3+`) to power **AfterburnerCompanion** (Android) and external tools with zero extra server daemons.

## Authentication
All endpoints (except `GET /api/afterburner/v1/status`) use phpVMS v7's built-in `api.auth` middleware via each pilot's personal **`X-API-Key`** header (found in their phpVMS Profile).

```bash
# 1. Public VA Handshake (no auth required)
curl -s https://crew.yourva.com/api/afterburner/v1/status

# 2. Authenticated Pilot Profile & Entitlements
curl -s -H "X-API-Key: YOUR_PHPVMS_API_KEY"      -H "Accept: application/json"      https://crew.yourva.com/api/afterburner/v1/me
```

## Core Endpoints (`/api/afterburner/v1/...`)
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/status` | Public module version, VA name, and API readiness handshake. |
| `GET` | `/me` | Pilot profile, rank, hours, active type ratings, and licensed feature flags. |
| `GET` / `POST` | `/requests` | List pilot's route requests (with hydrated flight/PaxStudio/SimBrief chips) or submit a new route request. |
| `GET` | `/weather/scout` | Cached NOAA AviationWeather.gov METARs and flight categories. |
| `GET` | `/scenery/lookup` | Airport scenery search across MSFS 2024, MSFS 2020, and X-Plane 12. |
| `GET` / `POST` | `/multiplayer/lobbies` | List or create VA / Cross-VA Alliance Wingman lobbies (supports `airline_icao`, `parking_zone`, `offline_only`, `include_taxi_time`, `departure_utc`, `voice_url`, `simbrief_route`). |
| `POST` | `/multiplayer/slot-preview` | Preview seniority-ranked open stand, weather runway, multi-network ATC occupancy, airline-at-airport status, and pilot rating check. |
| `POST` | `/multiplayer/lobbies/{code}/join` | Join an active Wingman lobby by code. |
| `POST` | `/multiplayer/lobbies/{code}/ready` | Toggle **Ready to Fly** (auto-rechecks online ATC ground traffic & METAR runway before pushback). |
| `POST` | `/multiplayer/lobbies/{code}/free-transfer` | Execute per-VA Free Wingman Transfer (`with_plane: false|true`). |
| `POST` | `/multiplayer/lobbies/{code}/link-pirep` | Captain/Host-only Co-Pilot PIREP linking. |
| `POST` | `/multiplayer/lobbies/{code}/close` / `report` | Host/staff lobby close or ToS abuse report. |
| `GET` / `POST` | `/companion-hub` & `/companion-hub/interest` | Read-only SkyAdventures & PaxStudio minimal feed + *Want to Join* toggle. |
| `GET` | `/pilot/recap` | VA-local Pilot Quarterly (`Q1`–`Q4`) and Annual Year-in-Review stats. |
| `POST` | `/telemetry/companion` | Required zero-PII Companion App diagnostic heartbeat (relayed to `AfterburnerServer`). |

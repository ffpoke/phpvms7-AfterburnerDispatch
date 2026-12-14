# Afterburner Dispatch REST API v1 Guide

Built directly into the **AfterburnerDispatch** phpVMS v7 module (`v4.18.17+`) to power Android/mobile companion apps and external tools with zero extra server daemons.

## Authentication

All endpoints (except `GET /api/afterburner/v1/status`) use phpVMS v7's built-in `api.auth` middleware via each pilot's personal **`X-API-Key`** header (found in their phpVMS Profile).

```bash
# 1. Public VA Handshake (no auth required)
curl -s https://crew.yourva.com/api/afterburner/v1/status

# 2. Authenticated Pilot Profile & Entitlements
curl -s -H "X-API-Key: YOUR_PHPVMS_API_KEY" \
     -H "Accept: application/json" \
     https://crew.yourva.com/api/afterburner/v1/me
```

## Endpoints (`/api/afterburner/v1`)

| Method | Path | Auth | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/status` | Public | Handshake returning module version, API version (`1.0.0`), VA name, and endpoint map. |
| `GET` | `/me` | `X-API-Key` | Pilot profile, current/home airport, type ratings, admin flag, active DRM tier/features, and scenery prefs. |
| `GET` | `/airports/bundle` | `X-API-Key` | Full airport dataset with `ETag` (`304 Not Modified`) for local SQLite/Room caching on Android. |
| `GET` | `/requests` | `X-API-Key` | Paginated route requests (`?scope=mine` or `?scope=community` + `&per_page=25`). |
| `POST` | `/requests` | `X-API-Key` | Submit a route request (enforces VA max open requests, cooldowns, and Discord notifications). |
| `DELETE` | `/requests/{id}` | `X-API-Key` | Cancel a pilot's own `pending` route request. |
| `POST` | `/requests/{id}/upvote` | `X-API-Key` | Toggle a community upvote on an open request (gated by `community_queue`). |
| `GET` | `/routes/estimate` | `X-API-Key` | Great-Circle NM, estimated block time, and optional Aircraft Range Guardrail (`?dep=KLAX&arr=KJFK&aircraft_type=B738`). |
| `GET` | `/routes/check-duplicate` | `X-API-Key` | Duplicate active VA flights & open requests check (`?dep=KLAX&arr=KJFK`). |
| `POST` | `/scenery/lookup` | `X-API-Key` | Zero-scrape `v7` scenery lookup (`{"icaos":["KDFW"],"simulators":["msfs2024_pc"],"check_gsx":true}`) + VA Admin pins. |
| `GET` | `/atc/overlay` | `X-API-Key` | Live VATSIM & IVAO ATC overlay (gated by `vatsim_atc_overlay`). |
| `POST` | `/travel/options` | `X-API-Key` | Guided Pilot/Aircraft Travel options (`{"flight_id":"...","sort_by":"cheapest"}`). |
| `POST` | `/travel/execute` | `X-API-Key` | Execute JumpSeat / Aircraft Transfer (`{"flight_id":"...","aircraft_id":12}`). |
| `GET` | `/admin/queue` | `X-API-Key` (Admin) | Staff Quick-Dispatch queue (`?status=open|pending|all`). |
| `POST` | `/admin/requests/{id}/status` | `X-API-Key` (Admin) | Update route request status (`pending`, `approved`, `in_progress`, `completed`, `rejected`) + `admin_notes`. |

## Multi-VA Android QR Pairing Payload

Mobile clients can scan a single JSON QR code to connect to any Afterburner VA:

```json
{
  "va_url": "https://crew.yourva.com",
  "api_base": "/api/afterburner/v1",
  "api_key": "PILOT_PHPVMS_API_KEY"
}
```

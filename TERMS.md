# Afterburner Dispatch Cloud DRM & SaaS Terms of Service

**Effective Date:** December 9, 2026
**Operator:** Alexander Leard d/b/a **Regal Artistic Avenue** (a small business based in California, United States)
**Contact:** `Admin@Flyfantasyair.Net`

By installing, activating, or purchasing a license for **Afterburner Dispatch** for phpVMS v7, you agree to these Terms of Service, the Proprietary Source-Available `LICENSE`, and our `PRIVACY.md` Data Protection Policy.

---

## 1. Eligibility & Account Responsibility
* The Afterburner Dispatch Cloud DRM Portal and paid licensing services are intended for virtual airline administrators aged **18 or older** (or operating with verifiable parental/guardian consent; never for children under 13 in compliance with the U.S. Children's Online Privacy Protection Act, **COPPA**).
* You are responsible for safeguarding your license key, portal access, optional GitHub Personal Access Tokens, and Discord webhook URLs.

## 2. Licensing Tiers, Companion Modules & Domain Binding
* **Tier 1 (Basic / Free):** Includes core route requests, the always-unlocked **315px Pilot Interactive Great-Circle Map**, and scheduled feature drops per the baked-in `DropSchedule.php` timetable.
* **Tier 2 (Executive) & Tier 3 (Flagship):** Unlock cloud-gated features, automated dispatch tools, **Live VATSIM & IVAO ATC Map Overlays**, and Flagship exclusives (including the **PaxStudio Bridge**, **SkyAdventures Bridge**, and Pre-Release channel access) for **one (1) bound VA domain** per license key.
* **Third-Party Companion Modules:** Afterburner Dispatch integrates with required (**DisposableBasic**) and optional third-party modules (**ManualPirepControl**, **PaxStudio**, and **SkyAdventures**). Third-party modules—including paid private-repository add-ons—are licensed, distributed, and supported separately by their respective authors. Regal Artistic Avenue is not responsible for third-party licensing, compatibility changes, or refunds for external modules.
* **Domain Transfers:** Self-service domain transfers are available through the Afterburner Dispatch Customer Portal (`/afterburner-portal`), subject to reasonable anti-abuse limits.

## 3. Billing, Trials, Auto-Renewal (California ARL) & Refunds
* **7-Day Executive Trial:** Limited to one (1) trial per VA domain.
* **Payment Processing:** Payments are processed securely by third-party PCI-DSS compliant processors (**Square** or **PayPal**). We never receive or store your full credit card or bank account numbers.
* **Recurring Subscriptions (California Automatic Renewal Law Disclosure):** If you select a recurring monthly or annual plan, you will be clearly shown the recurring price, billing interval, and renewal terms before checkout. We send automated renewal reminder emails prior to expiration, and you may cancel recurring billing online at any time before your next billing date so you will not be charged again.
* **Refunds:** Because digital license keys and cloud entitlements are provisioned immediately upon payment, refunds are evaluated on a case-by-case basis within **7 days of purchase** if a verified technical incompatibility prevents the module from functioning on a supported **PHP 8.3.37+ (PHP 8.3 branch, `<8.4.0`) / phpVMS v7** environment.

## 4. Cloud API Availability, Updates & 72-Hour Offline Grace
* Afterburner Dispatch Cloud DRM caches Ed25519-signed entitlements locally on your server for **72 hours**, allowing your VA to continue operating smoothly during brief network maintenance.
* An active internet connection is required for initial activation, license verification, FlightAware/Discord cloud proxies, and automated GitHub 1-click updates.
* **Update Delivery & Optional Zstd Acceleration:** Standard `.zip` packages remain permanently supported on all hosts, while optional **Zstd (`ext-zstd`)** acceleration is supported automatically where available and never required. If GitHub Releases are temporarily unreachable, administrators may install verified releases through the configurable local fallback drop folder.

## 5. Data Storage, Security & Privacy (California & US Laws)
* Our data collection, encryption, retention, and California/US privacy rights (including **CalOPPA** and voluntary **CCPA/CPRA** protections) are governed by **`PRIVACY.md`**, which is incorporated by reference into these Terms.

## 6. Acceptable Use, Abuse & Revocation
* Attempting to strip DRM checks, tamper with `DropSchedule.php` or Ed25519-signed release packages (`AB-META` / `ABPKG3`), share keys across multiple VAs, or flood the `AfterburnerServer` API may result in immediate key suspension or revocation without refund.

## 7. Governing Law, Venue & Updates to Terms
* These Terms are governed by the laws of the **State of California** and applicable **United States federal laws**, without regard to conflict-of-law rules. Any disputes shall be resolved in the state or federal courts of California, USA.
* We may update these Terms and `PRIVACY.md` as new features are introduced. Material changes will be reflected by an updated Effective Date and release notes.

## 8. Geographic Availability, Supported Flight Simulator Markets & Export Compliance
* **Supported Countries & Regions:** Afterburner Dispatch and Afterburner Server are commercially available for purchase, activation, and use in countries and territories where supported desktop and console flight simulators (**Microsoft Flight Simulator 2020**, **Microsoft Flight Simulator 2024**, **Prepar3D v5 / v6**, and **X-Plane 11 / 12**) are or were legally distributed via official storefronts (Microsoft Store/Xbox, Steam, Laminar Research, and Lockheed Martin), including:
  * **North America:** United States (including Puerto Rico and U.S. territories), Canada, Mexico.
  * **Europe & UK:** United Kingdom, Ireland, France, Germany, Netherlands, Belgium, Luxembourg, Austria, Switzerland, Liechtenstein, Spain, Portugal, Italy, Greece, Malta, Cyprus, Denmark, Norway, Sweden, Finland, Iceland, Poland, Czech Republic, Slovakia, Hungary, Romania, Bulgaria, Croatia, Slovenia, Estonia, Latvia, Lithuania, Serbia, Montenegro, North Macedonia, Bosnia & Herzegovina, Albania, Moldova, Ukraine (excluding embargoed/occupied regions below), Georgia, Armenia, Turkey.
  * **Asia-Pacific:** Australia, New Zealand, Japan, South Korea, Taiwan, Hong Kong SAR, Singapore, Malaysia, Thailand, Philippines, Indonesia, Vietnam, India, Sri Lanka, Pakistan.
  * **Latin America & Caribbean:** Brazil, Argentina, Chile, Colombia, Peru, Ecuador, Uruguay, Paraguay, Bolivia, Panama, Costa Rica, Guatemala, Honduras, El Salvador, Nicaragua, Dominican Republic, Jamaica, Trinidad and Tobago, Bahamas, Barbados.
  * **Middle East & Africa:** United Arab Emirates, Saudi Arabia, Qatar, Kuwait, Bahrain, Oman, Jordan, Israel, Egypt, Morocco, Tunisia, Algeria, South Africa, Kenya, Nigeria, Ghana.
* **U.S. Export Controls & Sanctions Compliance (OFAC / EAR):** Because Regal Artistic Avenue operates in the United States, you represent and warrant that you are not located in, organized under the laws of, or ordinarily resident in any comprehensively embargoed or sanctioned jurisdiction under U.S. **OFAC** or **EAR** regulations—including **Cuba**, **Iran**, **North Korea (DPRK)**, and the **Crimea, Donetsk, and Luhansk regions of Ukraine**—nor are you on any U.S. Government restricted party list (such as the SDN or Entity List). Purchase, activation, or commercial transactions from **Russia**, **Belarus**, **Syria**, or other jurisdictions subject to targeted U.S. sanctions or payment-processor (Square/PayPal) restrictions are also prohibited where restricted by applicable law.


## Required Shared Web Telemetry & Companion Boundaries (Afterburner Dispatch: The Wingman Update)
* **Shared Web Telemetry (Required — Cannot Be Disabled):** Active installations of Afterburner Dispatch transmit non-PII operational telemetry (VA domain, module version, PHP version, simulator/scenery demand, and aggregated lobby/feature counters) to `AfterburnerServer`. Shared Web Telemetry is required for operation, licensing integrity, and Quarterly/Annual Recaps, and **cannot be disabled**. No pilot PII is ever transmitted off-VA.
* **Retention:** Network telemetry is retained up to a maximum of **1 year (365 days)** with compact monthly rollups for Quarterly Mini Recaps and Annual Recaps.
* **SkyAdventures & PaxStudio (`MANFahrer-GF`) Read-Only Compliance:** Afterburner Dispatch only performs **read-only** queries for minimal preview metadata and stores its own "Want to Join / Looking for Crew" markers in Afterburner-owned tables. Pilots must complete all Tour, Series, Event, and Loadsheet sign-ups directly inside SkyAdventures or PaxStudio.
* **Weather & Navigraph:** AviationWeather.gov METARs are cached server-side; Navigraph links are strictly handoff-only.


## Online Multiplayer Facilitation & Third-Party ATC Network Disclaimer (The Wingman Update)
* **Facilitation Only — No Hosting:** Afterburner Dispatch, AfterburnerServer, and AfterburnerCompanion **do NOT host, operate, transmit, control, or moderate any flight simulator multiplayer servers, Air Traffic Control (ATC) networks, voice communication servers, or live aircraft traffic feeds**. Afterburner strictly **facilitates** optional pilot and Virtual Airline coordination (lobby join codes, suggested gates/stands/ramps, readiness indicators, and user-provided `https://` links).
* **No Affiliation:** Afterburner is independent of and unaffiliated with **VATSIM**, **IVAO**, **POSCON**, **PilotEdge**, **SayIntentions.AI**, **BeyondATC**, Microsoft / Asobo Studio, and Laminar Research.
* **Live ATC Always Supersedes:** All gate, stand, ramp, active runway, and taxi-time outputs are advisory flight-simulation conveniences only. Pilots are solely responsible for complying with the rules and live ATC instructions of their chosen online network (including VATSIM/IVAO non-runway spawning, IVAO 3-min stationary rule, PilotEdge 3-letter ICAO callsigns, and POSCON live/ghost rules).
* **API Compliance:** Public network occupancy checks are server-cached (>=20s) to comply with published rate limits; no unauthorized scraping is performed.

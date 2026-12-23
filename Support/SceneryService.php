<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

if (!class_exists(SceneryService::class, false)) {
    final class SceneryService
    {
        public const array SIMULATORS = [
            'msfs2024_pc'      => 'MSFS 2024 (PC)',
            'msfs2024_console' => 'MSFS 2024 (Xbox / PS5)',
            'msfs2020_pc'      => 'MSFS 2020 (PC)',
            'msfs2020_console' => 'MSFS 2020 (Xbox)',
            'xp12'             => 'X-Plane 12',
            'xp11'             => 'X-Plane 11',
            'p3dv6'            => 'Prepar3D v6',
            'p3dv5'            => 'Prepar3D v5',
        ];

        public const array SUPPORTED_SIMS = self::SIMULATORS;

        /** Simulators with native heliport / hospital helipad & air ambulance (HEMS) support (5-8 char IDs) */
        public const array HELIPORT_AIR_AMBULANCE_SIMS = [
            'msfs2024_pc',
            'msfs2024_console',
            'msfs2020_pc',
            'msfs2020_console',
            'xp12',
            'xp11',
        ];

        public static function pilotSupportsHeliports(int $userId): bool
        {
            $prefs = self::getPilotPrefs($userId);
            $sims = (array) ($prefs['simulators'] ?? []);
            if (empty($sims)) {
                return true; // Default MSFS 2024 supports heliports & air ambulance
            }
            return count(array_intersect($sims, self::HELIPORT_AIR_AMBULANCE_SIMS)) > 0;
        }

        public const array SCENERY_PREFS = [
            'both'              => 'Both (Payware & Freeware)',
            'freeware_only'     => 'Freeware Only',
            'payware_preferred' => 'Payware First',
        ];

        public const int CACHE_SCHEMA_VERSION = 7;

        /**
         * Built-in MSFS 2024 & MSFS 2020 Default Handcrafted / Bespoke Airport Editions.
         * Format: ICAO => ['msfs2024' => edition_label, 'msfs2020' => edition_label, 'note' => details]
         */
        private const array MSFS_HANDCRAFTED = [
            // Premium Deluxe / Aviator (+5)
            'KDEN' => ['msfs2024' => 'Premium Deluxe / Aviator', 'msfs2020' => 'Premium Deluxe', 'note' => 'Handcrafted bespoke airport included in Premium Deluxe & Aviator editions.'],
            'KSFO' => ['msfs2024' => 'Premium Deluxe / Aviator', 'msfs2020' => 'Premium Deluxe', 'note' => 'Handcrafted bespoke airport included in Premium Deluxe & Aviator editions.'],
            'EGLL' => ['msfs2024' => 'Premium Deluxe / Aviator', 'msfs2020' => 'Premium Deluxe', 'note' => 'Handcrafted London Heathrow included in Premium Deluxe & Aviator editions.'],
            'EDDF' => ['msfs2024' => 'Premium Deluxe / Aviator', 'msfs2020' => 'Premium Deluxe', 'note' => 'Handcrafted Frankfurt included in Premium Deluxe & Aviator editions.'],
            'OMDB' => ['msfs2024' => 'Premium Deluxe / Aviator', 'msfs2020' => 'Premium Deluxe', 'note' => 'Handcrafted Dubai Intl included in Premium Deluxe & Aviator editions.'],
            // Deluxe (+5)
            'KORD' => ['msfs2024' => 'Deluxe / Premium Deluxe / Aviator', 'msfs2020' => 'Deluxe / Premium Deluxe', 'note' => 'Handcrafted Chicago O\'Hare included in Deluxe edition and above.'],
            'EHAM' => ['msfs2024' => 'Deluxe / Premium Deluxe / Aviator', 'msfs2020' => 'Deluxe / Premium Deluxe', 'note' => 'Handcrafted Amsterdam Schiphol included in Deluxe edition and above.'],
            'LEMD' => ['msfs2024' => 'Deluxe / Premium Deluxe / Aviator', 'msfs2020' => 'Deluxe / Premium Deluxe', 'note' => 'Handcrafted Madrid-Barajas included in Deluxe edition and above.'],
            'HECA' => ['msfs2024' => 'Deluxe / Premium Deluxe / Aviator', 'msfs2020' => 'Deluxe / Premium Deluxe', 'note' => 'Handcrafted Cairo Intl included in Deluxe edition and above.'],
            'FACT' => ['msfs2024' => 'Deluxe / Premium Deluxe / Aviator', 'msfs2020' => 'Deluxe / Premium Deluxe', 'note' => 'Handcrafted Cape Town Intl included in Deluxe edition and above.'],
            // Standard Edition & Free World Updates
            'KLAX' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Los Angeles Intl included in Standard Edition.'],
            'KJFK' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted New York JFK included in Standard Edition.'],
            'KATL' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 2 (USA)', 'note' => 'Handcrafted Atlanta Hartsfield-Jackson included in Standard / WU2.'],
            'KDFW' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 2 (USA)', 'note' => 'Handcrafted Dallas/Fort Worth included in Standard / WU2.'],
            'KMCO' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Orlando Intl included in Standard Edition.'],
            'KSEA' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Seattle-Tacoma included in Standard Edition.'],
            'KDCA' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update', 'note' => 'Handcrafted Washington Reagan National included in Standard Edition.'],
            'KASE' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Aspen/Pitkin County included in Standard Edition.'],
            'KAVX' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 10 (USA)', 'note' => 'Handcrafted Catalina Airport included in Standard / WU10.'],
            'KTEB' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Teterboro included in Standard Edition.'],
            'KTVL' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 10 (USA)', 'note' => 'Handcrafted Lake Tahoe included in Standard / WU10.'],
            'KBID' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 10 (USA)', 'note' => 'Handcrafted Block Island included in Standard / WU10.'],
            'KFHR' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 2 (USA)', 'note' => 'Handcrafted Friday Harbor included in Standard / WU2.'],
            'KGCN' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Grand Canyon National Park included in Standard Edition.'],
            'KSEZ' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Sedona included in Standard Edition.'],
            'KSWF' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 2 (USA)', 'note' => 'Handcrafted NY Stewart included in Standard / WU2.'],
            'KTEX' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Telluride Regional included in Standard Edition.'],
            'PAVD' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 10 (USA)', 'note' => 'Handcrafted Valdez Pioneer Field included in Standard / WU10.'],
            'PHNL' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Honolulu Intl included in Standard Edition.'],
            'PHKO' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 13 (Oceania)', 'note' => 'Handcrafted Kona Intl included in Standard / WU13.'],
            'PHOG' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Kahului included in Standard Edition.'],
            'PHLI' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Lihue included in Standard Edition.'],
            'PHTO' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Hilo Intl included in Standard Edition.'],
            'CYTZ' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Billy Bishop Toronto City included in Standard Edition.'],
            'CYBD' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 11 (Canada)', 'note' => 'Handcrafted Bella Coola included in Standard / WU11.'],
            'CYCG' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 11 (Canada)', 'note' => 'Handcrafted West Kootenay Castlegar included in Standard / WU11.'],
            'CYDA' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 11 (Canada)', 'note' => 'Handcrafted Dawson City included in Standard / WU11.'],
            'CYDF' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 11 (Canada)', 'note' => 'Handcrafted Deer Lake included in Standard / WU11.'],
            'CZST' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Stewart Aerodrome included in Standard Edition.'],
            'LFPG' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Paris Charles de Gaulle included in Standard Edition.'],
            'LFPB' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + City Update 2 (France)', 'note' => 'Handcrafted Paris Le Bourget included in Standard / CU2.'],
            'LFLJ' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Courchevel Altiport included in Standard Edition.'],
            'LOWI' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Innsbruck included in Standard Edition.'],
            'LOWK' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 6 (DACH)', 'note' => 'Handcrafted Klagenfurt included in Standard / WU6.'],
            'EKCH' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 5 (Nordics)', 'note' => 'Handcrafted Copenhagen included in Standard / WU5.'],
            'ESSA' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 5 (Nordics)', 'note' => 'Handcrafted Stockholm Arlanda included in Standard / WU5.'],
            'BIKF' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 5 (Nordics)', 'note' => 'Handcrafted Keflavik included in Standard / WU5.'],
            'LPMA' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Madeira included in Standard Edition.'],
            'LPFR' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 8 (Iberia)', 'note' => 'Handcrafted Faro included in Standard / WU8.'],
            'LXGB' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Gibraltar included in Standard Edition.'],
            'EGFF' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 17 (UK)', 'note' => 'Handcrafted Cardiff included in Standard / WU17.'],
            'EGGP' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 3 (UK)', 'note' => 'Handcrafted Liverpool John Lennon included in Standard / WU3.'],
            'EGPR' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 3 (UK)', 'note' => 'Handcrafted Barra Beach Airport included in Standard / WU3.'],
            'EDDK' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + City Update 4', 'note' => 'Handcrafted Cologne Bonn included in Standard / CU4.'],
            'EDDP' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 6 (DACH)', 'note' => 'Handcrafted Leipzig/Halle included in Standard / WU6.'],
            'EHRD' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 4 (Benelux)', 'note' => 'Handcrafted Rotterdam The Hague included in Standard / WU4.'],
            'YSSY' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 7 (Australia)', 'note' => 'Handcrafted Sydney Kingsford Smith included in Standard / WU7.'],
            'RJTT' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 1 (Japan)', 'note' => 'Handcrafted Tokyo Haneda included in Standard / WU1.'],
            'TNCM' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (40th Anniversary)', 'note' => 'Handcrafted St. Maarten Princess Juliana included in Standard Edition.'],
            'TNCS' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard (All Editions)', 'note' => 'Handcrafted Saba Juancho E. Yrausquin included in Standard Edition.'],
            'LEBB' => ['msfs2024' => 'Standard (All Editions)', 'msfs2020' => 'Standard + World Update 8 (Iberia)', 'note' => 'Handcrafted Bilbao included in Standard / WU8.'],
        ];


        /**
         * Major airport -> city lookup for dynamic Extra Scenery storefront probing
         * when an airport's official name does not contain its metro/city name.
         */
        private const array ICAO_CITY_ALIASES = [
            'KBOS' => 'Boston', 'KBNH' => 'Boston', 'KBED' => 'Boston',
            'KJFK' => 'New York', 'KLGA' => 'New York', 'KEWR' => 'New York', 'KTEB' => 'New York',
            'KORD' => 'Chicago', 'KMDW' => 'Chicago',
            'KLAX' => 'Los Angeles', 'KBUR' => 'Los Angeles', 'KSNA' => 'Los Angeles',
            'KSFO' => 'San Francisco', 'KOAK' => 'San Francisco',
            'KSEA' => 'Seattle', 'KMIA' => 'Miami', 'KFLL' => 'Miami',
            'KLAS' => 'Las Vegas', 'KPHL' => 'Philadelphia', 'KSAN' => 'San Diego',
            'KDCA' => 'Washington', 'KIAD' => 'Washington', 'KATL' => 'Atlanta',
            'KDFW' => 'Dallas', 'KDEN' => 'Denver', 'KMCO' => 'Orlando', 'PHNL' => 'Honolulu',
            'CYYZ' => 'Toronto', 'CYTZ' => 'Toronto', 'CYVR' => 'Vancouver', 'CYUL' => 'Montreal',
            'EGLL' => 'London', 'EGKK' => 'London', 'EGLC' => 'London', 'EGSS' => 'London',
            'LFPG' => 'Paris', 'LFPO' => 'Paris', 'LFPB' => 'Paris',
            'EDDF' => 'Frankfurt', 'EDDM' => 'Munich', 'EDDB' => 'Berlin',
            'EHAM' => 'Amsterdam', 'LSZH' => 'Zurich', 'LIRF' => 'Rome', 'LEMD' => 'Madrid', 'LEBL' => 'Barcelona',
            'RJTT' => 'Tokyo', 'RJAA' => 'Tokyo', 'VHHH' => 'Hong Kong', 'WSSS' => 'Singapore',
            'RKSI' => 'Seoul', 'RKSS' => 'Seoul', 'ZSPD' => 'Shanghai', 'ZBAA' => 'Beijing',
            'YSSY' => 'Sydney', 'YMML' => 'Melbourne', 'YBBN' => 'Brisbane', 'NZAA' => 'Auckland',
            'OMDB' => 'Dubai', 'OMAA' => 'Abu Dhabi', 'SBGR' => 'Sao Paulo', 'SBRJ' => 'Rio de Janeiro',
        ];

        /**
         * Curated Regional, Continental & Multi-City Extra Scenery (Payware & Freeware)
         * whose titles do not match a single city query (e.g., FS Birds, Vessels, We Love VFR, X-WORLD).
         * Dynamically scraped city/landmark packs from storefronts are merged with these automatically.
         */
        private const array EXTRA_SCENERY = [
            // Dec 2026 Featured Airport Scenery Pins (Gaya Simulations & iniBuilds V2)
            [
                'category'   => 'Featured Airport Release',
                'title'      => 'Gaya Simulations Monterey Regional (KMRY) for MSFS 2024',
                'developer'  => 'Gaya Simulations',
                'tier'       => 'payware',
                'price'      => '19.99',
                'icaos'      => ['KMRY'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console'],
                'store_name' => 'Contrail / Orbx / iniBuilds / Marketplace',
                'url'        => 'https://contrail.shop/search?q=Gaya+KMRY',
                'note'       => 'Released Dec 18, 2026 — handcrafted California central coast regional airport; pairs naturally with Gaya KSBA.',
            ],
            [
                'category'   => 'Featured Airport Release',
                'title'      => 'iniBuilds London Heathrow (EGLL) V2 for MSFS 2024',
                'developer'  => 'iniBuilds',
                'tier'       => 'payware',
                'price'      => 'TBA',
                'icaos'      => ['EGLL'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console'],
                'store_name' => 'iniBuilds Store / Marketplace',
                'url'        => 'https://inibuilds.com/search?q=EGLL',
                'note'       => 'Announced Dec 18, 2026 — full V2 rebuild featuring Terminal 1 demolition works, updated T2, rebuilt underpasses & Safedock guidance.',
            ],
            [
                'category'   => 'Featured Airport Release',
                'title'      => 'iniBuilds Los Angeles Intl (KLAX) V2 for MSFS 2024',
                'developer'  => 'iniBuilds',
                'tier'       => 'payware',
                'price'      => 'TBA',
                'icaos'      => ['KLAX'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console'],
                'store_name' => 'iniBuilds Store / Marketplace',
                'url'        => 'https://inibuilds.com/search?q=KLAX',
                'note'       => 'Announced Dec 18, 2026 — ground-up MSFS 2024 V2 rebuild of Los Angeles International Airport.',
            ],
            // City / Area Scenery (SamScene3D, Orbx, Drzewiecki Design)
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'SamScene3D Boston Modern City',
                'developer'  => 'SamScene3D',
                'tier'       => 'payware',
                'price'      => '6.99',
                'icaos'      => ['KBOS', 'KBNH', 'KBED', 'KOWD', 'KLWM'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'SamScene3D / iniBuilds / Marketplace',
                'url'        => 'https://samscene.com/products/boston-modern-city-msfs20-24',
                'note'       => 'Over 60 handcrafted Boston buildings, bridges, night effects & Boston Harbor Seaplane Base (BNH).',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'SamScene3D USA Modern Cities Vol. 1 (Boston, Miami, Philadelphia, San Diego)',
                'developer'  => 'SamScene3D',
                'tier'       => 'payware',
                'price'      => '16.95',
                'icaos'      => ['KBOS', 'KMIA', 'KOPF', 'KPHL', 'KSAN'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'SamScene3D / Orbx / Marketplace',
                'url'        => 'https://samscene.com/products/usa-modern-cities-vol-1-for-msfs',
                'note'       => 'Multi-city pack enhancing Boston, Miami, Philadelphia, and San Diego skylines & waterfronts.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'SamScene3D New York City Times',
                'developer'  => 'SamScene3D',
                'tier'       => 'payware',
                'price'      => '16.95',
                'icaos'      => ['KJFK', 'KLGA', 'KEWR', 'KTEB'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'SamScene3D / Orbx / Marketplace',
                'url'        => 'https://samscene.com/products/new-york-city-times-for-msfs',
                'note'       => 'Handcrafted Manhattan, Brooklyn, and New Jersey landmarks, bridges, and heliports.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'SamScene3D Tokyo Landmarks Enhanced',
                'developer'  => 'SamScene3D',
                'tier'       => 'payware',
                'price'      => '14.95',
                'icaos'      => ['RJTT', 'RJAA'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'SamScene3D / Orbx / Marketplace',
                'url'        => 'https://samscene.com/products/tokyo-landmarks-enhanced-for-msfs',
                'note'       => 'Detailed Tokyo skyline, bridges, ports, and night lighting for Haneda & Narita approaches.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Orbx Landmarks London City Pack',
                'developer'  => 'Orbx',
                'tier'       => 'payware',
                'price'      => '7.99',
                'icaos'      => ['EGLL', 'EGLC', 'EGKK', 'EGSS', 'EGGW'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'OrbxDirect / Marketplace',
                'url'        => 'https://orbxdirect.com/product/landmarks-london-msfs',
                'note'       => 'Hundreds of handcrafted London landmarks, Thames bridges, and night lighting along LHR/LCY approaches.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Orbx Landmarks Paris City Pack',
                'developer'  => 'Orbx',
                'tier'       => 'payware',
                'price'      => '7.99',
                'icaos'      => ['LFPG', 'LFPO', 'LFPB'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'OrbxDirect / Marketplace',
                'url'        => 'https://orbxdirect.com/product/landmarks-paris-msfs',
                'note'       => 'Over 200 handcrafted Paris landmarks, Seine bridges, and custom night lighting.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Orbx Landmarks Sydney City Pack',
                'developer'  => 'Orbx',
                'tier'       => 'payware',
                'price'      => '11.99',
                'icaos'      => ['YSSY', 'YSBK'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'OrbxDirect / Marketplace',
                'url'        => 'https://orbxdirect.com/product/landmarks-sydney-msfs',
                'note'       => 'Detailed Sydney CBD, Harbour Bridge, Opera House, and surrounding shoreline.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Drzewiecki Design Washington Landmarks',
                'developer'  => 'Drzewiecki Design',
                'tier'       => 'payware',
                'price'      => '15.99',
                'icaos'      => ['KDCA', 'KIAD', 'KBWI', 'KADW'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'simMarket / Orbx / Marketplace',
                'url'        => 'https://secure.simmarket.com/drzewiecki-design-washington-landmarks-msfs.phtml',
                'note'       => 'High-detail Washington D.C. monuments, Potomac River bridges, and River Visual 19 landmarks.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Drzewiecki Design Chicago Landmarks',
                'developer'  => 'Drzewiecki Design',
                'tier'       => 'payware',
                'price'      => '15.99',
                'icaos'      => ['KORD', 'KMDW', 'KPWK'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'simMarket / Orbx / Marketplace',
                'url'        => 'https://secure.simmarket.com/drzewiecki-design-chicago-landmarks-msfs.phtml',
                'note'       => 'Handcrafted Chicago Loop skyline, Lake Michigan shoreline, and custom night lighting.',
            ],
            [
                'category'   => 'City / Area Scenery',
                'title'      => 'Drzewiecki Design Seattle Landmarks',
                'developer'  => 'Drzewiecki Design',
                'tier'       => 'payware',
                'price'      => '15.99',
                'icaos'      => ['KSEA', 'KBFI', 'KPAE', 'KRNT'],
                'prefixes'   => [],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'simMarket / Orbx / Marketplace',
                'url'        => 'https://secure.simmarket.com/drzewiecki-design-seattle-landmarks-msfs.phtml',
                'note'       => 'Seattle downtown skyline, Puget Sound ports, stadiums, and Boeing factories.',
            ],
            // Environment / Wildlife Scenery (South Oak Co. FS Birds — Regional)
            [
                'category'   => 'Environment / Wildlife',
                'title'      => 'South Oak Co. FS Birds — North America / USA & Canada',
                'developer'  => 'South Oak Co.',
                'tier'       => 'payware',
                'price'      => '11.99',
                'icaos'      => [],
                'prefixes'   => ['K', 'C', 'PA', 'PH'],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'South Oak Co. / simMarket / Marketplace',
                'url'        => 'https://www.southoakco.com/fs-birds',
                'note'       => 'Animated regional bird flocks (up to 11,000 ft) and ground birds at major international airports.',
            ],
            [
                'category'   => 'Environment / Wildlife',
                'title'      => 'South Oak Co. FS Birds — British Isles',
                'developer'  => 'South Oak Co.',
                'tier'       => 'payware',
                'price'      => '11.99',
                'icaos'      => [],
                'prefixes'   => ['EG', 'EI'],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'South Oak Co. / simMarket / Marketplace',
                'url'        => 'https://www.southoakco.com/fs-birds/british-isles',
                'note'       => 'Animated bird flocks and airport wildlife across England, Wales, Scotland, Ireland & Isle of Man.',
            ],
            [
                'category'   => 'Environment / Wildlife',
                'title'      => 'South Oak Co. FS Birds — Europe',
                'developer'  => 'South Oak Co.',
                'tier'       => 'payware',
                'price'      => '11.99',
                'icaos'      => [],
                'prefixes'   => ['LF', 'ED', 'EH', 'EB', 'LS', 'LO', 'LI', 'LE', 'LP', 'EK', 'EN', 'ES', 'EF'],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'South Oak Co. / simMarket / Marketplace',
                'url'        => 'https://www.southoakco.com/fs-birds',
                'note'       => 'Animated European bird flocks and airport ground birds for low-altitude realism.',
            ],
            [
                'category'   => 'Environment / Wildlife',
                'title'      => 'South Oak Co. FS Birds — Australia & New Zealand',
                'developer'  => 'South Oak Co.',
                'tier'       => 'payware',
                'price'      => '11.99',
                'icaos'      => [],
                'prefixes'   => ['Y', 'NZ'],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'South Oak Co. / simMarket / Marketplace',
                'url'        => 'https://www.southoakco.com/fs-birds',
                'note'       => 'Animated regional birds and airport wildlife across Australia and New Zealand.',
            ],
            // Global Maritime / Shipping (Payware)
            [
                'category'   => 'Environment / Maritime',
                'title'      => 'Seafront Simulations Vessels: Global Shipping',
                'developer'  => 'Seafront Simulations',
                'tier'       => 'payware',
                'price'      => '18.99',
                'icaos'      => [],
                'prefixes'   => ['K', 'C', 'E', 'L', 'Y', 'NZ', 'RJ', 'VH', 'WS', 'OM', 'P', 'S', 'M', 'T'],
                'sims'       => ['msfs2024_pc', 'msfs2024_console', 'msfs2020_pc', 'msfs2020_console'],
                'store_name' => 'OrbxDirect / Marketplace',
                'url'        => 'https://orbxdirect.com/product/seafront-global-shipping-msfs',
                'note'       => 'Global animated AI cargo ships, tankers, cruise liners, and wakes across major shipping lanes & coastal approaches.',
            ],
            // Regional / Global FREEWARE Enhancements (PC-only MSFS & X-Plane)
            [
                'category'   => 'VFR / Landmarks (Freeware)',
                'title'      => 'We Love VFR — Region 1 (Europe & Africa)',
                'developer'  => 'PuffinFlight',
                'tier'       => 'freeware',
                'price'      => null,
                'icaos'      => [],
                'prefixes'   => ['E', 'L', 'D', 'F', 'G', 'H'],
                'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                'store_name' => 'Flightsim.to',
                'url'        => 'https://flightsim.to/file/2605/we-love-vfr-region-1',
                'note'       => 'Freeware PC pack adding tens of thousands of communication masts, chimneys, cranes, and VFR obstacles.',
            ],
            [
                'category'   => 'VFR / Landmarks (Freeware)',
                'title'      => 'We Love VFR — Region 2 (Americas)',
                'developer'  => 'PuffinFlight',
                'tier'       => 'freeware',
                'price'      => null,
                'icaos'      => [],
                'prefixes'   => ['K', 'C', 'M', 'S', 'T', 'PA', 'PH'],
                'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                'store_name' => 'Flightsim.to',
                'url'        => 'https://flightsim.to/file/16674/we-love-vfr-region-2',
                'note'       => 'Freeware PC pack adding real-world radio towers, smokestacks, radar domes, and VFR landmarks across the Americas.',
            ],
            [
                'category'   => 'VFR / Landmarks (Freeware)',
                'title'      => 'We Love VFR — Region 3 (Asia & Oceania)',
                'developer'  => 'PuffinFlight',
                'tier'       => 'freeware',
                'price'      => null,
                'icaos'      => [],
                'prefixes'   => ['R', 'V', 'W', 'Y', 'Z', 'NZ', 'O'],
                'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                'store_name' => 'Flightsim.to',
                'url'        => 'https://flightsim.to/file/43061/we-love-vfr-region-3',
                'note'       => 'Freeware PC pack adding real-world VFR towers, chimneys, and obstacles across Asia, Australia & New Zealand.',
            ],
            [
                'category'   => 'Infrastructure (Freeware)',
                'title'      => 'Mamudesign Powerlines & Solar Farms',
                'developer'  => 'Mamudesign',
                'tier'       => 'freeware',
                'price'      => null,
                'icaos'      => [],
                'prefixes'   => ['K', 'C', 'E', 'L', 'Y', 'NZ', 'R', 'S'],
                'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                'store_name' => 'Flightsim.to',
                'url'        => 'https://flightsim.to/file/26186/powerlines-and-solar-farms',
                'note'       => 'Freeware global powerline corridors, transmission towers, and solar farms based on OpenStreetMap data.',
            ],
            [
                'category'   => 'Regional Overlay (Freeware)',
                'title'      => 'simHeaven X-WORLD (Regional Scenery Overlays)',
                'developer'  => 'simHeaven',
                'tier'       => 'freeware',
                'price'      => null,
                'icaos'      => [],
                'prefixes'   => ['K', 'C', 'E', 'L', 'Y', 'NZ', 'R', 'V', 'W', 'Z', 'S', 'M', 'O', 'F', 'D', 'H'],
                'sims'       => ['xp12', 'xp11'],
                'store_name' => 'simHeaven (Official)',
                'url'        => 'https://simheaven.com/x-world-for-xp12/',
                'note'       => 'Freeware continental OSM building, forest, landmark, and VFR overlay packs for X-Plane 12 & X-Plane 11.',
            ],
        ];

        private static function resolveCityNameForIcao(string $icao, string $airportName): string
        {
            $icao = strtoupper(trim($icao));
            if (isset(self::ICAO_CITY_ALIASES[$icao])) {
                return self::ICAO_CITY_ALIASES[$icao];
            }
            try {
                if (Schema::hasTable('airports')) {
                    $row = DB::table('airports')->where('id', $icao)->first(['location', 'name']);
                    if ($row && !empty($row->location)) {
                        $loc = trim(explode(',', (string) $row->location)[0]);
                        $loc = preg_replace('/[^a-zA-Z\s\-]/', '', $loc) ?? '';
                        if (strlen(trim($loc)) >= 4) {
                            return trim($loc);
                        }
                    }
                }
            } catch (\Throwable $e) {}

            $clean = preg_replace('/\b(international|intl|airport|regional|municipal|airfield|aerodrome|field|afb|nas|base|helipad|seaplane|executive|metropolitan|county|memorial|national|city)\b/i', '', $airportName) ?? '';
            $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-zA-Z\s\-]/', ' ', $clean) ?? '') ?? '');
            $parts = preg_split('/\s+/', $clean) ?: [];
            $candidate = trim(implode(' ', array_slice($parts, 0, 2)));
            return (strlen($candidate) >= 4 && strtoupper($candidate) !== $icao) ? $candidate : '';
        }

        private static function classifyExtraSceneryTitle(string $title, string $city): ?string
        {
            $t = strtolower($title);
            if ($city === '' || !preg_match('/(?:^|[^a-z])' . preg_quote(strtolower($city), '/') . '(?:[^a-z]|$)/', $t)) {
                return null;
            }
            if (preg_match('/\b(livery|liveries|paint|gsx\s*profile|sound\s*pack|checklist|manual|mission|bush\s*trip|aircraft|airline)\b/i', $t)) {
                return null;
            }
            if (preg_match('/\b(birds|wildlife|fauna|vessels|shipping|ships|boats|trees|seasons|foliage)\b/i', $t)) {
                return 'Environment / Wildlife';
            }
            if (preg_match('/\b(night\s*enhanced|night\s*lighting|night\s*environment)\b/i', $t)) {
                return 'Night Lighting';
            }
            if (preg_match('/\b(bridge|bridges|harbor|harbour|port|ports|marina|marinas|waterfront)\b/i', $t)) {
                return 'Bridges & Harbors';
            }
            if (preg_match('/\b(city|cities|cityscape|landmarks?|skyline|downtown|modern\s*cit|urban|photogrammetry|vfr|scenery\s*pack|area)\b/i', $t)) {
                return 'City / Area Scenery';
            }
            return null;
        }

        private static function probeShopifyExtraScenery(string $baseUrl, string $storeName, string $city): array
        {
            $found = [];
            try {
                $url = rtrim($baseUrl, '/') . '/search/suggest.json?q=' . rawurlencode($city) . '&resources[type]=product&resources[limit]=8';
                $resp = Http::timeout(3)->connectTimeout(2)
                    ->withHeaders(['Accept' => 'application/json', 'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)'])
                    ->get($url);
                if (!$resp->successful()) {
                    return [];
                }
                $products = $resp->json()['resources']['results']['products'] ?? [];
                if (!is_array($products)) {
                    return [];
                }
                foreach ($products as $p) {
                    $title = trim((string) ($p['title'] ?? ''));
                    $handle = trim((string) ($p['handle'] ?? ''));
                    $relUrl = trim((string) ($p['url'] ?? ''));
                    $vendor = trim((string) ($p['vendor'] ?? ''));
                    $price = trim((string) ($p['price'] ?? ''));
                    $tags = is_array($p['tags'] ?? null) ? implode(' ', $p['tags']) : (string) ($p['tags'] ?? '');
                    if ($title === '' || $relUrl === '') {
                        continue;
                    }
                    $cat = self::classifyExtraSceneryTitle($title, $city);
                    if ($cat === null) {
                        continue;
                    }
                    $fullUrl = str_starts_with($relUrl, 'http') ? $relUrl : (rtrim($baseUrl, '/') . '/' . ltrim(explode('?', $relUrl)[0], '/'));
                    $sims = self::detectSimTargetsFromText($title . ' ' . $tags . ' ' . $handle, 'msfs2020_pc');
                    $found[] = [
                        'category'   => $cat,
                        'title'      => $title,
                        'developer'  => $vendor !== '' ? $vendor : $storeName,
                        'tier'       => ($price === '0.00' || $price === '0') ? 'freeware' : 'payware',
                        'price'      => ($price !== '' && $price !== '0.00' && $price !== '0') ? $price : null,
                        'store_name' => $storeName,
                        'url'        => $fullUrl,
                        'note'       => "Live-discovered {$cat} add-on for {$city} via {$storeName}.",
                        'sims'       => array_keys($sims),
                    ];
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeHtmlExtraScenery(string $searchUrl, string $storeName, string $tier, string $city, string $defaultSim, string $linkPattern, string $urlPrefix = ''): array
        {
            $found = [];
            try {
                $resp = Http::timeout(3)->connectTimeout(2)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)', 'Accept' => 'text/html'])
                    ->get($searchUrl);
                if (!$resp->successful()) {
                    return [];
                }
                $html = (string) $resp->body();
                if (preg_match_all($linkPattern, $html, $matches, PREG_SET_ORDER)) {
                    $seen = [];
                    foreach ($matches as $m) {
                        $href = trim($m[1]);
                        $text = trim(preg_replace('/\s+/', ' ', strip_tags($m[2] ?? '')) ?? '');
                        if ($href === '' || isset($seen[$href])) {
                            continue;
                        }
                        $seen[$href] = true;
                        $title = $text !== '' ? $text : ucwords(str_replace('-', ' ', basename($href)));
                        $cat = self::classifyExtraSceneryTitle($title . ' ' . $href, $city);
                        if ($cat === null) {
                            continue;
                        }
                        $fullUrl = str_starts_with($href, 'http') ? $href : ($urlPrefix . $href);
                        $sims = self::detectSimTargetsFromText($title . ' ' . $href, $defaultSim);
                        $found[] = [
                            'category'   => $cat,
                            'title'      => $title,
                            'developer'  => $storeName,
                            'tier'       => $tier,
                            'price'      => null,
                            'store_name' => $storeName,
                            'url'        => $fullUrl,
                            'note'       => "Live-discovered {$tier} {$cat} add-on for {$city} via {$storeName}.",
                            'sims'       => array_keys($sims),
                        ];
                        if (count($found) >= 4) {
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function scrapeExtraSceneryForCity(string $city): array
        {
            // Option 1 (Zero Scraping): Direct ToS-safe outbound search links only — zero server-side storefront scraping
            $city = trim($city);
            if (strlen($city) < 4) {
                return [];
            }
            $q = rawurlencode($city);
            return [
                [
                    'category'   => 'City / Area Scenery',
                    'title'      => 'Browse ' . $city . ' City / Landmarks on SamScene3D',
                    'developer'  => 'SamScene3D',
                    'tier'       => 'payware',
                    'price'      => null,
                    'store_name' => 'SamScene3D',
                    'url'        => 'https://samscene.com/search?q=' . $q,
                    'note'       => 'Direct outbound search on SamScene3D for ' . $city . ' city/area packs (zero server scraping).',
                    'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                ],
                [
                    'category'   => 'City / Area Scenery',
                    'title'      => 'Browse ' . $city . ' City & Night Packs on iniBuilds Store',
                    'developer'  => 'iniBuilds Store',
                    'tier'       => 'payware',
                    'price'      => null,
                    'store_name' => 'iniBuilds Store',
                    'url'        => 'https://inibuilds.com/search?q=' . $q,
                    'note'       => 'Direct outbound search on iniBuilds Store for ' . $city . ' city, night lighting & landmark packs.',
                    'sims'       => ['msfs2024_pc', 'msfs2020_pc', 'xp12'],
                ],
                [
                    'category'   => 'City / Area Scenery',
                    'title'      => 'Browse ' . $city . ' City / Area Scenery on OrbxDirect',
                    'developer'  => 'OrbxDirect',
                    'tier'       => 'payware',
                    'price'      => null,
                    'store_name' => 'OrbxDirect',
                    'url'        => 'https://orbxdirect.com/search?q=' . $q,
                    'note'       => 'Direct outbound search on OrbxDirect for ' . $city . ' Cityscapes & region packs.',
                    'sims'       => ['msfs2024_pc', 'msfs2020_pc', 'xp12', 'xp11', 'p3dv6', 'p3dv5'],
                ],
            ];
        }

        private static function matchExtraScenery(string $icao, string $simKey, array $liveExtras = []): array
        {
            $icao = strtoupper(trim($icao));
            $out = [];
            $seenKeys = [];

            foreach (self::EXTRA_SCENERY as $item) {
                if (!in_array($simKey, $item['sims'], true)) {
                    continue;
                }
                $matched = in_array($icao, $item['icaos'], true);
                if (!$matched && !empty($item['prefixes'])) {
                    foreach ($item['prefixes'] as $pfx) {
                        if (str_starts_with($icao, $pfx)) {
                            $matched = true;
                            break;
                        }
                    }
                }
                if ($matched) {
                    $k = strtolower(preg_replace('/[^a-z0-9]/', '', $item['title']) ?? $item['title']);
                    $seenKeys[$k] = true;
                    $out[] = [
                        'category'   => $item['category'],
                        'title'      => $item['title'],
                        'developer'  => $item['developer'],
                        'tier'       => $item['tier'],
                        'price'      => $item['price'],
                        'store_name' => $item['store_name'],
                        'url'        => $item['url'],
                        'note'       => $item['note'],
                    ];
                }
            }

            foreach ($liveExtras as $le) {
                // Console cannot use PC-only freeware/community zips
                if (($simKey === 'msfs2024_console' || $simKey === 'msfs2020_console') && ($le['tier'] ?? '') === 'freeware') {
                    continue;
                }
                $sims = is_array($le['sims'] ?? null) ? $le['sims'] : [];
                $simMatch = in_array($simKey, $sims, true)
                    || ($simKey === 'msfs2024_console' && in_array('msfs2024_pc', $sims, true))
                    || ($simKey === 'msfs2020_console' && in_array('msfs2020_pc', $sims, true));
                if (!$simMatch) {
                    continue;
                }
                $stemTitle = preg_replace('/\b(msfs[\s\-]*202[04]|msfs[\s\-]*2[04]|fs202[04]|fs2[04]|x-?plane[\s\-]*1[12]|xp1[12]|p3d[\s\-]*v?[456]|for|msfs|samscene3d)\b/i', '', (string) ($le['title'] ?? '')) ?? '';
                $k = strtolower(preg_replace('/[^a-z0-9]/', '', $stemTitle) ?? '') . '|' . strtolower((string) ($le['store_name'] ?? ''));
                if ($k === '' || isset($seenKeys[$k])) {
                    continue;
                }
                $seenKeys[$k] = true;
                $out[] = [
                    'category'   => $le['category'],
                    'title'      => $le['title'],
                    'developer'  => $le['developer'],
                    'tier'       => $le['tier'],
                    'price'      => $le['price'],
                    'store_name' => $le['store_name'],
                    'url'        => $le['url'],
                    'note'       => $le['note'],
                ];
            }

            return $out;
        }


        public const array GSX_COMPATIBLE_SIMS = ['msfs2024_pc', 'msfs2020_pc', 'p3dv6', 'p3dv5'];

        private static function probeGsxProfilesForIcao(string $icao): array
        {
            // Option 1 (Zero Scraping): Direct ToS-safe outbound search links for Flightsim.to & iniBuilds GSX Pro profiles
            $icao = strtoupper(trim($icao));
            if ($icao === '') {
                return [];
            }
            return [
                [
                    'title'      => $icao . ' GSX Pro Profiles (Browse on Flightsim.to)',
                    'developer'  => 'Flightsim.to Community',
                    'tier'       => 'freeware',
                    'price'      => null,
                    'store_name' => 'Flightsim.to',
                    'url'        => 'https://flightsim.to/search?q=' . rawurlencode($icao . ' gsx profile'),
                    'note'       => 'Opens Flightsim.to search directly in your browser. Place downloaded .ini / .py GSX profile into %APPDATA%\virtuali\GSX\MSFS.',
                    'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                ],
                [
                    'title'      => $icao . ' Official / Partner GSX Profiles (Browse on iniBuilds Store)',
                    'developer'  => 'iniBuilds',
                    'tier'       => 'freeware',
                    'price'      => null,
                    'store_name' => 'iniBuilds Store',
                    'url'        => 'https://inibuilds.com/search?q=' . rawurlencode($icao . ' gsx'),
                    'note'       => 'Opens iniBuilds Store search directly in your browser. Install via iniManager or place into %APPDATA%\virtuali\GSX\MSFS.',
                    'sims'       => ['msfs2024_pc', 'msfs2020_pc'],
                ],
            ];
        }

        private static function matchesIcaoStrict(string $text, string $icao): bool
        {
            return (bool) preg_match('/(?:^|[^A-Z0-9])' . preg_quote($icao, '/') . '(?:[^A-Z0-9]|$)/i', $text);
        }

        private static function detectSimTargetsFromText(string $text, string $defaultSim = 'msfs2020_pc'): array
        {
            $t = strtolower($text);
            $sims = [];
            if (preg_match('/msfs[\s\-]*2024|fs[\s\-]*2024|fs24|mfs24|2020\s*[\/&\-]\s*2024|2020\/24/', $t)) {
                $sims['msfs2024_pc'] = 'native';
            }
            if (preg_match('/msfs[\s\-]*2020|fs[\s\-]*2020|fs20|mfs20|\bmsfs\b/', $t)) {
                $sims['msfs2020_pc'] = 'native';
                if (!isset($sims['msfs2024_pc'])) {
                    $sims['msfs2024_pc'] = 'compatible';
                }
            }
            if (preg_match('/x-?plane\s*12|\bxp12\b/', $t)) {
                $sims['xp12'] = 'native';
            }
            if (preg_match('/x-?plane\s*11|\bxp11\b/', $t)) {
                $sims['xp11'] = 'native';
                if (!isset($sims['xp12'])) {
                    $sims['xp12'] = 'compatible';
                }
            }
            if (preg_match('/p3d\s*v?6|prepar3d\s*v?6/', $t)) {
                $sims['p3dv6'] = 'native';
            }
            if (preg_match('/p3d\s*v?5|prepar3d\s*v?5|p3dv4/', $t)) {
                $sims['p3dv5'] = 'native';
                if (!isset($sims['p3dv6'])) {
                    $sims['p3dv6'] = 'compatible';
                }
            }
            if (empty($sims)) {
                $sims[$defaultSim] = 'native';
                if ($defaultSim === 'msfs2020_pc') {
                    $sims['msfs2024_pc'] = 'compatible';
                }
            }
            return $sims;
        }

        private static function probeShopifyStore(string $baseUrl, string $storeName, bool $isOfficialCapable, string $icao): array
        {
            $found = [];
            try {
                $url = rtrim($baseUrl, '/') . '/search/suggest.json?q=' . rawurlencode($icao) . '&resources[type]=product&resources[limit]=10';
                $resp = Http::timeout(4)->connectTimeout(2)
                    ->withHeaders([
                        'Accept'     => 'application/json',
                        'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)',
                    ])
                    ->get($url);
                if (!$resp->successful()) {
                    return [];
                }
                $json = $resp->json();
                $products = $json['resources']['results']['products'] ?? [];
                if (!is_array($products)) {
                    return [];
                }
                foreach ($products as $p) {
                    $title = trim((string) ($p['title'] ?? ''));
                    $handle = trim((string) ($p['handle'] ?? ''));
                    $relUrl = trim((string) ($p['url'] ?? ''));
                    $vendor = trim((string) ($p['vendor'] ?? ''));
                    $price = trim((string) ($p['price'] ?? ''));
                    $tags = is_array($p['tags'] ?? null) ? implode(' ', $p['tags']) : (string) ($p['tags'] ?? '');

                    if ($title === '' || $relUrl === '') {
                        continue;
                    }
                    // Strictly require ICAO match in title or handle, and exclude liveries/guides/GSX profiles
                    if (!self::matchesIcaoStrict($title . ' ' . $handle, $icao)) {
                        continue;
                    }
                    if (preg_match('/\b(livery|liveries|paint|gsx\s*profile|sound\s*pack|checklist|manual)\b/i', $title)) {
                        continue;
                    }

                    $fullUrl = str_starts_with($relUrl, 'http') ? $relUrl : (rtrim($baseUrl, '/') . '/' . ltrim(explode('?', $relUrl)[0], '/'));
                    $isOfficial = $isOfficialCapable && ($vendor !== '' && str_contains(strtolower($storeName), strtolower(explode(' ', $vendor)[0])));
                    $sims = self::detectSimTargetsFromText($title . ' ' . $tags . ' ' . $handle, 'msfs2020_pc');

                    $found[] = [
                        'title'        => $title,
                        'developer'    => $vendor !== '' ? $vendor : $storeName,
                        'tier'         => ($price === '0.00' || $price === '0') ? 'freeware' : 'payware',
                        'price'        => ($price !== '' && $price !== '0.00' && $price !== '0') ? $price : null,
                        'store_name'   => $storeName,
                        'is_official'  => $isOfficial,
                        'url'          => $fullUrl,
                        'rating'       => null,
                        'rating_count' => 0,
                        'sims'         => $sims,
                    ];
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeOrbxDirect(string $icao): array
        {
            $found = [];
            try {
                $resp = Http::timeout(4)->connectTimeout(2)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)',
                        'Accept'     => 'text/html,application/xhtml+xml',
                    ])
                    ->get('https://orbxdirect.com/search?q=' . rawurlencode($icao));
                if (!$resp->successful()) {
                    return [];
                }
                $html = (string) $resp->body();
                if (preg_match_all('/href="(\/product\/[a-z0-9\-]+)"[^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER)) {
                    $seen = [];
                    foreach ($matches as $m) {
                        $slug = $m[1];
                        if (isset($seen[$slug])) {
                            continue;
                        }
                        $text = trim(preg_replace('/\s+/', ' ', strip_tags($m[2])) ?? '');
                        if (!self::matchesIcaoStrict($slug . ' ' . $text, $icao)) {
                            continue;
                        }
                        if (preg_match('/\b(livery|aircraft|mesh|tools)\b/i', $slug . ' ' . $text)) {
                            continue;
                        }
                        $seen[$slug] = true;
                        $title = $text !== '' ? $text : strtoupper(str_replace('-', ' ', basename($slug)));
                        $found[] = [
                            'title'        => $title,
                            'developer'    => str_starts_with(basename($slug), 'orbx-') ? 'Orbx' : 'Orbx Partner',
                            'tier'         => 'payware',
                            'price'        => null,
                            'store_name'   => 'OrbxDirect',
                            'is_official'  => str_starts_with(basename($slug), 'orbx-'),
                            'url'          => self::appendUtmTag('https://orbxdirect.com' . $slug),
                            'rating'       => null,
                            'rating_count' => 0,
                            'sims'         => self::detectSimTargetsFromText($slug . ' ' . $title, 'msfs2020_pc'),
                        ];
                        if (count($found) >= 6) {
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeSimMarket(string $icao): array
        {
            $found = [];
            try {
                $resp = Http::timeout(4)->connectTimeout(2)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)',
                        'Accept'     => 'text/html,application/xhtml+xml',
                    ])
                    ->get('https://secure.simmarket.com/advanced_search_result.php?keywords=' . rawurlencode($icao));
                if (!$resp->successful()) {
                    return [];
                }
                $html = (string) $resp->body();
                if (preg_match_all('/href="(https:\/\/secure\.simmarket\.com\/[^"]+\.phtml|\/[^"]+\.phtml)"[^>]*>([^<]{4,140})<\/a>/i', $html, $matches, PREG_SET_ORDER)) {
                    $seen = [];
                    foreach ($matches as $m) {
                        $href = $m[1];
                        $title = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $fullUrl = str_starts_with($href, 'http') ? $href : ('https://secure.simmarket.com' . $href);
                        if (isset($seen[$fullUrl])) {
                            continue;
                        }
                        if (!self::matchesIcaoStrict($title . ' ' . $href, $icao)) {
                            continue;
                        }
                        if (preg_match('/\b(livery|liveries|gsx|sound|fs2crew|voice|manual|chart)\b/i', $title)) {
                            continue;
                        }
                        $seen[$fullUrl] = true;

                        // Try extracting nearby star rating from HTML snippet around link
                        $rating = null;
                        $ratingCount = 0;
                        $pos = strpos($html, $href);
                        if ($pos !== false) {
                            $ctx = substr($html, $pos, 600);
                            if (preg_match('/([1-5](?:\.[0-9])?)\s*\((\d+)\)/', $ctx, $mr)) {
                                $rating = (float) $mr[1];
                                $ratingCount = (int) $mr[2];
                            }
                        }

                        $found[] = [
                            'title'        => $title,
                            'developer'    => 'simMarket Publisher',
                            'tier'         => 'payware',
                            'price'        => null,
                            'store_name'   => 'simMarket',
                            'is_official'  => false,
                            'url'          => $fullUrl,
                            'rating'       => $rating,
                            'rating_count' => $ratingCount,
                            'sims'         => self::detectSimTargetsFromText($title . ' ' . $href, 'msfs2020_pc'),
                        ];
                        if (count($found) >= 6) {
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeFlightsimTo(string $icao): array
        {
            // ToS-safe direct outbound search link — zero server-side scraping of flightsim.to
            $icao = strtoupper(trim($icao));
            if ($icao === '') {
                return [];
            }
            return [[
                'title'        => 'Browse ' . $icao . ' Airport Scenery on Flightsim.to (Manual Link)',
                'developer'    => 'Flightsim.to Community',
                'tier'         => 'freeware',
                'price'        => null,
                'store_name'   => 'Flightsim.to',
                'is_official'  => true,
                'url'          => self::appendUtmTag('https://flightsim.to/search?q=' . rawurlencode($icao)),
                'rating'       => null,
                'rating_count' => 0,
                'sims'         => [
                    'msfs2024_pc' => ['supported' => true, 'tier' => 'freeware'],
                    'msfs2020_pc' => ['supported' => true, 'tier' => 'freeware'],
                ],
            ]];
        }

        private static function probeXPlaneOrgStore(string $icao): array
        {
            $found = [];
            try {
                $resp = Http::timeout(4)->connectTimeout(2)
                    ->withHeaders([
                        'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)',
                        'Accept'     => 'text/html,application/xhtml+xml',
                    ])
                    ->get('https://store.x-plane.org/search.asp?keyword=' . rawurlencode($icao));
                if (!$resp->successful()) {
                    return [];
                }
                $html = (string) $resp->body();
                if (preg_match_all('/href="([^"]+_p_\d+\.html)"[^>]*>([^<]{4,140})<\/a>/i', $html, $matches, PREG_SET_ORDER)) {
                    $seen = [];
                    foreach ($matches as $m) {
                        $href = $m[1];
                        $fullUrl = str_starts_with($href, 'http') ? $href : ('https://store.x-plane.org/' . ltrim($href, '/'));
                        if (isset($seen[$fullUrl])) {
                            continue;
                        }
                        $title = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        if (!self::matchesIcaoStrict($title . ' ' . $href, $icao)) {
                            continue;
                        }
                        $seen[$fullUrl] = true;
                        $found[] = [
                            'title'        => $title,
                            'developer'    => 'X-Plane.org Store',
                            'tier'         => 'payware',
                            'price'        => null,
                            'store_name'   => 'X-Plane.org Store',
                            'is_official'  => true,
                            'url'          => $fullUrl,
                            'rating'       => null,
                            'rating_count' => 0,
                            'sims'         => self::detectSimTargetsFromText($title . ' ' . $href, 'xp12'),
                        ];
                        if (count($found) >= 5) {
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeXPlaneGateway(string $icao): array
        {
            try {
                $resp = Http::timeout(3)->connectTimeout(2)
                    ->withHeaders(['Accept' => 'application/json', 'User-Agent' => 'AfterburnerSceneryVerifier/5.0'])
                    ->get('https://gateway.x-plane.com/apiv1/airport/' . rawurlencode($icao));
                if ($resp->successful()) {
                    $json = $resp->json();
                    $ap = is_array($json['airport'] ?? null) ? $json['airport'] : [];
                    if (!empty($ap)) {
                        $recId = $ap['RecommendedSceneryId'] ?? null;
                        return [
                            'name'                   => (string) ($ap['AirportName'] ?? $icao),
                            'has_3d'                 => !empty($recId),
                            'recommended_scenery_id' => $recId,
                        ];
                    }
                }
            } catch (\Throwable $e) {}
            return [];
        }

        /**
         * Scrapes and evaluates all configured payware/freeware storefronts + default sim editions for an ICAO.
         * Groups 3rd-party storefront links alongside official developer links, and marks unavailable sims cleanly.
         */

        private static function probeGenericHtmlStore(string $searchUrl, string $storeName, string $tier, string $defaultSim, string $linkPattern, string $urlPrefix, string $icao): array
        {
            $found = [];
            $seen = [];
            try {
                $resp = Http::timeout(3)->connectTimeout(2)
                    ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)'])
                    ->get($searchUrl);
                if (!$resp->successful()) {
                    return [];
                }
                $html = (string) $resp->body();
                if (preg_match_all($linkPattern, $html, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $rawHref = trim((string) ($m[1] ?? ''));
                        $title = trim(html_entity_decode(strip_tags((string) ($m[2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        $title = preg_replace('/\s+/', ' ', $title) ?? $title;
                        if ($rawHref === '' || strlen($title) < 4 || !self::matchesIcaoStrict($title . ' ' . $rawHref, $icao)) {
                            continue;
                        }
                        if (preg_match('/\b(livery|paint|repaint|sound|checklist|manual|mesh\s+only)\b/i', $title)) {
                            continue;
                        }
                        $url = str_starts_with($rawHref, 'http') ? $rawHref : (rtrim($urlPrefix, '/') . '/' . ltrim($rawHref, '/'));
                        if (isset($seen[$url])) {
                            continue;
                        }
                        $seen[$url] = true;
                        $sims = self::detectSimTargetsFromText($title . ' ' . $rawHref, $defaultSim);
                        $found[] = [
                            'title'       => substr($title, 0, 160),
                            'developer'   => $storeName,
                            'tier'        => $tier,
                            'price'       => null,
                            'store_name'  => $storeName,
                            'url'         => $url,
                            'is_official' => false,
                            'rating'      => null,
                            'rating_count'=> 0,
                            'sims'        => $sims,
                        ];
                        if (count($found) >= 6) {
                            break;
                        }
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static function probeFlight1(string $icao): array
        {
            return self::probeGenericHtmlStore(
                'https://www.flight1.com/products.asp?search=true&filter=all&txtsearch=' . rawurlencode($icao),
                'Flight1',
                'payware',
                'p3dv5',
                '/href="(products\.asp\?[^"]*pid=[^"]+)"[^>]*>(.*?)<\/a>/is',
                'https://www.flight1.com/',
                $icao
            );
        }

        private static function probeAerosoft(string $icao): array
        {
            return self::probeGenericHtmlStore(
                'https://www.aerosoft.com/en/search?sSearch=' . rawurlencode($icao),
                'Aerosoft',
                'payware',
                'msfs2024_pc',
                '/href="(https?:\/\/www\.aerosoft\.com\/[^"]*\/shop\/flight\/[^"]+)"[^>]*>(.*?)<\/a>/is',
                'https://www.aerosoft.com/',
                $icao
            );
        }

        private static function probeJustFlight(string $icao): array
        {
            return self::probeGenericHtmlStore(
                'https://www.justflight.com/search?query=' . rawurlencode($icao),
                'Just Flight',
                'payware',
                'msfs2024_pc',
                '/href="(\/product\/[^"]+)"[^>]*>(.*?)<\/a>/is',
                'https://www.justflight.com',
                $icao
            );
        }

        private static function probeSimShack(string $icao): array
        {
            return self::probeGenericHtmlStore(
                'https://www.simshack.net/search?q=' . rawurlencode($icao),
                'SimShack',
                'payware',
                'msfs2020_pc',
                '/href="(\/products\/[^"]+)"[^>]*>(.*?)<\/a>/is',
                'https://www.simshack.net',
                $icao
            );
        }

        private static function probeFlyAwaySim(string $icao): array
        {
            return self::probeGenericHtmlStore(
                'https://flyawaysimulation.com/downloads/search/?q=' . rawurlencode($icao),
                'Fly Away Simulation',
                'freeware',
                'p3dv5',
                '/href="(\/downloads\/files\/[0-9]+\/[^"]+)"[^>]*>(.*?)<\/a>/is',
                'https://flyawaysimulation.com',
                $icao
            );
        }

        private static function buildDirectOutboundStoreLinks(string $icao): array
        {
            // Option 1 (Zero Scraping): Direct ToS-safe outbound storefront search links (zero server-side scraping).
            // Affiliate/referral tags configured in AfterburnerServer are automatically attached dynamically.
            $icao = strtoupper(trim($icao));
            if ($icao === '') {
                return [];
            }
            $q = rawurlencode($icao);
            $msfsOnly = ['msfs2024_pc' => 'direct_link', 'msfs2020_pc' => 'direct_link'];
            $msfsAndXp = ['msfs2024_pc' => 'direct_link', 'msfs2020_pc' => 'direct_link', 'xp12' => 'direct_link'];
            $allPcSims = [
                'msfs2024_pc' => 'direct_link',
                'msfs2020_pc' => 'direct_link',
                'xp12'        => 'direct_link',
                'xp11'        => 'direct_link',
                'p3dv6'       => 'direct_link',
                'p3dv5'       => 'direct_link',
            ];
            $xpOnly = ['xp12' => 'direct_link', 'xp11' => 'direct_link'];
            $p3dOnly = ['p3dv6' => 'direct_link', 'p3dv5' => 'direct_link'];

            return [
                [
                    'title'        => 'Browse ' . $icao . ' Freeware Scenery on Flightsim.to',
                    'developer'    => 'Flightsim.to Community',
                    'tier'         => 'freeware',
                    'price'        => null,
                    'store_name'   => 'Flightsim.to',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://flightsim.to/search?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $msfsOnly,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on iniBuilds Store',
                    'developer'    => 'iniBuilds Store',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'iniBuilds Store',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://inibuilds.com/search?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $msfsAndXp,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on Contrail',
                    'developer'    => 'Contrail',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'Contrail',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://contrail.shop/search?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $msfsOnly,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on OrbxDirect',
                    'developer'    => 'OrbxDirect',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'OrbxDirect',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://orbxdirect.com/search?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $allPcSims,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on simMarket',
                    'developer'    => 'simMarket',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'simMarket',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://secure.simmarket.com/advanced_search_result.php?keywords=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $allPcSims,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on Aerosoft',
                    'developer'    => 'Aerosoft',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'Aerosoft',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://www.aerosoft.com/en/search?sSearch=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $allPcSims,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on Just Flight',
                    'developer'    => 'Just Flight',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'Just Flight',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://www.justflight.com/search?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $allPcSims,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on X-Plane.org Store',
                    'developer'    => 'X-Plane.org Store',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'X-Plane.org Store',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://store.x-plane.org/search.asp?keyword=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $xpOnly,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on Flight1',
                    'developer'    => 'Flight1',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'Flight1',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://www.flight1.com/products.asp?search=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $p3dOnly,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Scenery on SimShack',
                    'developer'    => 'SimShack',
                    'tier'         => 'payware',
                    'price'        => null,
                    'store_name'   => 'SimShack',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://www.simshack.net/advanced_search_result.php?keywords=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $p3dOnly,
                ],
                [
                    'title'        => 'Search ' . $icao . ' Freeware on Fly Away Simulation',
                    'developer'    => 'Fly Away Simulation',
                    'tier'         => 'freeware',
                    'price'        => null,
                    'store_name'   => 'Fly Away Simulation',
                    'is_official'  => false,
                    'url'          => self::appendUtmTag('https://flyawaysimulation.com/downloads/search/?q=' . $q),
                    'rating'       => null,
                    'rating_count' => 0,
                    'sims'         => $p3dOnly,
                ],
            ];
        }


        private static function isHostCoolingDown(string $host): bool
        {
            return (bool) Cache::get('ab_sc_cd_' . md5(strtolower($host)), false);
        }

        private static function markHostCooldown(string $host, int $status): void
        {
            if (in_array($status, [403, 429, 503], true)) {
                Cache::put('ab_sc_cd_' . md5(strtolower($host)), true, $status === 429 ? 900 : 300);
            }
        }

        public static function appendUtmTag(string $url): string
        {
            if ($url === '' || !str_starts_with(strtolower($url), 'http') || str_contains(strtolower($url), 'flightsim.to') || str_contains(strtolower($url), 'utm_source=')) {
                return $url;
            }
            $sep = str_contains($url, '?') ? '&' : '?';
            return $url . $sep . 'utm_source=afterburner&utm_medium=referral';
        }

        private static function probeParallelPublicCatalogs(string $icao): array
        {
            $icao = strtoupper(trim($icao));
            if ($icao === '') {
                return [];
            }
            $targets = [
                'inibuilds' => ['base' => 'https://inibuilds.com', 'store' => 'iniBuilds Store', 'official' => true],
                'contrail'  => ['base' => 'https://contrail.shop', 'store' => 'Contrail Shop', 'official' => false],
                'samscene'  => ['base' => 'https://samscene.com', 'store' => 'SamScene3D', 'official' => true],
            ];
            $active = [];
            foreach ($targets as $k => $t) {
                $host = (string) parse_url($t['base'], PHP_URL_HOST);
                if ($host !== '' && !self::isHostCoolingDown($host)) {
                    $active[$k] = $t;
                }
            }
            if (empty($active)) {
                return [];
            }

            $found = [];
            try {
                $responses = Http::pool(static function ($pool) use ($active, $icao) {
                    $reqs = [];
                    foreach ($active as $k => $t) {
                        $u = rtrim($t['base'], '/') . '/search/suggest.json?q=' . rawurlencode($icao) . '&resources[type]=product&resources[limit]=8';
                        $reqs[] = $pool->as($k)->timeout(3)->connectTimeout(2)->withHeaders([
                            'Accept'     => 'application/json',
                            'User-Agent' => 'Mozilla/5.0 (compatible; AfterburnerSceneryVerifier/5.0)',
                        ])->get($u);
                    }
                    return $reqs;
                });

                foreach ($active as $k => $t) {
                    $resp = $responses[$k] ?? null;
                    if (!$resp || $resp instanceof \Throwable) {
                        continue;
                    }
                    $status = method_exists($resp, 'status') ? (int) $resp->status() : 0;
                    if ($status >= 400) {
                        self::markHostCooldown((string) parse_url($t['base'], PHP_URL_HOST), $status);
                        continue;
                    }
                    if (!method_exists($resp, 'successful') || !$resp->successful()) {
                        continue;
                    }
                    $json = $resp->json();
                    $products = $json['resources']['results']['products'] ?? [];
                    if (!is_array($products)) {
                        continue;
                    }
                    foreach ($products as $p) {
                        $title = trim((string) ($p['title'] ?? ''));
                        $handle = trim((string) ($p['handle'] ?? ''));
                        $relUrl = trim((string) ($p['url'] ?? ''));
                        $vendor = trim((string) ($p['vendor'] ?? ''));
                        $priceRaw = trim((string) ($p['price'] ?? ''));
                        $compareRaw = trim((string) ($p['compare_at_price_max'] ?? $p['compare_at_price'] ?? ''));
                        $tags = is_array($p['tags'] ?? null) ? implode(' ', $p['tags']) : (string) ($p['tags'] ?? '');

                        if ($title === '' || $relUrl === '' || !self::matchesIcaoStrict($title . ' ' . $handle, $icao)) {
                            continue;
                        }
                        if (preg_match('/\b(livery|liveries|paint|gsx\s*profile|sound\s*pack|checklist|manual)\b/i', $title)) {
                            continue;
                        }
                        $priceNum = is_numeric($priceRaw) ? (float) $priceRaw : null;
                        $compNum = is_numeric($compareRaw) ? (float) $compareRaw : null;
                        $onSale = ($priceNum !== null && $compNum !== null && $compNum > $priceNum && $priceNum > 0);
                        $salePct = $onSale ? (int) round((1 - ($priceNum / $compNum)) * 100) : 0;

                        $fullUrl = str_starts_with($relUrl, 'http') ? $relUrl : (rtrim($t['base'], '/') . '/' . ltrim(explode('?', $relUrl)[0], '/'));
                        $sims = self::detectSimTargetsFromText($title . ' ' . $tags . ' ' . $handle, 'msfs2020_pc');
                        $found[] = [
                            'title'         => $title,
                            'developer'     => $vendor !== '' ? $vendor : $t['store'],
                            'tier'          => ($priceNum !== null && $priceNum <= 0.0) ? 'freeware' : 'payware',
                            'price'         => ($priceNum !== null && $priceNum > 0.0) ? number_format($priceNum, 2, '.', '') : null,
                            'regular_price' => $onSale ? number_format($compNum, 2, '.', '') : null,
                            'on_sale'       => $onSale,
                            'sale_percent'  => $salePct,
                            'store_name'    => $t['store'],
                            'is_official'   => !empty($t['official']),
                            'url'           => self::appendUtmTag($fullUrl),
                            'rating'        => null,
                            'rating_count'  => 0,
                            'sims'          => $sims,
                        ];
                    }
                }
            } catch (\Throwable $e) {}
            return $found;
        }

        private static bool $ownedTableChecked = false;

        private static function ensureOwnedTable(): void
        {
            if (self::$ownedTableChecked) {
                return;
            }
            self::$ownedTableChecked = true;
            try {
                if (!Schema::hasTable('afterburner_pilot_owned_scenery')) {
                    Schema::create('afterburner_pilot_owned_scenery', function (\Illuminate\Database\Schema\Blueprint $table) {
                        $table->bigIncrements('id');
                        $table->unsignedBigInteger('user_id')->index();
                        $table->string('icao', 8)->index();
                        $table->timestamps();
                        $table->unique(['user_id', 'icao'], 'ab_pilot_owned_sc_unique');
                    });
                }
            } catch (\Throwable $e) {}
        }

        public static function getPilotOwnedAirports(int $userId): array
        {
            if ($userId <= 0) {
                return [];
            }
            self::ensureOwnedTable();
            try {
                return DB::table('afterburner_pilot_owned_scenery')
                    ->where('user_id', $userId)
                    ->orderBy('icao')
                    ->pluck('icao')
                    ->map(fn ($v) => strtoupper((string) $v))
                    ->all();
            } catch (\Throwable $e) {
                return [];
            }
        }

        public static function togglePilotOwnedAirport(int $userId, string $icao): array
        {
            self::ensureOwnedTable();
            $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($icao)) ?? '');
            if ($userId <= 0 || strlen($code) < 3 || strlen($code) > 6) {
                return ['success' => false, 'message' => 'Invalid airport ICAO.'];
            }
            $existing = DB::table('afterburner_pilot_owned_scenery')
                ->where('user_id', $userId)
                ->where('icao', $code)
                ->first();
            if ($existing) {
                DB::table('afterburner_pilot_owned_scenery')->where('id', $existing->id)->delete();
                $owned = false;
            } else {
                DB::table('afterburner_pilot_owned_scenery')->insert([
                    'user_id'    => $userId,
                    'icao'       => $code,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
                $owned = true;
            }
            return [
                'success' => true,
                'icao'    => $code,
                'owned'   => $owned,
                'all'     => self::getPilotOwnedAirports($userId),
                'message' => $owned ? "Marked {$code} as Owned Scenery." : "Removed {$code} from Owned Scenery.",
            ];
        }

        public static function recordOutboundClick(string $store, string $icao = '', string $sim = ''): void
        {
            $st = substr(trim($store), 0, 60);
            if ($st === '') {
                return;
            }
            $code = strtoupper(substr(trim($icao), 0, 8));
            $simClean = substr(trim($sim), 0, 24);
            try {
                if (class_exists(\Modules\AfterburnerServer\Support\ServerTelemetryService::class)) {
                    \Modules\AfterburnerServer\Support\ServerTelemetryService::recordEvent(null, url(''), 'scenery_click', [
                        'store' => $st,
                        'icao'  => $code,
                        'sim'   => $simClean,
                    ]);
                    return;
                }
                $endpoint = DrmEntitlements::getBaseApi() . '/scenery/click';
                Http::timeout(2)->connectTimeout(1)->withHeaders([
                    'X-Afterburner-Domain' => url(''),
                    'Accept'               => 'application/json',
                ])->post($endpoint, [
                    'store'  => $st,
                    'icao'   => $code,
                    'sim'    => $simClean,
                    'domain' => url(''),
                ]);
            } catch (\Throwable $e) {}
        }

        public static function submitPilotSceneryReport(int $userId, string $icao, string $reportType, string $storeName = '', string $url = '', string $note = ''): array
        {
            $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($icao)) ?? '');
            if (strlen($code) < 3 || strlen($code) > 6) {
                return ['success' => false, 'message' => 'Valid airport ICAO required.'];
            }
            $type = in_array($reportType, ['dead_link', 'missing_scenery'], true) ? $reportType : 'missing_scenery';
            self::reportOverrideToServer([
                'icao'        => $code,
                'report_type' => $type,
                'store_name'  => substr(trim($storeName), 0, 80),
                'url'         => substr(trim($url), 0, 255),
                'note'        => substr(trim($note), 0, 255),
                'reported_by' => $userId > 0 ? ('pilot#' . $userId) : 'pilot',
            ]);
            return [
                'success' => true,
                'message' => $type === 'dead_link'
                    ? "Dead link report for {$code} submitted to Afterburner Scenery Index."
                    : "Missing scenery submission for {$code} sent to Afterburner Scenery Index.",
            ];
        }

        private static function scrapeAndEvaluateAirport(string $icao): array
        {
            $nowIso = Carbon::now()->toIso8601String();
            $xpGw = self::probeXPlaneGateway($icao);
            $airportName = $xpGw['name'] ?? '';
            if ($airportName === '' || strtoupper($airportName) === strtoupper($icao)) {
                try {
                    if (Schema::hasTable('airports')) {
                        $dbName = DB::table('airports')->where('icao', $icao)->value('name');
                        if (is_string($dbName) && trim($dbName) !== '') {
                            $airportName = trim($dbName);
                        }
                    }
                } catch (\Throwable $e) {}
            }
            if ($airportName === '') {
                $airportName = $icao;
            }

            // Option 1 (Zero Scraping): Official X-Plane Scenery Gateway API + ToS-safe direct outbound storefront search links
            $rawProducts = array_merge(self::probeParallelPublicCatalogs($icao), self::buildDirectOutboundStoreLinks($icao));

            // Group duplicate products across official & 3rd-party storefronts by normalized title/developer stem
            $grouped = [];
            foreach ($rawProducts as $item) {
                $normKey = strtolower(preg_replace('/[^a-z0-9]/', '', $item['developer'] . '_' . $icao . '_' . $item['tier']) ?? '');
                // Keep distinct products if titles differ significantly (e.g. MSFS 2024 Enhanced vs MSFS 2020)
                $simSig = implode(',', array_keys($item['sims']));
                $gKey = $normKey . '|' . $simSig;

                if (!isset($grouped[$gKey])) {
                    $grouped[$gKey] = [
                        'title'             => $item['title'],
                        'developer'         => $item['developer'],
                        'tier'              => $item['tier'],
                        'price'             => $item['price'],
                        'regular_price'     => $item['regular_price'] ?? null,
                        'on_sale'           => !empty($item['on_sale']),
                        'sale_percent'      => (int) ($item['sale_percent'] ?? 0),
                        'official_store'    => $item['is_official'] ? $item['store_name'] : null,
                        'official_url'      => $item['is_official'] ? $item['url'] : null,
                        'primary_store'     => $item['store_name'],
                        'primary_url'       => $item['url'],
                        'third_party_links' => $item['is_official'] ? [] : [['store' => $item['store_name'], 'url' => $item['url']]],
                        'rating'            => $item['rating'],
                        'rating_count'      => (int) $item['rating_count'],
                        'sims'              => $item['sims'],
                    ];
                } else {
                    if ($item['is_official'] && empty($grouped[$gKey]['official_url'])) {
                        $grouped[$gKey]['official_store'] = $item['store_name'];
                        $grouped[$gKey]['official_url']   = $item['url'];
                        $grouped[$gKey]['primary_store']  = $item['store_name'];
                        $grouped[$gKey]['primary_url']    = $item['url'];
                        $grouped[$gKey]['title']          = $item['title'];
                    } else {
                        $existsStore = false;
                        foreach ($grouped[$gKey]['third_party_links'] as $tpl) {
                            if ($tpl['store'] === $item['store_name']) {
                                $existsStore = true;
                                break;
                            }
                        }
                        if (!$existsStore && $grouped[$gKey]['official_store'] !== $item['store_name']) {
                            $grouped[$gKey]['third_party_links'][] = ['store' => $item['store_name'], 'url' => $item['url']];
                        }
                    }
                    if ($item['rating'] !== null && ($grouped[$gKey]['rating'] === null || $item['rating_count'] > $grouped[$gKey]['rating_count'])) {
                        $grouped[$gKey]['rating'] = $item['rating'];
                        $grouped[$gKey]['rating_count'] = (int) $item['rating_count'];
                    }
                    if (empty($grouped[$gKey]['price']) && !empty($item['price'])) {
                        $grouped[$gKey]['price'] = $item['price'];
                    }
                }
            }

            $cityName = self::resolveCityNameForIcao($icao, $airportName);
            $liveExtras = $cityName !== '' ? self::scrapeExtraSceneryForCity($cityName) : [];
            $gsxAll = self::probeGsxProfilesForIcao($icao);
            $hc = self::MSFS_HANDCRAFTED[$icao] ?? null;
            $xp3d = !empty($xpGw['has_3d']);
            $xpGwUrl = 'https://gateway.x-plane.com/airports/' . rawurlencode($icao) . '/show';

            $simCatalog = [];
            $totalVerified = 0;

            foreach (self::SUPPORTED_SIMS as $simKey => $simLabel) {
                // 1. Default Sim / Handcrafted Edition Status
                $defaultSimInfo = match ($simKey) {
                    'msfs2024_pc', 'msfs2024_console' => $hc
                        ? ['included' => true, 'handcrafted' => true, 'edition' => 'MSFS 2024 ' . $hc['msfs2024'], 'note' => $hc['note']]
                        : ['included' => true, 'handcrafted' => false, 'edition' => 'MSFS 2024 Standard (Procedural Auto-Gen)', 'note' => 'Included as a standard procedural airport in all MSFS 2024 editions.'],
                    'msfs2020_pc', 'msfs2020_console' => $hc
                        ? ['included' => true, 'handcrafted' => true, 'edition' => 'MSFS 2020 ' . $hc['msfs2020'], 'note' => $hc['note']]
                        : ['included' => true, 'handcrafted' => false, 'edition' => 'MSFS 2020 Standard (Procedural Auto-Gen)', 'note' => 'Included as a standard procedural airport in all MSFS 2020 editions.'],
                    'xp12' => $xp3d
                        ? ['included' => true, 'handcrafted' => true, 'edition' => 'X-Plane 12 Global Airports (3D Scenery Gateway Approved #' . ($xpGw['recommended_scenery_id'] ?? '') . ')', 'note' => 'Verified 3D Gateway scenery included in X-Plane 12.', 'url' => $xpGwUrl]
                        : ['included' => true, 'handcrafted' => false, 'edition' => 'X-Plane 12 Default Global Airports', 'note' => 'Standard default airport in X-Plane 12.'],
                    'xp11' => $xp3d
                        ? ['included' => true, 'handcrafted' => true, 'edition' => 'X-Plane 11 Global Airports (3D Gateway)', 'note' => '3D Scenery Gateway airport available.', 'url' => $xpGwUrl]
                        : ['included' => true, 'handcrafted' => false, 'edition' => 'X-Plane 11 Default Global Airports', 'note' => 'Standard default airport in X-Plane 11.'],
                    'p3dv6' => ['included' => true, 'handcrafted' => false, 'edition' => 'Prepar3D v6 Default Airport', 'note' => 'Standard default airport in Prepar3D v6.'],
                    'p3dv5' => ['included' => true, 'handcrafted' => false, 'edition' => 'Prepar3D v5 Default Airport', 'note' => 'Standard default airport in Prepar3D v5.'],
                    default => ['included' => true, 'handcrafted' => false, 'edition' => $simLabel . ' Default', 'note' => 'Default simulator airport.'],
                };

                // 2. Filter verified scraped products for this simulator
                $options = [];
                foreach ($grouped as $g) {
                    // Console cannot use PC-only freeware/community zips
                    if ($simKey === 'msfs2024_console' || $simKey === 'msfs2020_console') {
                        continue;
                    }
                    if (!isset($g['sims'][$simKey])) {
                        continue;
                    }
                    $compatType = is_string($g['sims'][$simKey]) ? $g['sims'][$simKey] : 'direct_link';
                    $compatLabel = match ($compatType) {
                        'direct_link' => 'Direct Store Search',
                        'native'      => $simLabel . ' Native',
                        default       => match ($simKey) {
                            'msfs2024_pc' => 'MSFS 2020 → MSFS 2024 Compatible',
                            'xp12'        => 'X-Plane 11 → X-Plane 12 Compatible',
                            'p3dv6'       => 'Prepar3D v5 → v6 Compatible',
                            default       => 'Compatible',
                        },
                    };

                    $installHint = ($compatType === 'direct_link')
                        ? 'Opens ' . ($g['official_store'] ?: $g['primary_store']) . ' search for ' . $icao . ' directly in your browser (zero server scraping; ToS-compliant).'
                        : match ($simKey) {
                            'msfs2024_pc' => $compatType === 'native'
                                ? 'Install via vendor manager (iniManager / Contrail / Orbx Central) or extract to MSFS 2024 Community folder.'
                                : 'MSFS 2020 pack: install into Community2024 and disable any duplicate handcrafted airport in My Library.',
                            'msfs2020_pc' => 'Install via vendor manager (iniManager / Contrail / Orbx Central) or extract to MSFS 2020 Community folder.',
                            'xp12', 'xp11' => 'Extract into Custom Scenery and order above Global Airports in scenery_packs.ini.',
                            'p3dv6', 'p3dv5' => 'Install via add-on.xml vendor installer and rebuild scenery library.',
                            default => 'Follow vendor installation instructions.',
                        };

                    $options[] = [
                        'tier'              => $g['tier'],
                        'title'             => $g['title'],
                        'developer'         => $g['developer'],
                        'price'             => $g['price'],
                        'compat_type'       => $compatType,
                        'compat_label'      => $compatLabel,
                        'store_name'        => $g['official_store'] ?: $g['primary_store'],
                        'url'               => $g['official_url'] ?: $g['primary_url'],
                        'is_official_link'  => !empty($g['official_url']),
                        'third_party_links' => $g['third_party_links'],
                        'instructions'      => $installHint,
                        'review'            => [
                            'rating' => $g['rating'],
                            'count'  => $g['rating_count'],
                            'source' => $g['official_store'] ?: $g['primary_store'],
                            'url'    => $g['official_url'] ?: $g['primary_url'],
                        ],
                    ];
                }

                // Sort: Native first, then highest rating, then Payware/Freeware
                usort($options, function ($a, $b) {
                    $na = ($a['compat_type'] === 'native') ? 0 : 1;
                    $nb = ($b['compat_type'] === 'native') ? 0 : 1;
                    if ($na !== $nb) {
                        return $na <=> $nb;
                    }
                    $ra = (float) ($a['review']['rating'] ?? -1);
                    $rb = (float) ($b['review']['rating'] ?? -1);
                    return $rb <=> $ra;
                });

                $totalVerified += count($options);
                $extraScenery = self::matchExtraScenery($icao, $simKey, $liveExtras);
                $simCatalog[$simKey] = [
                    'label'         => $simLabel,
                    'default_sim'   => $defaultSimInfo,
                    'not_available' => empty($options),
                    'not_available_note' => ($simKey === 'msfs2024_console' || $simKey === 'msfs2020_console')
                        ? "Console add-ons are only sold inside the " . ($simKey === 'msfs2024_console' ? 'MSFS 2024' : 'MSFS 2020') . " In-Sim Marketplace (search '{$icao}' in-sim). PC-exclusive scenery is hidden for Xbox/Console."
                        : "Not Available — No verified third-party payware or freeware add-on found for {$icao} ({$simLabel}) across checked storefronts.",
                    'options'       => $options,
                    'extra_scenery' => $extraScenery,
                    'gsx_profiles'  => in_array($simKey, self::GSX_COMPATIBLE_SIMS, true)
                        ? array_values(array_filter($gsxAll, fn ($g) => in_array($simKey, $g['sims'] ?? [], true)))
                        : [],
                ];
            }

            return [
                'schema_v'             => self::CACHE_SCHEMA_VERSION,
                'icao'                 => $icao,
                'airport_name'         => $airportName,
                'reviews_refreshed_at' => $nowIso,
                'verified_count'       => $totalVerified,
                'stores_checked'       => ['iniBuilds', 'Contrail', 'SamScene3D', 'OrbxDirect', 'simMarket', 'Flightsim.to', 'X-Plane.org', 'X-Plane Gateway', 'simHeaven'],
                'simulators'           => $simCatalog,
            ];
        }

        public static function isStandalone(): bool
        {
            return class_exists(VaultLoader::class, false);
        }

        public static function getPilotPrefs(int $userId): array
        {
            SchemaHelper::ensureRouteRequestsColumns();
            $default = [
                'simulators'       => [],
                'scenery_pref'     => 'both',
                'needs_onboarding' => true,
                'prompted_version' => null,
            ];
            if ($userId <= 0 || !Schema::hasTable('afterburner_pilot_prefs')) {
                return $default;
            }
            try {
                $row = DB::table('afterburner_pilot_prefs')->where('user_id', $userId)->first();
                if (!$row) {
                    return $default;
                }
                $sims = json_decode((string) ($row->simulators_json ?? '[]'), true);
                if (!is_array($sims)) {
                    $sims = [];
                }
                $sims = array_values(array_intersect($sims, array_keys(self::SIMULATORS)));
                $pref = isset(self::SCENERY_PREFS[(string) ($row->scenery_pref ?? '')])
                    ? (string) $row->scenery_pref
                    : 'both';
                return [
                    'simulators'       => $sims,
                    'scenery_pref'     => $pref,
                    'needs_onboarding' => empty($sims),
                    'prompted_version' => $row->prompted_version,
                ];
            } catch (\Throwable $e) {
                return $default;
            }
        }

        public static function savePilotPrefs(int $userId, array $simulators, string $sceneryPref = 'both'): array
        {
            SchemaHelper::ensureRouteRequestsColumns();
            $cleanSims = array_values(array_intersect(
                array_map(fn ($s) => strtolower(trim((string) $s)), $simulators),
                array_keys(self::SIMULATORS)
            ));
            $pref = isset(self::SCENERY_PREFS[$sceneryPref]) ? $sceneryPref : 'both';
            if ($userId > 0 && Schema::hasTable('afterburner_pilot_prefs')) {
                $now = Carbon::now();
                DB::table('afterburner_pilot_prefs')->updateOrInsert(
                    ['user_id' => $userId],
                    [
                        'simulators_json'  => json_encode($cleanSims),
                        'scenery_pref'     => $pref,
                        'prompted_version' => UpdateManager::getCurrentVersion(),
                        'updated_at'       => $now,
                        'created_at'       => $now,
                    ]
                );
            }
            return self::getPilotPrefs($userId);
        }


        /**
         * Shared-hosting CPU protection: sliding-window rate limiter & global scrape lock.
         * Limits: max 9 req/s total, max 6 non-cached req/s, max 30 req / 30s, max 45 req / 60s.
         */
        public static function checkAndRecordRateLimit(bool $isCached, ?int $userId = null, bool $isForceRefresh = false): array
        {
            $now = time();
            try {
                // 1. Per-pilot Force Refresh cooldown (1 per 60 seconds)
                if ($isForceRefresh && $userId !== null && $userId > 0) {
                    $cdKey = 'ab_scenery_force_cd_' . $userId;
                    $lastForce = (int) \Illuminate\Support\Facades\Cache::get($cdKey, 0);
                    if ($lastForce > 0 && ($now - $lastForce) < 60) {
                        $wait = 60 - ($now - $lastForce);
                        return [
                            'allowed'        => false,
                            'status'         => 429,
                            'queued'         => false,
                            'retry_after_ms' => $wait * 1000,
                            'message'        => "Force Refresh is limited to once every 60 seconds per pilot. Please wait {$wait}s.",
                        ];
                    }
                }

                // 2. Sliding-window counters
                $secKey   = 'ab_scenery_rl_1s_' . $now;
                $ncSecKey = 'ab_scenery_rl_nc1s_' . $now;
                $w30Key   = 'ab_scenery_rl_30s_' . intdiv($now, 30);
                $w60Key   = 'ab_scenery_rl_60s_' . intdiv($now, 60);

                $c1s   = (int) \Illuminate\Support\Facades\Cache::get($secKey, 0);
                $cNc1s = (int) \Illuminate\Support\Facades\Cache::get($ncSecKey, 0);
                $c30s  = (int) \Illuminate\Support\Facades\Cache::get($w30Key, 0);
                $c60s  = (int) \Illuminate\Support\Facades\Cache::get($w60Key, 0);

                if ($c1s >= 9) {
                    return ['allowed' => false, 'status' => 429, 'queued' => true, 'retry_after_ms' => 1100, 'message' => 'Queue busy (max 9 req/sec). Waiting...'];
                }
                if (!$isCached && $cNc1s >= 6) {
                    return ['allowed' => false, 'status' => 429, 'queued' => true, 'retry_after_ms' => 1100, 'message' => 'Live scrape queue busy (max 6 non-cached req/sec). Waiting...'];
                }
                if ($c30s >= 30) {
                    return ['allowed' => false, 'status' => 429, 'queued' => true, 'retry_after_ms' => 2500, 'message' => 'Rate limit reached (max 30 req / 30s). Pausing queue...'];
                }
                if ($c60s >= 45) {
                    return ['allowed' => false, 'status' => 429, 'queued' => true, 'retry_after_ms' => 4000, 'message' => 'Rate limit reached (max 45 req / min). Pausing queue...'];
                }

                \Illuminate\Support\Facades\Cache::put($secKey, $c1s + 1, 3);
                if (!$isCached) {
                    \Illuminate\Support\Facades\Cache::put($ncSecKey, $cNc1s + 1, 3);
                }
                \Illuminate\Support\Facades\Cache::put($w30Key, $c30s + 1, 35);
                \Illuminate\Support\Facades\Cache::put($w60Key, $c60s + 1, 65);

                if ($isForceRefresh && $userId !== null && $userId > 0) {
                    \Illuminate\Support\Facades\Cache::put('ab_scenery_force_cd_' . $userId, $now, 65);
                }
            } catch (\Throwable $e) {}

            return ['allowed' => true, 'status' => 200, 'queued' => false, 'retry_after_ms' => 0, 'message' => 'OK'];
        }

        /**
         * Executes a single lightweight step ('airports', 'extra', or 'gsx') for one ICAO,
         * protected by a global scrape lock (1 active live scrape at a time) and rate limits.
         */
        public static function lookupStepForAirport(string $icao, string $step, array $simulators, string $sceneryPref = 'both', bool $forceRefresh = false, bool $checkGsx = false, ?int $userId = null): array
        {
            $icao = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim($icao)) ?? '');
            $step = in_array($step, ['airports', 'extra', 'gsx'], true) ? $step : 'airports';
            if ($icao === '' || strlen($icao) < 3) {
                return ['success' => false, 'status' => 422, 'message' => 'Invalid ICAO code.'];
            }

            $now = Carbon::now();
            $isCached = false;
            if (!$forceRefresh && Schema::hasTable('afterburner_scenery_cache')) {
                $r = DB::table('afterburner_scenery_cache')->where('icao', $icao)->first();
                if ($r && !empty($r->payload_json) && !empty($r->cached_at) && Carbon::parse($r->cached_at)->addDays(30)->gt($now)) {
                    $dec = json_decode((string) $r->payload_json, true);
                    if (is_array($dec) && ((int) ($dec['schema_v'] ?? 0) >= self::CACHE_SCHEMA_VERSION)) {
                        $isCached = true;
                    }
                }
            }

            // Enforce per-pilot force-refresh cooldown only on step 1 ('airports')
            $rl = self::checkAndRecordRateLimit($isCached, $userId, $forceRefresh && $step === 'airports');
            if (!$rl['allowed']) {
                return [
                    'success'        => false,
                    'status'         => 429,
                    'queued'         => $rl['queued'],
                    'retry_after_ms' => $rl['retry_after_ms'],
                    'message'        => $rl['message'],
                ];
            }

            // If cached, return immediately at cached speed (up to 6 steps/sec)
            if ($isCached) {
                $airportData = null;
                if ($step === 'gsx' || ($step === 'extra' && !$checkGsx)) {
                    $res = self::lookupForAirports([$icao], $simulators, $sceneryPref, $step === 'airports', false, $checkGsx);
                    $airportData = $res[$icao] ?? null;
                }
                return [
                    'success'      => true,
                    'status'       => 200,
                    'icao'         => $icao,
                    'step'         => $step,
                    'cached'       => true,
                    'airport_data' => $airportData,
                ];
            }

            // Non-cached live scrape: acquire global scrape lock (1 active live scrape at a time)
            $lock = \Illuminate\Support\Facades\Cache::lock('ab_scenery_global_scrape_lock', 12);
            if (!$lock->get()) {
                return [
                    'success'        => false,
                    'status'         => 429,
                    'queued'         => true,
                    'retry_after_ms' => 450,
                    'message'        => 'Another live scenery scan is in progress. Queued...',
                ];
            }

            try {
                // Perform the live scrape on step 1 ('airports'), then serve steps 2 & 3 from the freshly cached record
                $res = self::lookupForAirports([$icao], $simulators, $sceneryPref, $step === 'airports', $forceRefresh && $step === 'airports', $checkGsx);
                $airportData = ($step === 'gsx' || ($step === 'extra' && !$checkGsx)) ? ($res[$icao] ?? null) : null;
                return [
                    'success'      => true,
                    'status'       => 200,
                    'icao'         => $icao,
                    'step'         => $step,
                    'cached'       => false,
                    'airport_data' => $airportData,
                ];
            } finally {
                try { $lock->release(); } catch (\Throwable $e) {}
            }
        }

        public static function lookupForAirports(array $icaos, array $simulators, string $sceneryPref = 'both', bool $recordDemand = true, bool $forceRefresh = false, bool $checkGsx = false): array
        {
            SchemaHelper::ensureRouteRequestsColumns();
            $cleanIcaos = [];
            foreach ($icaos as $raw) {
                $code = strtoupper(preg_replace('/[^A-Z0-9]/', '', trim((string) $raw)) ?? '');
                if ($code !== '' && strlen($code) >= 3 && strlen($code) <= 6) {
                    $cleanIcaos[$code] = true;
                }
            }
            $cleanIcaos = array_slice(array_keys($cleanIcaos), 0, 12);
            if (empty($cleanIcaos)) {
                return [];
            }

            $cleanSims = array_values(array_intersect(
                array_map(fn ($s) => strtolower(trim((string) $s)), $simulators),
                array_keys(self::SIMULATORS)
            ));
            if (empty($cleanSims)) {
                $cleanSims = ['msfs2024_pc'];
            }

            $cached = [];
            $staleOrMissing = [];
            $now = Carbon::now();

            if (!$forceRefresh && Schema::hasTable('afterburner_scenery_cache')) {
                $rows = DB::table('afterburner_scenery_cache')->whereIn('icao', $cleanIcaos)->get()->keyBy('icao');
                foreach ($cleanIcaos as $icao) {
                    $r = $rows[$icao] ?? null;
                    if ($r && !empty($r->payload_json) && !empty($r->cached_at) && Carbon::parse($r->cached_at)->addDays(14)->gt($now)) {
                        $dec = json_decode((string) $r->payload_json, true);
                        // Automatically invalidate legacy v1 cache records (such as old flightsim.to/discover/ links)
                        if (is_array($dec) && ((int) ($dec['schema_v'] ?? 0) >= self::CACHE_SCHEMA_VERSION)) {
                            $cached[$icao] = $dec;
                            continue;
                        }
                    }
                    $staleOrMissing[] = $icao;
                }
            } else {
                $staleOrMissing = $cleanIcaos;
            }

            if (!empty($staleOrMissing)) {
                $fetched = !self::isStandalone()
                    ? self::fetchFromAfterburnerServer($staleOrMissing, array_keys(self::SIMULATORS), $recordDemand, $forceRefresh)
                    : [];

                foreach ($staleOrMissing as $icao) {
                    $entry = (isset($fetched[$icao]) && ((int) ($fetched[$icao]['schema_v'] ?? 0) >= self::CACHE_SCHEMA_VERSION))
                        ? $fetched[$icao]
                        : self::scrapeAndEvaluateAirport($icao);
                    $cached[$icao] = $entry;
                    if (Schema::hasTable('afterburner_scenery_cache')) {
                        try {
                            DB::table('afterburner_scenery_cache')->updateOrInsert(
                                ['icao' => $icao],
                                [
                                    'airport_name' => substr((string) ($entry['airport_name'] ?? $icao), 0, 160),
                                    'payload_json' => json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                                    'cached_at'    => $now,
                                    'updated_at'   => $now,
                                    'created_at'   => $now,
                                ]
                            );
                        } catch (\Throwable $e) {}
                    }
                }
            }

            $overrides = self::getOverridesForAirports($cleanIcaos);
            $result = [];
            foreach ($cleanIcaos as $icao) {
                $entry = $cached[$icao] ?? self::scrapeAndEvaluateAirport($icao);
                $simOut = [];
                foreach ($cleanSims as $simKey) {
                    $baseSim = $entry['simulators'][$simKey] ?? ['label' => self::SIMULATORS[$simKey], 'options' => [], 'not_available' => true];
                    $opts = is_array($baseSim['options'] ?? null) ? $baseSim['options'] : [];

                    if ($sceneryPref === 'freeware_only') {
                        $opts = array_values(array_filter($opts, fn ($o) => ($o['tier'] ?? '') === 'freeware'));
                    } elseif ($sceneryPref === 'payware_preferred') {
                        usort($opts, fn ($a, $b) => (($a['tier'] ?? '') === 'payware' ? 0 : 1) <=> (($b['tier'] ?? '') === 'payware' ? 0 : 1));
                    }

                    $vaPins = [];
                    foreach (($overrides[$icao] ?? []) as $ov) {
                        if ($ov['simulator'] === $simKey || $ov['simulator'] === 'all') {
                            $vaPins[] = [
                                'tier'              => $ov['tier'] ?: 'va_recommended',
                                'va_pin'            => true,
                                'title'             => '★ VA Recommended: ' . $ov['title'],
                                'developer'         => 'VA Staff Pin',
                                'compat_type'       => $ov['compat_type'] ?: 'native',
                                'compat_label'      => $ov['compat_label'] ?: ('VA Verified for ' . self::SIMULATORS[$simKey]),
                                'store_name'        => 'VA Recommended',
                                'url'               => $ov['url'],
                                'is_official_link'  => true,
                                'third_party_links' => [],
                                'instructions'      => $ov['instructions'] ?: 'Recommended by your Virtual Airline staff.',
                                'review'            => ['rating' => null, 'count' => 0, 'source' => 'VA Staff', 'url' => $ov['url']],
                            ];
                        }
                    }

                    $extras = is_array($baseSim['extra_scenery'] ?? null) ? $baseSim['extra_scenery'] : [];
                    if ($sceneryPref === 'freeware_only') {
                        $extras = array_values(array_filter($extras, fn ($e) => ($e['tier'] ?? '') === 'freeware'));
                    } elseif ($sceneryPref === 'payware_preferred') {
                        usort($extras, fn ($a, $b) => (($a['tier'] ?? '') === 'payware' ? 0 : 1) <=> (($b['tier'] ?? '') === 'payware' ? 0 : 1));
                    }

                    $mergedOpts = array_merge($vaPins, $opts);
                    $simOut[$simKey] = [
                        'label'              => self::SIMULATORS[$simKey],
                        'default_sim'        => $baseSim['default_sim'] ?? null,
                        'not_available'      => empty($mergedOpts),
                        'not_available_note' => $baseSim['not_available_note'] ?? "Not Available — No verified add-on scenery found for {$icao} (" . self::SIMULATORS[$simKey] . ').',
                        'options'            => $mergedOpts,
                        'extra_scenery'      => $extras,
                        'gsx_profiles'       => ($checkGsx && in_array($simKey, self::GSX_COMPATIBLE_SIMS, true))
                            ? array_values(array_filter(
                                is_array($baseSim['gsx_profiles'] ?? null) ? $baseSim['gsx_profiles'] : [],
                                fn ($g) => $sceneryPref !== 'freeware_only' || ($g['tier'] ?? '') === 'freeware'
                            ))
                            : [],
                        'gsx_checked'        => ($checkGsx && in_array($simKey, self::GSX_COMPATIBLE_SIMS, true)),
                    ];
                }

                $result[$icao] = [
                    'schema_v'             => $entry['schema_v'] ?? self::CACHE_SCHEMA_VERSION,
                    'icao'                 => $icao,
                    'airport_name'         => $entry['airport_name'] ?? $icao,
                    'reviews_refreshed_at' => $entry['reviews_refreshed_at'] ?? null,
                    'stores_checked'       => $entry['stores_checked'] ?? [],
                    'simulators'           => $simOut,
                ];
            }

            return $result;
        }

        private static function fetchFromAfterburnerServer(array $icaos, array $simulators, bool $recordDemand, bool $forceRefresh = false): array
        {
            $key = DrmEntitlements::getLicenseKey();
            if ($key === '') {
                return [];
            }
            try {
                $endpoint = DrmEntitlements::getBaseApi() . '/scenery/lookup';
                $resp = Http::withHeaders([
                    'X-Afterburner-License' => $key,
                    'X-Afterburner-Domain'  => url(''),
                    'Accept'                => 'application/json',
                ])->timeout(10)->connectTimeout(3)->post($endpoint, [
                    'icaos'         => $icaos,
                    'simulators'    => $simulators,
                    'record_demand' => $recordDemand,
                    'force_refresh' => $forceRefresh,
                ]);
                if ($resp->successful()) {
                    $json = $resp->json();
                    if (!empty($json['success']) && is_array($json['airports'] ?? null)) {
                        return $json['airports'];
                    }
                }
            } catch (\Throwable $e) {}
            return [];
        }

        public static function getOverridesForAirports(array $icaos): array
        {
            if (empty($icaos) || !Schema::hasTable('afterburner_scenery_overrides')) {
                return [];
            }
            try {
                $rows = DB::table('afterburner_scenery_overrides')->whereIn('icao', $icaos)->orderByDesc('id')->get();
                $map = [];
                foreach ($rows as $r) {
                    $map[$r->icao][] = [
                        'id'           => $r->id,
                        'icao'         => $r->icao,
                        'simulator'    => $r->simulator,
                        'tier'         => $r->tier,
                        'title'        => $r->title,
                        'compat_type'  => $r->compat_type,
                        'compat_label' => $r->compat_label,
                        'url'          => $r->url,
                        'instructions' => $r->instructions,
                    ];
                }
                return $map;
            } catch (\Throwable $e) {
                return [];
            }
        }

        public static function purgeLocalCache(): int
        {
            if (!Schema::hasTable('afterburner_scenery_cache')) {
                return 0;
            }
            return (int) DB::table('afterburner_scenery_cache')->delete();
        }

        public static function refreshRecentAirportsCache(int $limit = 10): int
        {
            if (!Schema::hasTable('afterburner_scenery_cache')) {
                return 0;
            }
            try {
                $staleIcaos = DB::table('afterburner_scenery_cache')
                    ->where('cached_at', '<=', Carbon::now()->subDays(30))
                    ->orderBy('cached_at')
                    ->limit($limit)
                    ->pluck('icao')
                    ->all();
                if (empty($staleIcaos)) {
                    return 0;
                }
                $fetched = !self::isStandalone()
                    ? self::fetchFromAfterburnerServer($staleIcaos, array_keys(self::SIMULATORS), false, false)
                    : [];
                $now = Carbon::now();
                $updated = 0;
                foreach ($staleIcaos as $icao) {
                    $entry = $fetched[$icao] ?? self::scrapeAndEvaluateAirport($icao);
                    DB::table('afterburner_scenery_cache')->where('icao', $icao)->update([
                        'airport_name' => substr((string) ($entry['airport_name'] ?? $icao), 0, 160),
                        'payload_json' => json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        'cached_at'    => $now,
                        'updated_at'   => $now,
                    ]);
                    $updated++;
                }
                return $updated;
            } catch (\Throwable $e) {
                return 0;
            }
        }

        public static function reportOverrideToServer(array $payload): void
        {
            try {
                $key = DrmEntitlements::getLicenseKey();
                $endpoint = DrmEntitlements::getBaseApi() . '/scenery/report-override';
                $headers = ['X-Afterburner-Domain' => url('')];
                if ($key !== '') {
                    $headers['X-Afterburner-License'] = $key;
                }
                Http::timeout(4)->connectTimeout(2)->withHeaders($headers)->post($endpoint, [
                    'icao'        => strtoupper(trim((string) ($payload['icao'] ?? ''))),
                    'simulator'   => (string) ($payload['simulator'] ?? 'all'),
                    'tier'        => (string) ($payload['tier'] ?? 'freeware'),
                    'title'       => (string) ($payload['title'] ?? ''),
                    'url'         => (string) ($payload['url'] ?? ''),
                    'source_type' => (string) ($payload['source_type'] ?? 'admin_override'),
                ]);
            } catch (\Throwable $e) {}
        }
    }
}

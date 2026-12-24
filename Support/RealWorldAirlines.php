<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

if (!class_exists(RealWorldAirlines::class, false)) {
    class RealWorldAirlines
    {
        public const string SYNC_VERSION = '5.0.0-beta.17.5';

        public static function all(): array
        {
            // If AfterburnerServer is co-located on this phpVMS instance, read MasterAirlines directly
            if (class_exists(\Modules\AfterburnerServer\Support\MasterAirlines::class)) {
                return \Modules\AfterburnerServer\Support\MasterAirlines::all();
            }

            if (!class_exists(DrmEntitlements::class, false)) {
                require_once __DIR__ . '/DrmEntitlements.php';
            }
            $endpoint = DrmEntitlements::getBaseApi() . '/airlines';
            $licenseKey = DrmEntitlements::getLicenseKey();

            if ($licenseKey === '') {
                return [
                    'License Activation Required' => [
                        'UNLICENSED — Claim a Free Key or Activate in Admin -> Afterburner Dispatch' => 'UNLICENSED — Claim a Free Key or Activate in Admin -> Afterburner Dispatch',
                    ],
                ];
            }

            $cacheKey = 'routerequest_drm_airlines_' . self::SYNC_VERSION . '_' . md5($licenseKey);
            return Cache::remember($cacheKey, 900, function () use ($endpoint, $licenseKey) {
                try {
                    $response = Http::timeout(6)->withHeaders([
                        'X-Afterburner-License' => $licenseKey,
                        'X-Afterburner-Domain'  => url(''),
                    ])->get($endpoint);

                    if ($response->successful() && is_array($response->json('airlines'))) {
                        return $response->json('airlines');
                    }
                } catch (\Throwable $e) {}

                return [
                    'License Verification Failed' => [
                        'Unable to verify License Key with Master Server' => 'Unable to verify License Key with Master Server',
                    ],
                ];
            });
        }
    }
}

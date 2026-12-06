<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

if (!class_exists(DropSchedule::class, false)) {
    final class DropSchedule
    {
        public const string SCHEDULE_VERSION = '2026.12.04-v4.18.1';

        private const string PUBLIC_KEY_B64 = 'MwG16GpOXANYFMeNeV/IJr9eH3YDPASAo8QdkXaFsu0=';
        private const string AAD = 'AB-DROPSCHEDULE-2026.12.04-v4.18.1';
        private const string CIPHER_KEY_B64 = 'gc5aemVklKkzJk2X5Ffj5dZT3YXTOBBUJCO0Jd6DEJw=';
        private const string CIPHER_NONCE_B64 = 'HTFU3nGKgNUHTQRO';
        private const string ENCRYPTED_BLOB_B64 = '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';
        private const string ED25519_SIG_B64 = 'ta6eAGR8LNf9v2Ys+a9kCysNoY3A4EDPgNcmaEiq1lJBm+ez8vAwqt6RUAy/v3l0uwwlDtKPiGd/h8GJ+h0OBg==';

        public const array FEATURE_FAMILIES = [
            'range_guardrail' => [
                'limited' => ['range_guardrail_basic'],
                'full'    => ['range_guardrail_basic', 'range_guardrail_live_check'],
            ],
            'subfleet_sync' => [
                'limited' => ['subfleet_sync_basic'],
                'full'    => ['subfleet_sync_basic', 'subfleet_sync_multi', 'subfleet_sync_power'],
            ],
            'subfleet_creator' => [
                'limited' => ['subfleet_creator_single'],
                'full'    => ['subfleet_creator_single', 'subfleet_creator_bulk', 'simbrief_airframe_sync'],
            ],
        ];

        private static ?array $decodedSchedule = null;
        private static bool $integrityValid = false;

        private static function loadSchedule(): array
        {
            if (self::$decodedSchedule !== null) {
                return self::$decodedSchedule;
            }

            $failClosed = [
                'admin_queue_filters' => [
                    'label'              => 'Admin Queue Filters, Live Search & Bulk Cleanup',
                    'basic'              => 'always',
                    'executive'          => 'always',
                    'flagship'           => 'always',
                    'permanent_flagship' => false,
                ],
                'portal_telemetry_view' => [
                    'label'              => 'Customer Portal Telemetry & License Health View',
                    'basic'              => 'always',
                    'executive'          => 'always',
                    'flagship'           => 'always',
                    'permanent_flagship' => false,
                ],
                'system_self_test' => [
                    'label'              => '1-Click System Self-Test & Cryptographic Health Diagnostics',
                    'basic'              => 'always',
                    'executive'          => 'always',
                    'flagship'           => 'always',
                    'permanent_flagship' => false,
                ],
            ];

            if (!function_exists('sodium_crypto_sign_verify_detached') || !function_exists('sodium_crypto_aead_chacha20poly1305_ietf_decrypt')) {
                self::$integrityValid = false;
                self::$decodedSchedule = $failClosed;
                return self::$decodedSchedule;
            }

            try {
                $pubKey = base64_decode(self::PUBLIC_KEY_B64, true);
                $sig = base64_decode(self::ED25519_SIG_B64, true);
                $cipherRaw = base64_decode(self::ENCRYPTED_BLOB_B64, true);
                $keyRaw = base64_decode(self::CIPHER_KEY_B64, true);
                $nonceRaw = base64_decode(self::CIPHER_NONCE_B64, true);

                if (
                    $pubKey === false || $sig === false || $cipherRaw === false ||
                    $keyRaw === false || $nonceRaw === false ||
                    strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES
                ) {
                    self::$integrityValid = false;
                    self::$decodedSchedule = $failClosed;
                    return self::$decodedSchedule;
                }

                $signedMessage = self::SCHEDULE_VERSION . '|' . self::ENCRYPTED_BLOB_B64;
                if (!sodium_crypto_sign_verify_detached($sig, $signedMessage, $pubKey)) {
                    self::$integrityValid = false;
                    self::$decodedSchedule = $failClosed;
                    return self::$decodedSchedule;
                }

                $plain = sodium_crypto_aead_chacha20poly1305_ietf_decrypt($cipherRaw, self::AAD, $nonceRaw, $keyRaw);
                if (!is_string($plain) || !json_validate($plain)) {
                    self::$integrityValid = false;
                    self::$decodedSchedule = $failClosed;
                    return self::$decodedSchedule;
                }

                $decoded = json_decode($plain, true);
                if (!is_array($decoded) || empty($decoded)) {
                    self::$integrityValid = false;
                    self::$decodedSchedule = $failClosed;
                    return self::$decodedSchedule;
                }

                self::$integrityValid = true;
                self::$decodedSchedule = $decoded;
                return self::$decodedSchedule;
            } catch (\Throwable $e) {
                self::$integrityValid = false;
                self::$decodedSchedule = $failClosed;
                return self::$decodedSchedule;
            }
        }

        public static function isIntegrityValid(): bool
        {
            self::loadSchedule();
            return self::$integrityValid;
        }

        private static function isRuleUnlocked(string|null $rule, int $utcTs): bool
        {
            if ($rule === null) {
                return false;
            }
            if ($rule === 'always') {
                return true;
            }
            $unlockTs = strtotime($rule . ' 00:00:00 UTC');
            if ($unlockTs === false) {
                return false;
            }
            return $utcTs >= $unlockTs;
        }

        public static function evaluate(
            string $tier,
            bool $paxStudioOverride = false,
            bool $prereleaseOverride = false,
            ?int $utcTimestamp = null
        ): array {
            $schedule = self::loadSchedule();
            $normalizedTier = in_array($tier, ['basic', 'executive', 'flagship'], true) ? $tier : 'basic';
            $nowTs = ($utcTimestamp !== null && $utcTimestamp > 0) ? $utcTimestamp : time();

            $flags = [];
            foreach ($schedule as $key => $meta) {
                $rule = $meta[$normalizedTier] ?? null;
                $flags[$key] = self::isRuleUnlocked($rule, $nowTs);
            }

            if (self::$integrityValid) {
                if ($paxStudioOverride) {
                    $flags['pax_studio'] = true;
                }
                if ($prereleaseOverride) {
                    $flags['prerelease_updates'] = true;
                }
            }

            return $flags;
        }

        
        /**
         * Applies Ed25519-verified server feature overrides and global maintenance locks.
         *
         * Precedence order:
         *   1. Global Force Lock (Everyone — e.g. Under Update / Bug Fix)
         *   2. Per-VA Force Lock (single license key)
         *   3. max(DropSchedule, Per-VA Manual Unlock [limited | full]) — auto-upgrades
         *      Limited manual unlocks to Full when the key's scheduled Full date arrives.
         */
        public static function applySignedOverrides(
            array $bakedFeatures,
            array $signedOverrides = [],
            array $signedGlobalLocks = [],
            array $serverFeatures = []
        ): array {
            $effective = [];
            $meta = [];

            // Start with baseline schedule & server flags
            foreach ($bakedFeatures as $fKey => $bakedAllowed) {
                $srvAllowed = array_key_exists($fKey, $serverFeatures) ? (bool) $serverFeatures[$fKey] : (bool) $bakedAllowed;
                $effective[$fKey] = ((bool) $bakedAllowed && $srvAllowed);
            }

            // Build reverse lookup: feature_key -> family_key
            $featToFamily = [];
            foreach (self::FEATURE_FAMILIES as $famKey => $levels) {
                foreach (array_unique(array_merge($levels['limited'], $levels['full'])) as $fk) {
                    $featToFamily[$fk] = $famKey;
                }
            }

            // Helper to normalize override entry (supports string or structured object)
            $parseEntry = static function (mixed $raw): array {
                if (is_string($raw)) {
                    return ['state' => strtolower(trim($raw)), 'reason' => ''];
                }
                if (is_array($raw)) {
                    return [
                        'state'  => strtolower(trim((string) ($raw['state'] ?? $raw['level'] ?? ''))),
                        'reason' => trim((string) ($raw['reason'] ?? '')),
                    ];
                }
                return ['state' => '', 'reason' => ''];
            };

            // Layer 3: Per-VA additive manual unlocks (limited / full) — max(Schedule, Override)
            foreach ($signedOverrides as $ovKey => $rawOv) {
                $entry = $parseEntry($rawOv);
                $state = $entry['state'];
                if (!in_array($state, ['limited', 'full', 'unlock'], true)) {
                    continue;
                }
                if (isset(self::FEATURE_FAMILIES[$ovKey])) {
                    $unlockKeys = ($state === 'limited')
                        ? self::FEATURE_FAMILIES[$ovKey]['limited']
                        : self::FEATURE_FAMILIES[$ovKey]['full'];
                    foreach ($unlockKeys as $fk) {
                        if (!array_key_exists($fk, $effective)) {
                            continue;
                        }
                        if (!$effective[$fk]) {
                            $effective[$fk] = true;
                            $meta[$fk] = [
                                'status' => 'override_unlock',
                                'level'  => $state,
                                'reason' => $entry['reason'],
                            ];
                        }
                    }
                } elseif (array_key_exists($ovKey, $effective)) {
                    if (!$effective[$ovKey]) {
                        $effective[$ovKey] = true;
                        $meta[$ovKey] = [
                            'status' => 'override_unlock',
                            'level'  => $state,
                            'reason' => $entry['reason'],
                        ];
                    }
                }
            }

            // Layer 2: Per-VA Force Lock (overrides schedule & unlocks for this VA only)
            foreach ($signedOverrides as $ovKey => $rawOv) {
                $entry = $parseEntry($rawOv);
                if ($entry['state'] !== 'force_lock') {
                    continue;
                }
                $reason = $entry['reason'] !== '' ? $entry['reason'] : 'Locked by server administrator';
                $lockKeys = isset(self::FEATURE_FAMILIES[$ovKey])
                    ? self::FEATURE_FAMILIES[$ovKey]['full']
                    : (array_key_exists($ovKey, $effective) ? [$ovKey] : []);
                foreach ($lockKeys as $fk) {
                    $effective[$fk] = false;
                    $meta[$fk] = [
                        'status' => 'va_lock',
                        'scope'  => 'va',
                        'reason' => $reason,
                    ];
                }
            }

            // Layer 1 (Highest): Global Force Lock (Everyone — e.g. Under Update / Bug Fix)
            foreach ($signedGlobalLocks as $lockKey => $rawLock) {
                $reason = '';
                $active = true;
                if (is_bool($rawLock)) {
                    $active = $rawLock;
                } elseif (is_string($rawLock)) {
                    $reason = trim($rawLock);
                } elseif (is_array($rawLock)) {
                    $active = array_key_exists('active', $rawLock) ? (bool) $rawLock['active'] : true;
                    $reason = trim((string) ($rawLock['reason'] ?? ''));
                }
                if (!$active) {
                    continue;
                }
                $reason = $reason !== '' ? $reason : 'Under Update / Maintenance';
                $lockKeys = isset(self::FEATURE_FAMILIES[$lockKey])
                    ? self::FEATURE_FAMILIES[$lockKey]['full']
                    : (array_key_exists($lockKey, $effective) ? [$lockKey] : []);
                foreach ($lockKeys as $fk) {
                    $effective[$fk] = false;
                    $meta[$fk] = [
                        'status' => 'global_lock',
                        'scope'  => 'global',
                        'reason' => $reason,
                    ];
                }
            }

            return [
                'features'      => $effective,
                'override_meta' => $meta,
            ];
        }

        public static function getTimetable(string $currentTier = 'basic', ?int $utcTimestamp = null, array $overrideMeta = []): array
        {
            $schedule = self::loadSchedule();
            $normalizedTier = in_array($currentTier, ['basic', 'executive', 'flagship'], true) ? $currentTier : 'basic';
            $nowTs = ($utcTimestamp !== null && $utcTimestamp > 0) ? $utcTimestamp : time();

            $rows = [];
            foreach ($schedule as $key => $meta) {
                $rule = $meta[$normalizedTier] ?? null;
                $unlocked = self::isRuleUnlocked($rule, $nowTs);
                $ov = is_array($overrideMeta[$key] ?? null) ? $overrideMeta[$key] : null;
                $ovStatus = (string) ($ov['status'] ?? '');
                $ovReason = (string) ($ov['reason'] ?? '');

                if ($ovStatus === 'global_lock') {
                    $unlocked = false;
                    $status = 'Temporarily Locked — ' . ($ovReason !== '' ? $ovReason : 'Under Update');
                } elseif ($ovStatus === 'va_lock') {
                    $unlocked = false;
                    $status = 'Locked (Server Override)';
                } elseif ($ovStatus === 'override_unlock') {
                    $unlocked = true;
                    $status = 'Unlocked (Server Override)';
                } elseif ($unlocked) {
                    $status = 'Unlocked';
                } elseif (is_string($rule) && $rule !== 'always') {
                    $status = 'Auto-Unlocks ' . date('M j, Y', (int) strtotime($rule . ' 00:00:00 UTC'));
                } elseif (!empty($meta['permanent_flagship'])) {
                    $status = 'Permanent Tier 3 Flagship';
                } else {
                    $status = 'Executive / Flagship Only';
                }

                $fmt = static function (string|null $r) use ($nowTs): string {
                    if ($r === null) {
                        return '—';
                    }
                    if ($r === 'always' || self::isRuleUnlocked($r, $nowTs)) {
                        return 'Included';
                    }
                    return date('M j, Y', (int) strtotime($r . ' 00:00:00 UTC'));
                };

                $basicCol = ($key === 'fa_auto_matcher' && $meta['basic'] === null) ? 'Lookup Only' : $fmt($meta['basic']);
                if ($key === 'fa_auto_matcher' && $normalizedTier === 'basic' && !$unlocked && $ovStatus === '') {
                    $status = 'Lookup Only (Auto-Match: Executive+)';
                }

                $rows[] = [
                    'key'                => $key,
                    'label'              => $meta['label'],
                    'unlocked'           => $unlocked,
                    'status'             => $status,
                    'basic_col'          => $basicCol,
                    'executive_col'      => $fmt($meta['executive']),
                    'flagship_col'       => $fmt($meta['flagship']),
                    'permanent_flagship' => (bool) $meta['permanent_flagship'],
                    'override_status'    => $ovStatus,
                    'override_reason'    => $ovReason,
                ];
            }

            return $rows;
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

if (!class_exists(DropSchedule::class, false)) {
    final class DropSchedule
    {
        public const string SCHEDULE_VERSION = '2026.12.13-v4.18.17';

        private const string PUBLIC_KEY_B64 = 'MwG16GpOXANYFMeNeV/IJr9eH3YDPASAo8QdkXaFsu0=';
        private const string AAD = 'AB-DROPSCHEDULE-2026.12.13-v4.18.17';
        private const string CIPHER_KEY_B64 = 'ly9gJ7egV3yc6kSg75u3fXlELD7PQHFni5oGC2lDhOU=';
        private const string CIPHER_NONCE_B64 = 'p2+czk8yqZBKz/yG';
        private const string ENCRYPTED_BLOB_B64 = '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';
        private const string ED25519_SIG_B64 = 'ZgJ6YnHYueqwJ1UDoOtUD5S9UvZSH01ykYjRNPzX9qeFsFlrklecrGwA08RKuh7vAptyxyqSBxdQNk/AL7ZoBA==';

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
                'gc_map_free' => [
                    'label'              => 'Pilot Interactive Great-Circle Map (315px)',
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

                $entries = array_filter(
                    $decoded,
                    static fn (mixed $v, int|string $k): bool => is_string($k) && !str_starts_with($k, '_') && is_array($v),
                    ARRAY_FILTER_USE_BOTH
                );
                if (empty($entries)) {
                    self::$integrityValid = false;
                    self::$decodedSchedule = $failClosed;
                    return self::$decodedSchedule;
                }

                self::$integrityValid = true;
                self::$decodedSchedule = $entries;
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

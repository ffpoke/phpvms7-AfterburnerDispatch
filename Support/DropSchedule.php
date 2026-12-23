<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

if (!class_exists(DropSchedule::class, false)) {
    final class DropSchedule
    {
        public const string SCHEDULE_VERSION = '2026.12.19-v5.0.0-wingman';

        private const string PUBLIC_KEY_B64 = 'MwG16GpOXANYFMeNeV/IJr9eH3YDPASAo8QdkXaFsu0=';
        private const string AAD = 'AB-DROPSCHEDULE-2026.12.19-v5.0.0-wingman';
        private const string CIPHER_KEY_B64 = 'Vbx65YpLBAPd108WSK7HmlB8mhqjp1pUjBNICoG05Y4=';
        private const string CIPHER_NONCE_B64 = 'avkaylxFKyufaCq2';
        private const string ENCRYPTED_BLOB_B64 = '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';
        private const string ED25519_SIG_B64 = 'iAzh7/PEYhtqyL+p9qLgOXDezvQaGxeRS9J2UKC07DGmJ/b6PLsPYkOShvx7JkipxQs6b/WMDsftN2FL2lL+Dg==';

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

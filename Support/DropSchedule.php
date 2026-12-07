<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

if (!class_exists(DropSchedule::class, false)) {
    final class DropSchedule
    {
        public const string SCHEDULE_VERSION = '2026.12.06-v4.18.3';

        private const string PUBLIC_KEY_B64 = 'MwG16GpOXANYFMeNeV/IJr9eH3YDPASAo8QdkXaFsu0=';
        private const string AAD = 'AB-DROPSCHEDULE-2026.12.06-v4.18.3';
        private const string CIPHER_KEY_B64 = '8wfuIL/qRtCvqJuAloMb2zVJpYFXZojHISghsdQiJAA=';
        private const string CIPHER_NONCE_B64 = 'JfzqI0NFj+pCMh8+';
        private const string ENCRYPTED_BLOB_B64 = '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';
        private const string ED25519_SIG_B64 = 'j+mrvBf3e0a6bGlKHoljxMzrS1zIp2jCqNf2qZX0hQWcI0uhKwVuMLzdXsHnnCnlax9UtO/3A76qDM98blo4Bg==';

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

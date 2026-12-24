<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

if (!class_exists(SayIntentionsService::class, false)) {
    /**
     * SayIntentions.AI (SAPI) & RavenEFB Integration Scaffold (v5.0.0-beta.17.5).
     *
     * Status: UNDER CONSTRUCTION — Waiting official SayIntentions.AI Distribution Key approval.
     *
     * ToS Compliance Guardrails:
     * - Free-tier included (no paid VA tier required to use SayIntentions.AI / RavenEFB integration).
     * - Per-pilot personal api_key required for every SAPI call (never shared or VA-wide).
     * - Zero cross-pilot caching of SAPI or RavenEFB responses.
     * - X-Developer-Key is read exclusively from private server env (SAYINTENTIONS_DEVELOPER_KEY),
     *   never hardcoded or committed to public source repositories.
     * - Jeppesen charts are never proxied or cached server-side; outbound RavenEFB link only until approved.
     */
    class SayIntentionsService
    {
        public const string SAPI_BASE_URL = 'https://apipri.sayintentions.ai/sapi';
        public const string RAVEN_EFB_URL = 'https://raven.sayintentions.ai/';
        public const string DEV_DOCS_URL  = 'https://p2.sayintentions.ai/p2/docs/';

        public static function isUnderConstruction(): bool
        {
            return defined(ClientSettings::class . '::SAYINTENTIONS_UNDER_CONSTRUCTION') ? ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION : true;
        }

        public static function hasDeveloperKeyConfigured(): bool
        {
            return trim((string) env('SAYINTENTIONS_DEVELOPER_KEY', '')) !== '';
        }

        public static function isReady(): bool
        {
            return !self::isUnderConstruction() && self::hasDeveloperKeyConfigured();
        }

        public static function statusPayload(): array
        {
            return [
                'under_construction'       => self::isUnderConstruction(),
                'status'                   => self::isUnderConstruction() ? 'waiting_approval' : (self::hasDeveloperKeyConfigured() ? 'active' : 'missing_developer_key'),
                'label'                    => self::isUnderConstruction()
                    ? 'Under Construction — Waiting SayIntentions.AI Distribution Key Approval'
                    : (self::hasDeveloperKeyConfigured() ? 'Active' : 'Awaiting Server SAYINTENTIONS_DEVELOPER_KEY'),
                'free_tier_included'       => true,
                'requires_pilot_api_key'   => true,
                'zero_cross_pilot_cache'   => true,
                'developer_key_configured' => self::hasDeveloperKeyConfigured(),
                'raven_efb_url'            => self::RAVEN_EFB_URL,
                'docs_url'                 => self::DEV_DOCS_URL,
            ];
        }

        /**
         * Hard gate preventing any outbound SAPI calls until Distribution Key approval is received
         * and ClientSettings::SAYINTENTIONS_UNDER_CONSTRUCTION is explicitly set to false.
         */
        public static function guardReady(): ?array
        {
            if (self::isUnderConstruction()) {
                return [
                    'success' => false,
                    'status'  => 'waiting_approval',
                    'message' => 'SayIntentions.AI (SAPI) & RavenEFB integration is currently under construction while awaiting Distribution Key approval from SayIntentions.AI.',
                ];
            }
            if (!self::hasDeveloperKeyConfigured()) {
                return [
                    'success' => false,
                    'status'  => 'missing_developer_key',
                    'message' => 'Server SAYINTENTIONS_DEVELOPER_KEY is not configured in .env.',
                ];
            }
            return null;
        }
    }
}

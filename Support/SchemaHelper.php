<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!class_exists(SchemaHelper::class, false)) {
    class SchemaHelper
    {
        public const string SCHEMA_CACHE_KEY = 'routerequest_schema_v4_16_0_verified';

        public static function ensureRouteRequestsColumns(bool $force = false): void
        {
            if (!$force) {
                try {
                    if (Cache::get(self::SCHEMA_CACHE_KEY) === true) {
                        return;
                    }
                } catch (\Throwable $e) {}
            }

            try {
                if (!Schema::hasTable('afterburner_typerating_requests')) {
                    Schema::create('afterburner_typerating_requests', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedInteger('user_id')->index();
                        $table->unsignedInteger('typerating_id')->index();
                        $table->text('notes')->nullable();
                        $table->string('status', 24)->default('pending')->index();
                        $table->text('admin_notes')->nullable();
                        $table->unsignedInteger('reviewed_by')->nullable();
                        $table->timestamp('reviewed_at')->nullable();
                        $table->timestamps();
                    });
                }
            } catch (\Throwable $e) {}

            try {
                if (!Schema::hasTable('routerequest_client_settings')) {
                    Schema::create('routerequest_client_settings', function (Blueprint $table) {
                        $table->increments('id');
                        $table->string('setting_key', 100)->unique();
                        $table->text('setting_value')->nullable();
                        $table->timestamps();
                    });
                }
            } catch (\Throwable $e) {}

            try {
                if (!Schema::hasTable('routerequest_upvotes')) {
                    Schema::create('routerequest_upvotes', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedBigInteger('route_request_id')->index();
                        $table->unsignedBigInteger('user_id')->index();
                        $table->timestamp('created_at')->nullable();
                        $table->unique(['route_request_id', 'user_id'], 'rr_upvotes_req_user_unique');
                    });
                }
            } catch (\Throwable $e) {}


            try {
                if (!Schema::hasTable('afterburner_pilot_prefs')) {
                    Schema::create('afterburner_pilot_prefs', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedBigInteger('user_id')->unique();
                        $table->text('simulators_json')->nullable();
                        $table->string('scenery_pref', 30)->default('both');
                        $table->string('prompted_version', 30)->nullable();
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('afterburner_scenery_cache')) {
                    Schema::create('afterburner_scenery_cache', function (Blueprint $table) {
                        $table->increments('id');
                        $table->string('icao', 10)->unique();
                        $table->string('airport_name', 160)->nullable();
                        $table->longText('payload_json')->nullable();
                        $table->timestamp('cached_at')->nullable()->index();
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('afterburner_scenery_overrides')) {
                    Schema::create('afterburner_scenery_overrides', function (Blueprint $table) {
                        $table->increments('id');
                        $table->string('icao', 10)->index();
                        $table->string('simulator', 40)->default('all');
                        $table->string('tier', 20)->default('freeware');
                        $table->string('title', 180);
                        $table->string('compat_type', 30)->default('native');
                        $table->string('compat_label', 120)->nullable();
                        $table->string('url', 500);
                        $table->text('instructions')->nullable();
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('afterburner_pilot_scenery_owned')) {
                    Schema::create('afterburner_pilot_scenery_owned', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedBigInteger('user_id')->index();
                        $table->unsignedInteger('override_id')->index();
                        $table->string('icao', 10)->index();
                        $table->timestamps();
                        $table->unique(['user_id', 'override_id'], 'ab_pilot_scenery_owned_uq');
                    });
                }
                if (!Schema::hasTable('afterburner_scenery_submissions')) {
                    Schema::create('afterburner_scenery_submissions', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedBigInteger('user_id')->index();
                        $table->string('icao', 10)->index();
                        $table->string('simulator', 40)->default('all');
                        $table->string('tier', 20)->default('freeware');
                        $table->string('title', 180);
                        $table->string('url', 500);
                        $table->string('store_host', 120)->nullable();
                        $table->text('instructions')->nullable();
                        $table->string('status', 20)->default('pending')->index();
                        $table->text('admin_notes')->nullable();
                        $table->unsignedBigInteger('reviewed_by')->nullable();
                        $table->timestamp('reviewed_at')->nullable();
                        $table->timestamps();
                    });
                }
                if (!Schema::hasTable('afterburner_scenery_votes')) {
                    Schema::create('afterburner_scenery_votes', function (Blueprint $table) {
                        $table->increments('id');
                        $table->unsignedBigInteger('user_id')->index();
                        $table->unsignedInteger('override_id')->index();
                        $table->timestamps();
                        $table->unique(['user_id', 'override_id'], 'ab_scenery_votes_uq');
                    });
                }            } catch (\Throwable $e) {}

            try {
                if (!Schema::hasTable('route_requests')) {
                    return;
                }
            } catch (\Throwable $e) {
                return;
            }

            $allPresent = true;

            try {
                if (!Schema::hasColumn('route_requests', 'typerating_id')) {
                    Schema::table('route_requests', function (Blueprint $table) {
                        $table->unsignedInteger('typerating_id')->nullable()->index();
                    });
                }
            } catch (\Throwable $e) {
                try {
                    DB::statement('ALTER TABLE `route_requests` ADD COLUMN `typerating_id` INT UNSIGNED NULL');
                } catch (\Throwable $e2) {
                    $allPresent = false;
                }
            }

            try {
                if (!Schema::hasColumn('route_requests', 'flight_id')) {
                    Schema::table('route_requests', function (Blueprint $table) {
                        $table->string('flight_id', 36)->nullable()->index();
                    });
                }
            } catch (\Throwable $e) {
                try {
                    DB::statement('ALTER TABLE `route_requests` ADD COLUMN `flight_id` VARCHAR(36) NULL');
                } catch (\Throwable $e2) {
                    $allPresent = false;
                }
            }

            try {
                if (!Schema::hasColumn('route_requests', 'generated_flights')) {
                    Schema::table('route_requests', function (Blueprint $table) {
                        $table->text('generated_flights')->nullable();
                    });
                }
            } catch (\Throwable $e) {
                try {
                    DB::statement('ALTER TABLE `route_requests` ADD COLUMN `generated_flights` TEXT NULL');
                } catch (\Throwable $e2) {
                    $allPresent = false;
                }
            }

            try {
                if (!Schema::hasColumn('route_requests', 'multiple_destinations')) {
                    Schema::table('route_requests', function (Blueprint $table) {
                        $table->boolean('multiple_destinations')->default(false);
                    });
                }
            } catch (\Throwable $e) {
                try {
                    DB::statement('ALTER TABLE `route_requests` ADD COLUMN `multiple_destinations` TINYINT(1) NOT NULL DEFAULT 0');
                } catch (\Throwable $e2) {
                    $allPresent = false;
                }
            }

            try {
                if (!Schema::hasColumn('route_requests', 'request_return')) {
                    Schema::table('route_requests', function (Blueprint $table) {
                        $table->boolean('request_return')->default(false);
                    });
                }
            } catch (\Throwable $e) {
                try {
                    DB::statement('ALTER TABLE `route_requests` ADD COLUMN `request_return` TINYINT(1) NOT NULL DEFAULT 0');
                } catch (\Throwable $e2) {
                    $allPresent = false;
                }
            }

            if ($allPresent) {
                try {
                    Cache::forever(self::SCHEMA_CACHE_KEY, true);
                } catch (\Throwable $e) {}
            }
        }

        public static function getAirportsCacheHash(): string
        {
            try {
                $row = DB::table('airports')
                    ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as max_upd')
                    ->first();
                $cnt = $row->cnt ?? 0;
                $upd = $row->max_upd ?? '0';
                return md5('v4.0.0_afterburner_' . $cnt . '_' . $upd);
            } catch (\Throwable $e) {
                return 'v4.0.0_afterburner_default';
            }
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\AfterburnerDispatch\Support;

use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (!class_exists(PairTokenService::class, false)) {
    /**
     * Universal, Redis-independent, encrypted single-use mobile pairing token store (v5.0.0-beta.17.5).
     *
     * Works identically on shared hosting (CACHE_DRIVER=file/null), CloudPanel, and VPS:
     * - Stores only the SHA-256 hash of the 128-bit pairing token (never the plaintext token).
     * - Encrypts the pilot's phpVMS X-API-Key at rest with Laravel Crypt::encryptString (AES-256-CBC + HMAC).
     * - Guarantees atomic single-use redemption via a conditional SQL UPDATE inside a DB transaction,
     *   then immediately deletes the consumed row and purges stale rows.
     */
    final class PairTokenService
    {
        public const string TABLE = 'afterburner_pair_tokens';

        public static function ensureTable(): void
        {
            if (Schema::hasTable(self::TABLE)) {
                return;
            }
            try {
                Schema::create(self::TABLE, function (Blueprint $table) {
                    $table->increments('id');
                    $table->char('token_hash', 64)->unique();
                    $table->unsignedBigInteger('user_id')->index();
                    $table->text('api_key_enc');
                    $table->string('va_name', 150)->nullable();
                    $table->string('va_url', 255)->nullable();
                    $table->string('pilot_id', 64)->nullable();
                    $table->timestamp('expires_at')->index();
                    $table->timestamp('used_at')->nullable()->index();
                    $table->timestamp('created_at')->nullable();
                });
            } catch (\Throwable $e) {}
        }

        public static function purgeStale(): void
        {
            try {
                $cutoff = Carbon::now('UTC')->subMinutes(5);
                DB::table(self::TABLE)
                    ->where('expires_at', '<', $cutoff)
                    ->orWhere(function ($q) use ($cutoff) {
                        $q->whereNotNull('used_at')->where('used_at', '<', $cutoff);
                    })
                    ->delete();
            } catch (\Throwable $e) {}
        }

        public static function issueToken(
            int $userId,
            string $apiKey,
            string $vaName,
            string $vaUrl,
            string $pilotId,
            int $ttlSeconds = 180
        ): string {
            self::ensureTable();
            self::purgeStale();

            $pairToken = 'abp_' . bin2hex(random_bytes(16));
            $tokenHash = hash('sha256', $pairToken);
            $now = Carbon::now('UTC');

            DB::table(self::TABLE)->insert([
                'token_hash'  => $tokenHash,
                'user_id'     => $userId,
                'api_key_enc' => Crypt::encryptString($apiKey),
                'va_name'     => substr($vaName, 0, 150),
                'va_url'      => substr($vaUrl, 0, 255),
                'pilot_id'    => substr($pilotId, 0, 64),
                'expires_at'  => $now->copy()->addSeconds(max(30, $ttlSeconds)),
                'used_at'     => null,
                'created_at'  => $now,
            ]);

            return $pairToken;
        }

        public static function consumeToken(string $pairToken): ?array
        {
            self::ensureTable();
            self::purgeStale();

            $tokenHash = hash('sha256', trim($pairToken));
            $now = Carbon::now('UTC');

            $row = DB::transaction(static function () use ($tokenHash, $now) {
                $affected = DB::table(self::TABLE)
                    ->where('token_hash', $tokenHash)
                    ->whereNull('used_at')
                    ->where('expires_at', '>', $now)
                    ->update(['used_at' => $now]);

                if ($affected !== 1) {
                    return null;
                }

                $rec = DB::table(self::TABLE)->where('token_hash', $tokenHash)->first();
                DB::table(self::TABLE)->where('token_hash', $tokenHash)->delete();
                return $rec;
            });

            if (!$row || empty($row->api_key_enc)) {
                return null;
            }

            try {
                $apiKey = Crypt::decryptString((string) $row->api_key_enc);
            } catch (\Throwable $e) {
                return null;
            }

            if ($apiKey === '') {
                return null;
            }

            return [
                'user_id'  => (int) $row->user_id,
                'api_key'  => $apiKey,
                'va_name'  => (string) ($row->va_name ?? config('app.name', 'phpVMS Virtual Airline')),
                'va_url'   => (string) ($row->va_url ?? rtrim((string) config('app.url', url('/')), '/')),
                'pilot_id' => (string) ($row->pilot_id ?? ''),
            ];
        }
    }
}

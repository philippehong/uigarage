<?php

/**
 * Station
 *
 * A capture machine (the Mac mini) that pulls work from the station API.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Attributes       - fillable, hidden token hash, casts
 * 2. issueToken()     - create a station and return its one-time token
 * 3. findByToken()    - look up an active station from a raw token
 * 4. hashToken()      - the one hashing rule, shared by both
 * 5. isRevoked()      - true once an admin revoked it
 * ---------------------------------------------------------
 *
 * @see App\Http\Middleware\AuthenticateStation - signs stations in
 */

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $token_hash
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['name', 'token_hash'])]
#[Hidden(['token_hash'])]
class Station extends Model
{
    // ──────────────────────────────────────────────
    // 1. Attributes
    // ──────────────────────────────────────────────
    /** @use HasFactory<StationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    // ──────────────────────────────────────────────
    // 2. issueToken()
    // ──────────────────────────────────────────────
    // The raw token is returned once so the admin can copy it into the
    // Mac mini's .env. We only keep its hash, so it can never be shown again.
    /**
     * @return array{0: Station, 1: string}
     */
    public static function issueToken(string $name): array
    {
        $token = 'ugs_'.Str::random(48);

        $station = self::create([
            'name' => $name,
            'token_hash' => self::hashToken($token),
        ]);

        return [$station, $token];
    }

    // ──────────────────────────────────────────────
    // 3. findByToken()
    // ──────────────────────────────────────────────
    public static function findByToken(string $token): ?self
    {
        return self::query()
            ->where('token_hash', self::hashToken($token))
            ->whereNull('revoked_at')
            ->first();
    }

    // ──────────────────────────────────────────────
    // 4. hashToken()
    // ──────────────────────────────────────────────
    // SHA-256 is enough here: the token is 48 random characters, so there is
    // nothing to brute force, and a fast hash keeps every API call cheap.
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    // ──────────────────────────────────────────────
    // 5. isRevoked()
    // ──────────────────────────────────────────────
    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}

<?php

/**
 * StationFactory
 *
 * Test data for Station. Use Station::issueToken() when a test needs the
 * raw token; this factory makes a station whose token nobody knows.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. definition() - a named, active station
 * 2. revoked()    - a station an admin turned off
 * ---------------------------------------------------------
 */

namespace Database\Factories;

use App\Models\Station;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Station>
 */
class StationFactory extends Factory
{
    // ──────────────────────────────────────────────
    // 1. definition()
    // ──────────────────────────────────────────────
    public function definition(): array
    {
        return [
            'name' => 'Mac mini '.fake()->unique()->numberBetween(1, 9999),
            'token_hash' => Station::hashToken(Str::random(48)),
        ];
    }

    // ──────────────────────────────────────────────
    // 2. revoked()
    // ──────────────────────────────────────────────
    public function revoked(): static
    {
        return $this->state(fn () => ['revoked_at' => now()]);
    }
}

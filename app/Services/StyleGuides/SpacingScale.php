<?php

/**
 * SpacingScale
 *
 * Spacing, radius and shadow values of a website (research R6): the base
 * unit and the steps in use, radius values with "pill" named, and the
 * most used shadows.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. spacing()  - base 4 or 8 and up to 8 steps
 * 2. radius()   - up to 6 values by use, 100 px and up is "pill"
 * 3. shadows()  - up to 4 box-shadow values by use
 * ---------------------------------------------------------
 *
 * @see App\Services\StyleGuides\StyleSample - the tallies
 * @see specs/006-site-style-guide/research.md R6
 */

namespace App\Services\StyleGuides;

class SpacingScale
{
    public const PILL = 999;

    // ──────────────────────────────────────────────
    // 1. spacing()
    // ──────────────────────────────────────────────
    // A 4 px grid fits more values than an 8 px one by nature, so 8 wins
    // when it fits at least 80% as many uses: that is the grid the
    // designer most likely meant.
    /**
     * @param  array<int, int>  $values  px => uses
     * @return array{base: int, steps: list<int>}|null
     */
    public function spacing(array $values): ?array
    {
        if ($values === []) {
            return null;
        }
        $fits = function (int $base) use ($values): int {
            $uses = 0;
            foreach ($values as $px => $count) {
                $off = $px % $base;
                if (min($off, $base - $off) <= 1) {
                    $uses += $count;
                }
            }

            return $uses;
        };
        $base = $fits(8) >= $fits(4) * 0.8 ? 8 : 4;

        // Snap each value to the grid, then keep the most used steps.
        $steps = [];
        foreach ($values as $px => $count) {
            // Values under half a step (2 px on a 4 grid) stay as they are.
            $step = (int) (round($px / $base) * $base);
            if ($step === 0) {
                $step = $px;
            }
            $steps[$step] = ($steps[$step] ?? 0) + $count;
        }
        arsort($steps);
        $kept = array_map('intval', array_keys(array_slice($steps, 0, 8, true)));
        sort($kept);

        return ['base' => $base, 'steps' => $kept];
    }

    // ──────────────────────────────────────────────
    // 2. radius()
    // ──────────────────────────────────────────────
    /**
     * @param  array<int, int>  $values  px => uses
     * @return list<array{value: int, label: string|null, uses: int}>
     */
    public function radius(array $values): array
    {
        $merged = [];
        foreach ($values as $px => $uses) {
            $value = $px >= 100 ? self::PILL : (int) $px;
            $merged[$value] = ($merged[$value] ?? 0) + $uses;
        }
        arsort($merged);

        $list = [];
        foreach (array_slice($merged, 0, 6, true) as $value => $uses) {
            $list[] = ['value' => (int) $value, 'label' => $value === self::PILL ? 'pill' : null, 'uses' => $uses];
        }

        return $list;
    }

    // ──────────────────────────────────────────────
    // 3. shadows()
    // ──────────────────────────────────────────────
    /**
     * @param  array<string, int>  $values
     * @return list<array{value: string, uses: int}>
     */
    public function shadows(array $values): array
    {
        arsort($values);
        $list = [];
        foreach (array_slice($values, 0, 4, true) as $value => $uses) {
            $list[] = ['value' => (string) $value, 'uses' => $uses];
        }

        return $list;
    }
}

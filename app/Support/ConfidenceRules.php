<?php

/**
 * ConfidenceRules
 *
 * Decides which AI fields of a section the editor should check first. We do
 * not trust a score the model gives itself (tech spec "Confidence").
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. lowConfidenceFields() - fields to flag for one section
 * 2. typeDisagreesWithLandmark() - DOM hint versus AI section type
 * ---------------------------------------------------------
 *
 * @see App\Services\Station\StationResultWriter - runs it on every result
 */

namespace App\Support;

class ConfidenceRules
{
    // ──────────────────────────────────────────────
    // 1. lowConfidenceFields()
    // ──────────────────────────────────────────────
    // A field is flagged when the station said it was unsure, when the type
    // fights the DOM landmark, or when keywords are not in our list yet.
    /**
     * @param  list<string>  $uncertainFields
     * @param  list<string>  $pendingKeywords
     * @return list<string>
     */
    public static function lowConfidenceFields(
        array $uncertainFields,
        string $typeSlug,
        string $groupSlug,
        ?string $landmark,
        array $pendingKeywords,
    ): array {
        $fields = $uncertainFields;

        if (self::typeDisagreesWithLandmark($typeSlug, $groupSlug, $landmark)) {
            $fields[] = 'section_type';
        }

        if ($pendingKeywords !== []) {
            $fields[] = 'keywords';
        }

        return array_values(array_unique($fields));
    }

    // ──────────────────────────────────────────────
    // 2. typeDisagreesWithLandmark()
    // ──────────────────────────────────────────────
    // The DOM landmark is free and exact. A <footer> tagged "Testimonials"
    // or a <form> tagged "Hero" is almost always an AI mistake.
    public static function typeDisagreesWithLandmark(string $typeSlug, string $groupSlug, ?string $landmark): bool
    {
        return match ($landmark) {
            'footer' => $typeSlug !== 'footer',
            'nav', 'header' => $groupSlug !== 'navigation',
            'form' => ! in_array($groupSlug, ['conversion', 'app-and-auth', 'support'], true),
            default => false,
        };
    }
}

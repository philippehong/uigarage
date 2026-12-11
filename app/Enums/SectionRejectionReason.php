<?php

/**
 * SectionRejectionReason
 *
 * Why an editor rejected one section in review (spec 004, US2). A fixed
 * list, so `review:lessons` can count them and spot what the capture
 * script gets wrong most often.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases       - wrong cut .. other
 * 2. label()     - admin wording
 * 3. hint()      - what the capture script should learn from it
 * 4. options()   - value => label, for selects
 * ---------------------------------------------------------
 */

namespace App\Enums;

enum SectionRejectionReason: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    case WrongCut = 'wrong_cut';
    case Merged = 'merged';
    case Split = 'split';
    case NotASection = 'not_a_section';
    case BrokenScreenshot = 'broken_screenshot';
    case Duplicate = 'duplicate';
    case WrongType = 'wrong_type';
    case Other = 'other';

    // ──────────────────────────────────────────────
    // 2. label()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return match ($this) {
            self::WrongCut => 'Wrong cut',
            self::Merged => 'Two sections in one',
            self::Split => 'One section split in two',
            self::NotASection => 'Not a section (popup, banner, empty)',
            self::BrokenScreenshot => 'Broken screenshot',
            self::Duplicate => 'Duplicate',
            self::WrongType => 'Wrong section type',
            self::Other => 'Other',
        };
    }

    // ──────────────────────────────────────────────
    // 3. hint()
    // ──────────────────────────────────────────────
    // Printed in the lessons report next to each group, so whoever reads
    // it knows which part of the capture script to look at.
    public function hint(): string
    {
        return match ($this) {
            self::WrongCut => 'Cut lines: station/lib/sections.mjs (block edges, whitespace).',
            self::Merged => 'Blocks too large: findBlocks() in station/lib/measure.mjs did not split.',
            self::Split => 'Blocks too small: mergeIntroBlocks() should join them.',
            self::NotASection => 'Overlays and empty space: dismissOverlays() and hideFloatingLayers().',
            self::BrokenScreenshot => 'Loading: lazy images, animations, scroll before the screenshot.',
            self::Duplicate => 'Same block captured twice: dedupe boxes in buildSections().',
            self::WrongType => 'Type guess: classifyBlock() in station/lib/sections.mjs.',
            self::Other => 'Read the notes.',
        };
    }

    // ──────────────────────────────────────────────
    // 4. options()
    // ──────────────────────────────────────────────
    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}

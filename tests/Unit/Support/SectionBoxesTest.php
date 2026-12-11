<?php

/**
 * SectionBoxesTest
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. fullWidth()   - widens, keeps top and height, skips unknown devices
 * 2. isFullWidth() - spots boxes that break the rule
 * ---------------------------------------------------------
 */

namespace Tests\Unit\Support;

use App\Support\SectionBoxes;
use PHPUnit\Framework\TestCase;

class SectionBoxesTest extends TestCase
{
    // ──────────────────────────────────────────────
    // 1. fullWidth()
    // ──────────────────────────────────────────────
    public function test_boxes_span_the_full_device_width(): void
    {
        $boxes = [
            'desktop' => ['x' => 120, 'y' => 900, 'width' => 1200, 'height' => 600],
            'mobile' => ['x' => 16, 'y' => 1500, 'width' => 358, 'height' => 900],
            'tablet' => ['x' => 10, 'y' => 0, 'width' => 700, 'height' => 80],
        ];

        $this->assertSame([
            'desktop' => ['x' => 0, 'y' => 900, 'width' => 1440, 'height' => 600],
            'mobile' => ['x' => 0, 'y' => 1500, 'width' => 390, 'height' => 900],
            // No known tablet width, so it is left as it was.
            'tablet' => ['x' => 10, 'y' => 0, 'width' => 700, 'height' => 80],
        ], SectionBoxes::fullWidth($boxes, ['desktop' => 1440, 'mobile' => 390]));
    }

    // ──────────────────────────────────────────────
    // 2. isFullWidth()
    // ──────────────────────────────────────────────
    public function test_it_spots_narrow_boxes(): void
    {
        $full = ['desktop' => ['x' => 0, 'y' => 0, 'width' => 1440, 'height' => 80]];
        $narrow = ['desktop' => ['x' => 120, 'y' => 0, 'width' => 1200, 'height' => 80]];

        $this->assertTrue(SectionBoxes::isFullWidth($full, ['desktop' => 1440]));
        $this->assertFalse(SectionBoxes::isFullWidth($narrow, ['desktop' => 1440]));
    }
}

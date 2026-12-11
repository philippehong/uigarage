/**
 * image-size.test.mjs
 *
 * Output sizes for published images, and the 16,383 px format limit.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. outputSize() - normal crops, no upscale, very tall crops
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { MAX_SIDE, outputSize } from './image-size.mjs';

// ──────────────────────────────────────────────
// 1. outputSize()
// ──────────────────────────────────────────────
describe('outputSize', () => {
    it('resizes a normal crop to the wanted width', () => {
        expect(outputSize(2880, 1440, 1440)).toEqual({
            width: 1440,
            height: 720,
        });
    });

    it('never upscales a narrow crop', () => {
        expect(outputSize(300, 600, 480)).toEqual({ width: 300, height: 600 });
    });

    it('scales a very tall crop down so it fits the format limit', () => {
        // Arrange - a 20,000 px tall pricing table at 1440 wide, with a 36 px bar
        const bar = () => 36;

        // Act
        const size = outputSize(2880, 40000, 1440, bar);

        // Assert - picture plus bar stay under the limit, same proportions
        expect(size.height + 36).toBeLessThanOrEqual(MAX_SIDE);
        expect(size.width).toBeLessThan(1440);
        expect(Math.abs(size.width / size.height - 2880 / 40000)).toBeLessThan(
            0.001,
        );
    });
});

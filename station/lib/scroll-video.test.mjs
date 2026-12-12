// @vitest-environment node
/**
 * scroll-video.test.mjs
 *
 * The scroll video's frame plan, chapter times, clock rate and encoder
 * command. The recording itself needs Chrome and ffmpeg, so it is tried
 * by hand with station/record-video.mjs.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. scrollPlan()    - holds, bottom reached, smooth start, time cap
 * 2. chapterTimes()  - first at 0, section reaching the top, last screen
 * 3. slowDownRate()  - matches the shooting speed, within limits
 * 4. ffmpegArgs()    - H.264, faststart, frame rate, keyframes
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import {
    chapterTimes,
    ffmpegArgs,
    scrollPlan,
    SCROLL_VIDEO,
    slowDownRate,
} from './scroll-video.mjs';

// ──────────────────────────────────────────────
// 1. scrollPlan()
// ──────────────────────────────────────────────
describe('scrollPlan', () => {
    const plan = scrollPlan({ scrollHeight: 9900, viewportHeight: 900 });
    const fps = SCROLL_VIDEO.fps;

    it('holds still at the top, then at the bottom', () => {
        const holdStart = SCROLL_VIDEO.holdStartSeconds * fps;
        const holdEnd = SCROLL_VIDEO.holdEndSeconds * fps;
        expect(plan.positions.slice(0, holdStart).every((y) => y === 0)).toBe(
            true,
        );
        expect(plan.positions.slice(-holdEnd).every((y) => y === 9000)).toBe(
            true,
        );
        expect(plan.maxScroll).toBe(9000);
    });

    it('only ever moves down, and starts gently', () => {
        const moves = plan.positions
            .slice(1)
            .map((y, i) => y - plan.positions[i]);
        expect(moves.every((step) => step >= 0)).toBe(true);
        const firstMove = moves.find((step) => step > 0);
        // Full speed is 900 / 60 = 15 px a frame; the ramp starts far lower.
        expect(firstMove).toBeLessThan(2);
        expect(Math.max(...moves)).toBeLessThanOrEqual(15.5);
    });

    it('takes about scroll distance / speed', () => {
        const seconds = plan.positions.length / fps;
        const expected =
            9000 / 900 +
            SCROLL_VIDEO.rampSeconds +
            SCROLL_VIDEO.holdStartSeconds +
            SCROLL_VIDEO.holdEndSeconds;
        expect(seconds).toBeCloseTo(expected, 1);
    });

    it('scrolls faster instead of passing the time cap', () => {
        const tall = scrollPlan({ scrollHeight: 120900, viewportHeight: 900 });
        expect(tall.positions.length / fps).toBeLessThanOrEqual(
            SCROLL_VIDEO.maxSeconds + 0.05,
        );
        expect(tall.speed).toBeGreaterThan(SCROLL_VIDEO.speed);
        expect(tall.positions.at(-1)).toBe(120000);
    });

    it('is just the holds when the page fits one screen', () => {
        const short = scrollPlan({ scrollHeight: 800, viewportHeight: 900 });
        expect(short.maxScroll).toBe(0);
        expect(short.positions.every((y) => y === 0)).toBe(true);
        expect(short.positions.length).toBe(
            (SCROLL_VIDEO.holdStartSeconds + SCROLL_VIDEO.holdEndSeconds) * fps,
        );
    });

    it('still reaches the bottom on a very short scroll', () => {
        const small = scrollPlan({ scrollHeight: 960, viewportHeight: 900 });
        expect(small.positions.at(-1)).toBe(60);
        expect(Math.max(...small.positions)).toBe(60);
    });
});

// ──────────────────────────────────────────────
// 2. chapterTimes()
// ──────────────────────────────────────────────
describe('chapterTimes', () => {
    // 10 frames at 0, then 100 px per frame up to 1000, at 10 fps.
    const recorded = [
        ...Array(10).fill(0),
        100,
        200,
        300,
        400,
        500,
        600,
        700,
        800,
        900,
        1000,
        1000,
        1000,
    ];
    const sections = [
        { name: 'Hero', top: 0 },
        { name: 'Features', top: 450 },
        { name: 'Footer', top: 1600 },
    ];

    it('starts the first section at 0', () => {
        const [hero] = chapterTimes(sections, recorded, 10);
        expect(hero.time).toBe(0);
        expect(hero.name).toBe('Hero');
    });

    it('times a section when it reaches the top of the screen', () => {
        const features = chapterTimes(sections, recorded, 10)[1];
        // 500 is the first position at or past 450: frame 14 = 1.4 s.
        expect(features.time).toBe(1.4);
    });

    it('times a section that never reaches the top when the scroll ends', () => {
        const footer = chapterTimes(sections, recorded, 10)[2];
        expect(footer.time).toBe(1.9);
    });
});

// ──────────────────────────────────────────────
// 3. slowDownRate()
// ──────────────────────────────────────────────
describe('slowDownRate', () => {
    it('slows the page clock by how slow shooting is', () => {
        // 50 ms a frame for 60 fps (16.7 ms): a third of real time.
        expect(slowDownRate(50, 60)).toBeCloseTo(0.333, 2);
    });

    it('never speeds the page up', () => {
        expect(slowDownRate(5, 60)).toBe(1);
    });

    it('never goes below the browser floor for videos', () => {
        expect(slowDownRate(2000, 60)).toBe(0.0625);
    });

    it('stays at normal speed without a measurement', () => {
        expect(slowDownRate(0, 60)).toBe(1);
    });
});

// ──────────────────────────────────────────────
// 4. ffmpegArgs()
// ──────────────────────────────────────────────
describe('ffmpegArgs', () => {
    const args = ffmpegArgs('/tmp/page.mp4').join(' ');

    it('encodes H.264 that every browser plays and streams', () => {
        expect(args).toContain('-c:v libx264');
        expect(args).toContain('-pix_fmt yuv420p');
        expect(args).toContain('-movflags +faststart');
        expect(args).toContain('-an');
    });

    it('uses the frame rate and keyframe spacing from the settings', () => {
        expect(args).toContain(`-framerate ${SCROLL_VIDEO.fps}`);
        expect(args).toContain(`-g ${SCROLL_VIDEO.gop}`);
        expect(args.endsWith('/tmp/page.mp4')).toBe(true);
    });
});

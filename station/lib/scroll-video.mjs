/**
 * scroll-video.mjs
 *
 * Records a live page scrolling from top to bottom as an MP4, plus the
 * time each section reaches the top of the screen (the video's chapters).
 * The page is live while it records: animations, videos and sticky
 * headers play as a visitor would see them.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Settings             - frame rate, scroll speed, holds, quality
 * 2. scrollPlan()         - where the page sits on every frame
 * 3. chapterTimes()       - when each section reaches the top
 * 4. slowDownRate()       - how much to slow the page's clock
 * 5. ffmpegArgs()         - the encoder command line
 * 6. recordScrollVideo()  - scroll frame by frame, screenshot, encode
 *    setPageClock()       - in-page: slow down CSS animations and videos
 * ---------------------------------------------------------
 *
 * Why frame by frame, not a screen recording: a real-time recording in
 * headless Chrome gets 20 to 30 frames a second at 2x, and a fast scroll
 * at that rate judders. Here we place the page exactly where frame N
 * needs it, take a screenshot, and repeat, so every video is a smooth
 * 60 fps whatever the machine.
 *
 * Why we slow the page's clock: one frame takes 30 to 70 ms to shoot,
 * while a 60 fps frame lasts 16.7 ms. Left alone, animations would run
 * 2x to 4x too fast in the video. We measure the real time per frame and
 * slow CSS animations, transitions and <video> elements by the same
 * factor, so they play at their normal speed in the result. Animations
 * driven by JavaScript timers (GSAP, Lottie) still run faster: Chrome has
 * no switch for those outside its test-only virtual time.
 *
 * Needs ffmpeg with libx264 on the station (FFMPEG_PATH, or `ffmpeg` on
 * the PATH; `brew install ffmpeg` on a Mac).
 *
 * Used by: station/record-video.mjs
 * Tests: station/lib/scroll-video.test.mjs
 */

import { spawn } from 'node:child_process';

// ──────────────────────────────────────────────
// 1. Settings
// ──────────────────────────────────────────────
// speed is in CSS px per second at full speed. A 10,000 px page then
// takes about 12 s. maxSeconds caps very tall pages: past it the scroll
// gets faster instead of the video longer. rampSeconds eases in and out
// so the start and end don't jerk. gop = a keyframe every 0.25 s, so
// scrubbing with the mouse wheel lands on a frame quickly.
export const SCROLL_VIDEO = {
    fps: 60,
    speed: 900,
    holdStartSeconds: 1.5,
    holdEndSeconds: 1,
    rampSeconds: 0.6,
    maxSeconds: 60,
    jpegQuality: 90,
    crf: 22,
    gop: 15,
};

// ──────────────────────────────────────────────
// 2. scrollPlan()
// ──────────────────────────────────────────────
// Returns the scroll position (CSS px) for every frame: a still hold at
// the top, an eased scroll to the bottom, a still hold at the end.
// The speed profile is a trapezoid: it ramps up over rampSeconds, stays
// flat, then ramps down. With a flat speed V and ramps r, the distance
// covered is V * (T - r), which is how T (the scroll time) is found.
export function scrollPlan({
    scrollHeight,
    viewportHeight,
    fps = SCROLL_VIDEO.fps,
    speed = SCROLL_VIDEO.speed,
    holdStartSeconds = SCROLL_VIDEO.holdStartSeconds,
    holdEndSeconds = SCROLL_VIDEO.holdEndSeconds,
    rampSeconds = SCROLL_VIDEO.rampSeconds,
    maxSeconds = SCROLL_VIDEO.maxSeconds,
}) {
    const maxScroll = Math.max(0, Math.round(scrollHeight - viewportHeight));
    const holdStart = Math.round(holdStartSeconds * fps);
    const holdEnd = Math.round(holdEndSeconds * fps);
    const positions = Array(holdStart).fill(0);

    // A page that fits on one screen has nothing to scroll: the video is
    // the two holds only.
    if (maxScroll === 0) {
        positions.push(...Array(holdEnd).fill(0));
        return { positions, maxScroll, speed: 0, fps };
    }

    // Too tall for the time cap: go faster rather than longer.
    const scrollBudget = maxSeconds - holdStartSeconds - holdEndSeconds;
    let flatSpeed = speed;
    let ramp = rampSeconds;
    if (maxScroll / flatSpeed + ramp > scrollBudget) {
        flatSpeed = maxScroll / (scrollBudget - ramp);
    }
    // A short page would spend all its time ramping: shrink the ramps so
    // they never take more than half of the scroll.
    ramp = Math.min(ramp, maxScroll / flatSpeed);
    const scrollSeconds = maxScroll / flatSpeed + ramp;
    const scrollFrames = Math.max(1, Math.round(scrollSeconds * fps));

    for (let frame = 1; frame <= scrollFrames; frame++) {
        const t = (frame / scrollFrames) * scrollSeconds;
        positions.push(
            Math.min(maxScroll, distanceAt(t, flatSpeed, ramp, scrollSeconds)),
        );
    }
    // The last scroll frame must sit exactly at the bottom, whatever the
    // rounding, so the footer is fully in view during the end hold.
    positions[positions.length - 1] = maxScroll;
    positions.push(...Array(holdEnd).fill(maxScroll));

    return {
        positions: positions.map((y) => Math.round(y * 2) / 2),
        maxScroll,
        speed: flatSpeed,
        fps,
    };
}

// Distance covered after t seconds on the trapezoid speed profile.
function distanceAt(t, speed, ramp, total) {
    if (ramp === 0) return speed * t;
    const accel = speed / ramp;
    if (t <= ramp) return 0.5 * accel * t * t;
    const rampDistance = 0.5 * speed * ramp;
    if (t <= total - ramp) return rampDistance + speed * (t - ramp);
    const left = total - t;
    return speed * (total - ramp) - 0.5 * accel * left * left;
}

// ──────────────────────────────────────────────
// 3. chapterTimes()
// ──────────────────────────────────────────────
// For each section (anything with a `top` in CSS px), the first moment
// it reaches the top of the screen, from the scroll positions really
// recorded (the page can be shorter than planned). Sections that never
// reach the top, like a footer on the last screen, get the moment the
// scroll ends: that is when they are fully in view. The first section
// always starts at 0 so the hero chapter covers the opening hold.
export function chapterTimes(sections, recordedScroll, fps) {
    const lastY = recordedScroll.length ? Math.max(...recordedScroll) : 0;
    const endFrame = Math.max(0, recordedScroll.indexOf(lastY));

    return sections.map((section, index) => {
        if (index === 0) return { ...section, time: 0 };
        const target = Math.min(section.top, lastY);
        const frame = recordedScroll.findIndex((y) => y >= target - 1);
        const at = frame === -1 ? endFrame : frame;
        return { ...section, time: Math.round((at / fps) * 100) / 100 };
    });
}

// ──────────────────────────────────────────────
// 4. slowDownRate()
// ──────────────────────────────────────────────
// The page's clock rate that makes its animations play at normal speed
// in the video: video frame time / real time per frame. Never faster than
// real time, and never below 1/16 (Chrome's floor for <video> rates).
export function slowDownRate(realMsPerFrame, fps) {
    if (!(realMsPerFrame > 0)) return 1;
    const rate = 1000 / fps / realMsPerFrame;
    return Math.min(1, Math.max(0.0625, Math.round(rate * 1000) / 1000));
}

// ──────────────────────────────────────────────
// 5. ffmpegArgs()
// ──────────────────────────────────────────────
// JPEG frames come in on stdin at the target frame rate. yuv420p and
// faststart make the MP4 play in every browser and start before it has
// fully downloaded. The scale filter keeps both sides even, which
// yuv420p requires.
export function ffmpegArgs(file, settings = SCROLL_VIDEO) {
    return [
        '-y',
        '-loglevel',
        'error',
        '-f',
        'image2pipe',
        '-framerate',
        String(settings.fps),
        '-c:v',
        'mjpeg',
        '-i',
        '-',
        '-vf',
        'scale=trunc(iw/2)*2:trunc(ih/2)*2',
        '-c:v',
        'libx264',
        '-preset',
        'medium',
        '-crf',
        String(settings.crf),
        '-pix_fmt',
        'yuv420p',
        '-g',
        String(settings.gop),
        '-movflags',
        '+faststart',
        '-an',
        file,
    ];
}

// ──────────────────────────────────────────────
// 6. recordScrollVideo()
// ──────────────────────────────────────────────
// The page must already be open, cleaned up (consent, overlays) and at
// the top. `sections` are { top, ... } in CSS px; they come back with a
// `time` in seconds. Returns what the server needs to store the video.
export async function recordScrollVideo(page, file, options = {}) {
    const settings = { ...SCROLL_VIDEO, ...options.settings };
    const log = options.log ?? (() => {});
    const ffmpegPath =
        options.ffmpegPath ?? process.env.FFMPEG_PATH ?? 'ffmpeg';

    const { scrollHeight, viewportHeight } = await page.evaluate(() => ({
        scrollHeight: document.documentElement.scrollHeight,
        viewportHeight: innerHeight,
    }));
    const plan = scrollPlan({ scrollHeight, viewportHeight, ...settings });

    // CDP gives raw screenshots (no Playwright waits) and the Animation
    // domain, which sets the clock of every CSS animation and transition.
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Animation.enable');

    const encoder = spawn(ffmpegPath, ffmpegArgs(file, settings), {
        stdio: ['pipe', 'ignore', 'pipe'],
    });
    let encoderErrors = '';
    encoder.stderr.on('data', (chunk) => (encoderErrors += chunk));
    const finished = new Promise((resolve, reject) => {
        encoder.on('error', (error) =>
            reject(
                new Error(
                    `Could not start ffmpeg (${ffmpegPath}): ${error.message}. Install it (brew install ffmpeg) or set FFMPEG_PATH.`,
                ),
            ),
        );
        encoder.on('close', (code) =>
            code === 0
                ? resolve()
                : reject(
                      new Error(
                          `ffmpeg failed (${code}): ${encoderErrors.trim()}`,
                      ),
                  ),
        );
    });

    const recordedScroll = [];
    let rate = 1;
    const started = Date.now();
    let windowStart = Date.now();

    try {
        for (let frame = 0; frame < plan.positions.length; frame++) {
            // ── Place the page for this frame. `instant` overrides a site's
            // scroll-behavior: smooth, which would animate every jump.
            const scrollY = await page.evaluate((y) => {
                window.scrollTo({ top: y, behavior: 'instant' });
                return window.scrollY;
            }, plan.positions[frame]);
            recordedScroll.push(scrollY);

            const shot = await cdp.send('Page.captureScreenshot', {
                format: 'jpeg',
                quality: settings.jpegQuality,
                optimizeForSpeed: true,
            });
            if (!encoder.stdin.write(Buffer.from(shot.data, 'base64'))) {
                await new Promise((resolve) =>
                    encoder.stdin.once('drain', resolve),
                );
            }

            // ── Every half second of video, measure how slow shooting is
            // and slow the page's clock to match.
            if ((frame + 1) % 30 === 0) {
                const next = slowDownRate(
                    (Date.now() - windowStart) / 30,
                    settings.fps,
                );
                if (Math.abs(next - rate) > 0.02) {
                    rate = next;
                    await setPageClock(page, cdp, rate);
                }
                windowStart = Date.now();
            }
        }
    } finally {
        encoder.stdin.end();
        await setPageClock(page, cdp, 1).catch(() => {});
        await cdp.detach().catch(() => {});
    }
    await finished;

    const seconds = plan.positions.length / settings.fps;
    log(
        `scroll video: ${plan.positions.length} frames (${seconds.toFixed(1)} s) in ${((Date.now() - started) / 1000).toFixed(0)} s, page clock x${rate}`,
    );

    const viewport = page.viewportSize();
    return {
        path: file,
        fps: settings.fps,
        duration: Math.round(seconds * 100) / 100,
        css_width: viewport.width,
        css_height: viewport.height,
        scroll_height: scrollHeight,
        chapters: chapterTimes(
            options.sections ?? [],
            recordedScroll,
            settings.fps,
        ),
    };
}

// Slows (or restores) the page's clock: CSS animations and transitions
// through CDP, <video> elements through their playbackRate.
async function setPageClock(page, cdp, rate) {
    await cdp.send('Animation.setPlaybackRate', { playbackRate: rate });
    await page.evaluate((videoRate) => {
        document.querySelectorAll('video').forEach((video) => {
            video.playbackRate = videoRate;
        });
    }, rate);
}

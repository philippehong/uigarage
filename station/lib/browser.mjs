/**
 * browser.mjs
 *
 * Starts the browser the station captures with.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. launchBrowser() - Google Chrome when installed, else the Playwright
 *                      Chromium, and which one it got
 * 2. densityArgs()    - the launch flag that keeps videos at full size
 * ---------------------------------------------------------
 *
 * Why Chrome first: the Chromium that Playwright downloads has no H.264
 * or AAC decoder (licensing). Most sites ship their product videos as
 * H.264 MP4, so in that Chromium the video fails with "source not
 * supported" and its box is captured blank (GitHub's "Product
 * walkthrough"). Google Chrome plays them. The Mac mini station has
 * Chrome installed; a machine without it still captures, minus videos.
 *
 * Why the density flag: the station shoots at 2x (deviceScaleFactor 2).
 * Headless Chrome draws video frames on their own layer, and that layer
 * ignores the emulated 2x. Each video came out at half width and half
 * height in the top-left of its box, with blank space around it (Figma's
 * Vimeo panels). Telling Chrome the real screen density at launch draws
 * the video layer at 2x too.
 *
 * Used by: station/capture.mjs (main)
 * Tests: station/lib/browser.test.mjs
 */

// ──────────────────────────────────────────────
// 1. launchBrowser()
// ──────────────────────────────────────────────
// `chromium` is Playwright's browser type (passed in so tests can fake
// it). Returns { browser, channel } where channel is 'chrome' or
// 'chromium', so the run log says which one drew the masters.
// `density` must match the contexts' deviceScaleFactor.
export async function launchBrowser(chromium, log = () => {}, density = 1) {
    const args = densityArgs(density);
    try {
        const browser = await chromium.launch({ channel: 'chrome', args });
        return { browser, channel: 'chrome' };
    } catch (error) {
        log(
            `Google Chrome not available (${error.message.split('\n')[0]}), using Playwright Chromium: H.264 videos will be blank`,
        );
        const browser = await chromium.launch({ args });
        return { browser, channel: 'chromium' };
    }
}

// ──────────────────────────────────────────────
// 2. densityArgs()
// ──────────────────────────────────────────────
// No flag at 1x, where the video layer already matches the page.
export function densityArgs(density) {
    return density > 1 ? [`--force-device-scale-factor=${density}`] : [];
}

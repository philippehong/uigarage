/**
 * browser.mjs
 *
 * Starts the browser the station captures with.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. launchBrowser() - Google Chrome when installed, else the Playwright
 *                      Chromium, and which one it got
 * ---------------------------------------------------------
 *
 * Why Chrome first: the Chromium that Playwright downloads has no H.264
 * or AAC decoder (licensing). Most sites ship their product videos as
 * H.264 MP4, so in that Chromium the video fails with "source not
 * supported" and its box is captured blank (GitHub's "Product
 * walkthrough"). Google Chrome plays them. The Mac mini station has
 * Chrome installed; a machine without it still captures, minus videos.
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
export async function launchBrowser(chromium, log = () => {}) {
    try {
        const browser = await chromium.launch({ channel: 'chrome' });
        return { browser, channel: 'chrome' };
    } catch (error) {
        log(
            `Google Chrome not available (${error.message.split('\n')[0]}), using Playwright Chromium: H.264 videos will be blank`,
        );
        const browser = await chromium.launch();
        return { browser, channel: 'chromium' };
    }
}

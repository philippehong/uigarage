/**
 * consent.mjs
 *
 * Answers cookie consent pop-ups with DuckDuckGo's autoconsent, which
 * knows the common consent managers (OneTrust, Didomi, Sourcepoint...)
 * and clicks "reject" for us. Rejecting loads fewer trackers than
 * accepting, so the page is cleaner.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Package files      - content script and rules, read once
 * 2. CONSENT_CONFIG     - opt out, with heuristics on
 * 3. recordMessage()    - update our state from one autoconsent message
 *    consentSummary()   - the short result we log
 * 4. attachConsent()    - message bridge for one page; returns
 *                         injectAll(), waitForDone(), summary()
 * ---------------------------------------------------------
 *
 * How it works: a content script runs in each frame and sends messages
 * through a function we expose (autoconsentSendMessage). We reply by
 * calling autoconsentReceiveMessage in that frame. On "init" we send the
 * config and the rules, then it finds the pop-up and opts out.
 *
 * Used by: station/capture.mjs
 */

import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

// ──────────────────────────────────────────────
// 1. Package files
// ──────────────────────────────────────────────
// The package does not export dist/ and rules/, so we find its folder from
// the main entry (.../autoconsent/dist/autoconsent.cjs.js) and read them.
const require = createRequire(import.meta.url);
const packageDir = require
    .resolve('@duckduckgo/autoconsent')
    .replace(/dist\/[^/]+$/, '');
const CONTENT_SCRIPT = readFileSync(
    `${packageDir}dist/autoconsent.playwright.js`,
    'utf8',
);
const RULES = JSON.parse(readFileSync(`${packageDir}rules/rules.json`, 'utf8'));

// ──────────────────────────────────────────────
// 2. CONSENT_CONFIG
// ──────────────────────────────────────────────
export const CONSENT_CONFIG = {
    enabled: true,
    autoAction: 'optOut',
    disabledCmps: [],
    enablePrehide: true,
    enableCosmeticRules: true,
    enableGeneratedRules: true,
    enableHeuristicDetection: true,
    heuristicMode: 'reject',
    detectRetries: 20,
    logs: {
        lifecycle: false,
        rulesteps: false,
        detectionsteps: false,
        evals: false,
        errors: false,
        messages: false,
        waits: false,
    },
};

// ──────────────────────────────────────────────
// 3. recordMessage()
// ──────────────────────────────────────────────
// Kept pure so the message handling can be tested without a browser.
export function newConsentState() {
    return {
        detected: null,
        popupFound: false,
        result: null,
        done: false,
        errors: [],
    };
}

export function recordMessage(state, message) {
    switch (message.type) {
        case 'cmpDetected':
            state.detected ??= message.cmp;
            break;
        case 'popupFound':
            state.popupFound = true;
            state.detected ??= message.cmp;
            break;
        case 'optOutResult':
            state.result = message.result ? 'rejected' : 'failed';
            break;
        case 'autoconsentDone':
            state.done = true;
            break;
        case 'autoconsentError':
            state.errors.push(
                String(
                    message.details?.msg ?? message.details ?? 'error',
                ).slice(0, 200),
            );
            break;
    }
    return state;
}

export function consentSummary(state) {
    return {
        cmp: state.detected,
        popupFound: state.popupFound,
        result: state.result ?? (state.detected ? 'pending' : 'none_found'),
        errors: state.errors.slice(0, 5),
    };
}

// ──────────────────────────────────────────────
// 4. attachConsent()
// ──────────────────────────────────────────────
// Call before page.goto(): the binding must exist before the content
// script runs. injectAll() after load covers frames that were already
// there; framenavigated covers the ones that come later.
export async function attachConsent(page) {
    const state = newConsentState();

    await page.exposeBinding(
        'autoconsentSendMessage',
        async ({ frame }, message) => {
            const send = (reply) =>
                frame
                    .evaluate(
                        `window.autoconsentReceiveMessage && autoconsentReceiveMessage(${JSON.stringify(reply)})`,
                    )
                    .catch(() => {});

            if (message.type === 'init') {
                await send({
                    type: 'initResp',
                    config: CONSENT_CONFIG,
                    rules: { autoconsent: RULES.autoconsent },
                });
                return;
            }
            if (message.type === 'eval') {
                // Some rules call the consent manager's own API in the page.
                let result = false;
                try {
                    result = await frame.evaluate(message.code);
                } catch {
                    // The frame went away; autoconsent treats false as "no".
                }
                await send({ id: message.id, type: 'evalResp', result });
                return;
            }
            recordMessage(state, message);
        },
    );

    const inject = (frame) => frame.evaluate(CONTENT_SCRIPT).catch(() => {});
    page.on('framenavigated', inject);

    return {
        injectAll: async () => {
            await Promise.all(page.frames().map(inject));
        },
        // Gives autoconsent time to click through a pop-up it found. With
        // nothing found after 3 s there is most likely no pop-up at all.
        waitForDone: async (ms = 8000) => {
            const start = Date.now();
            while (Date.now() - start < ms) {
                if (state.done || state.result) return;
                if (
                    !state.detected &&
                    !state.popupFound &&
                    Date.now() - start > 3000
                ) {
                    return;
                }
                await new Promise((resolve) => setTimeout(resolve, 250));
            }
        },
        summary: () => consentSummary(state),
    };
}

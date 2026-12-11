/**
 * blocking.mjs
 *
 * Blocks ads, trackers, cookie notices, social widgets and support chats
 * while the station captures a page, so the masters show the site and not
 * the noise around it.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. FILTER_LISTS         - public lists the engine is built from
 * 2. Chat widgets         - script hosts we block, containers we hide
 *    chatFilterRules()    - the chat hosts written as filter rules
 *    chatHideCss()        - CSS that hides chat containers
 * 3. loadBlocker()        - engine from the disk cache, or a new one
 *    buildEngine()        - download the lists and compile them
 * 4. attachBlocking()     - turn blocking on for one page, count blocks
 * ---------------------------------------------------------
 *
 * Why Ghostery: it reads the same lists as uBlock Origin, is free, and
 * needs no API key. Compiling the lists takes a few seconds, so the
 * compiled engine is saved to disk and reused for a day.
 * Consent pop-ups are answered by consent.mjs, not here.
 *
 * Used by: station/capture.mjs
 */

import { mkdir, readFile, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { PlaywrightBlocker } from '@ghostery/adblocker-playwright';

// ──────────────────────────────────────────────
// 1. FILTER_LISTS
// ──────────────────────────────────────────────
// EasyList: ads. EasyPrivacy: trackers. Fanboy Cookiemonster: cookie
// notices. Fanboy Annoyance: pop-ups and overlays. Fanboy Social: share
// and follow widgets.
export const FILTER_LISTS = [
    'https://easylist.to/easylist/easylist.txt',
    'https://easylist.to/easylist/easyprivacy.txt',
    'https://secure.fanboy.co.nz/fanboy-cookiemonster.txt',
    'https://secure.fanboy.co.nz/fanboy-annoyance.txt',
    'https://easylist.to/easylist/fanboy-social.txt',
];

// ──────────────────────────────────────────────
// 2. Chat widgets
// ──────────────────────────────────────────────
// The lists above do not cover support chats, so we keep our own list.
// Blocking the script stops the widget from loading at all; the CSS hides
// any container the site renders itself.
export const CHAT_SCRIPT_DOMAINS = [
    // Intercom
    'widget.intercom.io',
    'js.intercomcdn.com',
    'api-iam.intercom.io',
    // Drift
    'js.driftt.com',
    'js.drift.com',
    // HubSpot chat
    'js.usemessages.com',
    // Crisp
    'client.crisp.chat',
    // Zendesk
    'static.zdassets.com',
    'ekr.zdassets.com',
    // Tawk
    'embed.tawk.to',
    // LiveChat
    'cdn.livechatinc.com',
    'secure.livechatinc.com',
    // Tidio
    'code.tidio.co',
    'widget-v4.tidiochat.com',
];

export const CHAT_HIDE_SELECTORS = [
    '#intercom-container',
    '#intercom-frame',
    '.intercom-lightweight-app',
    '.intercom-launcher',
    '#drift-widget-container',
    '#drift-frame-controller',
    '#drift-frame-chat',
    '#drift-widget',
    '#hubspot-messages-iframe-container',
    '.crisp-client',
    '#crisp-chatbox',
    'iframe#launcher',
    '#webWidget',
    'iframe[title*="Messaging window" i]',
    'iframe[title*="Zendesk" i]',
    'iframe[title*="chat widget" i]',
    '#chat-widget-container',
    '#livechat-compact-container',
    '#tidio-chat',
    '#tidio-chat-iframe',
];

// "||host^" is the filter syntax for "any request to this host".
export function chatFilterRules() {
    return CHAT_SCRIPT_DOMAINS.map((domain) => `||${domain}^`).join('\n');
}

export function chatHideCss() {
    return `${CHAT_HIDE_SELECTORS.join(',\n')} { display: none !important; visibility: hidden !important; }`;
}

// ──────────────────────────────────────────────
// 3. loadBlocker()
// ──────────────────────────────────────────────
// The engine is rebuilt once a day, so list updates reach us without
// slowing every run. `build` and `restore` can be swapped in tests so no
// list is downloaded.
const CACHE_MAX_AGE_MS = 24 * 60 * 60 * 1000;

export async function loadBlocker(
    cacheDir,
    {
        build = buildEngine,
        restore = (bytes) => PlaywrightBlocker.deserialize(bytes),
    } = {},
) {
    const cacheFile = join(cacheDir, 'ghostery-engine.bin');

    try {
        const info = await stat(cacheFile);
        if (Date.now() - info.mtimeMs < CACHE_MAX_AGE_MS) {
            return restore(new Uint8Array(await readFile(cacheFile)));
        }
    } catch {
        // No cache yet, or it cannot be read: build a new engine below.
    }

    const engine = await build();
    await mkdir(cacheDir, { recursive: true });
    await writeFile(cacheFile, engine.serialize());
    return engine;
}

export async function buildEngine() {
    const lists = await Promise.all(
        FILTER_LISTS.map(async (url) => {
            const response = await fetch(url, {
                signal: AbortSignal.timeout(30000),
            });
            if (!response.ok) {
                throw new Error(
                    `Filter list ${url} returned ${response.status}`,
                );
            }
            return response.text();
        }),
    );

    return PlaywrightBlocker.parse([...lists, chatFilterRules()].join('\n'), {
        enableCompression: true,
        loadNetworkFilters: true,
        loadCosmeticFilters: true,
    });
}

// ──────────────────────────────────────────────
// 4. attachBlocking()
// ──────────────────────────────────────────────
// Ghostery aborts a blocked request with BLOCKED_BY_CLIENT, so counting
// those failures gives a per-page count for the log. The chat CSS is added
// as soon as the document exists, before any widget can paint.
export async function attachBlocking(page, blocker) {
    const stats = { blockedRequests: 0 };

    page.on('requestfailed', (request) => {
        if (
            (request.failure()?.errorText ?? '').includes('BLOCKED_BY_CLIENT')
        ) {
            stats.blockedRequests++;
        }
    });

    await blocker.enableBlockingInPage(page);
    await page.addInitScript((css) => {
        const add = () => {
            if (document.getElementById('uig-chat-hide')) return;
            const style = document.createElement('style');
            style.id = 'uig-chat-hide';
            style.textContent = css;
            (document.head ?? document.documentElement).append(style);
        };
        if (document.documentElement) add();
        document.addEventListener('DOMContentLoaded', add);
    }, chatHideCss());

    return stats;
}

/**
 * copy-to-ai tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Clipboard path   - image and JSON in one item
 * 2. Fallbacks        - no ClipboardItem, permission denied
 * 3. fileBaseName()   - names from the source URL
 * 4. downloadSectionImage() - PNG, or the AVIF when the canvas fails
 * ---------------------------------------------------------
 */

import { describe, expect, it, vi } from 'vitest';
import {
    copySectionToAi,
    downloadSectionImage,
    fileBaseName,
} from '@/lib/copy-to-ai';
import type { CopyEnv } from '@/lib/copy-to-ai';
import type { CopyPayload } from '@/types/public';

const payload: CopyPayload = {
    uigarage: 'section',
    version: 1,
    website: {
        name: 'Acme',
        domain: 'acme.test',
        industry: 'Fintech',
        styles: ['Modern'],
    },
    page: {
        title: 'Pricing',
        type: 'Pricing',
        url: 'https://acme.test/pricing',
    },
    section: {
        type: 'Pricing table',
        title: 'Plans',
        description: null,
        position: 4,
        layout_notes: null,
        palette: ['#FFFFFF'],
        styles: [],
        keywords: [],
        structured_data: null,
    },
    source: 'http://localhost:8090/sites/acme/pricing#pricing-table',
    image: { device: 'desktop', width: 1440, height: 860 },
};

function makeEnv(overrides: Partial<CopyEnv> = {}): CopyEnv & {
    downloads: string[];
    items: Record<string, unknown>[];
} {
    const downloads: string[] = [];
    const items: Record<string, unknown>[] = [];

    return {
        downloads,
        items,
        write: vi.fn(async () => undefined),
        makeItem: (record) => {
            items.push(record);

            return record as unknown as ClipboardItem;
        },
        toPng: async () => new Blob(['png'], { type: 'image/png' }),
        download: (_blob, name) => downloads.push(name),
        ...overrides,
    };
}

// ──────────────────────────────────────────────
// 1. Clipboard path
// ──────────────────────────────────────────────
describe('copySectionToAi', () => {
    it('writes the PNG and the JSON in one clipboard item', async () => {
        const env = makeEnv();

        const result = await copySectionToAi('/img.avif', payload, env);

        expect(result).toEqual({ status: 'copied' });
        expect(Object.keys(env.items[0])).toEqual(['image/png', 'text/plain']);
        const text = await (env.items[0]['text/plain'] as Blob).text();
        expect(JSON.parse(text)).toEqual(payload);
        expect(env.downloads).toEqual([]);
    });

    // ──────────────────────────────────────────────
    // 2. Fallbacks
    // ──────────────────────────────────────────────
    it('downloads both files when the browser cannot copy images', async () => {
        const env = makeEnv({ write: null, makeItem: null });

        const result = await copySectionToAi('/img.avif', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'unsupported' });
        expect(env.downloads).toEqual([
            'acme-pricing-pricing-table.png',
            'acme-pricing-pricing-table.json',
        ]);
    });

    it('downloads both files when the clipboard is blocked', async () => {
        const env = makeEnv({
            write: vi.fn(async () => {
                throw new DOMException('denied', 'NotAllowedError');
            }),
        });

        const result = await copySectionToAi('/img.avif', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'blocked' });
        expect(env.downloads).toHaveLength(2);
    });
});

// ──────────────────────────────────────────────
// 3. fileBaseName()
// ──────────────────────────────────────────────
describe('fileBaseName', () => {
    it('joins website, page and section slugs', () => {
        expect(fileBaseName(payload)).toBe('acme-pricing-pricing-table');
    });
});

// ──────────────────────────────────────────────
// 4. downloadSectionImage()
// ──────────────────────────────────────────────
describe('downloadSectionImage', () => {
    it('saves only the PNG, named after the section', async () => {
        const env = makeEnv();

        await downloadSectionImage('/img.avif', payload, env);

        expect(env.downloads).toEqual(['acme-pricing-pricing-table.png']);
    });

    it('saves the AVIF as served when the PNG cannot be made', async () => {
        const env = makeEnv({
            toPng: async () => {
                throw new Error('tainted canvas');
            },
        });
        const fetchMock = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValue(new Response('avif'));

        await downloadSectionImage('/img.avif', payload, env);

        expect(fetchMock).toHaveBeenCalledWith('/img.avif');
        expect(env.downloads).toEqual(['acme-pricing-pricing-table.avif']);
        fetchMock.mockRestore();
    });
});

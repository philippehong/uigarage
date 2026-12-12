/**
 * section-copy tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. copyPromptText()   - text only, .md download as the fallback
 * 2. copySectionImage() - PNG only, download as the fallback
 * 3. fileBaseName()   - names from the source URL
 * 4. downloadSectionImage() - PNG, or the AVIF when the canvas fails
 * ---------------------------------------------------------
 */

import { describe, expect, it, vi } from 'vitest';
import {
    copyPromptText,
    copySectionImage,
    downloadSectionImage,
    fileBaseName,
} from '@/lib/section-copy';
import type { CopyEnv } from '@/lib/section-copy';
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
        writeText: vi.fn(async () => undefined),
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
// 1. copyPromptText()
// ──────────────────────────────────────────────
describe('copyPromptText', () => {
    it('copies the prompt as plain text, with no image beside it', async () => {
        const env = makeEnv();

        const result = await copyPromptText('Rebuild this', payload, env);

        expect(result).toEqual({ status: 'copied' });
        expect(env.writeText).toHaveBeenCalledWith('Rebuild this');
        expect(env.items).toEqual([]);
        expect(env.downloads).toEqual([]);
    });

    it('downloads the prompt when the clipboard is blocked', async () => {
        const env = makeEnv({
            writeText: vi.fn(async () => {
                throw new DOMException('denied', 'NotAllowedError');
            }),
        });

        const result = await copyPromptText('Rebuild this', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'blocked' });
        expect(env.downloads).toEqual(['acme-pricing-pricing-table-prompt.md']);
    });

    it('downloads the prompt when there is no clipboard', async () => {
        const env = makeEnv({ writeText: null });

        const result = await copyPromptText('Rebuild this', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'unsupported' });
    });
});

// ──────────────────────────────────────────────
// 2. copySectionImage()
// ──────────────────────────────────────────────
describe('copySectionImage', () => {
    it('writes only the PNG to the clipboard', async () => {
        const env = makeEnv();

        const result = await copySectionImage('/img.avif', payload, env);

        expect(result).toEqual({ status: 'copied' });
        expect(Object.keys(env.items[0])).toEqual(['image/png']);
        expect(env.downloads).toEqual([]);
    });

    it('downloads the PNG when the browser cannot copy images', async () => {
        const env = makeEnv({ write: null, makeItem: null });

        const result = await copySectionImage('/img.avif', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'unsupported' });
        expect(env.downloads).toEqual(['acme-pricing-pricing-table.png']);
    });

    it('downloads the PNG when the clipboard is blocked', async () => {
        const env = makeEnv({
            write: vi.fn(async () => {
                throw new DOMException('denied', 'NotAllowedError');
            }),
        });

        const result = await copySectionImage('/img.avif', payload, env);

        expect(result).toEqual({ status: 'downloaded', reason: 'blocked' });
        expect(env.downloads).toHaveLength(1);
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

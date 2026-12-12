/**
 * DownloadImageButton tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Mocks    - the download helper and the toast
 * 2. Behaviour - accessible name, download call, failure toast
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import DownloadImageButton from '@/components/public/download-image-button';
import type { CopyPayload } from '@/types/public';

// ──────────────────────────────────────────────
// 1. Mocks
// ──────────────────────────────────────────────
const { download, toastError } = vi.hoisted(() => ({
    download: vi.fn(),
    toastError: vi.fn(),
}));

vi.mock('@/lib/section-copy', () => ({ downloadSectionImage: download }));
vi.mock('sonner', () => ({ toast: { error: toastError } }));

const payload = { source: '/sites/acme/home#hero' } as unknown as CopyPayload;

beforeEach(() => {
    download.mockReset();
    toastError.mockReset();
});

// ──────────────────────────────────────────────
// 2. Behaviour
// ──────────────────────────────────────────────
describe('DownloadImageButton', () => {
    it('names the section and downloads its image', async () => {
        download.mockResolvedValue(undefined);
        render(
            <DownloadImageButton
                imageUrl="/hero.avif"
                payload={payload}
                label="Hero"
            />,
        );

        fireEvent.click(
            screen.getByRole('button', { name: 'Download Hero image' }),
        );

        await waitFor(() =>
            expect(download).toHaveBeenCalledWith('/hero.avif', payload),
        );
        expect(toastError).not.toHaveBeenCalled();
    });

    it('says so when the download fails', async () => {
        download.mockRejectedValue(new Error('offline'));
        render(
            <DownloadImageButton
                imageUrl="/hero.avif"
                payload={payload}
                label="Hero"
            />,
        );

        fireEvent.click(screen.getByRole('button'));

        await waitFor(() =>
            expect(toastError).toHaveBeenCalledWith(
                'The image could not be downloaded. Try again.',
            ),
        );
    });
});

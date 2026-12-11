/**
 * FullPageDownloadButton tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Calls the download with the device and label
 * 2. Shows a toast when it fails
 * ---------------------------------------------------------
 */

import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import FullPageDownloadButton from '@/components/public/full-page-download-button';
import type { PageDevice } from '@/types/public';

const { download, toastError } = vi.hoisted(() => ({
    download: vi.fn(),
    toastError: vi.fn(),
}));

vi.mock('@/lib/full-page-image', () => ({ downloadFullPage: download }));
vi.mock('sonner', () => ({ toast: { error: toastError } }));

beforeEach(() => {
    download.mockReset();
    toastError.mockReset();
});

const device: PageDevice = {
    device: 'desktop',
    label: 'Desktop',
    width: 1440,
    height: 3000,
    tiles: [{ src: '/t1.webp', top: 0, height: 3000 }],
};

describe('FullPageDownloadButton', () => {
    // ──────────────────────────────────────────────
    // 1. Download
    // ──────────────────────────────────────────────
    it('downloads the current device', async () => {
        download.mockResolvedValue(undefined);
        render(
            <FullPageDownloadButton device={device} label="GitHub home page" />,
        );

        fireEvent.click(
            screen.getByRole('button', {
                name: 'Download the full desktop page',
            }),
        );

        await waitFor(() =>
            expect(download).toHaveBeenCalledWith(device, 'GitHub home page'),
        );
        expect(toastError).not.toHaveBeenCalled();
    });

    // ──────────────────────────────────────────────
    // 2. Failure
    // ──────────────────────────────────────────────
    it('shows a toast when it fails', async () => {
        download.mockRejectedValue(new Error('CORS'));
        render(
            <FullPageDownloadButton device={device} label="GitHub home page" />,
        );

        fireEvent.click(screen.getByRole('button'));

        await waitFor(() => expect(toastError).toHaveBeenCalled());
    });
});

/**
 * FullPageDownloadButton tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Calls the download with the device and label
 * 2. Shows a toast when it fails
 * 3. Pro: follows the clean HD link, no stitching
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
    tiles: [{ src: '/t1.avif', top: 0, height: 3000 }],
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

    // ──────────────────────────────────────────────
    // 3. Pro
    // ──────────────────────────────────────────────
    it('follows the clean HD link for Pro instead of stitching', () => {
        const click = vi
            .spyOn(HTMLAnchorElement.prototype, 'click')
            .mockImplementation(function (this: HTMLAnchorElement) {
                expect(this.getAttribute('href')).toBe(
                    '/downloads/pages/12/desktop',
                );
            });
        render(
            <FullPageDownloadButton
                device={{ ...device, download: '/downloads/pages/12/desktop' }}
                label="GitHub home page"
            />,
        );

        fireEvent.click(screen.getByRole('button'));

        expect(click).toHaveBeenCalledTimes(1);
        expect(download).not.toHaveBeenCalled();
        click.mockRestore();
    });
});

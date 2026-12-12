/**
 * SocialPreview
 *
 * The "Social preview" card on the page view (spec 006, US6): the page's
 * Open Graph image, title and description, laid out like a link shared in
 * a chat or a social post. Free for everyone. Shows nothing when the page
 * has no social data. Hovering the image shows a small download icon
 * (Philippe, 2026-12-11); on touch screens the icon is always shown.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SocialPreview - heading, image, domain, title, description
 * 2. shareImageName - file name for the downloaded image
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Presenters\PageDetailPresenter::social()
 */

import { Download } from 'lucide-react';
import { useId } from 'react';
import { cn } from '@/lib/utils';
import type { PageSocial } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SocialPreview
// ──────────────────────────────────────────────
// width and height on the image reserve its space, so the card does not
// jump when the image arrives.
export default function SocialPreview({
    social,
    className,
}: {
    social: PageSocial | null;
    className?: string;
}) {
    // The page view draws it twice (header on desktop, under the
    // screenshot on phones), so each copy needs its own heading id.
    const headingId = useId();

    if (!social) {
        return null;
    }

    return (
        <section
            aria-labelledby={headingId}
            className={cn('grid gap-2', className)}
        >
            <h2 id={headingId} className="text-caption text-ink-muted">
                Social preview
            </h2>
            <div className="overflow-hidden rounded-lg border border-line bg-surface">
                {social.image ? (
                    <div className="group relative">
                        <img
                            src={social.image.src}
                            width={social.image.width}
                            height={social.image.height}
                            alt={
                                social.title
                                    ? `Share image: ${social.title}`
                                    : 'Share image'
                            }
                            loading="lazy"
                            className="block h-auto w-full border-b border-line"
                        />
                        {/* The image is on our own domain, so a plain link
                            with download saves it, no script needed. With a
                            mouse it fades in on hover or keyboard focus. */}
                        <a
                            href={social.image.src}
                            download={shareImageName(
                                social.domain,
                                social.image.src,
                            )}
                            aria-label="Download share image"
                            title="Download share image"
                            className="absolute top-3 right-3 inline-flex size-9 items-center justify-center rounded-pill border border-line bg-surface text-ink shadow-rest transition-opacity duration-150 hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:ring-offset-2 focus-visible:outline-none active:scale-[0.97] pointer-fine:opacity-0 pointer-fine:group-hover:opacity-100 pointer-fine:focus-visible:opacity-100"
                        >
                            <Download
                                aria-hidden="true"
                                strokeWidth={1.75}
                                className="size-4"
                            />
                        </a>
                    </div>
                ) : null}
                <div className="grid gap-1 p-4">
                    <p className="text-caption text-ink-muted">
                        {social.domain}
                    </p>
                    {social.title ? (
                        <p className="text-label text-ink">{social.title}</p>
                    ) : null}
                    {social.description ? (
                        <p className="line-clamp-3 text-small text-ink-muted">
                            {social.description}
                        </p>
                    ) : null}
                </div>
            </div>
        </section>
    );
}

// ──────────────────────────────────────────────
// 2. shareImageName
// ──────────────────────────────────────────────
// "stripe.com" and ".../og.avif" give "stripe-com-share-image.avif", so
// the saved file says which site it came from.
export function shareImageName(domain: string, src: string): string {
    const extension = src.split('?')[0].split('.').pop() ?? 'avif';
    const site = domain.toLowerCase().replace(/[^a-z0-9]+/g, '-');

    return `${site}-share-image.${extension}`;
}

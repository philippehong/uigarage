/**
 * SocialPreview
 *
 * The "Social preview" card on the page view (spec 006, US6): the page's
 * Open Graph image, title and description, laid out like a link shared in
 * a chat or a social post. Free for everyone. Shows nothing when the page
 * has no social data.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. SocialPreview - heading, image, domain, title, description
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Presenters\PageDetailPresenter::social()
 */

import type { PageSocial } from '@/types/public';

// ──────────────────────────────────────────────
// 1. SocialPreview
// ──────────────────────────────────────────────
// width and height on the image reserve its space, so the card does not
// jump when the image arrives.
export default function SocialPreview({
    social,
}: {
    social: PageSocial | null;
}) {
    if (!social) {
        return null;
    }

    return (
        <section aria-labelledby="social-preview" className="grid gap-2">
            <h2 id="social-preview" className="text-caption text-ink-muted">
                Social preview
            </h2>
            <div className="overflow-hidden rounded-lg border border-line bg-surface">
                {social.image ? (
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

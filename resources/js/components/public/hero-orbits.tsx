/**
 * HeroOrbits displays published collection artwork around the home search.
 * 1. HeroOrbits chooses site icons or cover crops and spaces them around the hero.
 * The home hero styles in app.css control placement, masking, and reduced motion.
 */
import type { CSSProperties } from 'react';
import type { SiteCard } from '@/types/public';

export default function HeroOrbits({
    sites,
    variant,
    screenshots,
}: {
    sites: SiteCard[];
    screenshots?: string[];
    variant: 'logos' | 'screenshots';
}) {
    // Reuse the public card media already on the page to avoid another request for data.
    const sources =
        variant === 'screenshots' && screenshots
            ? screenshots
            : sites.flatMap((site) => {
                  const src = variant === 'logos' ? site.icon : site.image?.src;
                  return src ? [src] : [];
              });
    const images = [...new Set(sources)];
    if (!images.length) return null;

    // Alternate unique images between rings so smaller collections stay balanced.
    const rings = [
        images.filter((_, i) => i % 2 === 0),
        images.filter((_, i) => i % 2 === 1),
    ];

    // Offset the outer circle by half a step so the two rings start staggered.
    return (
        <div
            aria-hidden="true"
            className="hero-orbits pointer-events-none absolute inset-0"
            data-variant={variant}
        >
            {rings.map(
                (cards, ring) =>
                    cards.length > 0 && (
                        <div key={ring} className="hero-orbit" data-ring={ring}>
                            {cards.map((src, index) => (
                                <div
                                    key={src}
                                    className="hero-satellite"
                                    style={
                                        {
                                            '--angle':
                                                ((index + ring / 2) * 360) /
                                                    cards.length +
                                                'deg',
                                            '--tilt':
                                                ((index * 7 + ring * 3) % 17) -
                                                8 +
                                                'deg',
                                        } as CSSProperties
                                    }
                                >
                                    <img
                                        src={src}
                                        alt=""
                                        width={128}
                                        height={80}
                                        draggable={false}
                                        decoding="async"
                                        fetchPriority="low"
                                        onError={(event) => {
                                            event.currentTarget.style.visibility =
                                                'hidden';
                                        }}
                                        onLoad={(event) => {
                                            event.currentTarget.style.visibility =
                                                '';
                                        }}
                                    />
                                </div>
                            ))}
                        </div>
                    ),
            )}
        </div>
    );
}

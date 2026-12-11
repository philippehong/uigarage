// @vitest-environment node
/**
 * robots.test
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. parseRobots() - group choice and empty rules
 * 2. isAllowed()   - prefixes, wildcards, "$" anchor, longest match
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import { isAllowed, parseRobots } from './robots.mjs';

// ──────────────────────────────────────────────
// 1. parseRobots()
// ──────────────────────────────────────────────
describe('parseRobots', () => {
    it('keeps only the rules of the "*" group', () => {
        const rules = parseRobots(
            [
                'User-agent: Googlebot',
                'Disallow: /google-only',
                '',
                'User-agent: *',
                'Disallow: /private # comment',
            ].join('\n'),
        );

        expect(rules).toEqual([{ allow: false, path: '/private' }]);
    });

    it('prefers a group named uigarage over the "*" group', () => {
        const rules = parseRobots(
            [
                'User-agent: *',
                'Disallow: /',
                '',
                'User-agent: UIGarage',
                'Disallow: /admin',
            ].join('\n'),
        );

        expect(rules).toEqual([{ allow: false, path: '/admin' }]);
    });

    it('shares rules between consecutive agent lines', () => {
        const rules = parseRobots(
            ['User-agent: bingbot', 'User-agent: *', 'Disallow: /tmp'].join(
                '\n',
            ),
        );

        expect(rules).toEqual([{ allow: false, path: '/tmp' }]);
    });

    it('drops an empty Disallow, which means allow everything', () => {
        expect(parseRobots('User-agent: *\nDisallow:')).toEqual([]);
    });
});

// ──────────────────────────────────────────────
// 2. isAllowed()
// ──────────────────────────────────────────────
describe('isAllowed', () => {
    it('allows everything when there are no rules', () => {
        expect(isAllowed([], '/pricing')).toBe(true);
    });

    it('blocks paths under a disallowed prefix', () => {
        const rules = [{ allow: false, path: '/admin' }];

        expect(isAllowed(rules, '/admin/users')).toBe(false);
        expect(isAllowed(rules, '/pricing')).toBe(true);
    });

    it('lets the longest matching rule win', () => {
        const rules = [
            { allow: false, path: '/' },
            { allow: true, path: '/pricing' },
        ];

        expect(isAllowed(rules, '/pricing')).toBe(true);
        expect(isAllowed(rules, '/about')).toBe(false);
    });

    it('supports "*" wildcards and a trailing "$" anchor', () => {
        const rules = [
            { allow: false, path: '/*.pdf$' },
            { allow: false, path: '/exact$' },
        ];

        expect(isAllowed(rules, '/docs/guide.pdf')).toBe(false);
        expect(isAllowed(rules, '/docs/guide.pdf.html')).toBe(true);
        expect(isAllowed(rules, '/exact')).toBe(false);
        expect(isAllowed(rules, '/exactly')).toBe(true);
    });

    it('treats a "$" inside the path as a plain character', () => {
        const rules = [{ allow: false, path: '/a$b' }];

        expect(isAllowed(rules, '/a$b/c')).toBe(false);
        expect(isAllowed(rules, '/a')).toBe(true);
    });
});

/**
 * pickLayout tests
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Public pages get the site header, including sections/ and fonts/
 * 2. Auth, Account and the fallback
 * ---------------------------------------------------------
 */

import { describe, expect, it } from 'vitest';
import AccountLayout from '@/layouts/account-layout';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import { pickLayout } from '@/layouts/pick-layout';
import PublicLayout from '@/layouts/public-layout';

describe('pickLayout', () => {
    it.each([
        'home',
        'pricing',
        'pages/index',
        'sites/show',
        'sections/index',
        'fonts/show',
        'pro/welcome',
        'saved/index',
        'mcp/setup',
    ])('puts %s in the public layout', (name) => {
        expect(pickLayout(name)).toBe(PublicLayout);
    });

    it('keeps auth, account and other pages on their own layouts', () => {
        expect(pickLayout('auth/login')).toBe(AuthLayout);
        expect(pickLayout('settings/profile')).toEqual([
            PublicLayout,
            AccountLayout,
        ]);
        expect(pickLayout('something/else')).toBe(AppLayout);
    });
});

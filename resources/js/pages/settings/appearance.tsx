/**
 * Account > Appearance
 *
 * Light, dark or system theme. The choice is kept in the browser.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Appearance - one card with the theme tabs
 * ---------------------------------------------------------
 *
 * Layout: layouts/account-layout.tsx (inside PublicLayout)
 */

import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import { AccountCard } from '@/layouts/account-layout';

export default function Appearance() {
    return (
        <>
            <Head title="Appearance" />

            <AccountCard
                title="Appearance"
                description="Light, dark, or follow your device."
            >
                <div>
                    <AppearanceTabs />
                </div>
            </AccountCard>
        </>
    );
}

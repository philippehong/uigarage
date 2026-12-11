/**
 * Account > Profile
 *
 * Name and email (approved Account design), the email check note, and
 * Delete account.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Profile - Profile card (form) and the Delete account card
 * ---------------------------------------------------------
 *
 * Layout: layouts/account-layout.tsx (inside PublicLayout)
 * Data source: App\Http\Controllers\Settings\ProfileController
 */

import { Form, Head, usePage } from '@inertiajs/react';
/* @chisel-email-verification */
import { Link } from '@inertiajs/react';
/* @end-chisel-email-verification */
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { AccountCard } from '@/layouts/account-layout';
import type { Auth } from '@/types';
/* @chisel-email-verification */
import { send } from '@/routes/verification';
/* @end-chisel-email-verification */

type PageProps = {
    auth: Auth;
};

export default function Profile(
    /* @chisel-email-verification */
    {
        mustVerifyEmail,
        status,
    }: {
        mustVerifyEmail: boolean;
        status?: string;
    },
    /* @end-chisel-email-verification */
) {
    const { auth } = usePage<PageProps>().props;

    // Name and email side by side from tablet up (approved Account
    // design). Save is a quiet pill: the page has no loud action.
    return (
        <>
            <Head title="Profile" />

            <AccountCard title="Profile">
                <Form
                    {...ProfileController.update.form()}
                    options={{
                        preserveScroll: true,
                    }}
                    className="grid gap-5"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="name">Name</Label>
                                    <Input
                                        id="name"
                                        defaultValue={auth.user.name}
                                        name="name"
                                        required
                                        autoComplete="name"
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                <div className="grid content-start gap-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        defaultValue={auth.user.email}
                                        name="email"
                                        required
                                        autoComplete="username"
                                    />
                                    <InputError message={errors.email} />
                                </div>
                            </div>

                            {/* @chisel-email-verification */}
                            {mustVerifyEmail &&
                                auth.user.email_verified_at === null && (
                                    <div className="grid gap-1 text-small text-ink-muted">
                                        <p>
                                            Your email is not confirmed yet.{' '}
                                            <Link
                                                href={send()}
                                                as="button"
                                                className="text-ink underline underline-offset-4"
                                            >
                                                Send the email again
                                            </Link>
                                        </p>

                                        {status ===
                                            'verification-link-sent' && (
                                            <p className="text-ink">
                                                Sent. Check your inbox.
                                            </p>
                                        )}
                                    </div>
                                )}
                            {/* @end-chisel-email-verification */}

                            <div>
                                <button
                                    type="submit"
                                    disabled={processing}
                                    data-test="update-profile-button"
                                    className="inline-flex h-10 items-center rounded-pill border border-line px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                                >
                                    Save changes
                                </button>
                            </div>
                        </>
                    )}
                </Form>
            </AccountCard>

            <DeleteUser />
        </>
    );
}

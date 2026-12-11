{{--
    MCP Allow screen (spec 009, US4)

    Passport shows this when Claude, Cursor or another MCP client asks to
    connect. It names the app, the host the sign-in goes to and the account,
    then posts Allow or Cancel back to Passport.

    Table of Contents:
    1. Head        - fonts and the app CSS (token utilities)
    2. Card        - app name, what it can do, account, Pro note
    3. Two forms   - Allow (POST) and Cancel (DELETE) to Passport

    Data: App\Providers\PassportServiceProvider::boot()
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Connect {{ $clientName }} - UI Garage</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="stylesheet" href="{{ asset('fonts/general-sans.css') }}">
        {{-- Only the CSS: this page needs no React. --}}
        @vite(['resources/css/app.css'])
    </head>
    <body class="min-h-screen bg-bg font-sans text-ink antialiased">
        <main class="mx-auto grid min-h-screen max-w-md content-center gap-6 px-6 py-12">
            <p class="text-center text-h3 text-ink">UIGarage</p>

            {{-- 2. Card --}}
            <section class="grid gap-5 rounded-xl border border-line bg-surface p-8 shadow-rest" aria-labelledby="connect-title">
                <div class="grid gap-2">
                    <h1 id="connect-title" class="text-h2 text-balance text-ink">Connect {{ $clientName }} to UI Garage?</h1>
                    <p class="text-body text-ink-muted">
                        It will be able to search pages, read sections and their style data, and get style guides. It cannot change anything.
                    </p>
                </div>

                <dl class="grid gap-3 rounded-lg bg-surface-muted p-4 text-small">
                    <div class="flex justify-between gap-4">
                        <dt class="text-ink-muted">Sends you back to</dt>
                        <dd class="min-w-0 truncate text-label text-ink">{{ $destination !== '' ? $destination : 'Unknown' }}</dd>
                    </div>
                    @if ($email)
                        <div class="flex justify-between gap-4">
                            <dt class="text-ink-muted">Signed in as</dt>
                            <dd class="min-w-0 truncate text-label text-ink">{{ $email }}</dd>
                        </div>
                    @endif
                </dl>

                @unless ($isPro)
                    <p class="rounded-lg bg-brand-soft p-4 text-small text-on-brand-soft">
                        MCP is a Pro feature. You can connect now, but tools answer only once you have Pro.
                        <a href="{{ url('/pricing') }}" class="underline underline-offset-4">See Pro</a>
                    </p>
                @endunless

                {{-- 3. Two forms. Passport reads auth_token, state and client_id. --}}
                <div class="flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="flex-1">
                        @csrf
                        <input type="hidden" name="state" value="{{ $state }}">
                        <input type="hidden" name="client_id" value="{{ $clientId }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="inline-flex h-11 w-full items-center justify-center rounded-pill bg-brand px-5 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none">
                            Allow
                        </button>
                    </form>
                    <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="state" value="{{ $state }}">
                        <input type="hidden" name="client_id" value="{{ $clientId }}">
                        <input type="hidden" name="auth_token" value="{{ $authToken }}">
                        <button type="submit" class="inline-flex h-11 w-full items-center justify-center rounded-pill border border-line bg-surface px-5 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none">
                            Cancel
                        </button>
                    </form>
                </div>
            </section>

            <p class="text-center text-caption text-ink-subtle">
                You can disconnect it any time from MCP setup.
            </p>
        </main>
    </body>
</html>

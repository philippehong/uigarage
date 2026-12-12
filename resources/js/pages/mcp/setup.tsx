/**
 * MCP setup
 *
 * /mcp-setup (spec 009, US4): the server address, how to add it to
 * Claude, Claude Code, Cursor or any other MCP app, what the tools do,
 * and the apps already connected with Disconnect. Free members see a
 * "MCP comes with Pro" note on top; the steps stay visible.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Types & copy     - props, client steps, tool list
 * 2. McpSetup         - the page
 * 3. CopyField        - read-only value with a Copy button
 * 4. ClientSteps      - tabs per app, numbered steps
 * 5. Connections      - connected apps with Disconnect
 * 6. SkillCard        - the agent skill download (spec 011, US3)
 * ---------------------------------------------------------
 *
 * Data source: App\Http\Controllers\Mcp\McpSetupController::show
 */

import { Head, Link, router } from '@inertiajs/react';
import { Check, Copy, Download, Lock, Plug } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { useClipboard } from '@/hooks/use-clipboard';
import { useFlag } from '@/lib/feature-flags';
import { cn } from '@/lib/utils';

// ──────────────────────────────────────────────
// 1. Types & copy
// ──────────────────────────────────────────────
type Connection = {
    client_id: string;
    name: string;
    connected_at: string | null;
};

type Props = {
    server_url: string;
    is_pro: boolean;
    connections: Connection[];
};

type Client = {
    key: string;
    label: string;
    steps: (url: string) => { text: string; code?: string }[];
};

const CLIENTS: Client[] = [
    {
        key: 'claude',
        label: 'Claude',
        steps: () => [
            { text: 'In Claude, open Settings, then Connectors.' },
            { text: 'Choose Add custom connector and paste the address.' },
            { text: 'Sign in to UI Garage and press Allow.' },
        ],
    },
    {
        key: 'claude-code',
        label: 'Claude Code',
        steps: (url) => [
            {
                text: 'Run this in your terminal:',
                code: `claude mcp add --transport http uigarage ${url}`,
            },
            { text: 'Type /mcp in Claude Code and sign in to UI Garage.' },
        ],
    },
    {
        key: 'cursor',
        label: 'Cursor',
        steps: (url) => [
            { text: 'Open Cursor Settings, then MCP, then Add new server.' },
            {
                text: 'Paste this into mcp.json:',
                code: `{ "mcpServers": { "uigarage": { "url": "${url}" } } }`,
            },
            { text: 'Press Connect and sign in to UI Garage.' },
        ],
    },
    {
        key: 'other',
        label: 'Other apps',
        steps: () => [
            {
                text: 'Add a remote MCP server with the address above. Transport: streamable HTTP.',
            },
            { text: 'Sign in with OAuth when the app asks.' },
        ],
    },
];

const TOOLS = [
    {
        name: 'search_pages',
        text: 'Find pages by type, industry, style, font or words on the page.',
    },
    {
        name: 'get_page',
        text: 'One page: its sections, their images, tokens and copy.',
    },
    {
        name: 'get_section',
        text: 'One section: HD screenshot, layout, copy and design tokens.',
    },
    {
        name: 'get_style_guide',
        text: "A site's style guide as DESIGN.md, Tailwind, CSS or JSON.",
    },
];

// ──────────────────────────────────────────────
// 2. McpSetup
// ──────────────────────────────────────────────
export default function McpSetup({ server_url, is_pro, connections }: Props) {
    const billingOn = useFlag('pro-billing');

    return (
        <>
            <Head title="MCP setup" />
            <div className="mx-auto grid max-w-3xl gap-10">
                <header className="grid gap-3">
                    <h1 className="text-h1 text-ink">
                        UI Garage in your agent
                    </h1>
                    <p className="max-w-prose text-body-l text-ink-muted">
                        Connect Claude, Cursor or any MCP app. It finds real
                        pages and sections, and gets the screenshot, the section
                        data and the site's style guide.
                    </p>
                </header>

                {is_pro ? null : (
                    <div className="flex flex-wrap items-center gap-4 rounded-lg border border-line bg-surface p-5">
                        <span className="grid size-10 shrink-0 place-items-center rounded-pill bg-brand-soft text-on-brand-soft">
                            <Lock aria-hidden="true" className="size-4" />
                        </span>
                        <div className="grid min-w-0 flex-1 gap-1">
                            <p className="text-label text-ink">
                                MCP comes with Pro
                            </p>
                            <p className="text-small text-ink-muted">
                                Start Pro, then add the server address to your
                                app and sign in once. $8 a month or $39 a year.
                            </p>
                        </div>
                        {billingOn ? (
                            <Link
                                href="/pricing"
                                className="inline-flex h-10 items-center rounded-pill bg-brand px-4 text-label text-on-brand hover:bg-brand-hover focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                            >
                                Start Pro
                            </Link>
                        ) : null}
                    </div>
                )}

                <section
                    aria-labelledby="server-address"
                    className="grid gap-3"
                >
                    <h2 id="server-address" className="text-h3 text-ink">
                        Server address
                    </h2>
                    <CopyField value={server_url} label="server address" />
                    <p className="text-small text-ink-muted">
                        Your app asks you to sign in to UI Garage the first
                        time. No key to paste.
                    </p>
                </section>

                <ClientSteps url={server_url} />

                <section aria-labelledby="tools" className="grid gap-3">
                    <h2 id="tools" className="text-h3 text-ink">
                        What your agent can do
                    </h2>
                    <ul className="grid gap-3 sm:grid-cols-2">
                        {TOOLS.map((tool) => (
                            <li
                                key={tool.name}
                                className="grid gap-1 rounded-lg border border-line bg-surface p-4"
                            >
                                <code className="text-label text-ink">
                                    {tool.name}
                                </code>
                                <span className="text-small text-ink-muted">
                                    {tool.text}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>

                <SkillCard isPro={is_pro} />

                <Connections connections={connections} />
            </div>
        </>
    );
}

// ──────────────────────────────────────────────
// 3. CopyField
// ──────────────────────────────────────────────
function CopyField({ value, label }: { value: string; label: string }) {
    const [copied, copy] = useClipboard();
    const isCopied = copied === value;

    const onCopy = () => {
        void copy(value).then((ok) => {
            if (!ok) {
                toast.error('Could not copy. Select the text and copy it.');
            }
        });
    };

    return (
        <div className="flex min-w-0 items-center gap-2 rounded-pill border border-line bg-surface py-1 pr-1 pl-4">
            <code className="min-w-0 flex-1 truncate text-small text-ink">
                {value}
            </code>
            <button
                type="button"
                onClick={onCopy}
                aria-label={`Copy ${label}`}
                className="inline-flex h-9 shrink-0 items-center gap-2 rounded-pill bg-surface-muted px-3 text-label text-ink hover:bg-surface-sunken focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
            >
                {isCopied ? (
                    <Check aria-hidden="true" className="size-4" />
                ) : (
                    <Copy aria-hidden="true" className="size-4" />
                )}
                {isCopied ? 'Copied' : 'Copy'}
            </button>
        </div>
    );
}

// ──────────────────────────────────────────────
// 4. ClientSteps
// ──────────────────────────────────────────────
function ClientSteps({ url }: { url: string }) {
    const [active, setActive] = useState(CLIENTS[0].key);
    const client = CLIENTS.find((item) => item.key === active) ?? CLIENTS[0];

    return (
        <section aria-labelledby="add-to-app" className="grid gap-4">
            <h2 id="add-to-app" className="text-h3 text-ink">
                Add it to your app
            </h2>
            <div
                role="tablist"
                aria-label="App"
                className="inline-flex w-fit max-w-full gap-1 overflow-x-auto rounded-pill bg-surface-muted p-1 whitespace-nowrap"
            >
                {CLIENTS.map((item) => (
                    <button
                        key={item.key}
                        type="button"
                        role="tab"
                        id={`tab-${item.key}`}
                        aria-selected={item.key === active}
                        aria-controls="client-steps"
                        onClick={() => setActive(item.key)}
                        className={cn(
                            'inline-flex h-8 items-center rounded-pill px-4 text-label',
                            item.key === active
                                ? 'bg-surface text-ink shadow-rest'
                                : 'text-ink-muted hover:text-ink',
                        )}
                    >
                        {item.label}
                    </button>
                ))}
            </div>
            <ol
                id="client-steps"
                role="tabpanel"
                aria-labelledby={`tab-${client.key}`}
                className="grid gap-3 rounded-lg border border-line bg-surface p-5"
            >
                {client.steps(url).map((step, index) => (
                    <li key={step.text} className="flex gap-3">
                        <span className="grid size-6 shrink-0 place-items-center rounded-pill bg-surface-muted text-caption text-ink">
                            {index + 1}
                        </span>
                        <div className="grid min-w-0 flex-1 gap-2">
                            <p className="text-body text-ink">{step.text}</p>
                            {step.code ? (
                                <CopyField value={step.code} label="command" />
                            ) : null}
                        </div>
                    </li>
                ))}
            </ol>
        </section>
    );
}

// ──────────────────────────────────────────────
// 5. Connections
// ──────────────────────────────────────────────
// Disconnect revokes every token of that app at once; the app has to
// sign in again to come back.
function Connections({ connections }: { connections: Connection[] }) {
    const [busy, setBusy] = useState<string | null>(null);

    const disconnect = (clientId: string) => {
        router.delete(`/mcp-setup/connections/${clientId}`, {
            preserveScroll: true,
            onStart: () => setBusy(clientId),
            onFinish: () => setBusy(null),
        });
    };

    return (
        <section aria-labelledby="connected-apps" className="grid gap-3">
            <h2 id="connected-apps" className="text-h3 text-ink">
                Connected apps
            </h2>
            {connections.length === 0 ? (
                <p className="flex items-center gap-3 rounded-lg border border-line bg-surface p-5 text-body text-ink-muted">
                    <Plug aria-hidden="true" className="size-5 shrink-0" />
                    No apps connected yet. They show up here after you press
                    Allow.
                </p>
            ) : (
                <ul className="grid divide-y divide-line rounded-lg border border-line bg-surface">
                    {connections.map((connection) => (
                        <li
                            key={connection.client_id}
                            className="flex flex-wrap items-center justify-between gap-3 p-4"
                        >
                            <div className="grid min-w-0 gap-0.5">
                                <span className="truncate text-label text-ink">
                                    {connection.name}
                                </span>
                                {connection.connected_at ? (
                                    <span className="text-small text-ink-muted">
                                        Connected{' '}
                                        {formatDate(connection.connected_at)}
                                    </span>
                                ) : null}
                            </div>
                            <button
                                type="button"
                                aria-label={`Disconnect ${connection.name}`}
                                onClick={() => disconnect(connection.client_id)}
                                disabled={busy !== null}
                                className="inline-flex h-9 items-center rounded-pill border border-line px-4 text-label text-danger hover:bg-danger-soft focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none disabled:opacity-60"
                            >
                                Disconnect
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-small text-ink-muted">
                If Pro ends, connected apps get a message to renew instead of
                results.
            </p>
        </section>
    );
}

// "3 Dec 2026" in the reader's own locale.
function formatDate(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

// ──────────────────────────────────────────────
// 6. SkillCard
// ──────────────────────────────────────────────
// The skill tells an agent to search UI Garage before it builds UI. A
// plain download link (the zip comes from the server), Pro only like
// the tools; free members see why it is locked.
function SkillCard({ isPro }: { isPro: boolean }) {
    return (
        <section
            id="skill"
            aria-labelledby="skill-title"
            className="grid scroll-mt-24 gap-3"
        >
            <h2 id="skill-title" className="text-h3 text-ink">
                Agent skill
            </h2>
            <div className="flex flex-wrap items-center gap-4 rounded-lg border border-line bg-surface p-5">
                <div className="grid min-w-0 flex-1 gap-1">
                    <p className="text-label text-ink">
                        UI Garage design research
                    </p>
                    <p className="text-small text-ink-muted">
                        Makes Claude Code, Cursor or Codex look up real pages on
                        UI Garage before it builds a page or section. Unzip it
                        into your skills folder. Install steps are inside.
                    </p>
                </div>
                {isPro ? (
                    <a
                        href="/mcp-setup/skill"
                        className="inline-flex h-10 items-center gap-2 rounded-pill border border-line bg-surface px-4 text-label text-ink hover:bg-surface-muted focus-visible:ring-2 focus-visible:ring-focus-ring focus-visible:outline-none"
                    >
                        <Download aria-hidden="true" className="size-4" />
                        Download skill
                    </a>
                ) : (
                    <span className="inline-flex items-center gap-2 text-small text-ink-muted">
                        <Lock aria-hidden="true" className="size-4" />
                        Comes with Pro
                    </span>
                )}
            </div>
        </section>
    );
}

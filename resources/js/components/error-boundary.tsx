/**
 * ErrorBoundary
 *
 * Catches a render crash inside a page part and shows a plain message
 * with a retry, so one broken widget never blanks the whole page.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. ErrorBoundary - class component with getDerivedStateFromError
 * ---------------------------------------------------------
 *
 * Used by: pages/sections/*.tsx
 */

import { Component } from 'react';
import type { ErrorInfo, ReactNode } from 'react';

type Props = { children: ReactNode; message?: string };
type State = { failed: boolean };

// ──────────────────────────────────────────────
// 1. ErrorBoundary
// ──────────────────────────────────────────────
// React only supports error boundaries as class components.
export default class ErrorBoundary extends Component<Props, State> {
    state: State = { failed: false };

    static getDerivedStateFromError(): State {
        return { failed: true };
    }

    componentDidCatch(error: Error, info: ErrorInfo): void {
        // Logged for the browser console and error tracking. The person
        // sees the message below, never the stack.
        console.error(error, info.componentStack);
    }

    render(): ReactNode {
        if (!this.state.failed) {
            return this.props.children;
        }

        return (
            <div
                role="alert"
                className="rounded-lg border border-line bg-surface p-6 text-body"
            >
                <p>
                    {this.props.message ??
                        'This part of the page did not load.'}
                </p>
                <button
                    type="button"
                    onClick={() => this.setState({ failed: false })}
                    className="mt-4 h-10 rounded-pill border border-line bg-surface px-4 text-label hover:bg-surface-muted"
                >
                    Try again
                </button>
            </div>
        );
    }
}

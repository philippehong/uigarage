import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            adminToolbar?: {
                dashboard: string;
                edit: { label: string; href: string } | null;
            } | null;
            sidebarOpen: boolean;
            active_flags?: string[];
            [key: string]: unknown;
        };
    }
}

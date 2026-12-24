import { http, useCurrentServerRequired } from '@pterodactyl/sdk';

export interface Cert {
    pin: string;
    shown: string;
    /** What the server's own console says about it. */
    said: 'same' | 'other' | 'unsaid';
}

export interface Warning {
    word: string;
    level: 'bad' | 'warn' | 'note';
    about?: Record<string, number>;
}

export interface Game {
    session: string;
    running: boolean;
    paused: boolean;
    players: number;
    limit: number;
    tier: number;
    phase: number | null;
    rate: number;
    seconds: number;
    autoload: string;
}

export interface Overview {
    state: 'no_port' | 'off' | 'unreachable' | 'untrusted' | 'changed' | 'unclaimed' | 'signin' | 'ready';
    power: string;
    port: number | null;
    linked?: boolean;
    cert?: Cert | null;
    open?: 'yes' | 'no' | 'unknown';
    warnings: Warning[];
    game: Game | null;
}

export interface Save {
    name: string;
    at: string | null;
    played: number;
    creative: boolean;
    modded: boolean;
    edited: boolean;
    build: number;
}

export interface Copy {
    id: number;
    name: string;
    session: string;
    size: number;
    reason: 'deleted' | 'replaced';
    by: string;
    at: string;
}

export interface SaveList {
    session: string;
    running: boolean;
    autoload: string;
    players: number;
    sessions: { name: string; saves: Save[] }[];
    copies: Copy[];
    upload_mb: number;
    starts: string[];
}

export interface Settings {
    server: Record<string, string>;
    pending: Record<string, string>;
    kinds: Record<string, 'switch' | 'seconds' | 'quality'>;
    world: { creative: boolean; values: Record<string, string>; reported: string[] } | null;
    lost?: string[];
    safety?: string | null;
}

export type Say = (key: string, values?: Record<string, string | number>) => string;

export function useApi() {
    const { uuid } = useCurrentServerRequired().attributes;
    const root = `/api/client/servers/${uuid}/extensions/satisfactorytools`;
    return {
        uuid,
        url: (path: string) => root + path,
        key: (...part: string[]) => ['satfx', uuid, ...part],
        get: async <T,>(path: string) => (await http.get<T>(root + path)).data,
        post: async <T = unknown,>(path: string, data?: unknown) => (await http.post<T>(root + path, data, { timeout: 300_000 })).data,
        put: async <T = unknown,>(path: string, data?: unknown) => (await http.put<T>(root + path, data, { timeout: 300_000 })).data,
        remove: async (path: string) => (await http.delete(root + path)).data,
        /** Fetches a file with the person's session and hands it to the browser. */
        download: async (path: string, name: string) => {
            const { data } = await http.get<Blob>(root + path, { responseType: 'blob', timeout: 300_000 }).catch(async (error) => {
                // A refusal arrives as a blob too: read it, so that the person is told why.
                const sent = error?.response?.data;
                if (sent instanceof Blob) error.response.data = JSON.parse((await sent.text().catch(() => '')) || 'null') ?? {};
                throw error;
            });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(data);
            link.download = name;
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 60_000);
        },
    };
}

type Failure = { response?: { status?: number; data?: { stop?: string; about?: Record<string, string> } } } | null;

export const stopOf = (error: unknown) => (error as Failure)?.response?.data?.stop;

/** Every fault as a sentence: what happened and what to do. */
export function problem(t: Say, error: unknown): string {
    const response = (error as Failure)?.response;
    const stop = stopOf(error);
    if (stop) return t(`stops.${stop}`, { said: '', name: '', port: '', limit: '', right: '', ...response?.data?.about });
    const status = response?.status;
    if (!status) return t('stops.away');
    return t(`stops.${{ 403: 'forbidden', 404: 'gone', 413: 'too_large', 422: 'value', 429: 'often', 500: 'trouble' }[status] ?? 'trouble'}`);
}

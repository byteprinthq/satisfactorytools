import { Button, cn, Dialog, Spinner, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useId, type ReactNode } from 'react';
import { problem, useApi } from './api';
import { useWords } from './words';

export function useProblem() {
    const { t } = useWords();
    return (error: unknown) => problem(t, error);
}

export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();
    const why = useProblem();
    return error ? (
        <div role='alert' className='satfx-box satfx-failed'>
            <p>{why(error)}</p>
            <Button isSecondary color='grey' onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        // The shape of the page while it is read, so that nothing jumps.
        <div className='satfx-ghosts' aria-busy='true'>
            <div className='satfx-ghost' />
            <div className='satfx-ghost' />
            <Spinner />
        </div>
    );
}

export const Wrong = ({ error }: { error: unknown }) => {
    const why = useProblem();
    return error ? (
        <p role='alert' className='satfx-wrong'>
            {why(error)}
        </p>
    ) : null;
};

export const Dot = ({ tone }: { tone: 'good' | 'bad' | 'warn' | 'note' | 'off' }) => <span aria-hidden className={cn('satfx-dot', `satfx-dot-${tone}`)} />;

/** An action on the server: says when it worked, keeps the reason when not, and reads the page again. */
export function useAct<T = void>(run: (value: T) => Promise<unknown>, done?: string | ((result: never) => string), after?: () => void) {
    const api = useApi();
    const queries = useQueryClient();
    return useMutation({
        mutationFn: run,
        onSuccess: (result) => {
            if (done) toast.success(typeof done === 'string' ? done : done(result as never));
            after?.();
        },
        onSettled: () => queries.invalidateQueries({ queryKey: api.key() }),
    });
}

/** A question before something that stops people or takes something away. */
export function Sure({ open, title, go, danger, pending, error, off, onClose, onGo, children }: { open: boolean; title: string; go: string; danger?: boolean; pending?: boolean; error?: unknown; off?: boolean; onClose: () => void; onGo: () => void; children: ReactNode }) {
    const { t, dir } = useWords();
    return (
        <Dialog open={open} title={title} preventExternalClose={pending} hideCloseIcon onClose={onClose}>
            <div
                className='satfx-ask'
                dir={dir}
                onKeyDown={(event) => {
                    if (event.key !== 'Enter' || off || pending || !(event.target instanceof HTMLInputElement)) return;
                    event.preventDefault();
                    onGo();
                }}
            >
                {children}
                <Wrong error={error} />
            </div>
            <Dialog.Footer>
                <Button isSecondary color='grey' disabled={pending} onClick={onClose}>
                    {t('cancel')}
                </Button>
                <Button color={danger ? 'red' : undefined} isLoading={pending} disabled={off} onClick={onGo}>
                    {go}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

export function Field({ label, help, children }: { label: string; help?: ReactNode; children: (id: string) => ReactNode }) {
    const id = useId();
    return (
        <div className='satfx-field'>
            <label htmlFor={id}>{label}</label>
            {children(id)}
            {help && <p className='satfx-quiet'>{help}</p>}
        </div>
    );
}

export function Box({ title, about, aside, children }: { title: string; about?: ReactNode; aside?: ReactNode; children?: ReactNode }) {
    return (
        <section className='satfx-box'>
            <header className='satfx-head'>
                <div>
                    <h2>{title}</h2>
                    {about && <p className='satfx-quiet'>{about}</p>}
                </div>
                {aside}
            </header>
            {children}
        </section>
    );
}

/** A name from outside stands in a sentence without turning its direction. */
export const apart = (name: string) => `\u2068${name}\u2069`;

export function lasted(seconds: number, locale: string): string {
    const part = (value: number, unit: string) => new Intl.NumberFormat(locale, { style: 'unit', unit, unitDisplay: 'short' }).format(value);
    const minutes = Math.floor(seconds / 60);
    return minutes < 60 ? part(minutes, 'minute') : `${part(Math.floor(minutes / 60), 'hour')} ${part(minutes % 60, 'minute')}`;
}

export const exactly = (date: string, locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(date));

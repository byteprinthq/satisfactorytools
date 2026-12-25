import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useAddress } from './address';
import { useApi, type Overview as Data } from './api';
import { Overview } from './Overview';
import { Saves } from './Saves';
import { Server } from './Server';
import { Settings } from './Settings';
import { Pending } from './ui';
import { useWords } from './words';

export default function Page() {
    const { t, silent, dir } = useWords();
    const api = useApi();
    const saves = useServerPermission('ext.satisfactorytools.saves');
    const settings = useServerPermission('ext.satisfactorytools.settings');
    // Asked again while the page is in front; a server that loads a world answers again after a while.
    const state = useQuery({ queryKey: api.key('overview'), queryFn: () => api.get<Data>(''), refetchInterval: 15_000, retry: false });
    const [chosen, go] = useAddress();
    const ready = state.data?.state === 'ready';
    const tabs = ['overview', saves && 'saves', settings && 'settings', 'server'].filter((one) => typeof one === 'string');
    // Saves and settings come from the game, so they wait until the panel is signed in.
    const locked = (tab: string) => !ready && (tab === 'saves' || tab === 'settings');
    const part = tabs.includes(chosen) && !locked(chosen) ? chosen : 'overview';

    if (silent) return <Spinner centered />;
    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir}>
                <PageHeading title={t('title')} description={t('about')} />
                <div className='satfx-page'>
                    <div role='tablist' data-game-parts='1' aria-label={t('title')} className='satfx-tabs'>
                        {tabs.map((one, n) => (
                            <button
                                key={one}
                                type='button'
                                role='tab'
                                id={`satfx-tab-${one}`}
                                aria-selected={part === one}
                                aria-controls='satfx-part'
                                tabIndex={part === one ? 0 : -1}
                                className='satfx-tab'
                                disabled={locked(one)}
                                onClick={() => go(one)}
                                onKeyDown={(event) => {
                                    const step = (event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0) * (dir ? -1 : 1);
                                    const next = tabs[(n + step + tabs.length) % tabs.length]!;
                                    if (!step || locked(next)) return;
                                    go(next, true);
                                    document.getElementById(`satfx-tab-${next}`)?.focus();
                                }}
                            >
                                {t(`tabs.${one}`)}
                            </button>
                        ))}
                    </div>
                    <div role='tabpanel' id='satfx-part' aria-labelledby={`satfx-tab-${part}`} key={part} className='satfx-part'>
                        {!state.data ? (
                            <Pending error={state.error} again={() => void state.refetch()} />
                        ) : part === 'overview' ? (
                            <Overview data={state.data} again={() => void state.refetch()} />
                        ) : part === 'saves' ? (
                            <Saves />
                        ) : part === 'settings' ? (
                            <Settings />
                        ) : (
                            <Server data={state.data} />
                        )}
                    </div>
                </div>
            </div>
        </ServerContentBlock>
    );
}

import { Alert, Button, Input, useServerPermission } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { stopOf, useApi, type Overview } from './api';
import { apart, Box, Field, Sure, useAct, Wrong } from './ui';
import { useWords } from './words';

export function Server({ data }: { data: Overview }) {
    const restarts = useServerPermission('ext.satisfactorytools.restart');
    const power = useServerPermission('control.restart');
    const console = useServerPermission('ext.satisfactorytools.console');
    const panelConsole = useServerPermission('control.console');
    const connect = useServerPermission('ext.satisfactorytools.connect');
    const files = useServerPermission('file.read');
    const reads = useServerPermission('file.read-content');
    const ready = data.state === 'ready';
    return (
        <div className='satfx-stack'>
            {restarts && power && <Restart players={data.game?.players ?? 0} running={data.power === 'running'} />}
            {console && panelConsole && ready && <Commands />}
            {files && reads && <Mods />}
            {connect && (data.linked || ready || data.state === 'signin' || data.state === 'unclaimed') && <Connection ready={ready} />}
        </div>
    );
}

function Restart({ players, running }: { players: number; running: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const [asks, setAsks] = useState(false);
    const go = useAct((force: boolean) => api.post('/restart', { force }), (r: { saved: string | null }) => t(r.saved ? 'server.restarting_saved' : 'server.restarting', { name: apart(r.saved ?? '') }), () => setAsks(false));
    const unsaved = stopOf(go.error) === 'no_save';
    return (
        <Box title={t('server.restart')} about={t('server.restart_about')}>
            <div className='satfx-row'>
                <Button
                    disabled={!running}
                    onClick={() => {
                        go.reset();
                        setAsks(true);
                    }}
                >
                    {t('server.restart_go')}
                </Button>
            </div>
            <Sure open={asks} danger={unsaved} title={t('server.restart')} go={t(unsaved ? 'server.restart_unsaved' : 'server.restart_go')} pending={go.isPending} error={go.error} onClose={() => setAsks(false)} onGo={() => go.mutate(unsaved)}>
                <p>{t('server.restart_ask')}</p>
                {players > 0 && <Alert type='warning'>{t('saves.players', { count: players })}</Alert>}
            </Sure>
        </Box>
    );
}

function Commands() {
    const { t } = useWords();
    const api = useApi();
    const [command, setCommand] = useState('');
    const [log, setLog] = useState<{ command: string; result: string }[]>([]);
    const run = useAct(async (line: string) => {
        const { result } = await api.post<{ result: string }>('/command', { command: line });
        setLog((before) => [{ command: line, result }, ...before].slice(0, 10));
        setCommand('');
    });
    const here = useQuery({ queryKey: api.key('here'), queryFn: () => api.get<{ console: boolean }>('/here'), staleTime: 300_000 });
    if (!here.data?.console) return null;
    return (
        <Box title={t('server.console')} about={t('server.console_about')}>
            <form
                className='satfx-bar'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (command.trim()) run.mutate(command.trim());
                }}
            >
                <Input dir='ltr' aria-label={t('server.command')} placeholder='server.SaveGame name' value={command} maxLength={300} onChange={(event) => setCommand(event.target.value)} />
                <Button type='submit' disabled={!command.trim()} isLoading={run.isPending}>
                    {t('server.run')}
                </Button>
            </form>
            <Wrong error={run.error} />
            {log.map((one, n) => (
                <pre key={log.length - n} className='satfx-code' dir='ltr'>
                    {`> ${one.command}\n${one.result || t('server.no_answer')}`}
                </pre>
            ))}
        </Box>
    );
}

function Mods() {
    const { t } = useWords();
    const api = useApi();
    const list = useQuery({ queryKey: api.key('mods'), queryFn: () => api.get<{ mods: { ref: string; name: string; version: string }[] }>('/mods'), retry: false, staleTime: 60_000 });
    return (
        <Box title={t('server.mods')} about={t('server.mods_about')}>
            <Wrong error={list.error} />
            {list.data &&
                (list.data.mods.length === 0 ? (
                    <p className='satfx-quiet'>{t('server.no_mods')}</p>
                ) : (
                    <ul className='satfx-list'>
                        {list.data.mods.map((mod) => (
                            <li key={mod.ref}>
                                <bdi className='satfx-name'>{mod.name}</bdi>
                                <bdi className='satfx-quiet'>{mod.version}</bdi>
                            </li>
                        ))}
                    </ul>
                ))}
            <p className='satfx-quiet'>{t('server.mods_how')}</p>
        </Box>
    );
}

function Connection({ ready }: { ready: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [asks, setAsks] = useState<'open' | 'forget' | null>(null);
    const rename = useAct(() => api.post('/name', { name: name.trim() }), t('server.renamed'), () => setName(''));
    const secret = useAct((value: string) => api.post('/player-password', { password: value }), t('server.player_saved'), () => {
        setPassword('');
        setAsks(null);
    });
    const forget = useAct(() => api.remove('/link'), t('server.forgotten'), () => setAsks(null));
    return (
        <Box title={t('server.connection')} about={t('server.connection_about')}>
            {ready && (
                <>
                    <form
                        className='satfx-form'
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (name.trim()) rename.mutate();
                        }}
                    >
                        <Field label={t('setup.name')}>{(id) => <Input id={id} value={name} maxLength={64} onChange={(event) => setName(event.target.value)} />}</Field>
                        <div className='satfx-row'>
                            <Button type='submit' isSecondary color='grey' disabled={!name.trim()} isLoading={rename.isPending}>
                                {t('server.rename')}
                            </Button>
                        </div>
                        <Wrong error={rename.error} />
                    </form>
                    <form
                        className='satfx-form'
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (password.length >= 6) secret.mutate(password);
                        }}
                    >
                        <Field label={t('setup.player')} help={t('server.player_about')}>
                            {(id) => <Input id={id} type='password' autoComplete='new-password' value={password} maxLength={100} onChange={(event) => setPassword(event.target.value)} />}
                        </Field>
                        <div className='satfx-row'>
                            <Button type='submit' isSecondary color='grey' disabled={password.length < 6} isLoading={secret.isPending && !asks}>
                                {t('server.player_set')}
                            </Button>
                            <button type='button' className='satfx-link' onClick={() => setAsks('open')}>
                                {t('server.player_remove')}
                            </button>
                        </div>
                        {!asks && <Wrong error={secret.error} />}
                    </form>
                    <p className='satfx-quiet'>{t('server.admin_elsewhere')}</p>
                </>
            )}
            <div className='satfx-row'>
                <button type='button' className='satfx-link satfx-danger' onClick={() => setAsks('forget')}>
                    {t('server.forget')}
                </button>
            </div>
            <Sure open={asks === 'open'} title={t('server.player_remove')} go={t('server.player_remove')} pending={secret.isPending} error={secret.error} onClose={() => setAsks(null)} onGo={() => secret.mutate('')}>
                <p>{t('server.open_ask')}</p>
            </Sure>
            <Sure open={asks === 'forget'} danger title={t('server.forget')} go={t('server.forget')} pending={forget.isPending} error={forget.error} onClose={() => setAsks(null)} onGo={() => forget.mutate()}>
                <p>{t('server.forget_ask')}</p>
            </Sure>
        </Box>
    );
}

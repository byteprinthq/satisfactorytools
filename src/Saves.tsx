import { Alert, Button, bytesToString, Input, Select, Switch } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useRef, useState } from 'react';
import { useApi, type Copy, type Save, type SaveList } from './api';
import { apart, Box, exactly, Field, lasted, Pending, Sure, useAct, useProblem, Wrong } from './ui';
import { useWords } from './words';

type Ask = { what: 'load' | 'delete'; save: Save } | { what: 'session'; name: string; count: number } | { what: 'new' } | { what: 'upload'; file: File } | { what: 'replace'; name: string; again: () => void } | { what: 'copy'; copy: Copy } | null;

const BAD = /[\\/"<>|:*?]/g;

export function Saves() {
    const { t, locale } = useWords();
    const why = useProblem();
    const api = useApi();
    const list = useQuery({ queryKey: api.key('saves'), queryFn: () => api.get<SaveList>('/saves'), retry: false });
    const [ask, setAsk] = useState<Ask>(null);
    const [name, setName] = useState('');
    const [open, setOpen] = useState<string[]>([]);
    const picker = useRef<HTMLInputElement>(null);
    const close = () => setAsk(null);
    const save = useAct((replace: boolean) => api.post('/saves', { name: name.trim(), replace }), t('saves.saved'), () => {
        setName('');
        close();
    });
    const load = useAct((save: string) => api.post('/saves/load', { name: save }), (r: { safety: string | null }) => t(r.safety ? 'saves.loading_kept' : 'saves.loading', { name: apart(r.safety ?? '') }), close);
    const drop = useAct((save: string) => api.post('/saves/delete', { name: save }), t('saves.deleted'), close);
    const dropAll = useAct((session: string) => api.post('/saves/delete-session', { session }), t('saves.deleted'), close);
    const auto = useAct((session: string) => api.post('/saves/autoload', { session }), t('saves.autoload_set'));
    const restore = useAct((id: number) => api.post(`/copies/${id}/restore`), (r: { name: string }) => t('saves.restored', { name: apart(r.name) }));
    const forget = useAct((id: number) => api.remove(`/copies/${id}`), t('saves.copy_removed'), close);
    const fetching = useAct(({ path, file }: { path: string; file: string }) => api.download(path, file));

    if (!list.data) return <Pending error={list.error} again={() => void list.refetch()} />;
    const { sessions, copies, running, session: current, autoload, players, upload_mb, starts } = list.data;
    const all = sessions.flatMap((one) => one.saves);
    const exists = (wanted: string) => all.find((one) => one.name.toLowerCase() === wanted.toLowerCase());
    const hasSaves = (window as unknown as { SiteConfiguration?: { extensions?: { id: string }[] } }).SiteConfiguration?.extensions?.some((one) => one.id === 'saves');
    const saveNow = () => (exists(name.trim()) ? setAsk({ what: 'replace', name: name.trim(), again: () => save.mutate(true) }) : save.mutate(false));

    return (
        <div className='satfx-stack'>
            <Box title={t('saves.now')} about={t(running ? 'saves.now_about' : 'saves.now_idle')}>
                <form
                    className='satfx-bar'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (running && name.trim()) saveNow();
                    }}
                >
                    <Input aria-label={t('saves.name')} placeholder={t('saves.name')} value={name} maxLength={100} disabled={!running} onChange={(event) => setName(event.target.value.replace(BAD, ''))} />
                    <Button type='submit' disabled={!running || !name.trim()} isLoading={save.isPending}>
                        {t('saves.save')}
                    </Button>
                </form>
                <Wrong error={save.error ?? auto.error ?? restore.error ?? fetching.error} />
                <div className='satfx-row'>
                    <Button isSecondary color='grey' onClick={() => setAsk({ what: 'new' })}>
                        {t('saves.new')}
                    </Button>
                    <Button isSecondary color='grey' onClick={() => picker.current?.click()}>
                        {t('saves.upload')}
                    </Button>
                    <input
                        ref={picker}
                        type='file'
                        accept='.sav'
                        hidden
                        onChange={(event) => {
                            const file = event.target.files?.[0];
                            event.target.value = '';
                            if (file) setAsk({ what: 'upload', file });
                        }}
                    />
                </div>
                {hasSaves && (
                    <p className='satfx-quiet'>
                        <a href={`/server/${api.uuid.slice(0, 8)}/saves`} className='satfx-link'>
                            {t('saves.files_link')}
                        </a>
                    </p>
                )}
            </Box>

            {sessions.length === 0 && <Box title={t('saves.none')} about={t('saves.none_about')} />}
            {sessions.map((one) => {
                const all = open.includes(one.name);
                return (
                    <Box
                        key={one.name}
                        title={apart(one.name)}
                        about={<span className='satfx-row'>{[one.name === current && t('saves.playing'), one.name === autoload && t('saves.starts'), t('saves.count', { count: one.saves.length })].filter((word): word is string => !!word).map((word) => <span key={word}>{word}</span>)}</span>}
                        aside={
                            <div className='satfx-row'>
                                {one.name !== autoload && (
                                    <button type='button' className='satfx-link' disabled={auto.isPending} onClick={() => auto.mutate(one.name)}>
                                        {t('saves.set_autoload')}
                                    </button>
                                )}
                                {one.name !== current && (
                                    <button type='button' className='satfx-link satfx-danger' onClick={() => setAsk({ what: 'session', name: one.name, count: one.saves.length })}>
                                        {t('saves.delete_session')}
                                    </button>
                                )}
                            </div>
                        }
                    >
                        <ul className='satfx-list'>
                            {(all ? one.saves : one.saves.slice(0, 4)).map((save) => (
                                <li key={save.name}>
                                    <div>
                                        <bdi className='satfx-name'>{save.name}</bdi>
                                        <span className='satfx-quiet'>
                                            {[save.at && exactly(save.at, locale), lasted(save.played, locale), save.creative && t('saves.creative'), save.modded && t('saves.modded'), save.edited && t('saves.edited')].filter(Boolean).join(', ')}
                                        </span>
                                    </div>
                                    <div className='satfx-row'>
                                        <Button isSecondary color='grey' onClick={() => setAsk({ what: 'load', save })}>
                                            {t('saves.load')}
                                        </Button>
                                        <button type='button' className='satfx-link' disabled={fetching.isPending} onClick={() => fetching.mutate({ path: `/saves/download?name=${encodeURIComponent(save.name)}`, file: `${save.name}.sav` })}>
                                            {t('saves.download')}
                                        </button>
                                        <button type='button' className='satfx-link satfx-danger' onClick={() => setAsk({ what: 'delete', save })}>
                                            {t('delete')}
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        {one.saves.length > 4 && (
                            <button type='button' className='satfx-link' aria-expanded={all} onClick={() => setOpen(all ? open.filter((name) => name !== one.name) : [...open, one.name])}>
                                {t(all ? 'less' : 'more')}
                            </button>
                        )}
                    </Box>
                );
            })}

            {copies.length > 0 && (
                <Box title={t('saves.kept')} about={t('saves.kept_about')}>
                    <ul className='satfx-list'>
                        {copies.map((copy) => (
                            <li key={copy.id}>
                                <div>
                                    <bdi className='satfx-name'>{copy.name}</bdi>
                                    <span className='satfx-quiet'>{[t(`saves.reason_${copy.reason}`), exactly(copy.at, locale), bytesToString(copy.size), apart(copy.by)].join(', ')}</span>
                                </div>
                                <div className='satfx-row'>
                                    <Button isSecondary color='grey' isLoading={restore.isPending && restore.variables === copy.id} onClick={() => restore.mutate(copy.id)}>
                                        {t('saves.restore')}
                                    </Button>
                                    <button type='button' className='satfx-link' onClick={() => fetching.mutate({ path: `/copies/${copy.id}`, file: `${copy.name}.sav` })}>
                                        {t('saves.download')}
                                    </button>
                                    <button type='button' className='satfx-link satfx-danger' onClick={() => setAsk({ what: 'copy', copy })}>
                                        {t('delete')}
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </Box>
            )}

            {ask?.what === 'load' && (
                <Sure open title={t('saves.load_title')} go={t('saves.load')} pending={load.isPending} error={load.error} onClose={close} onGo={() => load.mutate(ask.save.name)}>
                    <p>{t('saves.load_about', { name: apart(ask.save.name) })}</p>
                    {players > 0 && <Alert type='warning'>{t('saves.players', { count: players })}</Alert>}
                    <p className='satfx-quiet'>{t(running ? 'saves.safety' : 'saves.no_safety')}</p>
                </Sure>
            )}
            {ask?.what === 'delete' && (
                <Sure open danger title={t('saves.delete_title')} go={t('delete')} pending={drop.isPending} error={drop.error} onClose={close} onGo={() => drop.mutate(ask.save.name)}>
                    <p>{t('saves.delete_about', { name: apart(ask.save.name) })}</p>
                </Sure>
            )}
            {ask?.what === 'session' && (
                <Sure open danger title={t('saves.delete_session')} go={t('delete')} pending={dropAll.isPending} error={dropAll.error} onClose={close} onGo={() => dropAll.mutate(ask.name)}>
                    <p>{t('saves.delete_session_about', { name: apart(ask.name), count: ask.count })}</p>
                </Sure>
            )}
            {ask?.what === 'copy' && (
                <Sure open danger title={t('saves.copy_title')} go={t('delete')} pending={forget.isPending} error={forget.error} onClose={close} onGo={() => forget.mutate(ask.copy.id)}>
                    <p>{t('saves.copy_about', { name: apart(ask.copy.name) })}</p>
                </Sure>
            )}
            {ask?.what === 'replace' && (
                <Sure open title={t('saves.replace_title')} go={t('saves.replace')} pending={save.isPending} error={save.error} onClose={close} onGo={ask.again}>
                    <p>{t('saves.replace_about', { name: apart(ask.name) })}</p>
                </Sure>
            )}
            {ask?.what === 'new' && <NewGame sessions={sessions.map((one) => one.name)} starts={starts} players={players} running={running} onClose={close} />}
            {ask?.what === 'upload' && <Upload file={ask.file} limit={upload_mb} exists={exists} players={players} onClose={close} why={why} />}
        </div>
    );
}

function NewGame({ sessions, starts, players, running, onClose }: { sessions: string[]; starts: string[]; players: number; running: boolean; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const [session, setSession] = useState('');
    const [start, setStart] = useState(starts[1] ?? '');
    const create = useAct(() => api.post('/saves/new', { session: session.trim(), start, skip: true }), t('saves.creating'), onClose);
    const taken = sessions.some((one) => one.toLowerCase() === session.trim().toLowerCase());
    return (
        <Sure open title={t('saves.new')} go={t('saves.create')} off={!session.trim() || taken} pending={create.isPending} error={create.error} onClose={onClose} onGo={() => create.mutate()}>
            <Field label={t('saves.session')} help={taken ? t('stops.session_exists', { name: apart(session.trim()) }) : undefined}>
                {(id) => <Input id={id} value={session} maxLength={100} onChange={(event) => setSession(event.target.value.replace(BAD, ''))} />}
            </Field>
            <Field label={t('saves.start')}>
                {(id) => <Select id={id} value={start} onChange={(next) => setStart(String(next))} options={starts.map((one) => ({ value: one, label: t(`saves.starts_at.${one ? one.split(' ')[0]!.toLowerCase() : 'random'}`) }))} />}
            </Field>
            {players > 0 && <Alert type='warning'>{t('saves.players', { count: players })}</Alert>}
            {running && <p className='satfx-quiet'>{t('saves.safety')}</p>}
        </Sure>
    );
}

function Upload({ file, limit, exists, players, onClose, why }: { file: File; limit: number; exists: (name: string) => Save | undefined; players: number; onClose: () => void; why: (error: unknown) => string }) {
    const { t } = useWords();
    const api = useApi();
    const [name, setName] = useState(file.name.replace(/\.sav$/i, '').replace(BAD, '').slice(0, 100));
    const [load, setLoad] = useState(false);
    const send = useAct(
        () => {
            const form = new FormData();
            form.set('file', file);
            form.set('name', name.trim());
            form.set('load', load ? '1' : '0');
            form.set('replace', exists(name.trim()) ? '1' : '0');
            return api.post('/saves/upload', form);
        },
        t('saves.uploaded'),
        onClose,
    );
    const large = file.size > limit * 1024 * 1024;
    return (
        <Sure open title={t('saves.upload')} go={t('saves.upload_go')} off={!name.trim() || large} pending={send.isPending} onClose={onClose} onGo={() => send.mutate()}>
            <p className='satfx-quiet'>
                <bdi>{file.name}</bdi> {bytesToString(file.size)}
            </p>
            {large && <Alert type='warning'>{t('saves.too_large', { limit })}</Alert>}
            <Field label={t('saves.name')} help={exists(name.trim()) ? t('saves.replace_about', { name: apart(name.trim()) }) : undefined}>
                {(id) => <Input id={id} value={name} maxLength={100} onChange={(event) => setName(event.target.value.replace(BAD, ''))} />}
            </Field>
            <Switch checked={load} onChange={setLoad} label={t('saves.load_after')} />
            {load && players > 0 && <Alert type='warning'>{t('saves.players', { count: players })}</Alert>}
            {send.error ? (
                <p role='alert' className='satfx-wrong'>
                    {why(send.error)}
                </p>
            ) : null}
        </Sure>
    );
}

import { Alert, Button, Checkbox, Select, Switch, toast, useNavigationBlocker } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Settings as Data } from './api';
import { apart, Box, Field, Pending, Sure, Wrong } from './ui';
import { useWords } from './words';
import { sure as asking } from './address';

type Value = boolean | number;

const short = (key: string) => key.split('.').pop()!;
const on = (value: string | undefined) => value?.toLowerCase() === 'true';
/** The world rules this page has words for; anything else stands under its own name. */
const KNOWN = ['NoPower', 'NoUnlockCost', 'DisableArachnidCreatures', 'UnlockInstantAltRecipes', 'UnlockAllResearchSchematics', 'UnlockAllResourceSinkSchematics', 'NoBuildCost', 'GodMode', 'FlightMode'];

export function Settings() {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [server, setServer] = useState<Record<string, Value>>({});
    const [world, setWorld] = useState<Record<string, boolean>>({});
    const [asks, setAsks] = useState(false);
    const [sure, setSure] = useState(false);
    const list = useQuery({ queryKey: api.key('settings'), queryFn: () => api.get<Data>('/settings'), retry: false });
    const done = (data: Data) => {
        queries.setQueryData(api.key('settings'), data);
        if (data.lost?.length) toast.error(t('settings.lost', { name: data.lost.map(short).join(', ') }));
        else toast.success(data.safety ? t('settings.saved_kept', { name: apart(data.safety) }) : t('settings.saved'));
    };
    const save = useMutation({
        mutationFn: () => api.put<Data>('/settings', { values: server }),
        onSuccess: (data) => {
            setServer({});
            done(data);
        },
    });
    const change = useMutation({
        mutationFn: () => api.put<Data>('/settings/world', { values: world, forGood: sure }),
        onSuccess: (data) => {
            setWorld({});
            setAsks(false);
            setSure(false);
            done(data);
        },
    });
    useNavigationBlocker(Object.keys(server).length > 0, { confirm: asking(t('leave')) });
    if (!list.data) return <Pending error={list.error} again={() => void list.refetch()} />;
    const data = list.data;
    const minutes = (seconds: number) => new Intl.NumberFormat(locale, { style: 'unit', unit: 'minute', unitDisplay: 'long', maximumFractionDigits: 1 }).format(seconds / 60);
    const set = (key: string, value: Value, was: string) =>
        setServer(({ [key]: _, ...rest }) => ((typeof value === 'boolean' ? value === on(was) : value === Number(was)) ? rest : { ...rest, [key]: value }));
    const changed = Object.keys(server).length;

    return (
        <div className='satfx-stack'>
            <Box title={t('settings.server')} about={t('settings.server_about')}>
                <div className='satfx-settings'>
                    {Object.entries(data.kinds).map(([key, kind]) => {
                        const was = data.pending[key] ?? data.server[key]!;
                        const word = `options.${short(key)}`;
                        const help = (
                            <>
                                {t(`${word}_about`)}
                                {key in data.pending && <> {t('settings.after_restart')}</>}
                            </>
                        );
                        if (kind === 'switch') {
                            return (
                                <div key={key} className='satfx-field'>
                                    <Switch checked={(server[key] as boolean | undefined) ?? on(was)} onChange={(value) => set(key, value, was)} label={t(word)} />
                                    <p className='satfx-quiet'>{help}</p>
                                </div>
                            );
                        }
                        const value = (server[key] as number | undefined) ?? Math.round(Number(was));
                        const choices = kind === 'quality' ? [0, 1, 2, 3] : [...new Set([300, 600, 900, 1800, 3600, value])].sort((a, b) => a - b);
                        return (
                            <Field key={key} label={t(word)} help={help}>
                                {(id) => (
                                    <Select id={id} value={String(value)} onChange={(next) => set(key, Number(next), was)} options={choices.map((one) => ({ value: String(one), label: kind === 'quality' ? t(`settings.quality_${one}`) : minutes(one) }))} />
                                )}
                            </Field>
                        );
                    })}
                </div>
                {changed > 0 && (
                    <div className='satfx-row'>
                        <Button isLoading={save.isPending} onClick={() => save.mutate()}>
                            {t('settings.save')}
                        </Button>
                        <Button isSecondary color='grey' onClick={() => setServer({})}>
                            {t('settings.undo')}
                        </Button>
                    </div>
                )}
                <Wrong error={save.error} />
                <p className='satfx-quiet'>{t('settings.elsewhere')}</p>
            </Box>

            <Box title={t('settings.world')} about={t('settings.world_about')}>
                {!data.world ? (
                    <p className='satfx-quiet'>{t('settings.world_idle')}</p>
                ) : (
                    <>
                        <Alert type={data.world.creative ? 'info' : 'warning'}>{t(data.world.creative ? 'settings.creative_on' : 'settings.creative_off')}</Alert>
                        <div className='satfx-settings'>
                            {Object.entries(data.world.values)
                                .filter(([, value]) => /^(true|false)$/i.test(value))
                                .map(([key, value]) => (
                                    <div key={key} className='satfx-field'>
                                        <Switch
                                            checked={world[key] ?? on(value)}
                                            onChange={(next) => setWorld(({ [key]: _, ...rest }) => (next === on(value) ? rest : { ...rest, [key]: next }))}
                                            label={KNOWN.includes(short(key)) ? t(`rules.${short(key)}`) : short(key)}
                                        />
                                        {KNOWN.includes(short(key)) && <p className='satfx-quiet'>{t(`rules.${short(key)}_about`)}</p>}
                                    </div>
                                ))}
                        </div>
                        {Object.keys(world).length > 0 && (
                            <div className='satfx-row'>
                                <Button isLoading={change.isPending && !asks} onClick={() => (data.world!.creative ? change.mutate() : setAsks(true))}>
                                    {t('settings.save')}
                                </Button>
                                <Button isSecondary color='grey' onClick={() => setWorld({})}>
                                    {t('settings.undo')}
                                </Button>
                            </div>
                        )}
                        {!asks && <Wrong error={change.error} />}
                    </>
                )}
            </Box>

            <Sure open={asks} danger title={t('settings.for_good_title')} go={t('settings.for_good_go')} off={!sure} pending={change.isPending} error={change.error} onClose={() => setAsks(false)} onGo={() => change.mutate()}>
                <p>{t('settings.for_good_about')}</p>
                <label className='satfx-check'>
                    <Checkbox name='satfx-for-good' checked={sure} onChange={(checked) => setSure(checked)} />
                    <span>{t('settings.for_good_yes')}</span>
                </label>
            </Sure>
        </div>
    );
}

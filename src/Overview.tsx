import { Alert, Button, Input, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useApi, type Cert, type Overview as Data } from './api';
import { apart, Box, Dot, Field, lasted, Sure, useAct, Wrong } from './ui';
import { useWords } from './words';

export function Overview({ data, again }: { data: Data; again: () => void }) {
    const { t, locale } = useWords();
    const may = useServerPermission('ext.satisfactorytools.connect');
    const { state, game } = data;
    const number = (value: number) => new Intl.NumberFormat(locale).format(value);

    return (
        <div className='satfx-stack'>
            {state === 'ready' && game && (
                <Box
                    title={game.running ? apart(game.session) : t('overview.no_session')}
                    about={
                        <>
                            <Dot tone={game.running ? (game.paused ? 'warn' : 'good') : 'off'} />
                            {t(game.running ? (game.paused ? 'overview.paused' : 'overview.running') : 'overview.idle')}
                        </>
                    }
                >
                    <dl className='satfx-facts'>
                        <Fact name={t('overview.players')}>{t('overview.of', { now: number(game.players), max: number(game.limit) })}</Fact>
                        <Fact name={t('overview.tier')}>{game.running ? number(game.tier) : t('none')}</Fact>
                        <Fact name={t('overview.phase')}>{game.running && game.phase !== null ? number(game.phase) : t('none')}</Fact>
                        <Fact name={t('overview.rate')}>{game.running ? number(game.rate) : t('none')}</Fact>
                        <Fact name={t('overview.played')}>{game.running ? lasted(game.seconds, locale) : t('none')}</Fact>
                        <Fact name={t('overview.autoload')}>{game.autoload ? <bdi>{game.autoload}</bdi> : t('none')}</Fact>
                    </dl>
                </Box>
            )}

            {(state === 'off' || state === 'unreachable' || state === 'no_port') && (
                <Box title={t(`setup.${state}`)} about={t(`setup.${state}_about`, { port: data.port ?? '' })}>
                    {state === 'unreachable' && (
                        <Button isSecondary color='grey' onClick={again}>
                            {t('again')}
                        </Button>
                    )}
                </Box>
            )}

            {(state === 'untrusted' || state === 'changed') &&
                (data.cert ? <Trust cert={data.cert} changed={state === 'changed'} may={may} /> : <Box title={t('setup.unreachable')} about={t('setup.unreachable_about', { port: data.port ?? '' })} />)}
            {state === 'unclaimed' && (may ? <Claim /> : <Box title={t('setup.unclaimed')} about={t('setup.ask_owner')} />)}
            {state === 'signin' && (may ? <SignIn /> : <Box title={t('setup.signin')} about={t('setup.ask_owner')} />)}

            {state === 'unclaimed' && <Alert type='warning'>{t('setup.unclaimed_warning')}</Alert>}

            {data.warnings.length > 0 && (
                <Box title={t('overview.look')}>
                    <ul className='satfx-warnings'>
                        {data.warnings.map((one) => (
                            <li key={one.word}>
                                <Dot tone={one.level} />
                                <span>{t(`warnings.${one.word}`, one.about)}</span>
                            </li>
                        ))}
                    </ul>
                </Box>
            )}
            {state === 'ready' && data.warnings.length === 0 && (
                <p className='satfx-quiet'>
                    <Dot tone='good' />
                    {t('overview.all_well')}
                </p>
            )}
        </div>
    );
}

const Fact = ({ name, children }: { name: string; children: React.ReactNode }) => (
    <div>
        <dt>{name}</dt>
        <dd>{children}</dd>
    </div>
);

function Trust({ cert, changed, may }: { cert: Cert; changed: boolean; may: boolean }) {
    const { t } = useWords();
    const api = useApi();
    const [asks, setAsks] = useState(false);
    const trust = useAct(() => api.post('/trust', { pin: cert.pin }), t('setup.trusted'), () => setAsks(false));
    return (
        <Box title={t(changed ? 'setup.changed' : 'setup.untrusted')} about={t(changed ? 'setup.changed_about' : 'setup.untrusted_about')}>
            <code className='satfx-code' dir='ltr'>
                {cert.shown}
            </code>
            <p className={cert.said === 'other' ? 'satfx-wrong' : 'satfx-quiet'}>
                <Dot tone={cert.said === 'same' ? 'good' : cert.said === 'other' ? 'bad' : 'note'} />
                {t(`setup.said_${cert.said}`)}
            </p>
            {may ? (
                <div className='satfx-row'>
                    <Button isLoading={trust.isPending} onClick={() => (changed || cert.said === 'other' ? setAsks(true) : trust.mutate())}>
                        {t(changed ? 'setup.trust_new' : 'setup.trust')}
                    </Button>
                </div>
            ) : (
                <p className='satfx-quiet'>{t('setup.ask_owner')}</p>
            )}
            {!asks && <Wrong error={trust.error} />}
            <Sure open={asks} danger title={t('setup.trust_new')} go={t('setup.trust_new')} pending={trust.isPending} error={trust.error} onClose={() => setAsks(false)} onGo={() => trust.mutate()}>
                <p>{t('setup.trust_new_about')}</p>
            </Sure>
        </Box>
    );
}

const fine = (password: string) => password.length >= 6 && password.length <= 100;

function Claim() {
    const { t } = useWords();
    const api = useApi();
    const [name, setName] = useState('');
    const [password, setPassword] = useState('');
    const [player, setPlayer] = useState('');
    const claim = useAct<void>(() => api.post('/claim', { name: name.trim(), password, player: player || null }), (result: { player: boolean }) => t(result.player ? 'setup.claimed' : 'setup.claimed_no_player'));
    const ready = name.trim() !== '' && fine(password) && (player === '' || (fine(player) && player !== password));
    return (
        <Box title={t('setup.unclaimed')} about={t('setup.unclaimed_about')}>
            <form
                className='satfx-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (ready) claim.mutate();
                }}
            >
                <Field label={t('setup.name')}>{(id) => <Input id={id} value={name} maxLength={64} onChange={(event) => setName(event.target.value)} />}</Field>
                <Field label={t('setup.admin')} help={t('setup.admin_about')}>
                    {(id) => <Input id={id} type='password' autoComplete='new-password' value={password} maxLength={100} onChange={(event) => setPassword(event.target.value)} />}
                </Field>
                <Field label={t('setup.player')} help={player !== '' && player === password ? t('stops.password_in_use') : t('setup.player_about')}>
                    {(id) => <Input id={id} type='password' autoComplete='new-password' value={player} maxLength={100} onChange={(event) => setPlayer(event.target.value)} />}
                </Field>
                <div className='satfx-row'>
                    <Button type='submit' disabled={!ready} isLoading={claim.isPending}>
                        {t('setup.claim')}
                    </Button>
                </div>
                <Wrong error={claim.error} />
            </form>
        </Box>
    );
}

function SignIn() {
    const { t } = useWords();
    const api = useApi();
    const [password, setPassword] = useState('');
    const sign = useAct(() => api.post('/signin', { password }), t('setup.signed_in'));
    return (
        <Box title={t('setup.signin')} about={t('setup.signin_about')}>
            <form
                className='satfx-form'
                onSubmit={(event) => {
                    event.preventDefault();
                    if (password) sign.mutate();
                }}
            >
                <Field label={t('setup.admin')}>{(id) => <Input id={id} type='password' autoComplete='current-password' value={password} maxLength={100} onChange={(event) => setPassword(event.target.value)} />}</Field>
                <div className='satfx-row'>
                    <Button type='submit' disabled={!password} isLoading={sign.isPending}>
                        {t('setup.signin_go')}
                    </Button>
                </div>
                <Wrong error={sign.error} />
            </form>
        </Box>
    );
}

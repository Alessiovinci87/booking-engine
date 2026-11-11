import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useSearchParams } from 'react-router';

import { calendarsApi, CHANNEL_SOURCES, type ChannelSource, type ExternalCalendar, type IcsFeed } from '../api/calendars';
import { ApiError, fieldErrors } from '../api/client';
import { useErrorMessage } from '../auth/session';
import {
    dangerButton,
    EmptyState,
    Field,
    FormError,
    inputClass,
    Loading,
    primaryButton,
    secondaryButton,
    Section,
    TextInput,
    useConfirm,
} from '../components/Form';
import { Icon } from '../components/icons';
import { PageHeader, pageClass } from '../components/PageHeader';
import { UnitSelect, useAllUnits } from '../components/Reservations';
import { formatDateTime } from '../dates';

const healthColors: Record<ExternalCalendar['health'], string> = {
    ACTIVE: 'bg-success-soft text-success border-success/30',
    DEGRADED: 'bg-warning-soft text-warning border-warning/30',
    UNHEALTHY: 'bg-danger-soft text-danger border-danger/30',
    DISABLED: 'bg-surface-muted text-muted border-line',
};

type Wizard = { source: ChannelSource | null; step: 1 | 2 | 3 };

/**
 * Calendari OTA dell'unità (06 "Topologia richiesta: a stella", 5.6–5.8, 9.4): una scheda per OTA con lo
 * stato nei due versi (calendario dell'OTA importato qui, nostro calendario esportato per quell'OTA),
 * procedura guidata in tre passi per collegarne una nuova e checklist di collegamento. Un feed per
 * destinazione, mai un feed generico.
 */
export function CalendarsPage() {
    const { t } = useTranslation();
    const [params, setParams] = useSearchParams();
    const { options, isPending } = useAllUnits();
    const unit = params.get('unit') ?? options[0]?.unit.id ?? '';
    const [wizard, setWizard] = useState<Wizard | null>(null);

    if (isPending) {
        return <Loading page />;
    }

    return (
        <main className={pageClass}>
            <PageHeader
                title={t('calendars.title')}
                description={t('calendars.intro')}
                actions={
                    unit !== '' && (
                        <button type="button" className={`${primaryButton} inline-flex items-center gap-2`} onClick={() => setWizard({ source: null, step: 1 })} data-testid="ota-connect">
                            <Icon name="plus" size={16} />
                            {t('calendars.connect')}
                        </button>
                    )
                }
            />
            <div className="max-w-sm">
                <Field label={t('reservation.unit')}>
                    <UnitSelect
                        options={options}
                        value={unit}
                        onChange={(id) => {
                            setWizard(null);
                            setParams({ unit: id });
                        }}
                        className={inputClass}
                    />
                </Field>
            </div>
            {unit !== '' && (
                <div className="space-y-6" key={unit}>
                    {wizard !== null && <ConnectWizard unitId={unit} wizard={wizard} onChange={setWizard} />}
                    <OtaCards unitId={unit} onConnect={(source) => setWizard({ source, step: 2 })} />
                    <ChecklistSection unitId={unit} />
                </div>
            )}
        </main>
    );
}

function useRefresh(unitId: string) {
    const queryClient = useQueryClient();

    return () => {
        void queryClient.invalidateQueries({ queryKey: ['external-calendars', unitId] });
        void queryClient.invalidateQueries({ queryKey: ['calendar-checklist', unitId] });
        void queryClient.invalidateQueries({ queryKey: ['ics-feeds', unitId] });
    };
}

/** Una scheda per OTA collegata (almeno un verso): riceviamo le loro prenotazioni / ricevono le nostre. */
function OtaCards({ unitId, onConnect }: { unitId: string; onConnect: (source: ChannelSource) => void }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const refresh = useRefresh(unitId);
    const calendars = useQuery({ queryKey: ['external-calendars', unitId], queryFn: () => calendarsApi.calendars(unitId) });
    const feeds = useQuery({ queryKey: ['ics-feeds', unitId], queryFn: () => calendarsApi.feeds(unitId) });
    const create = useMutation({ mutationFn: (destination: ChannelSource) => calendarsApi.createFeed(unitId, destination), onSuccess: refresh });

    if (calendars.isPending || feeds.isPending) {
        return <Loading />;
    }
    if (calendars.isError || feeds.isError) {
        return <FormError message={errorMessage(calendars.error ?? feeds.error)} />;
    }

    const channels = CHANNEL_SOURCES.filter((s) => calendars.data.some((c) => c.source === s) || feeds.data.some((f) => f.destination === s));

    if (channels.length === 0) {
        return <EmptyState title={t('calendars.noChannels')} />;
    }

    return (
        <div className="space-y-4">
            {channels.map((source) => {
                const imported = calendars.data.filter((c) => c.source === source);
                const exported = feeds.data.filter((f) => f.destination === source);
                const receiving = imported.some((c) => c.health === 'ACTIVE');
                const sending = exported.some((f) => f.status === 'ACTIVE' && f.last_fetched_at !== null && !f.not_read_warning);
                const state = receiving && sending ? 'ok' : imported.length > 0 && exported.some((f) => f.status === 'ACTIVE') ? 'check' : 'half';
                const stateClass = { ok: 'bg-success-soft text-success', check: 'bg-warning-soft text-warning', half: 'bg-info-soft text-info' }[state];

                return (
                    <section
                        key={source}
                        aria-labelledby={`ota-${source}`}
                        className="overflow-hidden rounded-tile bg-surface shadow-tile"
                        data-testid="ota-card"
                        data-source={source}
                        data-state={state}
                    >
                        <header className="flex flex-wrap items-center justify-between gap-3 border-b border-line-soft px-5 py-4">
                            <h2 id={`ota-${source}`} className="text-lg font-bold text-ink">
                                {t(`channelSource.${source}`)}
                            </h2>
                            <span className={`rounded-full px-3 py-1 text-xs font-semibold ${stateClass}`}>{t(`calendars.state.${state}`)}</span>
                        </header>
                        <div className="grid divide-y divide-line-soft lg:grid-cols-2 lg:divide-x lg:divide-y-0">
                            <div className="px-5 py-4">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-ink">
                                    <Icon name="sync" size={16} />
                                    {t('calendars.inbound', { channel: t(`channelSource.${source}`) })}
                                </h3>
                                {imported.length === 0 ? (
                                    <div className="mt-3 space-y-3 text-sm text-muted">
                                        <p>{t('calendars.inboundMissing')}</p>
                                        <button type="button" className={secondaryButton} onClick={() => onConnect(source)}>
                                            {t('calendars.pasteTheirs')}
                                        </button>
                                    </div>
                                ) : (
                                    <ul className="divide-y divide-line-soft" data-testid="external-calendar-list">
                                        {imported.map((calendar) => (
                                            <CalendarRow key={calendar.id} calendar={calendar} onChange={refresh} />
                                        ))}
                                    </ul>
                                )}
                            </div>
                            <div className="px-5 py-4">
                                <h3 className="flex items-center gap-2 text-sm font-semibold text-ink">
                                    <Icon name="external" size={16} />
                                    {t('calendars.outbound', { channel: t(`channelSource.${source}`) })}
                                </h3>
                                {!exported.some((f) => f.status === 'ACTIVE') && (
                                    <div className="mt-3 space-y-3 text-sm text-muted">
                                        <p>{t('calendars.outboundMissing')}</p>
                                        <button type="button" className={secondaryButton} disabled={create.isPending} onClick={() => create.mutate(source)}>
                                            {t('calendars.createFeed', { destination: t(`channelSource.${source}`) })}
                                        </button>
                                    </div>
                                )}
                                <ul className="divide-y divide-line-soft" data-testid="feed-list">
                                    {exported.map((feed) => (
                                        <FeedRow key={feed.id} feed={feed} onChange={refresh} />
                                    ))}
                                </ul>
                                {create.isError && create.variables === source && <FormError message={errorMessage(create.error)} />}
                            </div>
                        </div>
                    </section>
                );
            })}
        </div>
    );
}

/** Procedura guidata (9.4): 1 scegli l'OTA, 2 incolla il loro indirizzo, 3 copia il nostro. */
function ConnectWizard({ unitId, wizard, onChange }: { unitId: string; wizard: Wizard; onChange: (wizard: Wizard | null) => void }) {
    const { t } = useTranslation();
    const steps = [t('calendars.wizard.step1'), t('calendars.wizard.step2'), t('calendars.wizard.step3')];

    return (
        <section aria-labelledby="ota-wizard-title" className="rounded-tile border border-brand-200 bg-surface p-5 shadow-tile sm:p-6" data-testid="ota-wizard">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <h2 id="ota-wizard-title" className="text-lg font-bold text-ink">
                    {t('calendars.wizard.title')}
                </h2>
                <button type="button" className={secondaryButton} onClick={() => onChange(null)}>
                    {t('common.cancel')}
                </button>
            </div>
            <ol className="mt-4 grid gap-2 sm:grid-cols-3">
                {steps.map((label, index) => {
                    const number = index + 1;
                    const current = number === wizard.step;
                    const done = number < wizard.step;

                    return (
                        <li
                            key={label}
                            aria-current={current ? 'step' : undefined}
                            className={`flex items-center gap-2.5 rounded-control px-3 py-2 text-sm ${current ? 'bg-brand-50 font-semibold text-brand-900' : 'text-muted'}`}
                        >
                            <span
                                className={`grid size-7 shrink-0 place-items-center rounded-full text-xs font-bold ${current || done ? 'bg-brand-700 text-white' : 'border border-line text-muted'}`}
                                aria-hidden="true"
                            >
                                {done ? <Icon name="check" size={14} /> : number}
                            </span>
                            {label}
                        </li>
                    );
                })}
            </ol>
            <div className="mt-5">
                {wizard.step === 1 && <WizardChoose source={wizard.source} onNext={(source) => onChange({ source, step: 2 })} />}
                {wizard.step === 2 && wizard.source !== null && (
                    <WizardPaste
                        unitId={unitId}
                        source={wizard.source}
                        onBack={() => onChange({ ...wizard, step: 1 })}
                        onNext={() => onChange({ ...wizard, step: 3 })}
                    />
                )}
                {wizard.step === 3 && wizard.source !== null && <WizardCopy unitId={unitId} source={wizard.source} onDone={() => onChange(null)} />}
            </div>
        </section>
    );
}

function WizardChoose({ source, onNext }: { source: ChannelSource | null; onNext: (source: ChannelSource) => void }) {
    const { t } = useTranslation();
    const [choice, setChoice] = useState<ChannelSource>(source ?? 'BOOKING');

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                onNext(choice);
            }}
            className="space-y-4"
        >
            <fieldset>
                <legend className="text-sm font-medium text-ink">{t('calendars.wizard.chooseLegend')}</legend>
                <div className="mt-2 grid gap-2 sm:grid-cols-3">
                    {CHANNEL_SOURCES.map((s) => (
                        <label
                            key={s}
                            className={`flex min-h-tap cursor-pointer items-center gap-3 rounded-control border px-4 py-3 text-sm font-semibold ${choice === s ? 'border-brand-600 bg-brand-50 text-brand-900' : 'border-line text-ink'}`}
                        >
                            <input type="radio" name="ota" value={s} checked={choice === s} onChange={() => setChoice(s)} />
                            {t(`channelSource.${s}`)}
                        </label>
                    ))}
                </div>
            </fieldset>
            <button type="submit" className={primaryButton}>
                {t('calendars.wizard.next')}
            </button>
        </form>
    );
}

function WizardPaste({ unitId, source, onBack, onNext }: { unitId: string; source: ChannelSource; onBack: () => void; onNext: () => void }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const refresh = useRefresh(unitId);
    const [url, setUrl] = useState('');
    const [switchToRequest, setSwitchToRequest] = useState(false);
    const add = useMutation({
        mutationFn: () => calendarsApi.addCalendar(unitId, { source, url: url.trim(), switch_to_request: switchToRequest }),
        onSuccess: () => {
            refresh();
            onNext();
        },
    });
    const needsSwitch = add.error instanceof ApiError && add.error.code === 'UNIT_IS_INSTANT';
    const reason = add.error instanceof ApiError && add.error.code === 'INVALID_ICAL_URL' ? String(add.error.details.reason ?? '') : '';
    const channel = t(`channelSource.${source}`);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        add.mutate();
    };

    return (
        <form onSubmit={submit} noValidate className="space-y-4" data-testid="external-calendar-form">
            <p className="text-sm text-muted">{t('calendars.wizard.pasteIntro', { channel })}</p>
            <Field label={t('calendars.url')} errors={fieldErrors(add.error).url} hint={t('calendars.urlHint')}>
                <TextInput value={url} onChange={setUrl} inputMode="url" placeholder="https://" />
            </Field>
            {needsSwitch && (
                <label className="flex items-start gap-2 text-sm text-warning">
                    <input type="checkbox" checked={switchToRequest} onChange={(e) => setSwitchToRequest(e.target.checked)} name="switch_to_request" className="mt-0.5" />
                    {t('calendars.switchToRequest')}
                </label>
            )}
            {add.isError && !needsSwitch && (
                <FormError message={reason !== '' ? t(`fetchError.${reason}`, { defaultValue: errorMessage(add.error) }) : errorMessage(add.error)} />
            )}
            <div className="flex flex-wrap gap-2">
                <button type="button" className={secondaryButton} onClick={onBack}>
                    {t('calendars.wizard.back')}
                </button>
                <button type="submit" className={primaryButton} disabled={add.isPending || url.trim() === ''}>
                    {add.isPending ? t('calendars.syncing') : t('calendars.add')}
                </button>
                <button type="button" className={secondaryButton} onClick={onNext}>
                    {t('calendars.wizard.skip')}
                </button>
            </div>
        </form>
    );
}

function WizardCopy({ unitId, source, onDone }: { unitId: string; source: ChannelSource; onDone: () => void }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const refresh = useRefresh(unitId);
    const feeds = useQuery({ queryKey: ['ics-feeds', unitId], queryFn: () => calendarsApi.feeds(unitId) });
    const create = useMutation({ mutationFn: () => calendarsApi.createFeed(unitId, source), onSuccess: refresh });
    const [copied, setCopied] = useState(false);
    const feed: IcsFeed | undefined = feeds.data?.find((f) => f.destination === source && f.status === 'ACTIVE');
    const channel = t(`channelSource.${source}`);

    const copy = async (url: string) => {
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <div className="space-y-4">
            <p className="text-sm text-muted">{t('calendars.wizard.copyIntro', { channel })}</p>
            {feeds.isPending && <Loading lines={1} />}
            {feeds.data !== undefined && feed === undefined && (
                <button type="button" className={primaryButton} disabled={create.isPending} onClick={() => create.mutate()}>
                    {t('calendars.createFeed', { destination: channel })}
                </button>
            )}
            {feed?.url != null && (
                <div className="flex flex-wrap items-center gap-2">
                    <code className="min-w-0 flex-1 rounded-control bg-canvas px-3 py-2.5 text-xs break-all text-ink" data-testid="ota-wizard-feed">
                        {feed.url}
                    </code>
                    <button type="button" className={secondaryButton} onClick={() => void copy(feed.url ?? '')}>
                        {copied ? t('calendars.copied') : t('calendars.copyFeed')}
                    </button>
                </div>
            )}
            {create.isError && <FormError message={errorMessage(create.error)} />}
            <p className="text-sm text-muted">{t('calendars.wizard.copyThen', { channel })}</p>
            <button type="button" className={primaryButton} onClick={onDone} disabled={feed === undefined}>
                {t('calendars.wizard.done')}
            </button>
        </div>
    );
}

function CalendarRow({ calendar, onChange }: { calendar: ExternalCalendar; onChange: () => void }) {
    const { t } = useTranslation();
    const confirmation = useConfirm();
    const errorMessage = useErrorMessage();
    const [showRuns, setShowRuns] = useState(false);
    const [newUrl, setNewUrl] = useState<string | null>(null);
    const runs = useQuery({ queryKey: ['sync-runs', calendar.id], queryFn: () => calendarsApi.runs(calendar.id), enabled: showRuns });
    const syncNow = useMutation({ mutationFn: () => calendarsApi.syncNow(calendar.id), onSuccess: onChange });
    const toggle = useMutation({
        mutationFn: () => calendarsApi.updateCalendar(calendar.id, { status: calendar.status === 'DISABLED' ? 'ACTIVE' : 'DISABLED' }),
        onSuccess: onChange,
    });
    const changeUrl = useMutation({
        mutationFn: (url: string) => calendarsApi.updateCalendar(calendar.id, { url }),
        onSuccess: () => {
            setNewUrl(null);
            onChange();
        },
    });
    const remove = useMutation({ mutationFn: () => calendarsApi.removeCalendar(calendar.id), onSuccess: onChange });
    const error = syncNow.error ?? toggle.error ?? changeUrl.error ?? remove.error;
    const disabled = calendar.status === 'DISABLED';

    return (
        <li className="py-4" data-testid="external-calendar-row" data-health={calendar.health}>
            <div className="flex flex-wrap items-start justify-between gap-3 text-sm">
                <div className="space-y-1">
                    <p className="font-medium text-ink">
                        {t(`channelSource.${calendar.source}`)} · {calendar.url_host ?? '—'}
                    </p>
                    {calendar.demo && <p className="text-xs text-muted">{t('calendars.demo')}</p>}
                    <p className="text-ink">
                        {calendar.last_success_at !== null
                            ? t('calendars.lastSuccess', { date: formatDateTime(calendar.last_success_at) })
                            : t('calendars.neverSynced')}
                        {calendar.active_events !== null && ` · ${t('calendars.events', { count: calendar.active_events })}`}
                    </p>
                    {calendar.consecutive_failures > 0 && <p className="text-warning">{t('calendars.failures', { count: calendar.consecutive_failures })}</p>}
                    {calendar.health === 'UNHEALTHY' && <p className="text-danger">{t('calendars.unhealthyHint')}</p>}
                    {calendar.health === 'DEGRADED' && <p className="text-warning">{t('calendars.degradedHint')}</p>}
                </div>
                <span className={`rounded-full border px-2 py-0.5 text-xs font-medium ${healthColors[calendar.health]}`} data-testid="calendar-health">
                    {t(`calendarHealth.${calendar.health}`)}
                </span>
            </div>
            <div className="mt-3 flex flex-wrap gap-2">
                {!disabled && (
                    <button type="button" className={secondaryButton} disabled={syncNow.isPending} onClick={() => syncNow.mutate()}>
                        {syncNow.isPending ? t('calendars.syncing') : t('calendars.syncNow')}
                    </button>
                )}
                <button type="button" className={secondaryButton} onClick={() => setNewUrl(newUrl === null ? '' : null)}>
                    {t('calendars.changeUrl')}
                </button>
                <button type="button" className={secondaryButton} disabled={toggle.isPending} onClick={() => toggle.mutate()}>
                    {disabled ? t('calendars.enable') : t('calendars.disable')}
                </button>
                <button type="button" className={secondaryButton} onClick={() => setShowRuns((v) => !v)}>
                    {showRuns ? t('calendars.hideRuns') : t('calendars.showRuns')}
                </button>
                <button
                    type="button"
                    className={dangerButton}
                    disabled={remove.isPending}
                    onClick={() => confirmation.ask({ title: t('calendars.removeConfirm'), confirmLabel: t('calendars.remove'), action: () => remove.mutate() })}
                >
                    {t('calendars.remove')}
                </button>
                {confirmation.dialog}
            </div>
            {newUrl !== null && (
                <div className="mt-3 flex flex-wrap items-end gap-2">
                    <div className="min-w-64 flex-1">
                        <Field label={t('calendars.newUrl')} hint={t('calendars.changeUrlHint')}>
                            <TextInput value={newUrl} onChange={setNewUrl} inputMode="url" placeholder="https://" />
                        </Field>
                    </div>
                    <button type="button" className={primaryButton} disabled={changeUrl.isPending || newUrl.trim() === ''} onClick={() => changeUrl.mutate(newUrl.trim())}>
                        {t('common.save')}
                    </button>
                </div>
            )}
            {showRuns && (
                <div className="relative mt-3 overflow-x-auto" tabIndex={0}>
                    {runs.isPending && <Loading />}
                    {runs.data !== undefined && (
                        <table className="min-w-full text-left text-xs" data-testid="sync-runs">
                            <thead className="text-muted">
                                <tr>
                                    <th className="py-1 pr-3">{t('calendars.runStarted')}</th>
                                    <th className="py-1 pr-3">{t('calendars.runOutcome')}</th>
                                    <th className="py-1 pr-3">{t('calendars.runEvents')}</th>
                                </tr>
                            </thead>
                            <tbody className="text-ink">
                                {runs.data.map((run) => (
                                    <tr key={run.id} className="border-t border-line-soft">
                                        <td className="py-1 pr-3">{formatDateTime(run.started_at)}</td>
                                        <td className="py-1 pr-3">
                                            {run.outcome !== null ? t(`syncOutcome.${run.outcome}`, { defaultValue: run.outcome }) : '—'}
                                            {run.error_code !== null && ` · ${run.error_code}`}
                                        </td>
                                        <td className="py-1 pr-3">
                                            {t('calendars.runCounts', { seen: run.events_seen, added: run.events_added, removed: run.events_removed })}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>
            )}
            {error !== null && <FormError message={errorMessage(error)} />}
        </li>
    );
}

function FeedRow({ feed, onChange }: { feed: IcsFeed; onChange: () => void }) {
    const { t } = useTranslation();
    const confirmation = useConfirm();
    const errorMessage = useErrorMessage();
    const [copied, setCopied] = useState(false);
    const rotate = useMutation({ mutationFn: () => calendarsApi.rotateFeed(feed.id), onSuccess: onChange });

    const copy = async () => {
        if (feed.url === null) {
            return;
        }

        try {
            await navigator.clipboard.writeText(feed.url);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <li className="py-4 text-sm" data-testid="feed-row" data-status={feed.status} data-destination={feed.destination}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <p className="font-medium text-ink">{t('calendars.feedFor', { destination: t(`channelSource.${feed.destination}`) })}</p>
                    <p className="text-ink">
                        {feed.last_fetched_at !== null ? t('calendars.lastRead', { date: formatDateTime(feed.last_fetched_at) }) : t('calendars.neverRead')}
                    </p>
                    {feed.not_read_warning && <p className="text-warning">{t('calendars.notReadWarning')}</p>}
                    {feed.retires_at !== null && <p className="text-muted">{t('calendars.retiresAt', { date: formatDateTime(feed.retires_at) })}</p>}
                    {feed.url !== null && feed.status === 'ACTIVE' && <p className="break-all text-xs text-muted">{feed.url}</p>}
                </div>
                <span className="inline-flex items-center rounded-md bg-surface-muted px-2 py-0.5 text-xs font-semibold text-ink">{t(`feedStatus.${feed.status}`)}</span>
            </div>
            {feed.status === 'ACTIVE' && (
                <div className="mt-3 flex flex-wrap gap-2">
                    <button type="button" className={secondaryButton} onClick={() => void copy()}>
                        {copied ? t('calendars.copied') : t('calendars.copyFeed')}
                    </button>
                    <button
                        type="button"
                        className={dangerButton}
                        disabled={rotate.isPending}
                        onClick={() => confirmation.ask({ title: t('calendars.rotateConfirm'), confirmLabel: t('calendars.rotate'), action: () => rotate.mutate() })}
                    >
                        {t('calendars.rotate')}
                    </button>
                    {confirmation.dialog}
                </div>
            )}
            {rotate.isError && <FormError message={errorMessage(rotate.error)} />}
        </li>
    );
}

function ChecklistSection({ unitId }: { unitId: string }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const checklist = useQuery({ queryKey: ['calendar-checklist', unitId], queryFn: () => calendarsApi.checklist(unitId) });
    const confirm = useMutation({
        mutationFn: (step: string) => calendarsApi.confirmStep(unitId, step),
        onSuccess: (data) => queryClient.setQueryData(['calendar-checklist', unitId], data),
    });

    return (
        <Section title={t('calendars.checklist')}>
            <p className="mb-4 text-sm text-muted">{t('calendars.checklistIntro')}</p>
            {checklist.isPending && <Loading />}
            {checklist.data?.steps.length === 0 && <EmptyState title={t('calendars.checklistEmpty')} />}
            {checklist.data?.complete === true && <p className="mb-3 text-sm font-medium text-success">{t('calendars.checklistComplete')}</p>}
            <ul className="space-y-2" data-testid="checklist">
                {checklist.data?.steps.map((step) => {
                    const [, name] = step.key.includes('.') ? step.key.split('.') : [null, step.key];
                    const channel = step.channel !== null ? t(`channelSource.${step.channel}`) : '';

                    return (
                        <li key={step.key} className="flex flex-wrap items-center justify-between gap-2 text-sm" data-testid="checklist-step" data-done={step.done ? '1' : '0'}>
                            <span className={step.done ? 'text-success' : 'text-ink'}>
                                {step.done ? '✓ ' : '○ '}
                                {t(`checklistStep.${name}`, { channel })}
                                {step.evidence.last_fetched_at !== undefined &&
                                    ` · ${step.evidence.last_fetched_at !== null ? t('calendars.lastRead', { date: formatDateTime(step.evidence.last_fetched_at) }) : t('calendars.neverRead')}`}
                            </span>
                            {step.kind === 'manual' && !step.done && (
                                <button type="button" className={secondaryButton} disabled={confirm.isPending} onClick={() => confirm.mutate(step.key)}>
                                    {t('calendars.confirmStep')}
                                </button>
                            )}
                        </li>
                    );
                })}
            </ul>
            {confirm.isError && <FormError message={errorMessage(confirm.error)} />}
        </Section>
    );
}

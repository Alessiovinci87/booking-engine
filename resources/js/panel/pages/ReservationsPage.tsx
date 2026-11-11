import { useInfiniteQuery, useQueries } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';

import { cardClass, DateTile, PillFilter, stretchedLinkClass } from '../../shared/ui';
import { type ReservationFilters, type ReservationStatus, type ReservationSummary, reservationsApi } from '../api/reservations';
import { useErrorMessage } from '../auth/session';
import { EmptyState, FormError, inputClass, Loading, primaryButton, secondaryButton } from '../components/Form';
import { Icon } from '../components/icons';
import { PageHeader, pageClass } from '../components/PageHeader';
import { StatusBadge, UnitSelect, useAllUnits } from '../components/Reservations';
import { formatDate, formatDateTime } from '../dates';
import { formatMoney } from '../money';

/** Schede per stato (9.3, ADR-0019): ogni scheda è un gruppo di stati di 03. */
const TABS = {
    all: [],
    action: ['AWAITING_APPROVAL', 'CAPTURE_FAILED'],
    payment: ['AWAITING_PAYMENT', 'CAPTURING'],
    confirmed: ['CONFIRMED'],
    closed: ['CANCELLED', 'REJECTED', 'EXPIRED', 'PAYMENT_FAILED'],
} satisfies Record<string, ReservationStatus[]>;

type Tab = keyof typeof TABS;
const TAB_KEYS = Object.keys(TABS) as Tab[];

function tabOf(statuses: string[]): Tab {
    const key = [...statuses].sort().join(',');

    return TAB_KEYS.find((tab) => [...TABS[tab]].sort().join(',') === key) ?? 'all';
}

/**
 * Elenco delle prenotazioni (3.8, 9.3): schede per stato con i contatori, filtri per periodo, unità e
 * codice nell'URL, dettaglio laterale della prenotazione selezionata. Le operazioni complete restano
 * nella pagina di dettaglio.
 */
export function ReservationsPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const [params, setParams] = useSearchParams();
    const { options } = useAllUnits();
    const statuses = params.getAll('status') as ReservationStatus[];
    const tab = tabOf(statuses);
    const base: ReservationFilters = {
        from: params.get('from') ?? undefined,
        to: params.get('to') ?? undefined,
        unit_id: params.get('unit') ?? undefined,
        q: params.get('q') ?? undefined,
    };
    const filters: ReservationFilters = { ...base, status: statuses };
    const list = useInfiniteQuery({
        queryKey: ['reservations', filters],
        queryFn: ({ pageParam }) => reservationsApi.list({ ...filters, cursor: pageParam ?? undefined }),
        initialPageParam: null as string | null,
        getNextPageParam: (last) => last.next_cursor,
    });
    // Contatori delle schede con gli stessi filtri (prima pagina: "50+" se ce ne sono altre).
    const counts = useQueries({
        queries: TAB_KEYS.map((key) => ({
            queryKey: ['reservations', { ...base, status: TABS[key] }, 'count'],
            queryFn: () => reservationsApi.list({ ...base, status: TABS[key] }),
            staleTime: 30_000,
        })),
    });
    const rows = list.data?.pages.flatMap((page) => page.data) ?? [];
    const selected = rows.find((r) => r.id === params.get('sel')) ?? rows[0];

    const update = (change: (next: URLSearchParams) => void) => {
        const next = new URLSearchParams(params);
        change(next);
        setParams(next, { replace: true });
    };
    const chooseTab = (key: Tab) =>
        update((next) => {
            next.delete('status');
            next.delete('sel');
            TABS[key].forEach((s) => next.append('status', s));
        });

    return (
        <main className={pageClass}>
            <PageHeader
                title={t('reservations.title')}
                description={t('reservations.intro')}
                actions={
                    <Link to="/prenotazioni/nuova" className={primaryButton} data-testid="new-reservation">
                        <Icon name="plus" size={16} />
                        {t('reservations.new')}
                    </Link>
                }
            />

            <div className="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                <div data-testid="reservation-tabs" className="min-w-0">
                    <PillFilter
                        label={t('reservations.filterStatus')}
                        value={tab}
                        onChange={chooseTab}
                        testId="reservation-tab"
                        options={TAB_KEYS.map((key, index) => {
                            const data = counts[index]?.data;

                            return { value: key, label: t(`reservations.tab.${key}`), count: data ? `${data.data.length}${data.next_cursor ? '+' : ''}` : '…' };
                        })}
                    />
                </div>
                <Filters
                    key={`${params.get('from')}-${params.get('to')}-${params.get('unit')}-${params.get('q')}`}
                    initial={base}
                    options={options}
                    onApply={(values) =>
                        update((next) => {
                            for (const [key, value] of Object.entries(values)) {
                                if (value === '') {
                                    next.delete(key);
                                } else {
                                    next.set(key, value);
                                }
                            }
                            next.delete('sel');
                        })
                    }
                />
            </div>

            {list.isError && <FormError message={errorMessage(list.error)} />}
            {list.isPending ? (
                <Loading />
            ) : rows.length === 0 ? (
                <EmptyState title={t('reservations.empty')} testId="reservations-empty" />
            ) : (
                <div className="grid grid-cols-[minmax(0,1fr)] items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="space-y-3">
                        <ul className="space-y-2.5" data-testid="reservations-table" aria-label={t('reservations.listLabel')}>
                            {rows.map((r) => (
                                <ReservationCard key={r.id} reservation={r} selected={r.id === selected?.id} onSelect={() => update((next) => next.set('sel', r.id))} />
                            ))}
                        </ul>
                        {list.hasNextPage && (
                            <button type="button" className={secondaryButton} onClick={() => void list.fetchNextPage()} disabled={list.isFetchingNextPage}>
                                {t('reservations.loadMore')}
                            </button>
                        )}
                    </div>
                    {selected && (
                        <div className="hidden xl:block xl:sticky xl:top-6">
                            <Preview reservation={selected} />
                        </div>
                    )}
                </div>
            )}
        </main>
    );
}

/**
 * Card di una prenotazione (12.5): data di arrivo, ospite, provenienza, alloggio e soggiorno, stato e totale.
 * Da 1280 px il nome seleziona la prenotazione per il riepilogo laterale (9.3); sotto, la card intera apre
 * il dettaglio. Il codice porta sempre al dettaglio.
 */
function ReservationCard({ reservation: r, selected, onSelect }: { reservation: ReservationSummary; selected: boolean; onSelect: () => void }) {
    const { t } = useTranslation();
    const guest = `${r.guest.first_name} ${r.guest.last_name}`;
    const source = r.channel === 'DIRECT_WEB' && r.direct_source !== null ? t(`directSource.${r.direct_source}`) : t(`channel.${r.channel}`);
    const stay = t('reservations.stayLine', { nights: t('reservations.nights', { count: r.nights }), guests: t('reservation.guestsValue', { adults: r.adults, children: r.children }) });

    return (
        <li className={`${cardClass} relative flex flex-col gap-2.5 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-4 sm:px-[1.125rem] ${selected ? 'xl:ring-2 xl:ring-brand-600' : ''}`} data-testid="reservation-card">
            <div className="flex items-center justify-between gap-3 sm:hidden">
                <Link to={`/prenotazioni/${r.id}`} className={`${stretchedLinkClass} truncate`}>
                    {guest}
                </Link>
                <StatusBadge status={r.status} />
            </div>
            <div className="flex min-w-0 flex-1 items-center gap-3 sm:gap-4">
                <DateTile date={r.check_in} locale="it-IT" />
                <div className="flex min-w-0 flex-col gap-0.5 sm:w-52 sm:shrink-0">
                    <Link to={`/prenotazioni/${r.id}`} className={`${stretchedLinkClass} hidden truncate sm:block xl:hidden`}>
                        {guest}
                    </Link>
                    <button type="button" className="hidden min-h-tap truncate text-left font-semibold text-ink hover:underline xl:block" aria-pressed={selected} onClick={onSelect} data-testid="reservation-select">
                        {guest}
                    </button>
                    <span className="truncate text-sm text-muted">
                        <Link to={`/prenotazioni/${r.id}`} className="relative z-10 font-mono text-brand-800 hover:underline">
                            {r.code}
                        </Link>{' '}
                        · {source}
                    </span>
                </div>
                <div className="flex min-w-0 flex-1 flex-col gap-0.5 text-sm">
                    <span className="truncate text-slate-700">{r.unit.name}</span>
                    <span className="truncate text-muted">
                        {formatDate(r.check_in)} → {formatDate(r.check_out)} · {stay}
                    </span>
                </div>
                <span className="font-semibold text-ink tabular-nums sm:hidden">{formatMoney(r.contract_total)}</span>
            </div>
            <div className="hidden shrink-0 items-center gap-4 sm:flex">
                <StatusBadge status={r.status} />
                <span className="w-24 text-right font-semibold text-ink tabular-nums">{formatMoney(r.contract_total)}</span>
                <Icon name="chevron" size={20} className="text-slate-400" />
            </div>
        </li>
    );
}

/** Dettaglio laterale della prenotazione selezionata, con il collegamento alle operazioni complete. */
function Preview({ reservation: r }: { reservation: ReservationSummary }) {
    const { t } = useTranslation();
    const deadline = r.approval_deadline ?? r.decision_deadline ?? r.recovery_deadline;
    const needsAction = r.status === 'AWAITING_APPROVAL' || r.status === 'CAPTURE_FAILED';

    return (
        <aside aria-labelledby="reservation-preview-title" className={`${cardClass} space-y-4 p-5`} data-testid="reservation-preview">
            <div className="flex items-start justify-between gap-2">
                <div>
                    <p className="font-mono text-xs text-muted">{r.code}</p>
                    <h2 id="reservation-preview-title" className="text-lg font-bold text-ink">{`${r.guest.first_name} ${r.guest.last_name}`}</h2>
                </div>
                <StatusBadge status={r.status} />
            </div>
            <dl className="grid grid-cols-2 gap-x-3 gap-y-3 text-sm">
                <div>
                    <dt className="text-xs text-muted">{t('reservations.unit')}</dt>
                    <dd className="font-semibold text-ink">{r.unit.name}</dd>
                </div>
                <div>
                    <dt className="text-xs text-muted">{t('reservations.channel')}</dt>
                    <dd className="font-semibold text-ink">{t(`channel.${r.channel}`)}</dd>
                </div>
                <div>
                    <dt className="text-xs text-muted">{t('reservations.stay')}</dt>
                    <dd className="font-semibold text-ink">{`${formatDate(r.check_in)} → ${formatDate(r.check_out)}`}</dd>
                </div>
                <div>
                    <dt className="text-xs text-muted">{t('reservation.guests')}</dt>
                    <dd className="font-semibold text-ink">{t('reservation.guestsValue', { adults: r.adults, children: r.children })}</dd>
                </div>
            </dl>
            <div className="space-y-2 rounded-xl bg-surface-muted p-3.5 text-sm">
                <div className="flex justify-between gap-2">
                    <span className="text-muted">{t('reservations.total')}</span>
                    <span className="font-bold text-ink tabular-nums">{formatMoney(r.contract_total)}</span>
                </div>
                <div className="flex justify-between gap-2">
                    <span className="text-muted">{t('reservations.paid')}</span>
                    <span className="font-semibold text-ink tabular-nums">{formatMoney(r.paid)}</span>
                </div>
                <div className="flex justify-between gap-2">
                    <span className="text-muted">{t('reservations.economic')}</span>
                    <span className="font-semibold text-ink">{t(`economicStatus.${r.economic_status}`)}</span>
                </div>
            </div>
            {needsAction && (
                <p className="rounded-xl bg-warning-soft p-3 text-sm text-warning">
                    {r.status === 'AWAITING_APPROVAL' ? t('reservations.approveHint') : t('reservations.captureFailedHint')}
                    {deadline && ` ${t('reservations.deadline', { time: formatDateTime(deadline) })}`}
                </p>
            )}
            <Link to={`/prenotazioni/${r.id}`} className={`${primaryButton} w-full`} data-testid="reservation-open">
                {needsAction && r.status === 'AWAITING_APPROVAL' ? t('reservations.openToDecide') : t('reservations.open')}
            </Link>
        </aside>
    );
}

function Filters({
    initial,
    options,
    onApply,
}: {
    initial: ReservationFilters;
    options: ReturnType<typeof useAllUnits>['options'];
    onApply: (values: Record<'from' | 'to' | 'unit' | 'q', string>) => void;
}) {
    const { t } = useTranslation();
    const [from, setFrom] = useState(initial.from ?? '');
    const [to, setTo] = useState(initial.to ?? '');
    const [unit, setUnit] = useState(initial.unit_id ?? '');
    const [q, setQ] = useState(initial.q ?? '');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onApply({ from, to, unit, q: q.trim() });
    };

    const advanced = from !== '' || to !== '' || unit !== '';

    return (
        <form onSubmit={submit} className="w-full space-y-2 xl:w-auto xl:min-w-[26rem]" data-testid="reservation-filters">
            <div className="flex gap-2">
                <label className="relative block min-w-0 flex-1">
                    <span className="sr-only">{t('reservations.filterCode')}</span>
                    <span className="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted">
                        <Icon name="search" size={18} />
                    </span>
                    <input className={`${inputClass.replace('mt-1 ', '')} pl-10`} value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('reservations.searchPlaceholder')} />
                </label>
                <button type="submit" className={primaryButton}>
                    {t('reservations.applyFilters')}
                </button>
            </div>
            <details className="group rounded-tile bg-surface px-4 shadow-tile" open={advanced}>
                <summary className="flex min-h-tap cursor-pointer items-center justify-between text-sm font-semibold text-ink">
                    {t('reservations.moreFilters')}
                    <Icon name="chevron" size={16} className="transition-transform group-open:rotate-90" />
                </summary>
                <div className="grid gap-3 pb-4 sm:grid-cols-3">
                    <label className="text-sm font-medium text-ink">
                        {t('reservations.filterFrom')}
                        <input type="date" className={inputClass} value={from} onChange={(e) => setFrom(e.target.value)} />
                    </label>
                    <label className="text-sm font-medium text-ink">
                        {t('reservations.filterTo')}
                        <input type="date" className={inputClass} value={to} onChange={(e) => setTo(e.target.value)} />
                    </label>
                    <label className="text-sm font-medium text-ink">
                        {t('reservations.unit')}
                        <UnitSelect options={options} value={unit} onChange={setUnit} allowEmpty className={inputClass} />
                    </label>
                    <div className="sm:col-span-3">
                        <button type="button" className={secondaryButton} onClick={() => onApply({ from: '', to: '', unit: '', q: '' })}>
                            {t('reservations.clearFilters')}
                        </button>
                    </div>
                </div>
            </details>
        </form>
    );
}

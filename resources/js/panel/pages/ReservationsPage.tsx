import { useInfiniteQuery, useQueries } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';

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
                    <Link to="/prenotazioni/nuova" className={`${primaryButton} inline-flex items-center gap-2`} data-testid="new-reservation">
                        <Icon name="plus" size={16} />
                        {t('reservations.new')}
                    </Link>
                }
            />

            <div role="group" aria-label={t('reservations.filterStatus')} className="flex flex-wrap gap-1 rounded-card bg-surface-muted p-1" data-testid="reservation-tabs">
                {TAB_KEYS.map((key, index) => {
                    const active = key === tab;
                    const data = counts[index]?.data;
                    const count = data ? `${data.data.length}${data.next_cursor ? '+' : ''}` : '…';

                    return (
                        <button
                            key={key}
                            type="button"
                            aria-pressed={active}
                            onClick={() => chooseTab(key)}
                            className={`inline-flex min-h-tap items-center gap-2 rounded-control px-3.5 text-sm font-semibold ${active ? 'bg-surface text-ink shadow-card' : 'text-muted hover:text-ink'}`}
                            data-testid={`reservation-tab-${key}`}
                        >
                            {t(`reservations.tab.${key}`)}
                            <span className={`rounded-full px-2 text-xs font-bold ${key === 'action' && count !== '0' ? 'bg-warning-soft text-warning' : 'bg-line-soft text-ink'}`}>{count}</span>
                        </button>
                    );
                })}
            </div>

            <Filters key={`${params.get('from')}-${params.get('to')}-${params.get('unit')}-${params.get('q')}`} initial={base} options={options} onApply={(values) => update((next) => {
                for (const [key, value] of Object.entries(values)) {
                    if (value === '') {
                        next.delete(key);
                    } else {
                        next.set(key, value);
                    }
                }
                next.delete('sel');
            })} />

            {list.isError && <FormError message={errorMessage(list.error)} />}
            {list.isPending ? (
                <Loading />
            ) : rows.length === 0 ? (
                <EmptyState title={t('reservations.empty')} testId="reservations-empty" />
            ) : (
                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="space-y-3">
                        <div className="overflow-x-auto rounded-card border border-line-soft bg-surface shadow-card">
                            <table className="min-w-full divide-y divide-line-soft text-sm" data-testid="reservations-table">
                                <thead className="bg-canvas text-left text-xs tracking-wide text-muted uppercase">
                                    <tr>
                                        <th className="px-4 py-3">{t('reservations.code')}</th>
                                        <th className="px-4 py-3">{t('reservations.guest')}</th>
                                        <th className="px-4 py-3">{t('reservations.unit')}</th>
                                        <th className="px-4 py-3">{t('reservations.stay')}</th>
                                        <th className="px-4 py-3">{t('reservations.status')}</th>
                                        <th className="px-4 py-3 text-right">{t('reservations.total')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line-soft">
                                    {rows.map((r) => {
                                        const isSelected = r.id === selected?.id;

                                        return (
                                            <tr key={r.id} className={isSelected ? 'bg-brand-50' : 'hover:bg-canvas'}>
                                                <td className="px-4 py-3 font-mono">
                                                    <Link to={`/prenotazioni/${r.id}`} className="text-brand-800 hover:underline">
                                                        {r.code}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <button
                                                        type="button"
                                                        className="min-h-tap text-left font-semibold text-ink hover:underline"
                                                        aria-pressed={isSelected}
                                                        onClick={() => update((next) => next.set('sel', r.id))}
                                                        data-testid="reservation-select"
                                                    >
                                                        {`${r.guest.first_name} ${r.guest.last_name}`}
                                                    </button>
                                                </td>
                                                <td className="px-4 py-3">{r.unit.name}</td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    {`${formatDate(r.check_in)} → ${formatDate(r.check_out)}`}
                                                    <span className="block text-xs text-muted">{t('reservations.nights', { count: r.nights })}</span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge status={r.status} />
                                                </td>
                                                <td className="px-4 py-3 text-right font-semibold tabular-nums">{formatMoney(r.contract_total)}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        {list.hasNextPage && (
                            <button type="button" className={secondaryButton} onClick={() => void list.fetchNextPage()} disabled={list.isFetchingNextPage}>
                                {t('reservations.loadMore')}
                            </button>
                        )}
                    </div>
                    {selected && <Preview reservation={selected} />}
                </div>
            )}
        </main>
    );
}

/** Dettaglio laterale della prenotazione selezionata, con il collegamento alle operazioni complete. */
function Preview({ reservation: r }: { reservation: ReservationSummary }) {
    const { t } = useTranslation();
    const deadline = r.approval_deadline ?? r.decision_deadline ?? r.recovery_deadline;
    const needsAction = r.status === 'AWAITING_APPROVAL' || r.status === 'CAPTURE_FAILED';

    return (
        <aside aria-labelledby="reservation-preview-title" className="space-y-4 rounded-card border border-line-soft bg-surface p-5 shadow-card xl:sticky xl:top-6" data-testid="reservation-preview">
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
            <div className="space-y-2 rounded-card bg-canvas p-3.5 text-sm">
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
                <p className="rounded-card bg-warning-soft p-3 text-sm text-warning">
                    {r.status === 'AWAITING_APPROVAL' ? t('reservations.approveHint') : t('reservations.captureFailedHint')}
                    {deadline && ` ${t('reservations.deadline', { time: formatDateTime(deadline) })}`}
                </p>
            )}
            <Link to={`/prenotazioni/${r.id}`} className={`${primaryButton} flex w-full justify-center`} data-testid="reservation-open">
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

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-3 rounded-card border border-line-soft bg-surface p-4 shadow-card" data-testid="reservation-filters">
            <label className="min-w-40 flex-1 text-sm font-medium text-ink">
                {t('reservations.filterCode')}
                <span className="relative block">
                    <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-muted">
                        <Icon name="search" size={16} />
                    </span>
                    <input className={`${inputClass} pl-9`} value={q} onChange={(e) => setQ(e.target.value)} placeholder="K7Q2MZ4A" />
                </span>
            </label>
            <label className="text-sm font-medium text-ink">
                {t('reservations.filterFrom')}
                <input type="date" className={inputClass} value={from} onChange={(e) => setFrom(e.target.value)} />
            </label>
            <label className="text-sm font-medium text-ink">
                {t('reservations.filterTo')}
                <input type="date" className={inputClass} value={to} onChange={(e) => setTo(e.target.value)} />
            </label>
            <label className="min-w-48 text-sm font-medium text-ink">
                {t('reservations.unit')}
                <UnitSelect options={options} value={unit} onChange={setUnit} allowEmpty className={inputClass} />
            </label>
            <div className="flex gap-2">
                <button type="submit" className={primaryButton}>
                    {t('reservations.applyFilters')}
                </button>
                <button type="button" className={secondaryButton} onClick={() => onApply({ from: '', to: '', unit: '', q: '' })}>
                    {t('reservations.clearFilters')}
                </button>
            </div>
        </form>
    );
}

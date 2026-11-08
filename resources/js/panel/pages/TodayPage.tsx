import { useQueries, useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { adminApi } from '../api/admin';
import { api } from '../api/client';
import { metricsApi } from '../api/metrics';
import { type CalendarData, reservationsApi } from '../api/reservations';
import { Loading, primaryButton, secondaryButton } from '../components/Form';
import { Icon } from '../components/icons';
import { PageHeader, pageClass } from '../components/PageHeader';
import { usePanelAlerts } from '../components/panelAlerts';
import { useAllUnits } from '../components/Reservations';
import { addDays, coversNight, formatDate, formatDateTime, fromIsoDate, monthStart, today } from '../dates';
import { formatMoney } from '../money';

/** Giorni mostrati nella griglia dell'occupazione. */
const GRID_DAYS = 14;
/** Voci di "Da fare" mostrate prima di "e altre N". */
const TODO_LIMIT = 6;

type Tone = 'warning' | 'danger';
type Night = 'free' | 'direct' | 'pending' | 'ota' | 'block';

interface Todo {
    key: string;
    tone: Tone;
    tag: string;
    when: string | null;
    title: string;
    text: string;
    to: string;
    action: string;
}

interface Movement {
    key: string;
    kind: 'arrival' | 'departure';
    day: string;
    guest: string;
    unit: string;
    detail: string;
    to: string;
}

const todoTones: Record<Tone, { card: string; tag: string }> = {
    warning: { card: 'border-amber-200', tag: 'bg-warning-soft text-warning' },
    danger: { card: 'border-red-200', tag: 'bg-danger-soft text-danger' },
};

const nightColors: Record<Night, string> = {
    free: 'bg-surface-muted',
    direct: 'bg-brand-700',
    pending: 'bg-amber-400',
    ota: 'bg-blue-600',
    block: 'bg-slate-400',
};

/**
 * Stato di una notte di un alloggio dai dati del calendario. Vendute: prenotazioni confermate ed eventi
 * attivi importati dalle OTA (escluse le eco delle nostre prenotazioni). In attesa: richieste da approvare
 * e prenotazioni in attesa di pagamento o di incasso, che tengono la data ma non sono vendute. A parità
 * di notte vince blocco, poi confermata, poi OTA, poi in attesa.
 */
function nightOf(calendar: CalendarData | undefined, night: string): Night {
    if (calendar === undefined) {
        return 'free';
    }

    const active = calendar.occupancies.filter((o) => o.status === 'ACTIVE' && coversNight(o.check_in, o.check_out, night));
    if (active.some((o) => o.kind === 'MANUAL_BLOCK')) {
        return 'block';
    }
    if (active.some((o) => o.reservation?.status === 'CONFIRMED')) {
        return 'direct';
    }
    if (calendar.external_events.some((e) => e.status === 'ACTIVE' && e.echo_kind !== 'CONFIRMED_ECHO' && coversNight(e.check_in, e.check_out, night))) {
        return 'ota';
    }

    return active.length > 0 ? 'pending' : 'free';
}

function Kpi({ label, value, note, testId }: { label: string; value: ReactNode; note: ReactNode; testId: string }) {
    return (
        <div className="rounded-card border border-line-soft bg-surface p-4 shadow-card" data-testid={testId}>
            <p className="text-sm text-muted">{label}</p>
            <p className="mt-1 text-2xl font-bold tracking-tight text-ink">{value}</p>
            <p className="mt-1 text-xs text-muted">{note}</p>
        </div>
    );
}

/**
 * Pagina iniziale del pannello (9.2, ADR-0019): cosa aspetta il gestore, i numeri del giorno, arrivi
 * e partenze, occupazione dei prossimi 14 giorni. Solo API esistenti: prenotazioni, conflitti,
 * calendari importati, calendario per alloggio e metriche.
 */
export function TodayPage() {
    const { t } = useTranslation();
    const day = today();
    const tomorrow = addDays(day, 1);
    const gridFrom = addDays(day, -1);
    const gridTo = addDays(day, GRID_DAYS);
    const alerts = usePanelAlerts();
    const me = useQuery({ queryKey: ['me'], queryFn: api.me, staleTime: 60_000 });
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const { options, isPending } = useAllUnits();
    const calendars = useQueries({
        queries: options.map(({ unit }) => ({
            queryKey: ['calendar', unit.id, gridFrom, gridTo],
            queryFn: () => reservationsApi.calendar(unit.id, gridFrom, gridTo),
        })),
    });
    const monthFrom = monthStart(day);
    const monthTo = addDays(monthStart(day, 1), -1);
    const metrics = useQuery({
        queryKey: ['metrics', monthFrom, monthTo],
        queryFn: () => metricsApi.get(monthFrom, monthTo),
        staleTime: 5 * 60_000,
    });

    if (isPending) {
        return <Loading page />;
    }

    // Da fare: prenotazioni che aspettano il gestore, conflitti aperti, calendari non sincronizzati.
    const todos: Todo[] = [
        ...alerts.actions.rows.map((row): Todo => {
            const deadline = row.approval_deadline ?? row.decision_deadline ?? row.recovery_deadline;

            return {
                key: `r-${row.id}`,
                tone: row.status === 'CAPTURE_FAILED' ? 'danger' : 'warning',
                tag: t(`reservationStatus.${row.status}`),
                when: deadline ? t('today.deadline', { time: formatDateTime(deadline) }) : null,
                title: `${row.guest.first_name} ${row.guest.last_name} · ${row.unit.name}`,
                text: t('today.stay', { from: formatDate(row.check_in), to: formatDate(row.check_out), nights: row.nights, count: row.nights, amount: formatMoney(row.contract_total) }),
                to: `/prenotazioni/${row.id}`,
                action: row.status === 'AWAITING_APPROVAL' ? t('today.decide') : t('today.openReservation'),
            };
        }),
        ...alerts.conflictList.map(
            (conflict): Todo => ({
                key: `c-${conflict.id}`,
                tone: 'danger',
                tag: t('today.conflictTag'),
                when: t('today.since', { time: formatDateTime(conflict.detected_at) }),
                title: `${conflict.unit.name ?? ''} · ${formatDate(conflict.check_in)} – ${formatDate(conflict.check_out)}`,
                text: t('today.conflictText'),
                to: '/conflitti',
                action: t('today.resolveConflict'),
            }),
        ),
        ...alerts.unhealthyCalendars.map(
            (calendar): Todo => ({
                key: `s-${calendar.id}`,
                tone: 'warning',
                tag: t('today.calendarTag'),
                when: calendar.last_success_at ? t('today.lastRead', { time: formatDateTime(calendar.last_success_at) }) : null,
                title: t('today.calendarTitle', { source: t(`channelSource.${calendar.source}`), unit: calendar.unitName }),
                text: t('today.calendarText'),
                to: `/calendari?unit=${calendar.unit_id}`,
                action: t('today.checkCalendar'),
            }),
        ),
    ];

    // Arrivi e partenze di oggi e domani, dai calendari degli alloggi.
    const movements: Movement[] = options.flatMap(({ unit }, index) => {
        const calendar = calendars[index]?.data;
        const list: Movement[] = [];

        for (const occupancy of calendar?.occupancies ?? []) {
            if (occupancy.status !== 'ACTIVE' || occupancy.reservation === null) {
                continue;
            }

            const reservation = occupancy.reservation;
            const guests = t('today.guests', { count: reservation.adults + reservation.children });

            for (const [kind, date] of [
                ['arrival', occupancy.check_in],
                ['departure', occupancy.check_out],
            ] as const) {
                if (date === day || date === tomorrow) {
                    list.push({
                        key: `${kind}-${occupancy.id}`,
                        kind,
                        day: date,
                        guest: reservation.guest_name,
                        unit: unit.name,
                        detail: `${guests} · ${t(`reservationStatus.${reservation.status}`)}`,
                        to: `/prenotazioni/${reservation.id}`,
                    });
                }
            }
        }

        for (const event of calendar?.external_events ?? []) {
            if (event.status !== 'ACTIVE' || event.echo_kind === 'CONFIRMED_ECHO') {
                continue;
            }

            for (const [kind, date] of [
                ['arrival', event.check_in],
                ['departure', event.check_out],
            ] as const) {
                if (date === day || date === tomorrow) {
                    list.push({
                        key: `${kind}-${event.id}`,
                        kind,
                        day: date,
                        guest: t('today.otaGuest', { source: t(`channelSource.${event.source}`) }),
                        unit: unit.name,
                        detail: t('today.fromImported'),
                        to: `/calendario?unit=${unit.id}`,
                    });
                }
            }
        }

        return list;
    });
    movements.sort((a, b) => a.day.localeCompare(b.day) || a.kind.localeCompare(b.kind));

    const arrivalsToday = movements.filter((m) => m.kind === 'arrival' && m.day === day).length;
    const departuresToday = movements.filter((m) => m.kind === 'departure' && m.day === day).length;

    // Griglia dei prossimi 14 giorni e occupazione del periodo: vendute / disponibili (notti non bloccate);
    // le notti in attesa si contano a parte e non entrano nelle vendute.
    const nights = Array.from({ length: GRID_DAYS }, (_, i) => addDays(day, i));
    const lanes = options.map(({ unit }, index) => ({ unit, nights: nights.map((night) => nightOf(calendars[index]?.data, night)) }));
    const count = (kinds: Night[]) => lanes.reduce((sum, lane) => sum + lane.nights.filter((n) => kinds.includes(n)).length, 0);
    const sold = count(['direct', 'ota']);
    const pending = count(['pending']);
    const available = lanes.reduce((sum, lane) => sum + lane.nights.filter((n) => n !== 'block').length, 0);
    const occupancy = available === 0 ? 0 : Math.round((sold / available) * 100);

    const hour = new Date().getHours();
    const property = properties.data?.data.length === 1 ? properties.data.data[0] : undefined;
    const bookingPage = property && me.data ? `/p/${me.data.tenant.slug}/${property.slug}` : null;
    const shownTodos = todos.slice(0, TODO_LIMIT);
    const weekday = new Intl.DateTimeFormat('it-IT', { weekday: 'short' });

    return (
        <main className={pageClass}>
            <PageHeader
                eyebrow={`${t(hour < 18 ? 'today.morning' : 'today.evening')} · ${new Intl.DateTimeFormat('it-IT', { weekday: 'long', day: 'numeric', month: 'long' }).format(fromIsoDate(day))}`}
                title={t('today.title')}
                actions={
                    <>
                        {bookingPage && (
                            <a href={bookingPage} target="_blank" rel="noopener" className={`${secondaryButton} inline-flex items-center gap-2`}>
                                <Icon name="external" size={16} />
                                {t('today.bookingPage')}
                            </a>
                        )}
                        <Link to="/preventivi" className={secondaryButton}>
                            {t('today.newQuote')}
                        </Link>
                        <Link to="/prenotazioni/nuova" className={`${primaryButton} inline-flex items-center gap-2`}>
                            <Icon name="plus" size={16} />
                            {t('today.newReservation')}
                        </Link>
                    </>
                }
            />

            <section aria-labelledby="today-todo" className="space-y-3">
                <h2 id="today-todo" className="text-base font-semibold text-ink">
                    {t('today.todo')} <span className="font-medium text-muted">· {todos.length}</span>
                </h2>
                {todos.length === 0 ? (
                    <p className="flex items-center gap-2 rounded-card border border-line-soft bg-surface p-4 text-sm text-success" data-testid="today-all-clear">
                        <Icon name="check" />
                        {t('today.allClear')}
                    </p>
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {shownTodos.map((todo) => (
                            <li key={todo.key} className={`flex flex-col gap-2.5 rounded-card border bg-surface p-4 shadow-card ${todoTones[todo.tone].card}`} data-testid="today-todo">
                                <div className="flex items-center justify-between gap-2">
                                    <span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${todoTones[todo.tone].tag}`}>{todo.tag}</span>
                                    {todo.when && <span className="text-xs text-muted">{todo.when}</span>}
                                </div>
                                <div>
                                    <p className="font-semibold text-ink">{todo.title}</p>
                                    <p className="mt-0.5 text-sm text-muted">{todo.text}</p>
                                </div>
                                <Link to={todo.to} className={`${todo.tone === 'danger' ? primaryButton : secondaryButton} mt-auto self-start`}>
                                    {todo.action}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                {todos.length > TODO_LIMIT && <p className="text-sm text-muted">{t('today.more', { count: todos.length - TODO_LIMIT })}</p>}
            </section>

            <section aria-label={t('today.numbers')} className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Kpi label={t('today.arrivalsToday')} value={arrivalsToday} note={t('today.tomorrowCount', { count: movements.filter((m) => m.kind === 'arrival' && m.day === tomorrow).length })} testId="kpi-arrivals" />
                <Kpi label={t('today.departuresToday')} value={departuresToday} note={t('today.tomorrowCount', { count: movements.filter((m) => m.kind === 'departure' && m.day === tomorrow).length })} testId="kpi-departures" />
                <Kpi label={t('today.occupancy')} value={`${occupancy}%`} note={t('today.nightsSold', { sold, available, pending })} testId="kpi-occupancy" />
                <Kpi
                    label={t('today.revenue')}
                    value={metrics.data ? formatMoney({ amount_cents: metrics.data.data.direct_revenue_cents, currency: metrics.data.data.currency }) : '…'}
                    note={metrics.data ? t('today.revenueNote', { count: metrics.data.data.reservations }) : ''}
                    testId="kpi-revenue"
                />
            </section>

            <div className="grid gap-4 xl:grid-cols-5">
                <section aria-labelledby="today-moves" className="overflow-hidden rounded-card border border-line-soft bg-surface shadow-card xl:col-span-2">
                    <div className="flex items-center justify-between border-b border-line-soft px-4 py-3">
                        <h2 id="today-moves" className="text-base font-semibold text-ink">
                            {t('today.movements')}
                        </h2>
                        <span className="text-sm text-muted">{t('today.movementsWhen')}</span>
                    </div>
                    {movements.length === 0 ? (
                        <p className="px-4 py-6 text-sm text-muted">{t('today.noMovements')}</p>
                    ) : (
                        <ul>
                            {movements.map((move) => (
                                <li key={move.key} className="border-b border-line-soft last:border-b-0" data-testid="today-movement">
                                    <Link to={move.to} className="flex items-center gap-3 px-4 py-3 hover:bg-canvas">
                                        <span className={`w-20 shrink-0 rounded-control py-1 text-center text-xs font-bold ${move.kind === 'arrival' ? 'bg-brand-50 text-brand-800' : 'bg-surface-muted text-ink'}`}>
                                            {t(move.kind === 'arrival' ? 'today.arrival' : 'today.departure')}
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-semibold text-ink">{move.guest}</span>
                                            <span className="block truncate text-sm text-muted">
                                                {move.unit} · {move.detail}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-sm text-muted">{t(move.day === day ? 'today.today' : 'today.tomorrow')}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="today-grid" className="space-y-3 rounded-card border border-line-soft bg-surface p-4 shadow-card xl:col-span-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="today-grid" className="text-base font-semibold text-ink">
                            {t('today.next14')}
                        </h2>
                        <ul className="flex flex-wrap gap-3 text-xs text-ink" aria-label={t('today.legend')}>
                            {(['direct', 'ota', 'pending', 'block'] as const).map((kind) => (
                                <li key={kind} className="flex items-center gap-1.5">
                                    <span aria-hidden="true" className={`size-3 rounded-sm ${nightColors[kind]}`} />
                                    {t(`today.night.${kind}`)}
                                </li>
                            ))}
                        </ul>
                    </div>
                    {/* Regione focalizzabile: su schermi stretti la griglia scorre anche da tastiera (WCAG 2.1.1). */}
                    <div className="overflow-x-auto rounded-control" role="region" aria-label={t('today.gridCaption')} tabIndex={0}>
                        <table className="w-full min-w-[36rem] border-separate border-spacing-1 text-center" data-testid="today-grid">
                            <caption className="sr-only">{t('today.gridCaption')}</caption>
                            <thead>
                                <tr className="text-xs text-muted">
                                    <th scope="col" className="w-36 text-left font-medium">
                                        <span className="sr-only">{t('today.unit')}</span>
                                    </th>
                                    {nights.map((night, i) => (
                                        <th key={night} scope="col" className={`font-medium ${i === 0 ? 'text-brand-800' : ''}`}>
                                            <span className="block">{weekday.format(fromIsoDate(night))}</span>
                                            <span className="block text-sm">{fromIsoDate(night).getDate()}</span>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {lanes.map((lane) => (
                                    <tr key={lane.unit.id}>
                                        <th scope="row" className="max-w-36 truncate text-left text-sm font-semibold text-ink">
                                            {lane.unit.name}
                                        </th>
                                        {lane.nights.map((night, i) => (
                                            <td key={nights[i]} title={t(`today.night.${night}`)} data-night={night}>
                                                <span aria-hidden="true" className={`block h-7 rounded-md ${nightColors[night]}`} />
                                                <span className="sr-only">{t(`today.night.${night}`)}</span>
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-sm text-muted">{t('today.occupancyLine', { occupancy, sold, available, pending })}</p>
                </section>
            </div>
        </main>
    );
}

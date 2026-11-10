import { useQueries, useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Badge, Card, IconTile, ProgressBar, StatCard, stretchedLinkClass } from '../../shared/ui';
import { adminApi } from '../api/admin';
import { api } from '../api/client';
import { metricsApi } from '../api/metrics';
import { type CalendarData, reservationsApi } from '../api/reservations';
import { ApprovalActions } from '../components/ApprovalActions';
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
    /** Richiesta da approvare: "Approva" e "Rifiuta" nella card (12.3). */
    approval: string | null;
}

interface Movement {
    key: string;
    kind: 'arrival' | 'departure';
    day: string;
    guest: string;
    unit: string;
    detail: string;
    to: string;
    ota: boolean;
}

/** Colori delle notti come nel calendario (12.4): diretta, portali, in attesa, blocco; sempre con la parola. */
const nightColors: Record<Night, string> = {
    free: 'bg-line-soft',
    direct: 'bg-brand-700',
    pending: 'bg-pending',
    ota: 'bg-portal-bar',
    block: 'bg-blocked',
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

/**
 * Pagina iniziale del pannello (12.3, ADR-0024; contenuti di 9.2): card numeriche, "Da fare" con l'azione
 * nella card, arrivi e partenze, occupazione dei prossimi 14 giorni per struttura. Solo API esistenti:
 * prenotazioni, conflitti, calendari importati, calendario per alloggio e metriche.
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
            const title = `${row.guest.first_name} ${row.guest.last_name} · ${row.unit.name}`;

            return {
                key: `r-${row.id}`,
                tone: row.status === 'CAPTURE_FAILED' ? 'danger' : 'warning',
                tag: t(`reservationStatus.${row.status}`),
                when: deadline ? t('today.deadline', { time: formatDateTime(deadline) }) : null,
                title,
                text: t('today.stay', { from: formatDate(row.check_in), to: formatDate(row.check_out), nights: row.nights, count: row.nights, amount: formatMoney(row.contract_total) }),
                to: `/prenotazioni/${row.id}`,
                action: row.status === 'AWAITING_APPROVAL' ? t('today.decide') : t('today.openReservation'),
                approval: row.status === 'AWAITING_APPROVAL' ? row.id : null,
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
                approval: null,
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
                approval: null,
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
                        ota: false,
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
                        ota: true,
                    });
                }
            }
        }

        return list;
    });
    movements.sort((a, b) => a.day.localeCompare(b.day) || a.kind.localeCompare(b.kind));

    const arrivalsToday = movements.filter((m) => m.kind === 'arrival' && m.day === day).length;
    const departuresToday = movements.filter((m) => m.kind === 'departure' && m.day === day).length;
    const arrivalsTomorrow = movements.filter((m) => m.kind === 'arrival' && m.day === tomorrow).length;
    const departuresTomorrow = movements.filter((m) => m.kind === 'departure' && m.day === tomorrow).length;

    // Griglia dei prossimi 14 giorni e occupazione del periodo: vendute / disponibili (notti non bloccate);
    // le notti in attesa si contano a parte e non entrano nelle vendute.
    const nights = Array.from({ length: GRID_DAYS }, (_, i) => addDays(day, i));
    const lanes = options.map(({ unit, property }, index) => ({ unit, property, nights: nights.map((night) => nightOf(calendars[index]?.data, night)) }));
    const count = (kinds: Night[], list = lanes) => list.reduce((sum, lane) => sum + lane.nights.filter((n) => kinds.includes(n)).length, 0);
    const sold = count(['direct', 'ota']);
    const pending = count(['pending']);
    const available = lanes.reduce((sum, lane) => sum + lane.nights.filter((n) => n !== 'block').length, 0);
    const occupancy = available === 0 ? 0 : Math.round((sold / available) * 100);
    const groups = (properties.data?.data ?? [])
        .map((property) => ({ property, lanes: lanes.filter((lane) => lane.property.id === property.id) }))
        .filter((group) => group.lanes.length > 0);

    const hour = new Date().getHours();
    const property = properties.data?.data.length === 1 ? properties.data.data[0] : undefined;
    const bookingPage = property && me.data ? `/p/${me.data.tenant.slug}/${property.slug}` : null;
    const shownTodos = todos.slice(0, TODO_LIMIT);
    const weekday = new Intl.DateTimeFormat('it-IT', { weekday: 'short' });
    const revenue = metrics.data ? formatMoney({ amount_cents: metrics.data.data.direct_revenue_cents, currency: metrics.data.data.currency }) : '…';

    return (
        <main className={pageClass}>
            <PageHeader
                eyebrow={`${t(hour < 18 ? 'today.morning' : 'today.evening')} · ${new Intl.DateTimeFormat('it-IT', { weekday: 'long', day: 'numeric', month: 'long' }).format(fromIsoDate(day))}`}
                title={t('today.title')}
                actions={
                    <>
                        {bookingPage && (
                            <a href={bookingPage} target="_blank" rel="noopener" className={`${secondaryButton} hidden sm:inline-flex`}>
                                <Icon name="external" size={16} />
                                {t('today.bookingPage')}
                            </a>
                        )}
                        <Link to="/preventivi" className={`${secondaryButton} hidden sm:inline-flex`}>
                            {t('today.newQuote')}
                        </Link>
                        <Link to="/prenotazioni/nuova" className={primaryButton}>
                            <Icon name="plus" size={16} />
                            {t('today.newReservation')}
                        </Link>
                    </>
                }
            />

            {/* Telefono: tre card compatte; da 640 px le card numeriche complete. */}
            <section aria-label={t('today.numbers')} className="grid grid-cols-3 gap-2 sm:hidden">
                <StatCard compact label={t('today.arrivals')} value={arrivalsToday} testId="kpi-arrivals-phone" />
                <StatCard compact label={t('today.departures')} value={departuresToday} testId="kpi-departures-phone" />
                <StatCard compact label={t('today.todo')} value={todos.length} tone={todos.length > 0 ? 'warning' : 'default'} testId="kpi-todo-phone" />
            </section>
            <section aria-label={t('today.numbers')} className="hidden gap-4 sm:grid sm:grid-cols-2 xl:grid-cols-5">
                <StatCard label={t('today.arrivalsToday')} value={arrivalsToday} hint={t('today.tomorrowCount', { count: arrivalsTomorrow })} testId="kpi-arrivals" />
                <StatCard label={t('today.departuresToday')} value={departuresToday} hint={t('today.tomorrowCount', { count: departuresTomorrow })} testId="kpi-departures" />
                <StatCard
                    label={t('today.todo')}
                    value={todos.length}
                    tone={todos.length > 0 ? 'warning' : 'default'}
                    hint={todos.length > 0 ? t('today.todoHint', { count: alerts.actions.count }) : t('today.todoNone')}
                    testId="kpi-todo"
                />
                <StatCard label={t('today.occupancy')} value={`${occupancy}%`} hint={t('today.nightsSold', { sold, available, pending })} testId="kpi-occupancy">
                    <ProgressBar value={occupancy} label={t('today.occupancyBar', { occupancy })} />
                </StatCard>
                <StatCard label={t('today.revenue')} value={revenue} hint={metrics.data ? t('today.revenueNote', { count: metrics.data.data.reservations }) : ''} testId="kpi-revenue" />
            </section>

            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Card
                    title={
                        <>
                            {t('today.todo')} <span className="font-medium text-muted">· {todos.length}</span>
                        </>
                    }
                    actions={
                        alerts.actions.count > 0 ? (
                            <Link to="/prenotazioni?status=AWAITING_APPROVAL&status=CAPTURE_FAILED" className="text-sm font-semibold text-brand-800 hover:underline">
                                {t('today.seeAll')}
                            </Link>
                        ) : undefined
                    }
                    testId="today-todo-card"
                >
                    {todos.length === 0 ? (
                        <p className="flex items-center gap-2 text-sm text-success" data-testid="today-all-clear">
                            <Icon name="check" />
                            {t('today.allClear')}
                        </p>
                    ) : (
                        <ul className="space-y-3">
                            {shownTodos.map((todo) => (
                                <li key={todo.key} className={`flex flex-col gap-2.5 rounded-[0.875rem] border p-3.5 ${todo.tone === 'danger' ? 'border-red-200' : 'border-line-soft'}`} data-testid="today-todo">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge tone={todo.tone}>{todo.tag}</Badge>
                                        {todo.when && <span className={`text-sm ${todo.tone === 'warning' ? 'text-warning' : 'text-muted'}`}>{todo.when}</span>}
                                    </div>
                                    {todo.approval !== null ? (
                                        <>
                                            <div>
                                                <Link to={todo.to} className="font-semibold text-ink hover:underline">
                                                    {todo.title}
                                                </Link>
                                                <p className="mt-0.5 text-sm text-muted">{todo.text}</p>
                                            </div>
                                            <ApprovalActions reservationId={todo.approval} label={todo.title} />
                                        </>
                                    ) : (
                                        <div className="flex items-center gap-3">
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold text-ink">{todo.title}</p>
                                                <p className="mt-0.5 text-sm text-muted">{todo.text}</p>
                                            </div>
                                            <Link to={todo.to} className="inline-flex min-h-tap shrink-0 items-center gap-1 text-sm font-semibold text-brand-800 hover:underline">
                                                {todo.action}
                                                <Icon name="chevron" size={16} />
                                            </Link>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {todos.length > TODO_LIMIT && <p className="mt-3 text-sm text-muted">{t('today.more', { count: todos.length - TODO_LIMIT })}</p>}
                </Card>

                <Card title={t('today.movements')} actions={<span className="text-sm text-muted">{t('today.movementsWhen')}</span>} testId="today-moves">
                    {movements.length === 0 ? (
                        <p className="text-sm text-muted">{t('today.noMovements')}</p>
                    ) : (
                        <ul className="-my-2.5">
                            {movements.map((move) => (
                                <li key={move.key} className="relative flex items-center gap-3 border-b border-surface-muted py-2.5 last:border-b-0" data-testid="today-movement">
                                    <IconTile tone={move.kind === 'arrival' ? 'brand' : 'neutral'}>
                                        <Icon name={move.kind === 'arrival' ? 'arrowIn' : 'arrowOut'} size={20} />
                                    </IconTile>
                                    <div className="min-w-0 flex-1">
                                        <Link to={move.to} className={`${stretchedLinkClass} block truncate`}>
                                            {move.guest} · {move.unit}
                                        </Link>
                                        <p className="truncate text-sm text-muted">
                                            {t(move.kind === 'arrival' ? 'today.arrival' : 'today.departure')} · {move.detail}
                                        </p>
                                    </div>
                                    <span className="flex shrink-0 flex-col items-end gap-1">
                                        {move.ota && <Badge tone="portal">{t('today.portal')}</Badge>}
                                        <span className="text-sm text-muted">{t(move.day === day ? 'today.today' : 'today.tomorrow')}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <Card
                title={t('today.next14')}
                actions={
                    <ul className="flex flex-wrap gap-3.5 text-sm text-muted" aria-label={t('today.legend')}>
                        {(['direct', 'ota', 'pending', 'block', 'free'] as const).map((kind) => (
                            <li key={kind} className="flex items-center gap-1.5">
                                <span aria-hidden="true" className={`size-2.5 rounded-[3px] ${nightColors[kind]}`} />
                                {t(`today.night.${kind}`)}
                            </li>
                        ))}
                    </ul>
                }
                testId="today-occupancy"
            >
                {/* Regione focalizzabile: su schermi stretti la griglia scorre anche da tastiera (WCAG 2.1.1). */}
                <div className="relative overflow-x-auto" role="region" aria-label={t('today.gridCaption')} tabIndex={0}>
                    <table className="w-full min-w-[36rem] border-separate border-spacing-[3px] text-center" data-testid="today-grid">
                        <caption className="sr-only">{t('today.gridCaption')}</caption>
                        <thead>
                            <tr className="text-xs text-muted">
                                <th scope="col" className="w-40 text-left font-medium">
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
                        {groups.map((group) => {
                            const groupSold = count(['direct', 'ota'], group.lanes);
                            const groupNights = group.lanes.length * GRID_DAYS;

                            return (
                                <tbody key={group.property.id} data-testid="today-property">
                                    {groups.length > 1 && (
                                        <tr>
                                            <th scope="colgroup" colSpan={GRID_DAYS + 1} className="pt-3 text-left text-sm font-semibold text-ink">
                                                {group.property.name} <span className="font-normal text-muted">· {t('today.propertyNights', { sold: groupSold, total: groupNights })}</span>
                                            </th>
                                        </tr>
                                    )}
                                    {group.lanes.map((lane) => (
                                        <tr key={lane.unit.id}>
                                            <th scope="row" className="max-w-40 truncate pr-2 text-left text-sm font-semibold text-ink">
                                                {lane.unit.name}
                                            </th>
                                            {lane.nights.map((night, i) => (
                                                <td key={nights[i]} title={t(`today.night.${night}`)} data-night={night}>
                                                    <span aria-hidden="true" className={`block h-[1.375rem] rounded ${nightColors[night]}`} />
                                                    <span className="sr-only">{t(`today.night.${night}`)}</span>
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            );
                        })}
                    </table>
                </div>
                <p className="mt-3 text-sm text-muted">{t('today.occupancyLine', { occupancy, sold, available, pending })}</p>
            </Card>

        </main>
    );
}

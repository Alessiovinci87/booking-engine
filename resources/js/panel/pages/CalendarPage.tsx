import { useMutation, useQueries, useQuery, useQueryClient } from '@tanstack/react-query';
import { type CSSProperties, type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useSearchParams } from 'react-router';

import { Badge, Card, DateTile, PillFilter, ProgressBar, stretchedLinkClass, type Tone, warningCardClass } from '../../shared/ui';
import type { Property, Unit } from '../api/admin';
import { fieldErrors } from '../api/client';
import { type CalendarData, type CalendarOccupancy, reservationsApi } from '../api/reservations';
import { useErrorMessage } from '../auth/session';
import { dangerButton, EmptyState, Field, FormError, inputClass, Loading, primaryButton, secondaryButton, TextInput, useConfirm } from '../components/Form';
import { Icon } from '../components/icons';
import { type Night, nightColors, nightOf, nightText, occupancyKind, useMediaQuery } from '../components/occupancy';
import { PageHeader, pageClass } from '../components/PageHeader';
import { usePanelAlerts } from '../components/panelAlerts';
import { UnitSelect, useAllUnits } from '../components/Reservations';
import { addDays, coversNight, formatDate, formatMonth, fromIsoDate, monthStart, today, weekdayNames } from '../dates';

/** Giorni della griglia da computer (12.4). */
const DAYS = 14;

interface UnitOption {
    unit: Unit;
    property: Property;
}

/** Elemento del calendario: prenotazione, blocco o evento importato, con le date [check_in, check_out). */
interface Item {
    key: string;
    kind: Night;
    checkIn: string;
    checkOut: string;
    label: string;
    status: string;
    temporary: boolean;
    conflict: boolean;
    to: string | null;
    block: CalendarOccupancy | null;
}

const statusTones: Record<Night, Tone> = { direct: 'success', pending: 'warning', ota: 'portal', block: 'neutral', free: 'neutral' };

/** Prenotazioni attive, blocchi ed eventi importati (senza le eco delle nostre prenotazioni) di un alloggio. */
function itemsOf(data: CalendarData | undefined, t: (key: string, options?: Record<string, unknown>) => string): Item[] {
    if (data === undefined) {
        return [];
    }

    const conflictOn = (checkIn: string, checkOut: string) => data.conflicts.some((c) => (c.check_in < checkOut && checkIn < c.check_out));
    const occupancies = data.occupancies
        .filter((o) => o.status === 'ACTIVE')
        .map((o): Item => {
            const kind = occupancyKind(o);
            const r = o.reservation;

            return {
                key: o.id,
                kind,
                checkIn: o.check_in,
                checkOut: o.check_out,
                label: r === null ? (o.note ?? t('calendar.block')) : r.guest_name,
                status: r === null ? t('calendar.block') : t(`reservationStatus.${r.status}`),
                temporary: o.phase === 'TEMPORARY',
                conflict: conflictOn(o.check_in, o.check_out),
                to: r === null ? null : `/prenotazioni/${r.id}`,
                block: r === null ? o : null,
            };
        });
    const events = data.external_events
        .filter((e) => e.status === 'ACTIVE' && e.echo_kind !== 'CONFIRMED_ECHO')
        .map(
            (e): Item => ({
                key: e.id,
                kind: 'ota',
                checkIn: e.check_in,
                checkOut: e.check_out,
                label: t(`channelSource.${e.source}`),
                status: t('calendar.externalLegend'),
                temporary: false,
                conflict: conflictOn(e.check_in, e.check_out),
                to: null,
                block: null,
            }),
        );

    return [...occupancies, ...events].sort((a, b) => a.checkIn.localeCompare(b.checkIn));
}

/**
 * Calendario (12.4, ADR-0024; contenuti di 3.8): da 1024 px griglia di 14 giorni con tutte le unità e le
 * prenotazioni come barre colorate per canale e stato; sul telefono il mese di un'unità con l'elenco del
 * mese. In entrambi: notte libera → nuovo blocco da quella data; blocco → dettaglio con la rimozione.
 */
export function CalendarPage() {
    const { t } = useTranslation();
    const desktop = useMediaQuery('(min-width: 1024px)');
    const { options, isPending } = useAllUnits();
    const [blockStart, setBlockStart] = useState<{ unitId: string; night: string } | null>(null);
    const [selectedBlock, setSelectedBlock] = useState<CalendarOccupancy | null>(null);

    if (isPending) {
        return <Loading page />;
    }

    if (options.length === 0) {
        return (
            <main className={pageClass}>
                <EmptyState title={t('calendar.noUnits')} />
            </main>
        );
    }

    const startBlock = (unitId: string, night: string) => {
        setSelectedBlock(null);
        setBlockStart({ unitId, night });
        window.setTimeout(() => document.getElementById('block-form-start')?.focus(), 0);
    };
    const openBlock = (block: CalendarOccupancy) => {
        setBlockStart(null);
        setSelectedBlock(block);
    };
    const focusForm = () => document.getElementById('block-form-start')?.focus();

    return (
        <main className={pageClass}>
            {desktop ? <Timeline options={options} onFreeNight={startBlock} onBlock={openBlock} onBlockDates={focusForm} /> : <MonthView options={options} onFreeNight={startBlock} onBlock={openBlock} onBlockDates={focusForm} />}
            {selectedBlock !== null && <BlockDetails block={selectedBlock} onDone={() => setSelectedBlock(null)} />}
            <NewBlockForm key={`${blockStart?.unitId ?? ''}-${blockStart?.night ?? ''}`} options={options} initialUnit={blockStart?.unitId ?? options[0]?.unit.id ?? ''} initialStart={blockStart?.night ?? null} />
        </main>
    );
}

interface ViewProps {
    options: UnitOption[];
    onFreeNight: (unitId: string, night: string) => void;
    onBlock: (block: CalendarOccupancy) => void;
    onBlockDates: () => void;
}

function HeaderActions({ onBlockDates }: { onBlockDates: () => void }) {
    const { t } = useTranslation();

    return (
        <>
            <button type="button" className={secondaryButton} onClick={onBlockDates}>
                {t('calendar.blockDates')}
            </button>
            <Link to="/prenotazioni/nuova" className={primaryButton}>
                <Icon name="plus" size={16} />
                {t('today.newReservation')}
            </Link>
        </>
    );
}

function Legend() {
    const { t } = useTranslation();

    return (
        <div className="space-y-1.5">
            <ul className="flex flex-wrap gap-x-4 gap-y-1.5 text-sm text-muted" aria-label={t('today.legend')} data-testid="calendar-legend">
                {(['direct', 'pending', 'ota', 'block'] as const).map((kind) => (
                    <li key={kind} className="flex items-center gap-1.5">
                        <span aria-hidden="true" className={`size-2.5 rounded-[3px] ${nightColors[kind]}`} />
                        {t(`calendar.kind.${kind}`)}
                    </li>
                ))}
            </ul>
            <p className="text-xs text-muted">{t('calendar.legendHint')}</p>
        </div>
    );
}

/** Griglia di 14 giorni con tutte le unità (12.4, computer). */
function Timeline({ options, onFreeNight, onBlock, onBlockDates }: ViewProps) {
    const { t } = useTranslation();
    const [params, setParams] = useSearchParams();
    const alerts = usePanelAlerts();
    const from = params.get('from') ?? today();
    const to = addDays(from, DAYS);
    const properties = [...new Map(options.map(({ property }) => [property.id, property])).values()];
    const unitParam = params.get('unit');
    const propertyFilter = params.get('property') ?? options.find(({ unit }) => unit.id === unitParam)?.property.id ?? 'all';
    const visible = options.filter(({ property }) => propertyFilter === 'all' || property.id === propertyFilter);
    const calendars = useQueries({
        queries: visible.map(({ unit }) => ({
            queryKey: ['calendar', unit.id, from, to],
            queryFn: () => reservationsApi.calendar(unit.id, from, to),
        })),
    });
    const days = Array.from({ length: DAYS }, (_, i) => addDays(from, i));
    const now = today();
    const weekday = new Intl.DateTimeFormat('it-IT', { weekday: 'short' });
    const range = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'long', year: 'numeric' });

    const go = (start: string | null, property?: string) => {
        const next = new URLSearchParams(params);
        next.delete('unit');
        if (start === null) {
            next.delete('from');
        } else {
            next.set('from', start);
        }
        if (property !== undefined) {
            if (property === 'all') {
                next.delete('property');
            } else {
                next.set('property', property);
            }
        }
        setParams(next);
    };

    const nights = visible.map((_, index) => days.map((night) => nightOf(calendars[index]?.data, night)));
    const sold = nights.flat().filter((n) => n === 'direct' || n === 'ota').length;
    const available = nights.flat().filter((n) => n !== 'block').length;
    const conflict = alerts.conflictList.find((c) => visible.some(({ unit }) => unit.id === c.unit.id));
    const columns: CSSProperties = { gridTemplateColumns: `11rem repeat(${DAYS}, minmax(2.75rem, 1fr))` };

    return (
        <>
            <PageHeader title={t('calendar.title')} description={`${range.format(fromIsoDate(from))} – ${range.format(fromIsoDate(addDays(to, -1)))}`} actions={<HeaderActions onBlockDates={onBlockDates} />} />

            <div className="flex flex-wrap items-center justify-between gap-3">
                {properties.length > 1 ? (
                    <PillFilter
                        label={t('calendar.filterProperty')}
                        value={propertyFilter}
                        onChange={(value) => go(params.get('from'), value)}
                        options={[{ value: 'all', label: t('calendar.allProperties') }, ...properties.map((p) => ({ value: p.id, label: p.name }))]}
                        testId="calendar-property"
                    />
                ) : (
                    <span />
                )}
                <div className="flex gap-2">
                    <button type="button" className={secondaryButton} onClick={() => go(addDays(from, -DAYS))} aria-label={t('calendar.previousPeriod')}>
                        <Icon name="back" size={18} />
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => go(null)}>
                        {t('calendar.today')}
                    </button>
                    <button type="button" className={secondaryButton} onClick={() => go(addDays(from, DAYS))} aria-label={t('calendar.nextPeriod')}>
                        <Icon name="chevron" size={18} />
                    </button>
                </div>
            </div>

            <Legend />

            <div className="relative overflow-x-auto rounded-tile bg-surface shadow-tile" role="region" aria-label={t('calendar.timelineCaption')} tabIndex={0} data-testid="calendar-timeline">
                <div className="min-w-[52rem]">
                    <div className="grid min-h-12 items-center border-b border-surface-muted bg-slate-50" style={columns} aria-hidden="true">
                        <div className="px-4 text-sm font-semibold text-ink">{t('calendar.unit')}</div>
                        {days.map((day) => (
                            <div key={day} className="text-center text-xs text-muted">
                                {weekday.format(fromIsoDate(day))}
                                <b className={`mx-auto mt-0.5 block w-8 rounded-lg text-[0.9375rem] ${day === now ? 'bg-brand-700 text-white' : 'text-ink'}`}>{fromIsoDate(day).getDate()}</b>
                            </div>
                        ))}
                    </div>
                    <ul>
                        {visible.map(({ unit, property }, index) => (
                            <TimelineRow
                                key={unit.id}
                                unit={unit}
                                property={property}
                                data={calendars[index]?.data}
                                days={days}
                                columns={columns}
                                onFreeNight={onFreeNight}
                                onBlock={onBlock}
                            />
                        ))}
                    </ul>
                </div>
            </div>

            <div className="grid gap-4 md:grid-cols-3">
                <Card testId="calendar-occupancy">
                    <p className="text-sm text-muted">{t('calendar.periodNights')}</p>
                    <p className="mt-1 text-3xl font-bold text-ink">
                        {sold} / {available}
                    </p>
                    <div className="mt-2">
                        <ProgressBar value={available === 0 ? 0 : (sold / available) * 100} label={t('calendar.periodNights')} />
                    </div>
                </Card>
                <Card testId="calendar-external">
                    <p className="text-sm text-muted">{t('more.tiles.calendars.title')}</p>
                    <p className="mt-1 font-semibold text-ink">
                        {alerts.unhealthyCalendars.length > 0
                            ? t('more.status.calendarsUnhealthy', { count: alerts.unhealthyCalendars.length })
                            : alerts.calendarsTotal > 0
                              ? t('more.status.calendarsSynced', { count: alerts.calendarsTotal })
                              : t('more.status.calendarsNone')}
                    </p>
                    <Link to="/calendari" className="mt-1 inline-flex min-h-tap items-center text-sm font-semibold text-brand-800 hover:underline">
                        {t('calendar.manageCalendars')}
                    </Link>
                </Card>
                {conflict ? (
                    <div className={`${warningCardClass} p-5`} data-testid="calendar-conflict">
                        <p className="text-sm font-semibold text-warning">{t('calendar.conflictCount', { count: alerts.conflicts })}</p>
                        <p className="mt-1 font-semibold text-ink">
                            {conflict.unit.name} · {formatDate(conflict.check_in)} – {formatDate(conflict.check_out)}
                        </p>
                        <Link to="/conflitti" className="mt-1 inline-flex min-h-tap items-center text-sm font-semibold text-brand-800 hover:underline">
                            {t('today.resolveConflict')}
                        </Link>
                    </div>
                ) : (
                    <Card testId="calendar-conflict">
                        <p className="text-sm text-muted">{t('more.tiles.conflicts.title')}</p>
                        <p className="mt-1 font-semibold text-success">{t('calendar.noConflicts')}</p>
                    </Card>
                )}
            </div>
        </>
    );
}

/** Righe (corsie) per le barre che si sovrappongono nello stesso alloggio, come nei conflitti. */
function lanesOf(items: Item[]): Item[][] {
    const lanes: Item[][] = [];

    for (const item of items) {
        const lane = lanes.find((list) => list.every((other) => (other.checkOut <= item.checkIn || item.checkOut <= other.checkIn)));

        if (lane === undefined) {
            lanes.push([item]);
        } else {
            lane.push(item);
        }
    }

    return lanes.length === 0 ? [[]] : lanes;
}

function TimelineRow({
    unit,
    property,
    data,
    days,
    columns,
    onFreeNight,
    onBlock,
}: {
    unit: Unit;
    property: Property;
    data: CalendarData | undefined;
    days: string[];
    columns: CSSProperties;
    onFreeNight: (unitId: string, night: string) => void;
    onBlock: (block: CalendarOccupancy) => void;
}) {
    const { t } = useTranslation();
    const first = days[0] ?? today();
    const end = addDays(first, days.length);
    const items = itemsOf(data, t).filter((item) => (item.checkIn < end && first < item.checkOut));
    const lanes = lanesOf(items);
    const now = today();

    return (
        <li className="relative grid border-b border-surface-muted last:border-b-0" style={{ ...columns, gridTemplateRows: `repeat(${lanes.length}, 3rem)` }} data-testid="calendar-row" data-unit={unit.name}>
            <div className="flex flex-col justify-center border-r border-line-soft bg-surface px-4" style={{ gridColumn: 1, gridRow: `1 / span ${lanes.length}` }}>
                <span className="truncate text-sm font-semibold text-ink">{property.name}</span>
                <span className="truncate text-xs text-muted">{unit.name}</span>
            </div>
            {days.map((day, i) => {
                const busy = items.some((item) => coversNight(item.checkIn, item.checkOut, day));

                return (
                    <div key={day} className="border-l border-surface-muted" style={{ gridColumn: i + 2, gridRow: `1 / span ${lanes.length}` }}>
                        {!busy && day >= now && (
                            <button
                                type="button"
                                className="group flex h-full w-full items-center justify-center text-transparent hover:bg-surface-muted hover:text-muted focus-visible:text-muted"
                                onClick={() => onFreeNight(unit.id, day)}
                                aria-label={t('calendar.blockFromUnit', { date: formatDate(day), unit: unit.name })}
                            >
                                <Icon name="plus" size={16} />
                            </button>
                        )}
                    </div>
                );
            })}
            {lanes.flatMap((lane, laneIndex) =>
                lane.map((item) => {
                    const start = Math.max(0, days.indexOf(item.checkIn < first ? first : item.checkIn));
                    const span = Math.max(1, Math.min(days.length, Math.round((fromIsoDate(item.checkOut < end ? item.checkOut : end).getTime() - fromIsoDate(item.checkIn < first ? first : item.checkIn).getTime()) / 86_400_000)));
                    const description = `${item.label} · ${item.status} · ${formatDate(item.checkIn)} – ${formatDate(item.checkOut)}${item.conflict ? ` · ${t('today.conflictTag')}` : ''}`;
                    const className = `relative z-10 mx-0.5 my-1.5 flex items-center overflow-hidden rounded-[0.625rem] px-2.5 text-[0.8125rem] font-semibold whitespace-nowrap ${nightColors[item.kind]} ${nightText[item.kind]} ${
                        item.temporary ? 'border-2 border-dashed border-pending-ink/60' : ''
                    } ${item.conflict ? 'ring-2 ring-red-600 ring-offset-1' : ''}`;
                    const style: CSSProperties = { gridColumn: `${start + 2} / span ${span}`, gridRow: laneIndex + 1 };
                    const text = item.kind === 'pending' ? `${item.label} · ${item.status}` : item.label;

                    if (item.to !== null) {
                        return (
                            <Link key={item.key} to={item.to} className={`${className} hover:brightness-95`} style={style} aria-label={description} title={description} data-testid="calendar-bar" data-kind={item.kind}>
                                <span className="truncate">{text}</span>
                            </Link>
                        );
                    }

                    if (item.block !== null) {
                        const block = item.block;

                        return (
                            <button key={item.key} type="button" className={className} style={style} onClick={() => onBlock(block)} aria-label={description} title={description} data-testid="calendar-block" data-kind={item.kind}>
                                <span className="truncate">{text}</span>
                            </button>
                        );
                    }

                    return (
                        <div key={item.key} className={className} style={style} title={description} data-testid="calendar-bar" data-kind={item.kind}>
                            <span aria-hidden="true" className="truncate">
                                {text}
                            </span>
                            <span className="sr-only">{description}</span>
                        </div>
                    );
                }),
            )}
        </li>
    );
}

/** Mese di un'unità con l'elenco delle prenotazioni del mese (12.4, telefono). */
function MonthView({ options, onFreeNight, onBlock, onBlockDates }: ViewProps) {
    const { t } = useTranslation();
    const [params, setParams] = useSearchParams();
    const unitId = params.get('unit') ?? options[0]?.unit.id ?? '';
    const month = monthStart(params.get('month') ?? today());
    // Griglia da lunedì: 6 settimane coprono qualsiasi mese.
    const offset = (fromIsoDate(month).getDay() + 6) % 7;
    const gridStart = addDays(month, -offset);
    const gridEnd = addDays(gridStart, 42);
    const calendar = useQuery({
        queryKey: ['calendar', unitId, gridStart, gridEnd],
        queryFn: () => reservationsApi.calendar(unitId, gridStart, gridEnd),
        enabled: unitId !== '',
    });
    const current = month.slice(0, 7);
    const monthEnd = monthStart(month, 1);
    const now = today();
    const many = new Set(options.map(({ property }) => property.id)).size > 1;

    const set = (key: string, value: string) => {
        const next = new URLSearchParams(params);
        next.set(key, value);
        setParams(next);
    };

    const items = itemsOf(calendar.data, t).filter((item) => (item.checkIn < monthEnd && month < item.checkOut));
    const days = Array.from({ length: 42 }, (_, i) => addDays(gridStart, i));

    return (
        <>
            <PageHeader title={t('calendar.title')} actions={<HeaderActions onBlockDates={onBlockDates} />} />
            <PillFilter
                label={t('calendar.unit')}
                value={unitId}
                onChange={(value) => set('unit', value)}
                options={options.map(({ unit, property }) => ({ value: unit.id, label: many ? `${property.name} · ${unit.name}` : unit.name }))}
                testId="calendar-unit"
            />

            <Card testId="calendar-month">
                <div className="mb-3 flex items-center justify-between gap-2">
                    <button type="button" className={`${secondaryButton} w-11 px-0`} onClick={() => set('month', monthStart(month, -1).slice(0, 7))} aria-label={t('calendar.previous')}>
                        <Icon name="back" size={18} />
                    </button>
                    <h2 className="font-semibold text-ink capitalize">{formatMonth(month)}</h2>
                    <button type="button" className={`${secondaryButton} w-11 px-0`} onClick={() => set('month', monthStart(month, 1).slice(0, 7))} aria-label={t('calendar.next')}>
                        <Icon name="chevron" size={18} />
                    </button>
                </div>
                {calendar.isError ? (
                    <FormError message={t('common.loadError')} />
                ) : (
                    <div className="grid grid-cols-7 gap-1 text-center text-[0.8125rem]" data-testid="calendar-grid">
                        {weekdayNames().map((name) => (
                            <div key={name} aria-hidden="true" className="pb-1 text-[0.6875rem] text-muted uppercase">
                                {name.charAt(0)}
                            </div>
                        ))}
                        {days.map((night) => {
                            const inMonth = night.slice(0, 7) === current;
                            const kind = nightOf(calendar.data, night);
                            const label = `${formatDate(night)}: ${t(`today.night.${kind}`)}`;
                            const ring = night === now ? 'outline-2 outline-ink' : '';

                            if (!inMonth) {
                                return <div key={night} aria-hidden="true" className="h-10" />;
                            }

                            if (kind === 'free' && night >= now) {
                                return (
                                    <button
                                        key={night}
                                        type="button"
                                        className={`h-10 rounded-[0.625rem] bg-surface text-ink ring-1 ring-surface-muted hover:bg-surface-muted ${ring}`}
                                        onClick={() => onFreeNight(unitId, night)}
                                        aria-label={t('calendar.blockFrom', { date: formatDate(night) })}
                                        data-night={night}
                                    >
                                        {fromIsoDate(night).getDate()}
                                    </button>
                                );
                            }

                            return (
                                <div key={night} className={`flex h-10 items-center justify-center rounded-[0.625rem] ${kind === 'free' ? 'bg-surface text-muted' : `${nightColors[kind]} ${nightText[kind]} font-semibold`} ${ring}`} data-night={night}>
                                    <span aria-hidden="true">{fromIsoDate(night).getDate()}</span>
                                    <span className="sr-only">{label}</span>
                                </div>
                            );
                        })}
                    </div>
                )}
                <div className="mt-3">
                    <Legend />
                </div>
            </Card>

            <section aria-labelledby="calendar-month-list" className="space-y-2.5">
                <h2 id="calendar-month-list" className="px-1 font-semibold text-slate-700">
                    {t('calendar.inThisMonth')}
                </h2>
                {items.length === 0 ? (
                    <p className="px-1 text-sm text-muted">{t('calendar.nothingThisMonth')}</p>
                ) : (
                    <ul className="space-y-2.5">
                        {items.map((item) => {
                            const nights = Math.round((fromIsoDate(item.checkOut).getTime() - fromIsoDate(item.checkIn).getTime()) / 86_400_000);
                            const subtitle = t('calendar.itemNights', { count: nights, until: formatDate(item.checkOut) });

                            return (
                                <li key={item.key} className="relative flex items-center gap-3 rounded-tile bg-surface px-4 py-3.5 shadow-tile" data-testid={item.block !== null ? 'calendar-block' : 'calendar-reservation'}>
                                    <DateTile date={item.checkIn} locale="it-IT" />
                                    <div className="min-w-0 flex-1">
                                        {item.to !== null ? (
                                            <Link to={item.to} className={`${stretchedLinkClass} block truncate`}>
                                                {item.label}
                                            </Link>
                                        ) : item.block !== null ? (
                                            <button type="button" className={`${stretchedLinkClass} block truncate text-left`} onClick={() => item.block !== null && onBlock(item.block)}>
                                                {item.label}
                                            </button>
                                        ) : (
                                            <p className="truncate font-semibold text-ink">{item.label}</p>
                                        )}
                                        <p className="text-sm text-muted">{subtitle}</p>
                                    </div>
                                    <Badge tone={item.conflict ? 'danger' : statusTones[item.kind]}>{item.conflict ? t('today.conflictTag') : item.status}</Badge>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>
        </>
    );
}

function BlockDetails({ block, onDone }: { block: CalendarOccupancy; onDone: () => void }) {
    const { t } = useTranslation();
    const confirmation = useConfirm();
    const errorMessage = useErrorMessage();
    const queryClient = useQueryClient();
    const remove = useMutation({
        mutationFn: () => reservationsApi.deleteBlock(block.unit_id, block.id),
        onSuccess: () => {
            void queryClient.invalidateQueries({ queryKey: ['calendar', block.unit_id] });
            onDone();
        },
    });

    return (
        <Card title={t('calendar.blockTitle')} testId="block-details">
            <p className="text-sm text-ink">{t('calendar.blockRange', { from: formatDate(block.check_in), to: formatDate(block.check_out) })}</p>
            {block.note !== null && <p className="mt-1 text-sm text-muted">{block.note}</p>}
            <div className="mt-3 flex flex-wrap gap-2">
                <button
                    type="button"
                    className={dangerButton}
                    onClick={() => confirmation.ask({ title: t('calendar.removeBlockConfirm'), confirmLabel: t('calendar.removeBlock'), action: () => remove.mutate() })}
                    disabled={remove.isPending}
                    data-testid="remove-block"
                >
                    {t('calendar.removeBlock')}
                </button>
                {confirmation.dialog}
                <button type="button" className={secondaryButton} onClick={onDone}>
                    {t('common.close')}
                </button>
            </div>
            {remove.isError && (
                <div className="mt-3">
                    <FormError message={errorMessage(remove.error)} />
                </div>
            )}
        </Card>
    );
}

function NewBlockForm({ options, initialUnit, initialStart }: { options: UnitOption[]; initialUnit: string; initialStart: string | null }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const queryClient = useQueryClient();
    const [unitId, setUnitId] = useState(initialUnit);
    const [checkIn, setCheckIn] = useState(initialStart ?? '');
    const [checkOut, setCheckOut] = useState(initialStart !== null ? addDays(initialStart, 1) : '');
    const [note, setNote] = useState('');
    const [created, setCreated] = useState(false);
    const create = useMutation({
        mutationFn: () => reservationsApi.createBlock(unitId, { check_in: checkIn, check_out: checkOut, note: note.trim() === '' ? null : note.trim() }),
        onMutate: () => setCreated(false),
        onSuccess: () => {
            setCreated(true);
            setNote('');
            void queryClient.invalidateQueries({ queryKey: ['calendar', unitId] });
        },
    });
    const errors = fieldErrors(create.error);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        create.mutate();
    };

    return (
        <Card title={t('calendar.newBlock')} testId="new-block">
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-testid="block-form">
                <label className="block text-sm font-medium text-ink">
                    {t('calendar.unit')}
                    <UnitSelect options={options} value={unitId} onChange={setUnitId} className={inputClass} />
                </label>
                <Field label={t('calendar.blockCheckIn')} errors={errors.check_in}>
                    <TextInput type="date" value={checkIn} onChange={setCheckIn} required id="block-form-start" />
                </Field>
                <Field label={t('calendar.blockCheckOut')} errors={errors.check_out} hint={t('calendar.blockCheckOutHint')}>
                    <TextInput type="date" value={checkOut} onChange={setCheckOut} required />
                </Field>
                <Field label={t('calendar.blockNote')} errors={errors.note} hint={t('calendar.blockNoteHint')}>
                    <TextInput value={note} onChange={setNote} />
                </Field>
                <div className="flex items-center gap-3 sm:col-span-2 xl:col-span-4">
                    <button type="submit" className={primaryButton} disabled={create.isPending || checkIn === '' || checkOut === '' || unitId === ''}>
                        {t('calendar.createBlock')}
                    </button>
                    {created && (
                        <span className="text-sm text-success" role="status">
                            {t('calendar.blockCreated')}
                        </span>
                    )}
                </div>
                {create.isError && Object.keys(errors).length === 0 && (
                    <div className="sm:col-span-2 xl:col-span-4">
                        <FormError message={errorMessage(create.error)} />
                    </div>
                )}
            </form>
        </Card>
    );
}

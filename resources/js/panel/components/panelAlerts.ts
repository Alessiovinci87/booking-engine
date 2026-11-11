import { useQueries, useQuery } from '@tanstack/react-query';

import { calendarsApi, type Conflict, type ConflictStatus, type ExternalCalendar } from '../api/calendars';
import { type ReservationFilters, type ReservationStatus, type ReservationSummary, reservationsApi } from '../api/reservations';
import { useAllUnits } from './Reservations';

/** Stati che chiedono un'azione del gestore: richiesta da approvare, incasso non riuscito. */
export const ACTION_STATUSES: ReservationStatus[] = ['AWAITING_APPROVAL', 'CAPTURE_FAILED'];
export const OPEN_CONFLICTS: ConflictStatus[] = ['OPEN', 'INVESTIGATING'];

const actionFilters: ReservationFilters = { status: ACTION_STATUSES };

export interface PanelAlerts {
    /** Prenotazioni che aspettano il gestore; `more` se c'è un'altra pagina. */
    actions: { count: number; more: boolean; rows: ReservationSummary[] };
    conflicts: number;
    conflictList: Conflict[];
    /** Calendari importati non sincronizzati (UNHEALTHY o DEGRADED), con l'alloggio. */
    unhealthyCalendars: Array<ExternalCalendar & { unitName: string }>;
    /** Calendari importati attivi (non disattivati), per lo stato in "Altro" (12.2). */
    calendarsTotal: number;
}

/**
 * Contatori del menu laterale e della pagina "Oggi" (9.1, 9.2, ADR-0019), solo con le API esistenti.
 * Le chiavi delle query sono quelle delle pagine, così un'azione che le invalida aggiorna anche i
 * contatori.
 */
export function usePanelAlerts(): PanelAlerts {
    const actions = useQuery({
        queryKey: ['reservations', actionFilters],
        queryFn: () => reservationsApi.list(actionFilters),
        staleTime: 60_000,
    });
    const conflicts = useQuery({
        queryKey: ['conflicts', OPEN_CONFLICTS],
        queryFn: () => calendarsApi.conflicts(OPEN_CONFLICTS),
        staleTime: 60_000,
    });
    const { options } = useAllUnits();
    const calendars = useQueries({
        queries: options.map(({ unit }) => ({
            queryKey: ['external-calendars', unit.id],
            queryFn: () => calendarsApi.calendars(unit.id),
            staleTime: 60_000,
        })),
    });

    const unhealthyCalendars = options.flatMap(({ unit }, index) =>
        (calendars[index]?.data ?? [])
            .filter((calendar) => calendar.health === 'UNHEALTHY' || calendar.health === 'DEGRADED')
            .map((calendar) => ({ ...calendar, unitName: unit.name })),
    );

    return {
        actions: { count: actions.data?.data.length ?? 0, more: (actions.data?.next_cursor ?? null) !== null, rows: actions.data?.data ?? [] },
        conflicts: conflicts.data?.length ?? 0,
        conflictList: conflicts.data ?? [],
        unhealthyCalendars,
        calendarsTotal: options.reduce((total, _option, index) => total + (calendars[index]?.data ?? []).filter((calendar) => calendar.health !== 'DISABLED').length, 0),
    };
}

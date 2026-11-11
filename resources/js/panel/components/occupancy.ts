import { useEffect, useState } from 'react';

import type { CalendarData, CalendarOccupancy, ReservationStatus } from '../api/reservations';
import { coversNight } from '../dates';

export type Night = 'free' | 'direct' | 'pending' | 'ota' | 'block';

/** Colori delle notti e delle barre (12.3, 12.4): diretta, portali, in attesa, blocco; sempre con la parola. */
export const nightColors: Record<Night, string> = {
    free: 'bg-line-soft',
    direct: 'bg-brand-700',
    pending: 'bg-pending',
    ota: 'bg-portal-bar',
    block: 'bg-blocked',
};

/** Colori del testo sulle barre e sui giorni colorati (contrasti in theme.css). */
export const nightText: Record<Night, string> = {
    free: 'text-ink',
    direct: 'text-white',
    pending: 'text-pending-ink',
    ota: 'text-white',
    block: 'text-slate-700',
};

/** Stati di una prenotazione che tengono le date senza averle vendute. */
const PENDING: ReservationStatus[] = ['AWAITING_PAYMENT', 'AWAITING_APPROVAL', 'CAPTURING', 'CAPTURE_FAILED'];

/** Tipo di un'occupazione per i colori: blocco, confermata o in attesa. */
export function occupancyKind(occupancy: CalendarOccupancy): Night {
    if (occupancy.kind === 'MANUAL_BLOCK' || occupancy.reservation === null) {
        return 'block';
    }

    return PENDING.includes(occupancy.reservation.status) ? 'pending' : 'direct';
}

/**
 * Stato di una notte di un alloggio dai dati del calendario (9.2). Vendute: prenotazioni confermate ed
 * eventi attivi importati dalle OTA (escluse le eco delle nostre prenotazioni). In attesa: richieste da
 * approvare e prenotazioni in attesa di pagamento o di incasso, che tengono la data ma non sono vendute.
 * A parità di notte vince blocco, poi confermata, poi OTA, poi in attesa.
 */
export function nightOf(calendar: CalendarData | undefined, night: string): Night {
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

/** Vero quando la finestra soddisfa la media query (12.4: griglia su computer, mese sul telefono). */
export function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState(() => (typeof window === 'undefined' ? true : window.matchMedia(query).matches));

    useEffect(() => {
        const media = window.matchMedia(query);
        const update = () => setMatches(media.matches);
        update();
        media.addEventListener('change', update);

        return () => media.removeEventListener('change', update);
    }, [query]);

    return matches;
}

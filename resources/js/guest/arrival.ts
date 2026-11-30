/*
 * Parametri del link della struttura (10.1, ADR-0022), letti una volta all'apertura della pagina:
 * - `lang=it|en`: lingua iniziale;
 * - `da=…`: provenienza (sito, Google, social, WhatsApp, QR, email), inviata con la prenotazione.
 * Sul link di un alloggio (`/alloggi/{unitId}`) anche il soggiorno scelto sul sito del gestore
 * (ADR-0029): `check_in`, `check_out` (YYYY-MM-DD), `adults`, `children`. Sono solo una proposta: la
 * pagina li controlla con disponibilità e minimo di notti, e il prezzo lo calcola sempre l'API.
 * Restano solo in memoria: nessun cookie, localStorage o sessionStorage, nessun analytics.
 */
export const directSources = ['sito', 'google', 'instagram', 'facebook', 'whatsapp', 'qr', 'email'] as const;
export type DirectSource = (typeof directSources)[number];

const params = new URLSearchParams(window.location.search);

function readSource(value: string | null): DirectSource | null {
    return value !== null && (directSources as readonly string[]).includes(value) ? (value as DirectSource) : null;
}

export const arrivalSource: DirectSource | null = readSource(params.get('da'));
export const arrivalLanguage: string | null = params.get('lang');

/** Soggiorno proposto dal link: date già controllate nel formato, ospiti come numeri o null. */
export interface ArrivalStay {
    /** Percorso con cui la pagina è stata aperta: il soggiorno vale solo per quell'alloggio. */
    pathname: string;
    checkIn: string;
    checkOut: string;
    adults: number | null;
    children: number | null;
}

/** Data di calendario reale nel formato YYYY-MM-DD (niente 2027-02-31), altrimenti null. */
export function readIsoDate(value: string | null): string | null {
    if (value === null || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return null;
    }

    const date = new Date(`${value}T00:00:00Z`);

    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value ? value : null;
}

function readCount(value: string | null): number | null {
    return value !== null && /^\d{1,2}$/.test(value) ? Number(value) : null;
}

export function readStay(search: URLSearchParams, pathname: string): ArrivalStay | null {
    const checkIn = readIsoDate(search.get('check_in'));
    const checkOut = readIsoDate(search.get('check_out'));

    if (checkIn === null || checkOut === null || checkOut <= checkIn) {
        return null;
    }

    return { pathname, checkIn, checkOut, adults: readCount(search.get('adults')), children: readCount(search.get('children')) };
}

export const arrivalStay: ArrivalStay | null = readStay(params, window.location.pathname);

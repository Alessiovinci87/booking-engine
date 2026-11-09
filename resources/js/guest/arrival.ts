/*
 * Parametri del link della struttura (10.1, ADR-0022), letti una volta all'apertura della pagina:
 * - `lang=it|en`: lingua iniziale;
 * - `da=…`: provenienza (sito, Google, social, WhatsApp, QR, email), inviata con la prenotazione.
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

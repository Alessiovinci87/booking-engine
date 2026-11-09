/*
 * Codice da incollare nei siti dei gestori (10.2, 10.3, ADR-0022). Funzioni pure, senza dipendenze:
 * - pulsante "Prenota": un solo <a> con stile inline, nessun JavaScript, nessuna classe;
 * - calendario: <iframe> della vista /e/… più lo script nostro che ne adatta l'altezza.
 * I link contengono solo slug, lingua e provenienza: mai dati degli ospiti.
 */

export type ButtonStyle = Record<string, string>;

/** Colore della pagina di prenotazione (tema, brand-700) e alternativa scura. */
export const BUTTON_COLORS = { page: '#0f766e', dark: '#111827' } as const;

function channel(hex: string, index: number): number {
    const value = parseInt(hex.slice(1 + index * 2, 3 + index * 2), 16) / 255;

    return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
}

function luminance(hex: string): number {
    return 0.2126 * channel(hex, 0) + 0.7152 * channel(hex, 1) + 0.0722 * channel(hex, 2);
}

export function contrast(a: string, b: string): number {
    const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x) as [number, number];

    return (light + 0.05) / (dark + 0.05);
}

export function isHexColor(value: string): boolean {
    return /^#[0-9a-fA-F]{6}$/.test(value);
}

/** Testo bianco o scuro, quello con più contrasto sullo sfondo (AA: almeno 4,5:1 per il testo). */
export function textColorFor(background: string): string {
    return contrast(background, '#ffffff') >= contrast(background, '#111827') ? '#ffffff' : '#111827';
}

export function buttonStyle(background: string): ButtonStyle {
    return {
        display: 'inline-block',
        padding: '14px 28px',
        background,
        color: textColorFor(background),
        'font-family': 'Arial, Helvetica, sans-serif',
        'font-size': '17px',
        'font-weight': 'bold',
        'line-height': '1.2',
        'text-decoration': 'none',
        'border-radius': '8px',
    };
}

function escapeHtml(value: string): string {
    return value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

export function cssText(style: ButtonStyle): string {
    return Object.entries(style)
        .map(([property, value]) => `${property}:${value}`)
        .join(';');
}

/** Pulsante in HTML puro: funziona in qualsiasi editor che accetti HTML. */
export function buttonHtml(url: string, label: string, background: string): string {
    return `<a href="${escapeHtml(url)}" rel="noopener" style="${escapeHtml(cssText(buttonStyle(background)))}">${escapeHtml(label)}</a>`;
}

/** Stile per l'anteprima React (camelCase), dallo stesso oggetto del codice copiato. */
export function reactStyle(style: ButtonStyle): Record<string, string> {
    return Object.fromEntries(Object.entries(style).map(([property, value]) => [property.replace(/-([a-z])/g, (_, c: string) => c.toUpperCase()), value]));
}

/** Calendario incorporato: iframe della vista /e/… e script dell'altezza (10.3). */
export function embedHtml(embedUrl: string, scriptUrl: string, title: string): string {
    return [
        `<iframe src="${escapeHtml(embedUrl)}" title="${escapeHtml(title)}" data-booking-engine loading="lazy" style="width:100%;min-height:640px;border:0;"></iframe>`,
        `<script src="${escapeHtml(scriptUrl)}" async></script>`,
    ].join('\n');
}

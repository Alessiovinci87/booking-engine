import { Icon, type IconName } from './icons';

/*
 * Menu scuro delle due aree (pannello host in verde, area della piattaforma in blu): stesse forme, il
 * colore arriva dai token nav-* di theme.css (`.theme-platform` li porta sul blu). Sul fondo scuro testo e
 * icone sono bianchi; ogni icona sta in un quadratino di un tono più chiaro, più acceso sulla voce attiva.
 * Il contenitore ha la classe `area-nav` (anello del focus bianco).
 */

/** Voce del menu laterale: testo bianco, maiuscolo, piccolo, con spaziatura tra le lettere. */
export function sideRowClass(active: boolean): string {
    return `flex min-h-tap items-center gap-3 rounded-xl px-2 text-[0.75rem] uppercase tracking-[0.08em] text-white ${active ? 'bg-white/12 font-semibold' : 'font-medium hover:bg-white/6'}`;
}

/** Voce della barra in basso del telefono: icona sopra, etichetta bianca sotto. */
export function tabRowClass(active: boolean): string {
    return `relative flex h-[3.25rem] flex-col items-center justify-center gap-0.5 rounded-xl text-[0.75rem] text-white ${active ? 'font-semibold' : 'font-medium'}`;
}

/**
 * Quadratino dell'icona (32 px, raggio 8 px). `tone` sceglie lo sfondo: voce normale, voce attiva o un colore
 * dato (il collegamento all'altra area, nel colore dell'area di destinazione). Con `bare` (barra del telefono,
 * voce non attiva) il quadratino resta trasparente, così si accende solo la voce attiva.
 */
export function NavTile({ icon, active = false, tone, bare = false }: { icon: IconName; active?: boolean; tone?: string; bare?: boolean }) {
    const background = tone ?? (active ? 'bg-nav-tile-active' : bare ? 'bg-transparent' : 'bg-nav-tile');

    return (
        <span aria-hidden="true" className={`flex size-8 shrink-0 items-center justify-center rounded-lg text-white ${background}`}>
            <Icon name={icon} size={18} />
        </span>
    );
}

/** Etichetta dell'area ("Pannello host", "Dashboard amministratori"): chiara sul fondo scuro. */
export const areaBadgeClass = 'inline-flex rounded-full bg-white px-2 py-0.5 text-[0.6875rem] font-semibold text-brand-800';

/** Marchio in alto (sigla o scudo): quadratino bianco con il colore dell'area. */
export const brandMarkClass = 'flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-white text-sm font-bold text-brand-800';

/** Pulsante "Esci" a sola icona sul fondo scuro. */
export const darkLogoutClass = 'flex size-tap shrink-0 items-center justify-center rounded-xl border border-white/25 bg-white/10 text-white hover:bg-white/20';

/** Contatori sul fondo scuro: pillole chiare, leggibili (testo 6.4:1 e 6.8:1 sul loro sfondo). */
export const darkCountTones = {
    warning: 'bg-amber-100 text-warning',
    danger: 'bg-red-100 text-red-800',
} as const;

/** Pallino di attenzione senza numero: ambra chiaro, ben visibile sul verde e sul blu scuri (6.6:1 e 7.2:1). */
export const darkDotClass = 'rounded-full bg-amber-300';

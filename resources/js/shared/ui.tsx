/**
 * Componenti interni condivisi da pannello e pagina ospite (8.1, ADR-0017): usano solo i token di
 * resources/css/theme.css. Nessun testo fisso: etichette e messaggi arrivano già tradotti.
 */
import { createContext, useCallback, useContext, useEffect, useId, useMemo, useRef, useState, type ButtonHTMLAttributes, type ReactNode } from 'react';

export type ButtonVariant = 'primary' | 'secondary' | 'soft' | 'danger' | 'ghost';
export type Tone = 'neutral' | 'info' | 'success' | 'warning' | 'danger' | 'brand' | 'portal';

const buttonBase =
    'inline-flex min-h-tap items-center justify-center gap-2 whitespace-nowrap rounded-button px-4 py-2 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-60';

const buttonVariants: Record<ButtonVariant, string> = {
    primary: 'bg-brand-700 text-white hover:bg-brand-800',
    secondary: 'border border-line bg-surface font-medium text-ink hover:bg-surface-muted',
    soft: 'bg-brand-50 text-brand-800 hover:bg-brand-100',
    danger: 'border border-danger/40 bg-surface text-danger hover:bg-danger-soft',
    ghost: 'text-brand-800 underline-offset-2 hover:underline',
};

/** Classi di un pulsante (anche per i link che sembrano pulsanti). */
export function buttonClass(variant: ButtonVariant = 'primary', options: { block?: boolean; strong?: boolean } = {}): string {
    const danger = variant === 'danger' && options.strong ? 'bg-danger text-white hover:bg-red-800 border-transparent' : '';

    return [buttonBase, buttonVariants[variant], danger, options.block ? 'w-full' : ''].filter(Boolean).join(' ');
}

export function Button({ variant = 'primary', block, strong, className, type = 'button', ...rest }: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: ButtonVariant; block?: boolean; strong?: boolean }) {
    return <button type={type} className={[buttonClass(variant, { block, strong }), className ?? ''].join(' ')} {...rest} />;
}

/** Campo di testo, select e area di testo: stessa altezza minima delle aree toccabili. */
export const inputClass =
    'mt-1 block min-h-tap w-full rounded-button border border-line bg-surface px-3 py-2 text-base text-ink placeholder:text-muted focus:border-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-600/40 aria-[invalid=true]:border-danger sm:text-sm';

export const labelClass = 'block text-sm font-medium text-ink';

export const linkClass = 'font-medium text-brand-800 underline-offset-2 hover:underline';

/** Superficie delle card del pannello (12.1, ADR-0024): bianca, raggio di 16 px, ombra leggera. */
export const cardClass = 'rounded-tile bg-surface shadow-tile';

/** Superficie delle card di avviso ("Da fare", conflitti): il testo dice sempre di cosa si tratta. */
export const warningCardClass = 'rounded-tile border border-amber-200 bg-warning-soft';

/** Card con titolo facoltativo e azioni (12.1). */
export function Card({ title, actions, children, className, testId, tone = 'default' }: { title?: ReactNode; actions?: ReactNode; children: ReactNode; className?: string; testId?: string; tone?: 'default' | 'warning' }) {
    return (
        <section className={`${tone === 'warning' ? warningCardClass : cardClass} p-5 ${className ?? ''}`} data-testid={testId}>
            {(title !== undefined || actions !== undefined) && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    {title !== undefined && <h2 className="text-[1.0625rem] font-semibold text-ink">{title}</h2>}
                    {actions}
                </div>
            )}
            {children}
        </section>
    );
}

/**
 * Card numerica (12.1): etichetta, valore grande e una riga facoltativa (o una barra). `compact` per il
 * telefono: valore sopra, etichetta sotto. `tone="warning"` per ciò che aspetta il gestore.
 */
export function StatCard({ label, value, hint, tone = 'default', children, testId, compact = false }: { label: ReactNode; value: ReactNode; hint?: ReactNode; tone?: 'default' | 'warning'; children?: ReactNode; testId?: string; compact?: boolean }) {
    const warning = tone === 'warning';
    const surface = warning ? warningCardClass : cardClass;

    if (compact) {
        return (
            <div className={`${surface} flex min-w-0 flex-col px-4 py-3.5`} data-testid={testId}>
                <span className={`text-2xl font-bold ${warning ? 'text-pending-ink' : 'text-ink'}`}>{value}</span>
                <span className={`text-sm ${warning ? 'font-medium text-warning' : 'text-muted'}`}>{label}</span>
            </div>
        );
    }

    return (
        <div className={`${surface} flex min-w-0 flex-col gap-2 p-[1.125rem]`} data-testid={testId}>
            <span className={`text-sm ${warning ? 'font-semibold text-warning' : 'text-muted'}`}>{label}</span>
            <span className={`text-3xl font-bold ${warning ? 'text-pending-ink' : 'text-ink'}`}>{value}</span>
            {hint !== undefined && <span className={`text-sm ${warning ? 'text-warning' : 'text-muted'}`}>{hint}</span>}
            {children}
        </div>
    );
}

/**
 * Collegamento esteso a tutta la card (12.1): va sul titolo della card di elenco, così l'intera card è
 * cliccabile ma il nome accessibile resta il titolo; i pulsanti della card stanno sopra (relative z-10).
 */
export const stretchedLinkClass =
    "font-semibold text-ink after:absolute after:inset-0 after:rounded-tile after:content-[''] hover:text-brand-800 focus-visible:outline-none focus-visible:after:outline-3 focus-visible:after:outline-offset-2 focus-visible:after:outline-brand-600";

/**
 * Card di elenco (12.1): elemento iniziale (riquadro della data o icona), titolo, sottotitolo, colonna
 * centrale facoltativa (solo su schermi larghi) e parte finale (stato, importo). Il titolo può essere un
 * collegamento con `stretchedLinkClass`; `children` per le azioni sotto (per esempio Approva e Rifiuta).
 */
export function ListCard({ leading, title, subtitle, meta, trailing, children, testId, className }: { leading?: ReactNode; title: ReactNode; subtitle?: ReactNode; meta?: ReactNode; trailing?: ReactNode; children?: ReactNode; testId?: string; className?: string }) {
    return (
        <div className={`${cardClass} relative flex flex-col gap-3 px-4 py-3.5 sm:px-[1.125rem] ${className ?? ''}`} data-testid={testId}>
            <div className="flex items-center gap-3 sm:gap-4">
                {leading}
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <div className="min-w-0">{title}</div>
                    {subtitle !== undefined && <div className="min-w-0 text-sm text-muted">{subtitle}</div>}
                </div>
                {meta !== undefined && <div className="hidden min-w-0 flex-1 flex-col gap-0.5 text-sm md:flex">{meta}</div>}
                {trailing !== undefined && <div className="flex shrink-0 flex-col items-end gap-1 sm:flex-row sm:items-center sm:gap-3">{trailing}</div>}
            </div>
            {children !== undefined && <div className="relative z-10">{children}</div>}
        </div>
    );
}

/** Riga dentro una card (arrivi e partenze, elenchi brevi): separatore sottile tranne che sull'ultima. */
export function ListRow({ leading, title, subtitle, trailing, testId }: { leading?: ReactNode; title: ReactNode; subtitle?: ReactNode; trailing?: ReactNode; testId?: string }) {
    return (
        <li className="relative flex items-center gap-3 border-b border-surface-muted py-2.5 last:border-b-0" data-testid={testId}>
            {leading}
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <div className="min-w-0 font-semibold text-ink">{title}</div>
                {subtitle !== undefined && <div className="text-sm text-muted">{subtitle}</div>}
            </div>
            {trailing !== undefined && <div className="shrink-0">{trailing}</div>}
        </li>
    );
}

export interface PillOption<T extends string> {
    value: T;
    label: string;
    count?: number | string;
}

/**
 * Filtro a pillola (12.1): gruppo di pulsanti con aria-pressed, uno solo attivo. Sul telefono scorre in
 * orizzontale nel suo spazio, mai la pagina.
 */
export function PillFilter<T extends string>({ label, options, value, onChange, testId }: { label: string; options: PillOption<T>[]; value: T; onChange: (value: T) => void; testId?: string }) {
    return (
        <div role="group" aria-label={label} className="relative -mx-1 flex gap-2 overflow-x-auto px-1 py-1 sm:flex-wrap sm:overflow-visible" data-testid={testId}>
            {options.map((option) => {
                const active = option.value === value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={active}
                        onClick={() => onChange(option.value)}
                        className={`inline-flex min-h-tap shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 text-sm transition-colors ${
                            active ? 'border-ink bg-ink font-semibold text-white' : 'border-line bg-surface font-medium text-ink hover:bg-surface-muted'
                        }`}
                        data-testid={testId === undefined ? undefined : `${testId}-${option.value}`}
                    >
                        {option.label}
                        {option.count !== undefined && <span>· {option.count}</span>}
                    </button>
                );
            })}
        </div>
    );
}

/**
 * Riquadro della data (12.1): mese abbreviato e giorno, con la data completa per gli screen reader.
 * `date` è una data di calendario YYYY-MM-DD (soggiorni [check_in, check_out)): nessun fuso orario.
 */
export function DateTile({ date, locale, size = 'md' }: { date: string; locale: string; size?: 'md' | 'sm' }) {
    const [y = 1970, m = 1, d = 1] = date.split('-').map(Number);
    const value = new Date(Date.UTC(y, m - 1, d));
    const month = new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }).format(value).replace('.', '');
    const full = new Intl.DateTimeFormat(locale, { dateStyle: 'full', timeZone: 'UTC' }).format(value);

    return (
        <time dateTime={date} className={`flex shrink-0 flex-col items-center rounded-[0.625rem] bg-surface-muted py-1.5 ${size === 'sm' ? 'w-11' : 'w-[3.25rem]'}`}>
            <span aria-hidden="true" className="text-[0.6875rem] text-muted uppercase">
                {month}
            </span>
            <span aria-hidden="true" className={`leading-tight font-bold text-ink ${size === 'sm' ? 'text-base' : 'text-[1.1875rem]'}`}>
                {d}
            </span>
            <span className="sr-only">{full}</span>
        </time>
    );
}

/** Barra di avanzamento o di occupazione (12.1), con il valore nel nome accessibile. */
export function ProgressBar({ value, label, testId }: { value: number; label: string; testId?: string }) {
    const pct = Math.max(0, Math.min(100, Math.round(value)));

    return (
        <div role="progressbar" aria-label={label} aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} className="h-2 overflow-hidden rounded bg-line-soft" data-testid={testId}>
            <div className="h-2 bg-brand-700" style={{ width: `${pct}%` }} />
        </div>
    );
}

/** `platform` e `host`: colori fissi delle due aree, per i collegamenti che portano dall'una all'altra. */
export type IconTileTone = 'brand' | 'neutral' | 'warning' | 'portal' | 'danger' | 'platform' | 'host';

const iconTileTones: Record<IconTileTone, string> = {
    brand: 'bg-brand-50 text-brand-700',
    neutral: 'bg-surface-muted text-muted',
    warning: 'bg-warning-soft text-warning',
    portal: 'bg-portal-soft text-portal',
    danger: 'bg-danger-soft text-danger',
    platform: 'bg-platform-50 text-platform-700',
    host: 'bg-host-50 text-host-700',
};

/** Icona in un riquadro colorato (12.1), decorativa: il significato è sempre nel testo accanto. */
export function IconTile({ tone = 'brand', size = 'md', children }: { tone?: IconTileTone; size?: 'sm' | 'md' | 'lg'; children: ReactNode }) {
    const sizes = { sm: 'h-10 w-10', md: 'h-11 w-11', lg: 'h-14 w-14' };

    return (
        <span aria-hidden="true" className={`flex shrink-0 items-center justify-center rounded-xl ${iconTileTones[tone]} ${sizes[size]}`}>
            {children}
        </span>
    );
}

const badgeTones: Record<Tone, string> = {
    neutral: 'bg-surface-muted text-muted',
    info: 'bg-sky-100 text-info',
    success: 'bg-green-100 text-green-800',
    warning: 'bg-amber-100 text-warning',
    danger: 'bg-red-100 text-red-800',
    brand: 'bg-brand-50 text-brand-800',
    portal: 'bg-portal-soft text-portal',
};

/** Stato (12.1): sempre una parola con il colore, mai il solo colore. */
export function Badge({ tone = 'neutral', children, testId, wrap = false }: { tone?: Tone; children: ReactNode; testId?: string; wrap?: boolean }) {
    return (
        <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold ${wrap ? 'whitespace-normal' : 'whitespace-nowrap'} ${badgeTones[tone]}`} data-testid={testId}>
            {children}
        </span>
    );
}

const alertTones: Record<Exclude<Tone, 'neutral' | 'brand' | 'portal'>, string> = {
    info: 'border-sky-200 bg-info-soft text-info',
    success: 'border-emerald-200 bg-success-soft text-success',
    warning: 'border-amber-200 bg-warning-soft text-warning',
    danger: 'border-red-200 bg-danger-soft text-danger',
};

/** Messaggio in evidenza; gli errori sono annunciati subito dagli screen reader (role="alert"). */
export function Alert({ tone = 'info', children, testId }: { tone?: keyof typeof alertTones; children: ReactNode; testId?: string }) {
    return (
        <div role={tone === 'danger' ? 'alert' : 'status'} className={`rounded-tile border px-4 py-3 text-sm ${alertTones[tone]}`} data-testid={testId}>
            {children}
        </div>
    );
}

/** Segnaposto di caricamento: annunciato una volta con l'etichetta, le barre sono decorative. */
export function Skeleton({ label, lines = 3, className }: { label: string; lines?: number; className?: string }) {
    return (
        <div role="status" aria-live="polite" className={`space-y-3 py-4 ${className ?? ''}`}>
            <span className="sr-only">{label}</span>
            {Array.from({ length: lines }, (_, i) => (
                <div key={i} aria-hidden="true" className={`h-4 animate-pulse rounded bg-surface-muted ${i === lines - 1 ? 'w-2/3' : 'w-full'}`} />
            ))}
        </div>
    );
}

/** Stato vuoto di un elenco: cosa manca e, se c'è, cosa fare. */
export function EmptyState({ title, body, action, testId }: { title: string; body?: ReactNode; action?: ReactNode; testId?: string }) {
    return (
        <div className="rounded-tile border border-dashed border-line bg-surface px-6 py-8 text-center" data-testid={testId}>
            <p className="font-medium text-ink">{title}</p>
            {body !== undefined && <p className="mt-1 text-sm text-muted">{body}</p>}
            {action !== undefined && <div className="mt-4">{action}</div>}
        </div>
    );
}

/** Tabella con scorrimento orizzontale nel suo riquadro (mai della pagina) e didascalia per gli screen reader. */
export function DataTable({ caption, children, testId }: { caption: string; children: ReactNode; testId?: string }) {
    return (
        <div className="relative overflow-x-auto rounded-tile bg-surface shadow-tile">
            <table className="min-w-full divide-y divide-line-soft bg-surface text-left text-sm" data-testid={testId}>
                <caption className="sr-only">{caption}</caption>
                {children}
            </table>
        </div>
    );
}

export const thClass = 'px-3 py-2 text-xs font-semibold tracking-wide text-muted uppercase';
export const tdClass = 'px-3 py-2 align-top';

/**
 * Conferma prima di un'azione irreversibile (8.5): <dialog> modale nativo, quindi focus trattenuto,
 * Esc per annullare e focus restituito al pulsante che l'ha aperta.
 */
export function ConfirmDialog({
    open,
    title,
    children,
    confirmLabel,
    cancelLabel,
    onConfirm,
    onCancel,
    pending = false,
    danger = true,
    testId,
}: {
    open: boolean;
    title: string;
    children?: ReactNode;
    confirmLabel: string;
    cancelLabel: string;
    onConfirm: () => void;
    onCancel: () => void;
    pending?: boolean;
    danger?: boolean;
    testId?: string;
}) {
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = ref.current;

        if (dialog === null) {
            return;
        }

        if (open && !dialog.open) {
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            className="m-auto w-[min(32rem,calc(100vw-2rem))] rounded-tile border border-line-soft bg-surface p-0 text-ink shadow-overlay"
            onCancel={(event) => {
                event.preventDefault();
                onCancel();
            }}
            data-testid={testId}
        >
            {open && (
                <div className="space-y-4 p-6">
                    <h2 id={titleId} className="text-lg font-semibold">
                        {title}
                    </h2>
                    {children !== undefined && <div className="text-sm text-muted">{children}</div>}
                    <div className="flex flex-wrap justify-end gap-3">
                        <Button variant="secondary" onClick={onCancel} autoFocus>
                            {cancelLabel}
                        </Button>
                        <Button variant={danger ? 'danger' : 'primary'} strong={danger} onClick={onConfirm} disabled={pending} data-testid={testId === undefined ? undefined : `${testId}-confirm`}>
                            {confirmLabel}
                        </Button>
                    </div>
                </div>
            )}
        </dialog>
    );
}

interface ToastItem {
    id: number;
    message: string;
    tone: 'success' | 'danger' | 'info';
}

const ToastContext = createContext<(message: string, tone?: ToastItem['tone']) => void>(() => undefined);

/** Avvisi brevi dopo un'azione (salvato, revocato…): regione live sempre presente, chiusura dopo 5 secondi. */
export function ToastProvider({ children }: { children: ReactNode }) {
    const [items, setItems] = useState<ToastItem[]>([]);
    const next = useRef(0);
    const push = useCallback((message: string, tone: ToastItem['tone'] = 'success') => {
        next.current += 1;
        const id = next.current;
        setItems((list) => [...list, { id, message, tone }]);
        window.setTimeout(() => setItems((list) => list.filter((item) => item.id !== id)), 5000);
    }, []);
    const value = useMemo(() => push, [push]);
    const tones = { success: 'bg-success', danger: 'bg-danger', info: 'bg-ink' };

    return (
        <ToastContext.Provider value={value}>
            {children}
            <div aria-live="polite" role="status" className="pointer-events-none fixed inset-x-0 bottom-24 z-50 lg:bottom-4 flex flex-col items-center gap-2 px-4" data-testid="toasts">
                {items.map((item) => (
                    <p key={item.id} className={`pointer-events-auto rounded-control px-4 py-2 text-sm font-medium text-white shadow-overlay ${tones[item.tone]}`}>
                        {item.message}
                    </p>
                ))}
            </div>
        </ToastContext.Provider>
    );
}

export function useToast() {
    return useContext(ToastContext);
}

/**
 * Collegamento "Vai al contenuto" (8.2, WCAG 2.4.1): primo elemento raggiungibile con Tab, visibile solo
 * quando ha il focus; porta il focus sull'elemento <main> della pagina.
 */
export function SkipLink({ label }: { label: string }) {
    return (
        <a
            href="#contenuto"
            className="sr-only z-50 rounded-control bg-surface px-4 py-3 font-medium text-brand-800 shadow-overlay focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
            onClick={(event) => {
                const main = document.querySelector('main');

                if (main !== null) {
                    event.preventDefault();
                    main.setAttribute('tabindex', '-1');
                    main.focus();
                }
            }}
        >
            {label}
        </a>
    );
}

/**
 * Titolo della scheda dal titolo della pagina (<h1>) più un suffisso (8.2, WCAG 2.4.2): segue le
 * navigazioni della SPA senza toccare ogni pagina.
 */
export function useDocumentTitle(suffix: string) {
    useEffect(() => {
        const apply = () => {
            const heading = document.querySelector('h1')?.textContent?.trim() ?? '';
            const title = heading !== '' && heading !== suffix ? `${heading} · ${suffix}` : suffix;

            if (document.title !== title) {
                document.title = title;
            }
        };
        apply();
        const observer = new MutationObserver(apply);
        observer.observe(document.body, { childList: true, subtree: true, characterData: true });

        return () => observer.disconnect();
    }, [suffix]);
}

import type { ReactNode } from 'react';

/** Contenitore delle pagine del pannello (9.5, ADR-0019): tutta la larghezza utile, margini uniformi. */
export const pageClass = 'mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-8 lg:py-8';

/**
 * Intestazione comune delle pagine del pannello (9.2, 9.5): sopratitolo facoltativo, titolo (h1),
 * descrizione e azioni principali a destra, che vanno a capo sotto il titolo sugli schermi stretti.
 */
export function PageHeader({ title, eyebrow, description, actions }: { title: ReactNode; eyebrow?: ReactNode; description?: ReactNode; actions?: ReactNode }) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0 space-y-1">
                {eyebrow && <p className="text-sm text-muted">{eyebrow}</p>}
                <h1 className="text-2xl font-bold tracking-tight text-ink sm:text-3xl">{title}</h1>
                {description && <p className="max-w-3xl text-sm text-muted">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap gap-2.5">{actions}</div>}
        </header>
    );
}

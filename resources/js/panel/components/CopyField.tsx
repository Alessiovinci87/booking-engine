import { useId } from 'react';
import { useTranslation } from 'react-i18next';

import { useToast } from '../../shared/ui';
import { secondaryButton } from './Form';

/**
 * Testo pronto da copiare (10.1–10.4): campo di sola lettura con il pulsante "Copia". Il campo si può
 * anche selezionare a mano se il browser non permette gli appunti.
 */
export function CopyField({ label, value, multiline = false, testId }: { label: string; value: string; multiline?: boolean; testId?: string }) {
    const { t } = useTranslation();
    const toast = useToast();
    const id = useId();

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            toast(t('directBooking.copied'));
        } catch {
            toast(t('directBooking.copyFailed'), 'danger');
        }
    };

    const fieldClass = 'w-full rounded-control border border-line bg-surface-muted px-3 py-2 font-mono text-xs text-ink';

    return (
        <div className="space-y-1.5" data-testid={testId}>
            <label htmlFor={id} className="block text-sm font-medium text-ink">
                {label}
            </label>
            <div className="flex flex-col gap-2 sm:flex-row sm:items-start">
                {multiline ? (
                    <textarea id={id} readOnly rows={4} value={value} className={fieldClass} onFocus={(e) => e.currentTarget.select()} />
                ) : (
                    <input id={id} readOnly value={value} className={fieldClass} onFocus={(e) => e.currentTarget.select()} />
                )}
                <button type="button" className={`${secondaryButton} shrink-0`} onClick={() => void copy()} data-testid={testId ? `${testId}-copy` : undefined}>
                    {t('directBooking.copy')}
                </button>
            </div>
        </div>
    );
}

/** Passi numerati di una procedura (10.4): lo "schema dei passi" delle istruzioni. */
export function Steps({ steps, testId }: { steps: string[]; testId?: string }) {
    return (
        <ol className="space-y-2" data-testid={testId}>
            {steps.map((step, index) => (
                <li key={step} className="flex gap-3 text-sm text-ink">
                    <span aria-hidden="true" className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-semibold text-brand-800">
                        {index + 1}
                    </span>
                    <span>{step}</span>
                </li>
            ))}
        </ol>
    );
}

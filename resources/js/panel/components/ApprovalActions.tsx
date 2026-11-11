import { useMutation, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useId, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useToast } from '../../shared/ui';
import { fieldErrors } from '../api/client';
import { reservationsApi } from '../api/reservations';
import { useErrorMessage } from '../auth/session';
import { Field, FormError, inputClass, primaryButton, secondaryButton } from './Form';

/**
 * "Approva" e "Rifiuta" dentro una card (12.3, ADR-0024): stessi endpoint del dettaglio della prenotazione
 * (`/reservations/{id}/approve` e `/reject`, con la chiave di idempotenza del client), stessa conferma con
 * l'avviso sulle OTA prima di approvare e stesso motivo facoltativo per il rifiuto. Il server decide se
 * l'azione è ancora ammessa (ILLEGAL_TRANSITION, CONFLICT_OPEN).
 */
export function ApprovalActions({ reservationId, label }: { reservationId: string; label: string }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const toast = useToast();
    const errorMessage = useErrorMessage();
    const [open, setOpen] = useState<'approve' | 'reject' | null>(null);
    const [reason, setReason] = useState('');
    const formId = useId();

    const action = useMutation({
        mutationFn: (kind: 'approve' | 'reject') => (kind === 'approve' ? reservationsApi.approve(reservationId) : reservationsApi.reject(reservationId, reason.trim() === '' ? null : reason.trim())),
        onSuccess: (_updated, kind) => {
            setOpen(null);
            setReason('');
            toast(t(kind === 'approve' ? 'today.approved' : 'today.rejected'));
            void queryClient.invalidateQueries({ queryKey: ['reservation', reservationId] });
            void queryClient.invalidateQueries({ queryKey: ['reservations'] });
            void queryClient.invalidateQueries({ queryKey: ['calendar'] });
        },
        onError: () => void queryClient.invalidateQueries({ queryKey: ['reservations'] }),
    });

    const toggle = (kind: 'approve' | 'reject') => {
        action.reset();
        setOpen(open === kind ? null : kind);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (open !== null) {
            action.mutate(open);
        }
    };

    const errors = fieldErrors(action.error);

    return (
        <div className="space-y-3">
            <div className="grid grid-cols-2 gap-2 sm:flex">
                <button type="button" className={primaryButton} aria-expanded={open === 'approve'} aria-controls={formId} onClick={() => toggle('approve')} data-testid="today-approve" aria-label={`${t('reservationActions.approve')}: ${label}`}>
                    {t('reservationActions.approve')}
                </button>
                <button type="button" className={secondaryButton} aria-expanded={open === 'reject'} aria-controls={formId} onClick={() => toggle('reject')} data-testid="today-reject" aria-label={`${t('reservationActions.reject')}: ${label}`}>
                    {t('reservationActions.reject')}
                </button>
            </div>
            <div id={formId}>
                {open !== null && (
                    <form onSubmit={submit} className="space-y-3 rounded-xl bg-surface-muted p-3.5" data-testid="today-action-form">
                        <p className="text-sm text-ink">{t(open === 'approve' ? 'reservation.approveHint' : 'reservation.rejectHint')}</p>
                        {open === 'reject' && (
                            <Field label={t('reservation.reasonLabel')} errors={errors.reason}>
                                <textarea className={inputClass} rows={2} value={reason} onChange={(e) => setReason(e.target.value)} maxLength={500} />
                            </Field>
                        )}
                        {action.error !== null && Object.keys(errors).length === 0 && <FormError message={errorMessage(action.error)} />}
                        <div className="flex flex-wrap gap-2">
                            <button type="submit" className={primaryButton} disabled={action.isPending}>
                                {action.isPending ? t('common.wait') : t(open === 'approve' ? 'reservation.confirm' : 'reservationActions.reject')}
                            </button>
                            <button type="button" className={secondaryButton} onClick={() => setOpen(null)}>
                                {t('common.cancel')}
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </div>
    );
}

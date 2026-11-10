import { useMutation } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { fieldErrors } from '../api/client';
import { platformApi } from '../api/platform';
import { useErrorMessage } from '../auth/session';
import { AuthCard, buttonClass, FormError, inputClass } from '../components/AuthCard';

/** Token del link: sta nel frammento (#token=…), che il browser non invia al server. */
function tokenFromHash(): string {
    return new URLSearchParams(window.location.hash.replace(/^#/, '')).get('token') ?? '';
}

/**
 * Invito del gestore (11.3, ADR-0023): sceglie la password dal link monouso di 72 ore. Non apre la
 * sessione: dopo si accede e il pannello chiede di configurare la verifica in due passaggi.
 */
export function InvitationPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const [token] = useState(tokenFromHash);
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');

    const accept = useMutation({
        mutationFn: () => platformApi.acceptInvitation(token, password, confirmation),
        onSuccess: () => {
            setPassword('');
            setConfirmation('');
            // Il token non resta nella barra degli indirizzi né nella cronologia.
            window.history.replaceState(null, '', window.location.pathname);
        },
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        accept.mutate();
    };

    const errors = fieldErrors(accept.error);

    if (accept.isSuccess) {
        return (
            <AuthCard title={t('invitation.title')}>
                <p className="rounded-control bg-green-50 px-3 py-2 text-sm text-green-800" role="status" data-testid="invitation-done">
                    {t('invitation.done')}
                </p>
                <p className="mt-6 text-center text-sm">
                    <Link to="/login" className="font-medium text-brand-800 hover:underline">
                        {t('invitation.goToLogin')}
                    </Link>
                </p>
            </AuthCard>
        );
    }

    return (
        <AuthCard title={t('invitation.title')}>
            {token === '' ? (
                <FormError message={t('invitation.missingToken')} />
            ) : (
                <form className="space-y-4" onSubmit={submit} noValidate data-testid="invitation-form">
                    <p className="text-sm text-muted">{t('invitation.intro')}</p>
                    <p className="text-sm text-muted">{t('password.rules')}</p>
                    <FormError message={accept.isError && Object.keys(errors).length === 0 ? errorMessage(accept.error) : null} />
                    <label className="block text-sm font-medium text-ink">
                        {t('password.new')}
                        <input
                            className={inputClass}
                            type="password"
                            autoComplete="new-password"
                            required
                            value={password}
                            onChange={(e) => setPassword(e.target.value)}
                        />
                    </label>
                    {errors.password?.map((message) => (
                        <p key={message} className="text-sm text-danger">
                            {message}
                        </p>
                    ))}
                    <label className="block text-sm font-medium text-ink">
                        {t('password.confirm')}
                        <input
                            className={inputClass}
                            type="password"
                            autoComplete="new-password"
                            required
                            value={confirmation}
                            onChange={(e) => setConfirmation(e.target.value)}
                        />
                    </label>
                    <button className={buttonClass} type="submit" disabled={accept.isPending}>
                        {accept.isPending ? t('common.wait') : t('invitation.submit')}
                    </button>
                </form>
            )}
        </AuthCard>
    );
}

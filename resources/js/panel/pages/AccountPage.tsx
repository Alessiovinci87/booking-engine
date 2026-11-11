import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { api, ApiError, fieldErrors, type TrustedDevice } from '../api/client';
import { useErrorMessage } from '../auth/session';
import { buttonClass, FormError, inputClass } from '../components/AuthCard';
import { dangerButton, secondaryButton } from '../components/Form';
import { PageHeader, pageClass } from '../components/PageHeader';
import { formatDateTime } from '../dates';
import { Badge, Skeleton } from '../../shared/ui';

/**
 * Account del gestore (6.11): cambio password con la password attuale. La MFA è già verificata nella
 * sessione; le altre sessioni aperte si chiudono, questa resta aperta. Arriva un'email di avviso.
 */
export function AccountPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const me = useQuery({ queryKey: ['me'], queryFn: api.me, staleTime: 60_000 });
    const [current, setCurrent] = useState('');
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');

    const change = useMutation({
        mutationFn: () => api.changePassword(current, password, confirmation),
        onSuccess: () => {
            setCurrent('');
            setPassword('');
            setConfirmation('');
        },
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        change.mutate();
    };

    const errors = fieldErrors(change.error);

    return (
        <main className={pageClass}>
            <PageHeader title={t('account.title')} description={me.data?.user.email} />
            <section className="max-w-md rounded-tile bg-surface p-6 shadow-tile">
                <h2 className="text-[1.0625rem] font-semibold text-ink">{t('account.changePassword')}</h2>
                <p className="mt-1 text-sm text-muted">{t('account.changeIntro')}</p>
                <form className="mt-4 space-y-4" onSubmit={submit} noValidate>
                    {change.isSuccess && (
                        <p className="rounded-control bg-green-50 px-3 py-2 text-sm text-green-800" role="status" data-testid="password-changed">
                            {t('account.changed')}
                        </p>
                    )}
                    <FormError
                        message={
                            !change.isError
                                ? null
                                : change.error instanceof ApiError && change.error.code === 'INVALID_CREDENTIALS'
                                  ? t('account.currentInvalid')
                                  : errorMessage(change.error)
                        }
                    />
                    <label className="block text-sm font-medium text-ink">
                        {t('account.current')}
                        <input
                            className={inputClass}
                            type="password"
                            autoComplete="current-password"
                            required
                            value={current}
                            onChange={(e) => setCurrent(e.target.value)}
                        />
                    </label>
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
                    <p className="text-xs text-muted">{t('password.rules')}</p>
                    <button className={buttonClass} type="submit" disabled={change.isPending}>
                        {change.isPending ? t('common.wait') : t('account.submit')}
                    </button>
                </form>
            </section>
            <TrustedDevicesSection />
            <section className="mt-6 max-w-md rounded-tile bg-surface p-6 shadow-tile">
                <h2 className="text-[1.0625rem] font-semibold text-ink">{t('offboarding.title')}</h2>
                <p className="mt-1 text-sm text-muted">{t('offboarding.accountHint')}</p>
                <Link to="/uscita" className="mt-3 inline-block text-sm font-medium text-brand-800 hover:underline" data-testid="account-offboarding-link">
                    {t('offboarding.open')}
                </Link>
            </section>
            <section className="mt-6 max-w-md rounded-tile bg-surface p-6 shadow-tile">
                <h2 className="text-[1.0625rem] font-semibold text-ink">{t('support.title')}</h2>
                <p className="mt-1 text-sm text-muted">{t('support.intro')}</p>
                <Link to="/accessi-supporto" className="mt-3 inline-block text-sm font-medium text-brand-800 hover:underline" data-testid="account-support-link">
                    {t('support.link')}
                </Link>
            </section>
        </main>
    );
}

const devicesQueryKey = ['auth', 'devices'] as const;

/**
 * Dispositivi ricordati per la MFA (ADR-0026): elenco con revoca singola e totale. Revocare non chiede la
 * password: toglie accesso, non lo dà.
 */
function TrustedDevicesSection() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const queryClient = useQueryClient();
    const devices = useQuery({ queryKey: devicesQueryKey, queryFn: api.trustedDevices });
    const [confirmingAll, setConfirmingAll] = useState(false);
    const refresh = () => void queryClient.invalidateQueries({ queryKey: devicesQueryKey });

    const revoke = useMutation({ mutationFn: (id: string) => api.revokeTrustedDevice(id), onSuccess: refresh });
    const revokeAll = useMutation({
        mutationFn: api.revokeAllTrustedDevices,
        onSuccess: () => {
            setConfirmingAll(false);
            refresh();
        },
    });

    const items = devices.data?.data ?? [];
    const failure = devices.error ?? revoke.error ?? revokeAll.error;

    return (
        <section className="mt-6 max-w-md rounded-tile bg-surface p-6 shadow-tile" data-testid="trusted-devices">
            <h2 className="text-[1.0625rem] font-semibold text-ink">{t('devices.title')}</h2>
            <p className="mt-1 text-sm text-muted">{t('devices.intro')}</p>
            <div className="mt-4 space-y-3 text-sm">
                <FormError message={failure !== null ? errorMessage(failure) : null} />
                {devices.isPending ? (
                    <Skeleton label={t('devices.loading')} />
                ) : items.length === 0 ? (
                    <p className="text-muted" data-testid="trusted-devices-empty">
                        {t('devices.empty')}
                    </p>
                ) : (
                    <>
                        <ul className="divide-y divide-line-soft" data-testid="trusted-devices-list">
                            {items.map((device) => (
                                <DeviceRow key={device.id} device={device} busy={revoke.isPending} onRevoke={() => revoke.mutate(device.id)} />
                            ))}
                        </ul>
                        {confirmingAll ? (
                            <div className="space-y-3 rounded-control border border-red-200 bg-danger-soft p-3">
                                <p className="text-danger">{t('devices.revokeAllConfirm')}</p>
                                <div className="flex gap-3">
                                    <button
                                        type="button"
                                        className={dangerButton}
                                        disabled={revokeAll.isPending}
                                        onClick={() => revokeAll.mutate()}
                                        data-testid="trusted-devices-revoke-all-confirm"
                                    >
                                        {t('devices.revokeAll')}
                                    </button>
                                    <button type="button" className={secondaryButton} onClick={() => setConfirmingAll(false)}>
                                        {t('common.cancel')}
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <button type="button" className={secondaryButton} onClick={() => setConfirmingAll(true)} data-testid="trusted-devices-revoke-all">
                                {t('devices.revokeAll')}
                            </button>
                        )}
                    </>
                )}
            </div>
        </section>
    );
}

function DeviceRow({ device, busy, onRevoke }: { device: TrustedDevice; busy: boolean; onRevoke: () => void }) {
    const { t } = useTranslation();
    const name =
        device.browser !== null && device.platform !== null
            ? t('devices.on', { browser: device.browser, platform: device.platform })
            : (device.browser ?? device.platform ?? t('devices.unknown'));

    return (
        <li className="flex items-start justify-between gap-3 py-3" data-testid={`trusted-device-${device.id}`}>
            <div className="space-y-1">
                <p className="font-medium text-ink">
                    {name}{' '}
                    {device.current && (
                        <Badge tone="success" testId="trusted-device-current">
                            {t('devices.current')}
                        </Badge>
                    )}
                </p>
                <p className="text-muted">
                    {t('devices.created')} {formatDateTime(device.created_at)} · {t('devices.lastUsed')}{' '}
                    {device.last_used_at === null ? t('devices.never') : formatDateTime(device.last_used_at)}
                </p>
                <p className="text-muted">
                    {t('devices.expires')} {formatDateTime(device.expires_at)}
                </p>
            </div>
            <button type="button" className={secondaryButton} disabled={busy} onClick={onRevoke} data-testid="trusted-device-revoke">
                {t('devices.revoke')}
            </button>
        </li>
    );
}

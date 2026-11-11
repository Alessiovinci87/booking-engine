import { type UseMutationResult, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { fieldErrors } from '../../api/client';
import { type AdminStatus, type PlatformAdmin, platformAdminsApi, platformApi } from '../../api/platform';
import { useErrorMessage } from '../../auth/session';
import { CopyField } from '../../components/CopyField';
import { Field, FormError, Loading, TextInput, dangerButton, primaryButton, secondaryButton, useConfirm } from '../../components/Form';
import { Icon } from '../../components/icons';
import { PageHeader, pageClass } from '../../components/PageHeader';
import { ReauthPrompt, needsReauth } from '../../components/Reauth';
import { formatDateTime } from '../../dates';
import { Alert, Badge, Card, cardClass, type Tone } from '../../../shared/ui';

const statusTone: Record<AdminStatus, Tone> = { ACTIVE: 'success', INVITED: 'info', INVITE_EXPIRED: 'warning', PASSWORD_SET: 'warning' };

/**
 * Pagina "Amministratori" dell'area della piattaforma (12.8, ADR-0024): elenco con verifica in due passaggi
 * e ultimo accesso, nuovo amministratore con invito, reinvio, copia del link fuori dalla produzione e
 * revoca del permesso con conferma della password. Le email sono quelle degli amministratori, mai dei
 * clienti o dei loro ospiti.
 */
export function PlatformAdminsPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const admins = useQuery({ queryKey: ['platform', 'admins'], queryFn: platformAdminsApi.list });

    return (
        <main className={pageClass}>
            <PageHeader title={t('platform.admins.title')} description={t('platform.admins.intro')} />
            <InviteCard />
            <section aria-labelledby="platform-admins-list" className="space-y-3">
                <h2 id="platform-admins-list" className="text-[1.0625rem] font-semibold text-ink">
                    {t('platform.admins.list')}
                </h2>
                {admins.isPending && <Loading />}
                {admins.isError && <FormError message={errorMessage(admins.error)} />}
                <ul className="grid grid-cols-[minmax(0,1fr)] gap-3" data-testid="platform-admins">
                    {admins.data?.data.map((admin) => (
                        <AdminCard key={admin.id} admin={admin} />
                    ))}
                </ul>
            </section>
        </main>
    );
}

function InviteCard() {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const [email, setEmail] = useState('');
    const [created, setCreated] = useState<string | null>(null);

    const invite = useMutation({
        mutationFn: () => platformAdminsApi.invite(email.trim()),
        onSuccess: ({ data }) => {
            void queryClient.invalidateQueries({ queryKey: ['platform', 'admins'] });
            setCreated(data.email);
            setEmail('');
        },
    });
    const errors = fieldErrors(invite.error);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setCreated(null);
        invite.mutate();
    };

    return (
        <Card title={t('platform.admins.newTitle')} testId="platform-admin-invite">
            <p className="mb-4 text-sm text-muted">{t('platform.admins.newIntro')}</p>
            <form className="flex flex-col gap-3 sm:flex-row sm:items-end" onSubmit={submit} noValidate>
                <div className="min-w-0 flex-1">
                    <Field label={t('platform.admins.email')} errors={errors.email}>
                        <TextInput value={email} onChange={setEmail} required />
                    </Field>
                </div>
                <button type="submit" className={primaryButton} disabled={invite.isPending || email.trim() === ''}>
                    {invite.isPending ? t('common.wait') : t('platform.admins.invite')}
                </button>
            </form>
            {created !== null && (
                <div className="mt-4">
                    <Alert tone="success" testId="platform-admin-invited">
                        {t('platform.admins.invited', { email: created })}
                    </Alert>
                </div>
            )}
            {Object.keys(errors).length === 0 && <MutationError mutation={invite} errorMessage={errorMessage} />}
        </Card>
    );
}

function AdminCard({ admin }: { admin: PlatformAdmin }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const { ask, dialog } = useConfirm();
    const session = useQuery({ queryKey: ['platform', 'session'], queryFn: platformApi.session, staleTime: 60_000 });
    const [link, setLink] = useState<string | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const refresh = () => void queryClient.invalidateQueries({ queryKey: ['platform', 'admins'] });
    const resend = useMutation({
        mutationFn: () => platformAdminsApi.resend(admin.id),
        onSuccess: () => {
            setLink(null);
            setNotice(t('platform.admins.resent'));
            refresh();
        },
    });
    const showLink = useMutation({ mutationFn: () => platformAdminsApi.link(admin.id), onSuccess: ({ url }) => setLink(url) });
    const revoke = useMutation({ mutationFn: () => platformAdminsApi.revoke(admin.id), onSuccess: refresh });

    const awaitsPassword = admin.status === 'INVITED' || admin.status === 'INVITE_EXPIRED';

    return (
        <li className={`${cardClass} flex flex-col gap-3 p-5`} data-testid="platform-admin" data-status={admin.status}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="flex min-w-0 items-center gap-3">
                    <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-button bg-portal-soft text-portal">
                        <Icon name="user" />
                    </span>
                    <div className="min-w-0">
                        <p className="font-semibold break-all text-ink">
                            {admin.email}
                            {admin.is_self && <span className="ml-2 text-sm font-normal text-muted">{t('platform.admins.you')}</span>}
                        </p>
                        <p className="text-sm text-muted">
                            {admin.last_login_at === null ? t('platform.admins.neverLoggedIn') : t('platform.admins.lastLogin', { date: formatDateTime(admin.last_login_at) })}
                        </p>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Badge tone={statusTone[admin.status]} testId="platform-admin-status">
                        {t(`platform.admins.status.${admin.status}`)}
                    </Badge>
                    <Badge tone={admin.mfa_enabled ? 'success' : 'neutral'} testId="platform-admin-mfa">
                        {admin.mfa_enabled ? t('platform.admins.mfaOn') : t('platform.admins.mfaOff')}
                    </Badge>
                </div>
            </div>
            {admin.status === 'INVITED' && admin.invitation_expires_at !== null && (
                <p className="text-sm text-ink">{t('platform.invitationExpires', { date: formatDateTime(admin.invitation_expires_at) })}</p>
            )}
            {notice !== null && (
                <Alert tone="success" testId="platform-admin-notice">
                    {notice}
                </Alert>
            )}
            {!admin.is_self && (
                <div className="flex flex-wrap gap-2">
                    {awaitsPassword && (
                        <button type="button" className={secondaryButton} disabled={resend.isPending} onClick={() => resend.mutate()} data-testid="platform-admin-resend">
                            {t('platform.resend')}
                        </button>
                    )}
                    {admin.status === 'INVITED' && session.data?.invitation_link_visible === true && link === null && (
                        <button type="button" className={secondaryButton} disabled={showLink.isPending} onClick={() => showLink.mutate()} data-testid="platform-admin-link">
                            {t('platform.copyLink')}
                        </button>
                    )}
                    <button
                        type="button"
                        className={dangerButton}
                        disabled={revoke.isPending}
                        onClick={() =>
                            ask({
                                title: t('platform.admins.revokeConfirm', { email: admin.email }),
                                confirmLabel: t('platform.admins.revoke'),
                                action: () => revoke.mutate(),
                            })
                        }
                        data-testid="platform-admin-revoke"
                    >
                        {t('platform.admins.revoke')}
                    </button>
                </div>
            )}
            {link !== null && <CopyField label={t('platform.linkLabel')} value={link} testId="platform-admin-link-field" />}
            <MutationError mutation={resend} errorMessage={errorMessage} />
            <MutationError mutation={showLink} errorMessage={errorMessage} />
            <MutationError mutation={revoke} errorMessage={errorMessage} />
            {dialog}
        </li>
    );
}

/** Errore di un'azione: password da confermare (poi l'azione riparte) o messaggio. */
function MutationError<T>({ mutation, errorMessage }: { mutation: UseMutationResult<T, Error, void>; errorMessage: (error: unknown) => string }) {
    if (!mutation.isError) {
        return null;
    }

    return needsReauth(mutation.error) ? (
        <ReauthPrompt onConfirmed={() => mutation.mutate()} onCancel={() => mutation.reset()} />
    ) : (
        <FormError message={errorMessage(mutation.error)} />
    );
}

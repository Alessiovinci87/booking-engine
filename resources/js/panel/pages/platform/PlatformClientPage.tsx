import { type UseMutationResult, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router';

import { fieldErrors } from '../../api/client';
import { type PlatformClient, platformApi } from '../../api/platform';
import { useErrorMessage } from '../../auth/session';
import { CopyField } from '../../components/CopyField';
import { Field, FormError, Loading, Section, TextInput, dangerButton, inputClass, primaryButton, secondaryButton, useConfirm } from '../../components/Form';
import { PageHeader, pageClass } from '../../components/PageHeader';
import { ReauthPrompt, needsReauth } from '../../components/Reauth';
import { formatDate, formatDateTime } from '../../dates';
import { Alert, Badge } from '../../../shared/ui';
import { NotFoundPage } from '../NotFoundPage';
import { ownerTone } from './PlatformClientsPage';

/**
 * Scheda di un cliente nell'area della piattaforma (11.3–11.4, ADR-0023): stato del gestore e azioni
 * sull'invito (reinvio, annullamento e, dove le email non partono, copia del link). Nessun dato degli
 * ospiti.
 */
export function PlatformClientPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const { slug = '' } = useParams();
    const client = useQuery({ queryKey: ['platform', 'client', slug], queryFn: () => platformApi.client(slug) });

    if (client.isPending) {
        return <Loading page />;
    }

    if (client.isError) {
        return client.error instanceof Error && 'status' in client.error && client.error.status === 404 ? (
            <NotFoundPage />
        ) : (
            <main className={pageClass}>
                <FormError message={errorMessage(client.error)} />
            </main>
        );
    }

    const data = client.data.data;

    return (
        <main className={pageClass}>
            <p className="mb-2 text-sm">
                <Link to="/piattaforma/clienti" className="font-medium text-brand-800 hover:underline">
                    ← {t('platform.backToClients')}
                </Link>
            </p>
            <PageHeader
                eyebrow={t('platform.clientPage')}
                title={data.name}
                description={data.created_at === null ? undefined : t('platform.createdOn', { date: formatDate(data.created_at.slice(0, 10)) })}
            />
            <ClientSummary client={data} />
            <InvitationSection client={data} />
            <DpaSection client={data} />
        </main>
    );
}

function ClientSummary({ client }: { client: PlatformClient }) {
    const { t } = useTranslation();
    const rows: [string, React.ReactNode][] = [
        [t('platform.fieldSlug'), <span className="font-mono">{client.slug}</span>],
        [t('platform.colOwner'), <span className="break-all">{client.owner.email ?? '—'}</span>],
        [t('platform.colStripe'), client.stripe_connected ? t('platform.stripeConnected') : t('platform.stripeMissing')],
        [t('platform.colPublished'), client.published_properties > 0 ? t('platform.published', { count: client.published_properties }) : t('platform.notPublished')],
        [
            t('platform.colDpa'),
            client.dpa === null ? t('platform.dpaMissing') : t('platform.dpaSigned', { date: formatDate(client.dpa.signed_at), version: client.dpa.version }),
        ],
    ];

    return (
        <Section title={t('platform.summary')}>
            <dl className="grid grid-cols-[minmax(0,1fr)] gap-2.5 text-sm sm:grid-cols-2 lg:grid-cols-3" data-testid="platform-client-summary">
                {rows.map(([label, value]) => (
                    <div key={label} className="min-w-0 rounded-xl bg-surface-muted px-3.5 py-2.5">
                        <dt className="text-muted">{label}</dt>
                        <dd className="mt-0.5 font-medium text-ink">{value}</dd>
                    </div>
                ))}
            </dl>
        </Section>
    );
}

function InvitationSection({ client }: { client: PlatformClient }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const { ask, dialog } = useConfirm();
    const session = useQuery({ queryKey: ['platform', 'session'], queryFn: platformApi.session, staleTime: 60_000 });
    const [notice, setNotice] = useState<string | null>(null);
    const [link, setLink] = useState<string | null>(null);

    const refresh = (data: PlatformClient) => {
        queryClient.setQueryData(['platform', 'client', client.slug], { data });
        void queryClient.invalidateQueries({ queryKey: ['platform', 'clients'] });
        setLink(null);
    };
    const resend = useMutation({
        mutationFn: () => platformApi.resendInvitation(client.slug),
        onSuccess: ({ data }) => {
            refresh(data);
            setNotice(t('platform.resent'));
        },
    });
    const revoke = useMutation({
        mutationFn: () => platformApi.revokeInvitation(client.slug),
        onSuccess: ({ data }) => {
            refresh(data);
            setNotice(t('platform.revoked'));
        },
    });
    const showLink = useMutation({
        mutationFn: () => platformApi.invitationLink(client.slug),
        onSuccess: ({ url }) => setLink(url),
    });

    const status = client.owner.status;
    const invitable = status === 'INVITED' || status === 'INVITE_EXPIRED' || status === 'INVITE_REVOKED';

    return (
        <Section title={t('platform.invitation')}>
            <div className="space-y-4" data-testid="platform-invitation">
                <p>
                    <Badge tone={ownerTone(status)} testId="owner-status" wrap>
                        {t(`platform.ownerStatus.${status}`)}
                    </Badge>
                </p>
                {status === 'INVITED' && client.owner.invitation_expires_at !== null && (
                    <p className="text-sm text-ink">{t('platform.invitationExpires', { date: formatDateTime(client.owner.invitation_expires_at) })}</p>
                )}
                {invitable ? <p className="text-sm text-muted">{t('platform.invitationHelp')}</p> : <p className="text-sm text-muted">{t('platform.ownerActive')}</p>}
                {notice !== null && (
                    <Alert tone="success" testId="invitation-notice">
                        {notice}
                    </Alert>
                )}
                {invitable && (
                    <div className="flex flex-wrap gap-2">
                        <button
                            type="button"
                            className={secondaryButton}
                            disabled={resend.isPending}
                            onClick={() => {
                                setNotice(null);
                                resend.mutate();
                            }}
                            data-testid="invitation-resend"
                        >
                            {t('platform.resend')}
                        </button>
                        {status === 'INVITED' && (
                            <button
                                type="button"
                                className={dangerButton}
                                disabled={revoke.isPending}
                                onClick={() =>
                                    ask({
                                        title: t('platform.revokeConfirm'),
                                        confirmLabel: t('platform.revoke'),
                                        action: () => {
                                            setNotice(null);
                                            revoke.mutate();
                                        },
                                    })
                                }
                                data-testid="invitation-revoke"
                            >
                                {t('platform.revoke')}
                            </button>
                        )}
                        {status === 'INVITED' && session.data?.invitation_link_visible === true && link === null && (
                            <button type="button" className={secondaryButton} disabled={showLink.isPending} onClick={() => showLink.mutate()} data-testid="invitation-link">
                                {t('platform.copyLink')}
                            </button>
                        )}
                    </div>
                )}
                {link !== null && (
                    <div className="space-y-2">
                        <p className="text-sm text-muted">{t('platform.copyLinkHelp')}</p>
                        <CopyField label={t('platform.linkLabel')} value={link} testId="invitation-link-field" />
                    </div>
                )}
                <MutationError mutation={resend} errorMessage={errorMessage} />
                <MutationError mutation={revoke} errorMessage={errorMessage} />
                <MutationError mutation={showLink} errorMessage={errorMessage} />
                {dialog}
            </div>
        </Section>
    );
}

/** Data di oggi nel fuso del browser, AAAA-MM-GG. */
function todayIso(): string {
    const now = new Date();

    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

/** Registrazione del DPA (11.4, ADR-0023 punto 5): versione e data della firma, non nel futuro. */
function DpaSection({ client }: { client: PlatformClient }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const [version, setVersion] = useState('');
    const [signedAt, setSignedAt] = useState(todayIso);
    const [saved, setSaved] = useState(false);

    const record = useMutation({
        mutationFn: () => platformApi.recordDpa(client.slug, version.trim(), signedAt),
        onSuccess: ({ data }) => {
            queryClient.setQueryData(['platform', 'client', client.slug], { data });
            void queryClient.invalidateQueries({ queryKey: ['platform', 'clients'] });
            setVersion('');
            setSaved(true);
        },
    });
    const errors = fieldErrors(record.error);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setSaved(false);
        record.mutate();
    };

    return (
        <Section title={t('platform.dpaTitle')}>
            <div className="space-y-4" data-testid="platform-dpa">
                <p className="text-sm text-muted">{t('platform.dpaHelp')}</p>
                {client.dpa === null ? (
                    <p>
                        <Badge tone="warning">{t('platform.dpaMissing')}</Badge>
                    </p>
                ) : (
                    <p className="text-sm text-ink">{t('platform.dpaCurrent', { date: formatDate(client.dpa.signed_at), version: client.dpa.version })}</p>
                )}
                {saved && (
                    <Alert tone="success" testId="dpa-recorded">
                        {t('platform.dpaRecorded')}
                    </Alert>
                )}
                <form className="grid gap-4 sm:grid-cols-2" onSubmit={submit} noValidate>
                    <Field label={t('platform.dpaVersion')} errors={errors.version} hint={t('platform.dpaVersionHint')}>
                        <TextInput value={version} onChange={setVersion} required />
                    </Field>
                    <Field label={t('platform.dpaDate')} errors={errors.signed_at}>
                        <input
                            type="date"
                            className={inputClass}
                            value={signedAt}
                            max={todayIso()}
                            onChange={(e) => setSignedAt(e.target.value)}
                            required
                        />
                    </Field>
                    <div className="sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={record.isPending || version.trim() === '' || signedAt === ''}>
                            {record.isPending ? t('common.wait') : t('platform.dpaSubmit')}
                        </button>
                    </div>
                </form>
                {Object.keys(errors).length === 0 && <MutationError mutation={record} errorMessage={errorMessage} />}
            </div>
        </Section>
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

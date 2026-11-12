import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { fieldErrors } from '../../api/client';
import { type OwnerStatus, type PlatformClient, SLUG_PATTERN, platformApi } from '../../api/platform';
import { useErrorMessage } from '../../auth/session';
import { EmptyState, Field, FormError, Loading, primaryButton, Section, TextInput } from '../../components/Form';
import { PageHeader, pageClass } from '../../components/PageHeader';
import { ReauthPrompt, needsReauth } from '../../components/Reauth';
import { formatDate } from '../../dates';
import { Icon } from '../../components/icons';
import { Alert, Badge, ListCard, stretchedLinkClass } from '../../../shared/ui';

/**
 * Area della piattaforma, pagina "Clienti" (11.2, ADR-0023 punti 2 e 4): stato di ogni cliente (gestore,
 * Stripe, strutture pubblicate, accordo sui dati) e "Nuovo cliente" con controllo immediato dello slug.
 * Nessun dato degli ospiti.
 */
export function PlatformClientsPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const clients = useQuery({ queryKey: ['platform', 'clients'], queryFn: platformApi.clients });

    return (
        <main className={pageClass}>
            <PageHeader eyebrow={t('platform.area')} title={t('platform.clients')} description={t('platform.clientsIntro')} />

            <div>
                {clients.isPending && <Loading />}
                {clients.isError && <FormError message={errorMessage(clients.error)} />}
                {clients.data?.data.length === 0 && <EmptyState title={t('platform.empty')} testId="platform-clients-empty" />}
                {clients.data !== undefined && clients.data.data.length > 0 && <ClientsTable clients={clients.data.data} />}
            </div>

            <NewClientForm />
        </main>
    );
}

/** Clienti a card (12.10, ADR-0024): nome e indirizzo, gestore, Stripe, strutture pubblicate e accordo sui dati. */
function ClientsTable({ clients }: { clients: PlatformClient[] }) {
    const { t } = useTranslation();

    return (
        <ul className="grid grid-cols-[minmax(0,1fr)] gap-3 xl:grid-cols-2" aria-label={t('platform.clients')} data-testid="platform-clients">
            {clients.map((client) => (
                <li key={client.slug} className="min-w-0">
                    <ListCard
                        testId={`platform-client-${client.slug}`}
                        leading={
                            <span aria-hidden="true" className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-800">
                                <Icon name="building" size={22} />
                            </span>
                        }
                        title={
                            <Link to={`/piattaforma/clienti/${encodeURIComponent(client.slug)}`} className={`${stretchedLinkClass} block truncate`} aria-label={t('platform.open', { name: client.name })}>
                                {client.name}
                            </Link>
                        }
                        subtitle={
                            <>
                                <span className="block truncate font-mono text-xs">{client.slug}</span>
                                <span className="block break-all">{client.owner.email ?? '—'}</span>
                            </>
                        }
                        trailing={<Icon name="chevron" size={20} className="text-slate-400" />}
                    >
                        <dl className="flex flex-wrap gap-x-4 gap-y-2 text-xs">
                            {client.status !== 'ACTIVE' && (
                                <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                    <dt className="sr-only">{t('platform.colClient')}</dt>
                                    <dd>
                                        <Badge tone="warning">{t(`platform.clientStatus.${client.status}`, { defaultValue: client.status })}</Badge>
                                    </dd>
                                </div>
                            )}
                            <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                <dt className="text-muted">{t('platform.colOwner')}</dt>
                                <dd className="min-w-0">
                                    <Badge tone={ownerTone(client.owner.status)} testId="owner-status" wrap>
                                        {t(`platform.ownerStatus.${client.owner.status}`)}
                                    </Badge>
                                </dd>
                            </div>
                            <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                <dt className="text-muted">{t('platform.colStripe')}</dt>
                                <dd>
                                    <Badge tone={client.stripe_connected ? 'success' : 'neutral'}>{client.stripe_connected ? t('platform.stripeConnected') : t('platform.stripeMissing')}</Badge>
                                </dd>
                            </div>
                            <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                <dt className="text-muted">{t('platform.colPublished')}</dt>
                                <dd>
                                    <Badge tone={client.published_properties > 0 ? 'success' : 'neutral'}>
                                        {client.published_properties > 0 ? t('platform.published', { count: client.published_properties }) : t('platform.notPublished')}
                                    </Badge>
                                </dd>
                            </div>
                            <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                                <dt className="text-muted">{t('platform.colDpa')}</dt>
                                <dd>
                                    {client.dpa === null ? (
                                        <Badge tone="warning">{t('platform.dpaMissing')}</Badge>
                                    ) : (
                                        <span className="font-medium text-ink">{t('platform.dpaSigned', { date: formatDate(client.dpa.signed_at), version: client.dpa.version })}</span>
                                    )}
                                </dd>
                            </div>
                        </dl>
                    </ListCard>
                </li>
            ))}
        </ul>
    );
}

/** Colore dello stato del gestore: verde attivo, blu in corso, giallo da seguire. */
export function ownerTone(status: OwnerStatus): 'success' | 'info' | 'warning' {
    if (status === 'ACTIVE') {
        return 'success';
    }

    return status === 'INVITED' || status === 'PASSWORD_SET' ? 'info' : 'warning';
}

/** Slug dopo una breve pausa nella digitazione, per non interrogare il server a ogni tasto. */
function useDebounced(value: string, delay = 300): string {
    const [debounced, setDebounced] = useState(value);

    useEffect(() => {
        const timer = window.setTimeout(() => setDebounced(value), delay);

        return () => window.clearTimeout(timer);
    }, [value, delay]);

    return debounced;
}

function NewClientForm() {
    const { t } = useTranslation();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [slug, setSlug] = useState('');
    const [created, setCreated] = useState<string | null>(null);
    const debouncedSlug = useDebounced(slug);
    const formatOk = SLUG_PATTERN.test(debouncedSlug);
    const check = useQuery({
        queryKey: ['platform', 'slug', debouncedSlug],
        queryFn: () => platformApi.slugAvailability(debouncedSlug),
        enabled: formatOk,
    });

    const create = useMutation({
        mutationFn: () => platformApi.createClient({ name: name.trim(), owner_email: email.trim(), slug }),
        onSuccess: ({ data }) => {
            setCreated(data.name);
            setName('');
            setEmail('');
            setSlug('');
            void queryClient.invalidateQueries({ queryKey: ['platform', 'clients'] });
        },
    });
    const errors = fieldErrors(create.error);

    const slugMessage = (): { text: string; ok: boolean } | null => {
        if (debouncedSlug === '' || debouncedSlug !== slug) {
            return null;
        }

        if (!formatOk) {
            return { text: t('platform.slugInvalid'), ok: false };
        }

        if (check.data === undefined) {
            return null;
        }

        return check.data.available ? { text: t('platform.slugAvailable'), ok: true } : { text: t('platform.slugTaken'), ok: false };
    };
    const message = slugMessage();

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setCreated(null);
        create.mutate();
    };

    return (
        <Section title={t('platform.newClientTitle')}>
            <p className="mb-4 text-sm text-muted">{t('platform.newClientIntro')}</p>
            {created !== null && (
                <div className="mb-4">
                    <Alert tone="success" testId="platform-client-created">
                        {t('platform.created', { name: created })}
                    </Alert>
                </div>
            )}
            <form className="grid gap-4 md:grid-cols-3" onSubmit={submit} noValidate data-testid="platform-new-client">
                <Field label={t('platform.fieldName')} errors={errors.name}>
                    <TextInput value={name} onChange={setName} required />
                </Field>
                <Field label={t('platform.fieldEmail')} errors={errors.owner_email}>
                    <TextInput type="email" inputMode="email" value={email} onChange={setEmail} required />
                </Field>
                <Field label={t('platform.fieldSlug')} errors={errors.slug} hint={t('platform.fieldSlugHint')}>
                    <TextInput value={slug} onChange={(value) => setSlug(value.toLowerCase().trim())} required />
                </Field>
                <div className="md:col-span-3" aria-live="polite">
                    {message !== null && (
                        <p className={`text-sm ${message.ok ? 'text-success' : 'text-danger'}`} data-testid="slug-check">
                            {message.text}
                        </p>
                    )}
                    {slug !== '' && SLUG_PATTERN.test(slug) && (
                        <p className="text-xs text-muted">{t('platform.slugPreview', { url: `${window.location.origin}/p/${slug}` })}</p>
                    )}
                </div>
                <div className="md:col-span-3">
                    <button className={primaryButton} type="submit" disabled={create.isPending || name.trim() === '' || email.trim() === '' || !SLUG_PATTERN.test(slug)}>
                        {create.isPending ? t('common.wait') : t('platform.create')}
                    </button>
                </div>
            </form>
            {/* Fuori dal modulo: ReauthPrompt è un <form> e annidato riattiverebbe l'invio del modulo esterno. */}
            {create.isError && Object.keys(errors).length === 0 && (
                <div className="mt-4">
                    {needsReauth(create.error) ? (
                        <ReauthPrompt onConfirmed={() => create.mutate()} onCancel={() => create.reset()} />
                    ) : (
                        <FormError message={errorMessage(create.error)} />
                    )}
                </div>
            )}
        </Section>
    );
}

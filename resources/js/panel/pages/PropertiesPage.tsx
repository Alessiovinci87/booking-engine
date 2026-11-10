import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router';

import { adminApi, type Property } from '../api/admin';
import { fieldErrors } from '../api/client';
import { useErrorMessage } from '../auth/session';
import { EmptyState, Field, FormError, Loading, primaryButton, secondaryButton, Section, TextInput } from '../components/Form';
import { Icon } from '../components/icons';
import { PageHeader, pageClass } from '../components/PageHeader';
import { Badge, cardClass } from '../../shared/ui';

/** Strutture del tenant e creazione di una nuova struttura (01, AC1); da M9 su /strutture (ADR-0019). */
export function PropertiesPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const errorMessage = useErrorMessage();
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const [name, setName] = useState('');
    const [slug, setSlug] = useState('');

    const create = useMutation({
        mutationFn: () => adminApi.createProperty({ name, slug, translations: { it: { name, description: null, house_rules: null } } }),
        onSuccess: (property) => {
            void queryClient.invalidateQueries({ queryKey: ['properties'] });
            void navigate(`/strutture/${property.id}`);
        },
    });
    const errors = fieldErrors(create.error);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        create.mutate();
    };

    return (
        <main className={pageClass}>
            <PageHeader title={t('properties.title')} />

            <section aria-labelledby="properties-list" className="space-y-3">
                <h2 id="properties-list" className="text-[1.0625rem] font-semibold text-ink">
                    {t('properties.list')}
                </h2>
                {properties.isPending && <Loading />}
                {properties.isError && <FormError message={errorMessage(properties.error)} />}
                {properties.data?.data.length === 0 && <EmptyState title={t('properties.empty')} />}
                <ul className="grid grid-cols-[minmax(0,1fr)] gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {properties.data?.data.map((property) => (
                        <PropertyCard key={property.id} property={property} />
                    ))}
                </ul>
            </section>

            <Section title={t('properties.create')}>
                <form className="grid gap-4 md:grid-cols-3 md:items-end" onSubmit={submit} noValidate>
                    <Field label={t('property.name')} errors={errors.name}>
                        <TextInput value={name} onChange={setName} required />
                    </Field>
                    <Field label={t('property.slug')} errors={errors.slug} hint={t('property.slugHint')}>
                        <TextInput value={slug} onChange={(value) => setSlug(value.toLowerCase())} required />
                    </Field>
                    <div>
                        <button className={primaryButton} type="submit" disabled={create.isPending}>
                            {create.isPending ? t('common.wait') : t('properties.createSubmit')}
                        </button>
                    </div>
                    <div className="md:col-span-3">
                        <FormError message={create.isError && Object.keys(errors).length === 0 ? errorMessage(create.error) : null} />
                    </div>
                </form>
            </Section>
        </main>
    );
}

/**
 * Card di una struttura (12.6): foto di copertina della prima unità, stato, numero di unità e azioni.
 * Unità e foto arrivano dagli endpoint già usati dalla pagina della struttura: nessun campo nuovo nelle API.
 */
function PropertyCard({ property }: { property: Property }) {
    const { t } = useTranslation();
    const units = useQuery({ queryKey: ['units', property.id], queryFn: () => adminApi.units(property.id) });
    const firstUnit = units.data?.data[0]?.id;
    const photos = useQuery({ queryKey: ['photos', firstUnit], queryFn: () => adminApi.photos(firstUnit ?? ''), enabled: firstUnit !== undefined });
    const cover = photos.data?.data.find((photo) => photo.is_cover) ?? photos.data?.data[0];
    const published = property.status === 'PUBLISHED';
    const place = [property.city, property.province].filter((part) => part !== null && part !== '').join(' · ');

    return (
        <li className={`${cardClass} flex flex-col overflow-hidden`} data-testid="property-card">
            <div className="aspect-[16/9] bg-surface-muted">
                {cover !== undefined ? (
                    <img src={cover.urls.large} alt="" className="h-full w-full object-cover" loading="lazy" />
                ) : (
                    <div className="flex h-full items-center justify-center text-slate-400">
                        <Icon name="building" size={40} />
                    </div>
                )}
            </div>
            <div className="flex flex-1 flex-col gap-3 p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h3 className="truncate text-[1.0625rem] font-semibold text-ink">{property.name}</h3>
                        {place !== '' && <p className="truncate text-sm text-muted">{place}</p>}
                    </div>
                    <Badge tone={published ? 'success' : property.status === 'DRAFT' ? 'warning' : 'neutral'} testId="property-card-status">
                        {t(`properties.status.${property.status}`)}
                    </Badge>
                </div>
                <p className="text-sm text-muted">{units.data === undefined ? '…' : t('properties.units', { count: units.data.data.length })}</p>
                {property.status === 'DRAFT' && <p className="text-sm text-muted">{t('properties.draftHint')}</p>}
                <div className="mt-auto flex flex-wrap gap-2">
                    <Link to={`/strutture/${property.id}`} className={primaryButton} aria-label={t('properties.manageLabel', { name: property.name })}>
                        {t('properties.manage')}
                    </Link>
                    <Link to={`/prenotazioni-dirette/${property.id}`} className={secondaryButton} aria-label={t('properties.linksLabel', { name: property.name })}>
                        <Icon name="link" size={16} />
                        {t('properties.links')}
                    </Link>
                </div>
            </div>
        </li>
    );
}

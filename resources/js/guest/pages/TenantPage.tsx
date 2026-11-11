import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { ApiError, type PublicTenant, publicApi, tenantLocation } from '../api';
import { arrivalSource } from '../arrival';
import { Notice, Shell, Spinner } from '../components';
import { formatMoney } from '../format';

/**
 * Pagina del gestore (11.5, ADR-0023 punto 6): tutte le strutture pubblicate, con foto, località e
 * "prezzo da". I link portano alla pagina della struttura (o alla sua vista incorporata, da /e/) con
 * la lingua in uso e la provenienza d'arrivo (`da`), che si salva solo sulla prenotazione (ADR-0022).
 */
export function TenantPage() {
    const { t, i18n } = useTranslation();
    const location = tenantLocation();
    const tenant = useQuery({
        queryKey: ['tenant', location?.tenantSlug, i18n.language],
        queryFn: () => publicApi.tenant(location?.tenantSlug ?? ''),
        enabled: location !== null,
    });

    if (tenant.isPending) {
        return (
            <Shell>
                <Spinner />
            </Shell>
        );
    }

    if (tenant.isError || location === null) {
        const notFound = tenant.error instanceof ApiError && tenant.error.status === 404;

        return (
            <Shell>
                <Notice tone="error">{notFound ? t('tenant.notFound') : t('common.loadError')}</Notice>
            </Shell>
        );
    }

    const data = tenant.data;
    const href = (slug: string): string => {
        const query = new URLSearchParams({ lang: i18n.language });

        if (arrivalSource !== null) {
            query.set('da', arrivalSource);
        }

        return `/${location.prefix}/${location.tenantSlug}/${slug}?${query.toString()}`;
    };

    return (
        <Shell title={data.name}>
            <div className="space-y-6">
                <section>
                    <h1 className="text-2xl font-semibold text-ink">{data.name}</h1>
                    <p className="mt-1 text-muted">{t('tenant.intro', { count: data.properties.length })}</p>
                </section>
                <ul className="grid gap-4 sm:grid-cols-2" aria-label={t('tenant.listLabel')}>
                    {data.properties.map((property) => (
                        <PropertyCard key={property.slug} property={property} href={href(property.slug)} />
                    ))}
                </ul>
            </div>
        </Shell>
    );
}

function PropertyCard({ property, href }: { property: PublicTenant['properties'][number]; href: string }) {
    const { t, i18n } = useTranslation();
    const locality = [property.locality.city, property.locality.province].filter((part) => part !== null && part !== '').join(' · ');

    return (
        <li className="overflow-hidden rounded-card border border-line-soft bg-surface shadow-card" data-testid="tenant-property">
            {property.photo !== null ? (
                <img
                    src={property.photo.urls.thumbnail}
                    alt={t('property.photoAlt', { name: property.name })}
                    className="aspect-[4/3] w-full object-cover"
                    width={property.photo.width ?? 640}
                    height={property.photo.height ?? 480}
                    loading="lazy"
                    decoding="async"
                />
            ) : (
                <div className="flex aspect-[4/3] items-center justify-center bg-surface-muted text-sm text-muted">{t('unit.noPhoto')}</div>
            )}
            <div className="space-y-2 p-4">
                <h2 className="font-semibold text-ink">{property.name}</h2>
                {locality !== '' && <p className="text-sm text-muted">{locality}</p>}
                {property.price_from !== null && (
                    <p className="text-sm text-ink" data-testid="price-from">
                        {t('tenant.priceFrom', { price: formatMoney(property.price_from, i18n.language) })}
                    </p>
                )}
                <a href={href} className="mt-2 block rounded-card bg-slate-900 px-4 py-3 text-center text-sm font-medium text-white hover:bg-slate-800">
                    {t('tenant.open', { name: property.name })}
                </a>
            </div>
        </li>
    );
}

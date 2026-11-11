import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { Badge, IconTile, type IconTileTone, stretchedLinkClass, type Tone } from '../../shared/ui';
import { adminApi } from '../api/admin';
import { api } from '../api/client';
import { paymentsApi } from '../api/payments';
import { quotesApi } from '../api/quotes';
import { supportApi } from '../api/support';
import { useSessionQuery } from '../auth/session';
import { Icon, type IconName } from '../components/icons';
import { LogoutButton } from '../components/LogoutButton';
import { PageHeader, pageClass } from '../components/PageHeader';
import { usePanelAlerts } from '../components/panelAlerts';

interface Tile {
    key: string;
    to: string;
    icon: IconName;
    tone: IconTileTone;
    status?: { label: string; tone: Tone } | null;
    /** Solo sotto i 1024 px, dove Strutture non è nella barra (12.2). */
    phoneOnly?: boolean;
}

function TileCard({ tile, title, description }: { tile: Tile; title: string; description: string }) {
    return (
        <li
            className={`relative flex items-center gap-3 px-4 py-3 sm:flex-col sm:items-stretch sm:gap-3 sm:rounded-tile sm:bg-surface sm:p-[1.125rem] sm:shadow-tile ${tile.phoneOnly ? 'lg:hidden' : ''}`}
            data-testid={`more-${tile.key}`}
        >
            <div className="flex shrink-0 items-center justify-between sm:w-full">
                <IconTile tone={tile.tone}>
                    <Icon name={tile.icon} size={20} />
                </IconTile>
                {tile.status && (
                    <span className="hidden sm:inline-flex">
                        <Badge tone={tile.status.tone}>{tile.status.label}</Badge>
                    </span>
                )}
            </div>
            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                <Link to={tile.to} className={`${stretchedLinkClass} sm:text-base`}>
                    {title}
                </Link>
                <span className="text-sm text-muted">{description}</span>
            </div>
            {tile.status ? (
                <span className="sm:hidden">
                    <Badge tone={tile.status.tone}>{tile.status.label}</Badge>
                </span>
            ) : (
                <Icon name="chevron" size={20} className="shrink-0 text-slate-400 sm:hidden" />
            )}
        </li>
    );
}

/**
 * "Altro" (12.2, ADR-0024): un riquadro per ogni sezione secondaria, con lo stato ricavato solo dalle API
 * esistenti. Sul telefono anche Strutture, l'area della piattaforma per chi ne ha il permesso, l'account e
 * l'uscita (il menu laterale non c'è).
 */
export function MorePage() {
    const { t } = useTranslation();
    const alerts = usePanelAlerts();
    const session = useSessionQuery();
    const me = useQuery({ queryKey: ['me'], queryFn: api.me, staleTime: 60_000 });
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const stripe = useQuery({ queryKey: ['stripe-account', false], queryFn: () => paymentsApi.stripeAccount(), staleTime: 60_000 });
    const quotes = useQuery({ queryKey: ['quotes', ['SENT', 'IN_CHECKOUT']], queryFn: () => quotesApi.list(['SENT', 'IN_CHECKOUT']), staleTime: 60_000 });
    const support = useQuery({ queryKey: ['support-access'], queryFn: supportApi.list, staleTime: 60_000 });

    const list = properties.data?.data ?? [];
    const published = list.filter((property) => property.status === 'PUBLISHED').length;
    const drafts = list.filter((property) => property.status === 'DRAFT').length;
    const openQuotes = quotes.data?.length ?? 0;
    const supportActive = (support.data?.data ?? []).some((grant) => grant.active);
    const stripeReady = stripe.data?.data.charges_enabled === true;

    const tiles: Tile[] = [
        {
            key: 'properties',
            to: '/strutture',
            icon: 'home',
            tone: 'brand',
            phoneOnly: true,
            status: properties.data ? { label: t('more.status.properties', { published, drafts }), tone: 'neutral' } : null,
        },
        {
            key: 'payments',
            to: '/pagamenti',
            icon: 'card',
            tone: 'brand',
            status: stripe.data ? { label: t(stripeReady ? 'more.status.stripeConnected' : 'more.status.stripeMissing'), tone: stripeReady ? 'success' : 'warning' } : null,
        },
        {
            key: 'quotes',
            to: '/preventivi',
            icon: 'quote',
            tone: 'warning',
            status: quotes.data ? { label: openQuotes > 0 ? t('more.status.quotesOpen', { count: openQuotes }) : t('more.status.quotesNone'), tone: openQuotes > 0 ? 'warning' : 'neutral' } : null,
        },
        {
            key: 'calendars',
            to: '/calendari',
            icon: 'sync',
            tone: 'portal',
            status:
                alerts.unhealthyCalendars.length > 0
                    ? { label: t('more.status.calendarsUnhealthy', { count: alerts.unhealthyCalendars.length }), tone: 'warning' }
                    : alerts.calendarsTotal > 0
                      ? { label: t('more.status.calendarsSynced', { count: alerts.calendarsTotal }), tone: 'success' }
                      : { label: t('more.status.calendarsNone'), tone: 'neutral' },
        },
        {
            key: 'direct',
            to: '/prenotazioni-dirette',
            icon: 'link',
            tone: 'brand',
            status: properties.data ? { label: t('more.status.directProperties', { count: published }), tone: 'neutral' } : null,
        },
        {
            key: 'metrics',
            to: '/metriche',
            icon: 'chart',
            tone: 'neutral',
            status: { label: new Intl.DateTimeFormat('it-IT', { month: 'long' }).format(new Date()).replace(/^./, (c) => c.toUpperCase()), tone: 'neutral' },
        },
        {
            key: 'conflicts',
            to: '/conflitti',
            icon: 'alert',
            tone: 'neutral',
            status: alerts.conflicts > 0 ? { label: t('more.status.conflictsOpen', { count: alerts.conflicts }), tone: 'danger' } : { label: t('more.status.conflictsNone'), tone: 'success' },
        },
        { key: 'guests', to: '/prenotazioni', icon: 'users', tone: 'neutral' },
        {
            key: 'support',
            to: '/accessi-supporto',
            icon: 'lifebuoy',
            tone: 'neutral',
            status: support.data ? { label: t(supportActive ? 'more.status.supportActive' : 'more.status.supportOff'), tone: supportActive ? 'warning' : 'neutral' } : null,
        },
        { key: 'account', to: '/account', icon: 'lock', tone: 'neutral', status: { label: t('more.status.accountProtected'), tone: 'success' } },
    ];

    if (session.data?.platform_admin) {
        // Colore dell'area di destinazione (blu): si capisce che si cambia area.
        tiles.push({ key: 'platform', to: '/piattaforma', icon: 'shield', tone: 'platform' });
    }

    const email = me.data?.user.email ?? '';
    const body: ReactNode = (
        <ul className="divide-y divide-surface-muted rounded-tile bg-surface shadow-tile sm:grid sm:grid-cols-2 sm:gap-4 sm:divide-y-0 sm:bg-transparent sm:shadow-none xl:grid-cols-3" data-testid="more-tiles">
            {tiles.map((tile) => (
                <TileCard key={tile.key} tile={tile} title={t(`more.tiles.${tile.key}.title`)} description={t(`more.tiles.${tile.key}.description`)} />
            ))}
        </ul>
    );

    return (
        <main className={pageClass}>
            <PageHeader title={t('more.title')} description={t('more.description')} />
            {body}
            <div className="flex items-center gap-3 rounded-tile bg-surface px-4 py-3 shadow-tile lg:hidden" data-testid="more-session">
                <span aria-hidden="true" className="flex size-10 shrink-0 items-center justify-center rounded-full bg-line-soft text-xs font-semibold text-slate-700 uppercase">
                    {email.slice(0, 2)}
                </span>
                <div className="min-w-0 flex-1">
                    <p className="font-semibold text-ink">{me.data?.tenant.name ?? '…'}</p>
                    <p className="truncate text-sm text-muted">{email}</p>
                </div>
                <LogoutButton className="inline-flex min-h-tap items-center gap-2 rounded-button border border-line bg-surface px-4 text-sm font-medium text-ink hover:bg-surface-muted" />
            </div>
        </main>
    );
}

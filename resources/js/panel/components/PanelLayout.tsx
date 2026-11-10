import { useQuery } from '@tanstack/react-query';
import { type ReactNode, useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, NavLink, Outlet, useLocation } from 'react-router';

import { SkipLink } from '../../shared/ui';
import { adminApi } from '../api/admin';
import { api } from '../api/client';
import { useSessionQuery } from '../auth/session';
import { Icon, type IconName } from './icons';
import { LogoutButton } from './LogoutButton';
import { usePanelAlerts } from './panelAlerts';

type Tone = 'warning' | 'danger';

interface NavItem {
    to: string;
    end: boolean;
    icon: IconName;
    label: string;
    /** Contatore accanto alla voce; la descrizione arriva agli screen reader con aria-describedby. */
    count?: { value: string; tone: Tone; description: string } | null;
    /** Pallino di attenzione senza numero (calendari non sincronizzati). */
    dot?: string | null;
}

const badgeTones: Record<Tone, string> = {
    warning: 'bg-warning-soft text-warning ring-1 ring-amber-200',
    danger: 'bg-danger-soft text-danger ring-1 ring-red-200',
};

function NavEntry({ item }: { item: NavItem }) {
    const describedBy = item.count || item.dot ? `nav-note-${item.to.replace(/\W/g, '') || 'home'}` : undefined;

    return (
        <li>
            <NavLink
                to={item.to}
                end={item.end}
                aria-describedby={describedBy}
                className={({ isActive }) =>
                    `flex min-h-10 items-center gap-3 rounded-control px-3 text-sm ${
                        isActive ? 'bg-brand-50 font-semibold text-brand-800' : 'text-ink hover:bg-surface-muted'
                    }`
                }
            >
                <Icon name={item.icon} />
                <span className="flex-1">{item.label}</span>
                {item.count && (
                    <span aria-hidden="true" className={`min-w-6 rounded-full px-2 py-0.5 text-center text-xs font-bold ${badgeTones[item.count.tone]}`}>
                        {item.count.value}
                    </span>
                )}
                {item.dot && <span aria-hidden="true" className="size-2 rounded-full bg-orange-700" />}
            </NavLink>
            {describedBy && (
                <span id={describedBy} className="sr-only">
                    {item.count?.description ?? item.dot}
                </span>
            )}
        </li>
    );
}

function NavGroup({ title, items }: { title: string; items: NavItem[] }) {
    return (
        <div>
            <p className="px-3 pb-1.5 text-xs font-semibold tracking-wider text-muted uppercase">{title}</p>
            <ul className="space-y-0.5">
                {items.map((item) => (
                    <NavEntry key={item.to} item={item} />
                ))}
            </ul>
        </div>
    );
}

/**
 * Layout del pannello (9.1, ADR-0019): menu laterale con voci raggruppate, contatori di ciò che aspetta
 * il gestore, struttura corrente e account in fondo. Sotto i 1024 px il menu si apre con un pulsante.
 */
export function PanelLayout() {
    const { t } = useTranslation();
    const location = useLocation();
    const [open, setOpen] = useState(false);
    const me = useQuery({ queryKey: ['me'], queryFn: api.me, staleTime: 60_000 });
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const alerts = usePanelAlerts();
    const session = useSessionQuery();

    // Il menu da telefono si chiude a ogni cambio di pagina e con Esc.
    useEffect(() => setOpen(false), [location.pathname]);
    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKey = (event: KeyboardEvent) => event.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [open]);

    const actionCount = alerts.actions.count + (alerts.actions.more ? '+' : '');
    const operations: NavItem[] = [
        { to: '/', end: true, icon: 'today', label: t('layout.today') },
        { to: '/calendario', end: false, icon: 'calendar', label: t('layout.calendar') },
        {
            to: '/prenotazioni',
            end: false,
            icon: 'list',
            label: t('layout.reservations'),
            count: alerts.actions.count > 0 ? { value: actionCount, tone: 'warning', description: t('layout.actionsNote', { count: alerts.actions.count }) } : null,
        },
        { to: '/preventivi', end: false, icon: 'quote', label: t('layout.quotes') },
        { to: '/pagamenti', end: false, icon: 'card', label: t('layout.payments') },
        {
            to: '/conflitti',
            end: false,
            icon: 'alert',
            label: t('layout.conflicts'),
            count: alerts.conflicts > 0 ? { value: String(alerts.conflicts), tone: 'danger', description: t('layout.conflictsNote', { count: alerts.conflicts }) } : null,
        },
    ];
    const settings: NavItem[] = [
        { to: '/strutture', end: false, icon: 'building', label: t('layout.properties') },
        { to: '/prenotazioni-dirette', end: false, icon: 'link', label: t('layout.directBooking') },
        {
            to: '/calendari',
            end: false,
            icon: 'sync',
            label: t('layout.calendars'),
            dot: alerts.unhealthyCalendars.length > 0 ? t('layout.calendarsNote', { count: alerts.unhealthyCalendars.length }) : null,
        },
    ];
    const reports: NavItem[] = [{ to: '/metriche', end: false, icon: 'chart', label: t('layout.metrics') }];
    // Solo per gli amministratori della piattaforma (11.1, ADR-0023).
    const platform: NavItem[] = session.data?.platform_admin ? [{ to: '/piattaforma', end: false, icon: 'shield', label: t('layout.platform') }] : [];

    const propertyList = properties.data?.data ?? [];
    const singleProperty = propertyList.length === 1 ? propertyList[0] : undefined;
    const email = me.data?.user.email ?? '';
    // Sigla del marchio dalle iniziali del nome dell'app ("Booking Engine" → "BE").
    const logo = t('app.name')
        .split(/\s+/)
        .map((word) => word.charAt(0))
        .join('')
        .slice(0, 2)
        .toUpperCase();

    const sidebar: ReactNode = (
        <div className="flex h-full flex-col gap-5 overflow-y-auto px-3.5 py-5 lg:sticky lg:top-0 lg:h-screen">
            <div className="flex items-center gap-2.5 px-2">
                <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-card bg-brand-700 text-sm font-bold text-white">
                    {logo}
                </span>
                <div className="min-w-0">
                    <p className="text-sm font-bold text-ink">{t('app.name')}</p>
                    <p className="truncate text-xs text-muted" data-testid="tenant-name">
                        {me.data?.tenant.name ?? '…'}
                    </p>
                </div>
            </div>

            {propertyList.length > 0 && (
                <Link
                    to={singleProperty ? `/strutture/${singleProperty.id}` : '/strutture'}
                    className="block rounded-card border border-line-soft bg-canvas px-3 py-2 hover:bg-surface-muted"
                    data-testid="sidebar-property"
                >
                    <span className="block text-xs tracking-wide text-muted uppercase">{singleProperty ? t('layout.property') : t('layout.properties')}</span>
                    <span className="block truncate text-sm font-semibold text-ink">
                        {singleProperty ? singleProperty.name : t('layout.propertyCount', { count: propertyList.length })}
                    </span>
                </Link>
            )}

            <nav aria-label={t('layout.mainNav')} className="space-y-5">
                <NavGroup title={t('layout.groupOperations')} items={operations} />
                <NavGroup title={t('layout.groupSettings')} items={settings} />
                <NavGroup title={t('layout.groupReports')} items={reports} />
                {platform.length > 0 && <NavGroup title={t('layout.groupPlatform')} items={platform} />}
            </nav>

            <div className="mt-auto flex items-center gap-2.5 border-t border-line-soft px-2 pt-3">
                <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-800 uppercase">
                    {email.slice(0, 2)}
                </span>
                <Link to="/account" className="min-w-0 flex-1 rounded-control hover:underline" title={email}>
                    <span className="block text-sm font-semibold text-ink">{t('layout.account')}</span>
                    <span className="block truncate text-xs text-muted">{email}</span>
                </Link>
                <LogoutButton
                    iconOnly={true}
                    className="flex size-tap shrink-0 items-center justify-center rounded-control border border-line-soft bg-surface text-muted hover:bg-surface-muted hover:text-ink"
                />
            </div>
        </div>
    );

    return (
        <div className="min-h-screen bg-canvas lg:flex">
            <SkipLink label={t('common.skipToContent')} />

            {/* Barra superiore da telefono e tablet */}
            <div className="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-line-soft bg-surface px-4 py-2 lg:hidden">
                <span className="flex items-center gap-2 text-sm font-bold text-ink">
                    <span aria-hidden="true" className="flex size-8 items-center justify-center rounded-control bg-brand-700 text-xs text-white">
                        {logo}
                    </span>
                    {t('app.name')}
                </span>
                <button
                    type="button"
                    className="flex min-h-tap items-center gap-2 rounded-control border border-line px-3 text-sm font-medium text-ink"
                    aria-expanded={open}
                    aria-controls="panel-sidebar"
                    onClick={() => setOpen(!open)}
                >
                    <Icon name={open ? 'close' : 'menu'} />
                    {open ? t('layout.closeMenu') : t('layout.openMenu')}
                </button>
            </div>

            {open && <div aria-hidden="true" className="fixed inset-0 z-30 bg-ink/40 lg:hidden" onClick={() => setOpen(false)} />}

            <aside
                id="panel-sidebar"
                className={`${open ? 'fixed inset-y-0 left-0 z-40 flex shadow-overlay' : 'hidden'} w-72 max-w-[85vw] shrink-0 flex-col border-r border-line-soft bg-surface lg:flex lg:w-64 lg:shadow-none`}
            >
                {sidebar}
            </aside>

            <div className="min-w-0 flex-1">
                {me.data?.support && (
                    <p className="border-b border-violet-300 bg-violet-50 px-4 py-2 text-center text-sm font-medium text-violet-900" role="status" data-testid="support-banner">
                        {t('support.banner', {
                            time: new Date(me.data.support.expires_at).toLocaleTimeString('it-IT', { hour: '2-digit', minute: '2-digit' }),
                            reason: me.data.support.reason,
                        })}
                    </p>
                )}
                {me.data !== undefined && me.data.tenant.dpa_signed_at === null && (
                    <p className="border-b border-amber-200 bg-warning-soft px-4 py-2 text-center text-sm text-warning" data-testid="dpa-missing">
                        {t('privacy.dpaMissing')}
                    </p>
                )}
                {me.data !== undefined && (me.data.tenant.status === 'OFFBOARDING' || me.data.tenant.status === 'CLOSED') && (
                    <p className="border-b border-red-200 bg-danger-soft px-4 py-2 text-center text-sm text-danger" data-testid="offboarding-banner">
                        {t(me.data.tenant.status === 'CLOSED' ? 'offboarding.bannerClosed' : 'offboarding.banner')}{' '}
                        <Link to="/uscita" className="font-medium underline">
                            {t('offboarding.bannerLink')}
                        </Link>
                    </p>
                )}
                <Outlet />
            </div>
        </div>
    );
}

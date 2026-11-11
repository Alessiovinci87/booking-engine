import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, Outlet, useLocation } from 'react-router';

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
    /** Percorsi che accendono la voce oltre al suo (Strutture e sezioni secondarie sotto "Altro" sul telefono). */
    also?: string[];
}

const countTones: Record<Tone, string> = {
    warning: 'bg-amber-100 text-warning',
    danger: 'bg-red-100 text-red-800',
};

/** Percorsi delle sezioni raccolte in "Altro" (12.2): accendono la voce "Altro". */
export const MORE_SECTIONS = ['/altro', '/pagamenti', '/preventivi', '/conflitti', '/calendari', '/metriche', '/prenotazioni-dirette', '/ospiti', '/accessi-supporto', '/account', '/uscita'];

function matches(pathname: string, item: NavItem): boolean {
    const own = item.end ? pathname === item.to : pathname === item.to || pathname.startsWith(`${item.to}/`);

    return own || (item.also ?? []).some((path) => pathname === path || pathname.startsWith(`${path}/`));
}

function noteId(item: NavItem, place: string): string | undefined {
    return item.count || item.dot ? `nav-note-${place}-${item.to.replace(/\W/g, '') || 'home'}` : undefined;
}

function Note({ id, item }: { id: string | undefined; item: NavItem }) {
    return id ? (
        <span id={id} className="sr-only">
            {[item.count?.description, item.dot].filter(Boolean).join('. ')}
        </span>
    ) : null;
}

function SideEntry({ item, pathname }: { item: NavItem; pathname: string }) {
    const describedBy = noteId(item, 'side');
    const active = matches(pathname, item);

    return (
        <li>
            <Link
                to={item.to}
                aria-current={active ? 'page' : undefined}
                aria-describedby={describedBy}
                className={`flex min-h-tap items-center gap-3 rounded-xl px-3 text-[0.9375rem] ${active ? 'bg-brand-50 font-semibold text-brand-800' : 'text-slate-700 hover:bg-surface-muted'}`}
            >
                <Icon name={item.icon} size={20} />
                <span className="flex-1">{item.label}</span>
                {item.count && (
                    <span aria-hidden="true" className={`flex h-[1.375rem] min-w-[1.375rem] items-center justify-center rounded-full px-1.5 text-xs font-semibold ${countTones[item.count.tone]}`}>
                        {item.count.value}
                    </span>
                )}
                {item.dot && <span aria-hidden="true" className="size-2 rounded-full bg-orange-700" />}
            </Link>
            <Note id={describedBy} item={item} />
        </li>
    );
}

function TabEntry({ item, pathname }: { item: NavItem; pathname: string }) {
    const describedBy = noteId(item, 'tab');
    const active = matches(pathname, item);

    return (
        <li className="min-w-0">
            <Link
                to={item.to}
                aria-current={active ? 'page' : undefined}
                aria-describedby={describedBy}
                className={`relative flex h-[3.25rem] flex-col items-center justify-center gap-1 rounded-xl text-[0.75rem] ${active ? 'font-semibold text-brand-800' : 'text-muted'}`}
            >
                <span className="relative">
                    <Icon name={item.icon} size={22} />
                    {item.count && (
                        <span aria-hidden="true" className={`absolute -top-1.5 left-3.5 flex h-[1.125rem] min-w-[1.125rem] items-center justify-center rounded-full px-1 text-[0.6875rem] font-bold ${countTones[item.count.tone]}`}>
                            {item.count.value}
                        </span>
                    )}
                    {!item.count && item.dot && <span aria-hidden="true" className="absolute -top-0.5 left-4 size-2 rounded-full bg-orange-700" />}
                </span>
                <span className="max-w-full truncate">{item.label}</span>
            </Link>
            <Note id={describedBy} item={item} />
        </li>
    );
}

/**
 * Layout del pannello (12.2, ADR-0024; sostituisce il menu raggruppato di 9.1):
 * - da 1024 px menu laterale con cinque voci (Oggi, Calendario, Prenotazioni, Strutture, Altro), i
 *   contatori di ciò che aspetta il gestore, il nome dell'attività con le strutture e l'account in fondo;
 * - sotto i 1024 px barra in basso con quattro voci (Oggi, Calendario, Prenotazioni, Altro): Strutture e le
 *   sezioni secondarie si aprono da "Altro". Le pagine lasciano spazio alla barra (pb-24).
 * I contatori sono quelli di 9.1: richieste da gestire su Prenotazioni; conflitti aperti e calendari non
 * sincronizzati su "Altro", dove stanno le loro pagine.
 */
export function PanelLayout() {
    const { t } = useTranslation();
    const { pathname: fullPath } = useLocation();
    // Il router ha basename /app: i percorsi delle voci sono relativi.
    const pathname = fullPath === '' ? '/' : fullPath;
    const me = useQuery({ queryKey: ['me'], queryFn: api.me, staleTime: 60_000 });
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const alerts = usePanelAlerts();
    // Area della piattaforma: il richiamo compare solo a chi ne ha il permesso (11.1, ADR-0023).
    const platformAdmin = useSessionQuery().data?.platform_admin === true;

    const actionCount = alerts.actions.count + (alerts.actions.more ? '+' : '');
    const today: NavItem = { to: '/', end: true, icon: 'sun', label: t('layout.today') };
    const calendar: NavItem = { to: '/calendario', end: false, icon: 'calendar', label: t('layout.calendar') };
    const reservations: NavItem = {
        to: '/prenotazioni',
        end: false,
        icon: 'lines',
        label: t('layout.reservations'),
        count: alerts.actions.count > 0 ? { value: actionCount, tone: 'warning', description: t('layout.actionsNote', { count: alerts.actions.count }) } : null,
        also: ['/ospiti'],
    };
    const propertiesItem: NavItem = { to: '/strutture', end: false, icon: 'home', label: t('layout.properties'), also: ['/unita'] };
    const more = (withProperties: boolean): NavItem => ({
        to: '/altro',
        end: false,
        icon: 'more',
        label: t('layout.more'),
        count: alerts.conflicts > 0 ? { value: String(alerts.conflicts), tone: 'danger', description: t('layout.conflictsNote', { count: alerts.conflicts }) } : null,
        dot: alerts.unhealthyCalendars.length > 0 ? t('layout.calendarsNote', { count: alerts.unhealthyCalendars.length }) : null,
        also: [...MORE_SECTIONS.filter((path) => path !== '/altro' && path !== '/ospiti'), ...(withProperties ? ['/strutture', '/unita'] : [])],
    });
    const sideItems = [today, calendar, reservations, propertiesItem, more(false)];
    const tabItems = [today, calendar, reservations, more(true)];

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

    return (
        <div className="min-h-screen bg-app lg:flex">
            <SkipLink label={t('common.skipToContent')} />

            {/* Menu laterale da 1024 px */}
            <aside className="hidden w-56 shrink-0 border-r border-line-soft bg-surface lg:block">
                <div className="sticky top-0 flex h-screen flex-col gap-1 overflow-y-auto px-3.5 py-5">
                    <div className="flex items-center gap-2.5 px-2 pb-5">
                        <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-brand-700 text-sm font-bold text-white">
                            {logo}
                        </span>
                        <div className="min-w-0">
                            <p className="mb-1">
                                <span className="inline-flex rounded-full bg-host-700 px-2 py-0.5 text-[0.6875rem] font-semibold text-white" data-testid="area-label">
                                    {t('layout.hostBadge')}
                                </span>
                            </p>
                            <p className="truncate text-sm font-semibold text-ink" data-testid="tenant-name">
                                {me.data?.tenant.name ?? '…'}
                            </p>
                            {propertyList.length > 0 && (
                                <Link to={singleProperty ? `/strutture/${singleProperty.id}` : '/strutture'} className="block truncate text-xs text-muted hover:underline" data-testid="sidebar-property">
                                    {singleProperty ? singleProperty.name : t('layout.propertyCount', { count: propertyList.length })}
                                </Link>
                            )}
                        </div>
                    </div>

                    <nav aria-label={t('layout.mainNav')}>
                        <ul className="space-y-1">
                            {sideItems.map((item) => (
                                <SideEntry key={item.to} item={item} pathname={pathname} />
                            ))}
                        </ul>
                    </nav>

                    {platformAdmin && (
                        <div className="mt-3 border-t border-line-soft pt-3">
                            {/* Colore dell'area di destinazione (blu): si capisce che si cambia area. */}
                            <Link
                                to="/piattaforma"
                                className="flex min-h-tap items-center gap-3 rounded-xl border border-platform-200 bg-platform-50 px-3 text-[0.9375rem] font-medium text-platform-800 hover:bg-platform-100"
                                data-testid="sidebar-platform"
                            >
                                <Icon name="shield" size={20} />
                                <span className="flex-1">{t('platform.area')}</span>
                            </Link>
                        </div>
                    )}

                    <div className="mt-auto flex items-center gap-2.5 border-t border-line-soft px-1 pt-3">
                        <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded-full bg-line-soft text-xs font-semibold text-slate-700 uppercase">
                            {email.slice(0, 2)}
                        </span>
                        <Link to="/account" className="min-w-0 flex-1 rounded-control hover:underline" title={email}>
                            <span className="block text-sm font-semibold text-ink">{t('layout.account')}</span>
                            <span className="block truncate text-xs text-muted">{email}</span>
                        </Link>
                        <LogoutButton
                            iconOnly={true}
                            className="flex size-tap shrink-0 items-center justify-center rounded-xl border border-line-soft bg-surface text-muted hover:bg-surface-muted hover:text-ink"
                        />
                    </div>
                </div>
            </aside>

            <div className="min-w-0 flex-1 pb-24 lg:pb-0">
                {/* Testata compatta sotto i 1024 px: dove sei ("Pannello host") e il nome del cliente. */}
                <header className="flex items-center gap-2.5 border-b border-line-soft bg-surface px-4 py-2.5 lg:hidden" data-testid="panel-header">
                    <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-brand-700 text-sm font-bold text-white">
                        {logo}
                    </span>
                    <div className="min-w-0 flex-1">
                        <span className="inline-flex rounded-full bg-host-700 px-2 py-0.5 text-[0.6875rem] font-semibold text-white" data-testid="area-label-phone">
                            {t('layout.hostBadge')}
                        </span>
                        <p className="truncate text-sm font-semibold text-ink">{me.data?.tenant.name ?? '…'}</p>
                    </div>
                </header>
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

            {/* Barra in basso sotto i 1024 px */}
            <nav aria-label={t('layout.mainNav')} className="fixed inset-x-0 bottom-0 z-30 border-t border-line-soft bg-surface px-1.5 pt-1.5 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden" data-testid="tab-bar">
                <ul className="grid grid-cols-4">
                    {tabItems.map((item) => (
                        <TabEntry key={item.to} item={item} pathname={pathname} />
                    ))}
                </ul>
            </nav>
        </div>
    );
}

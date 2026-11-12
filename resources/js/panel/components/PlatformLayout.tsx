import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, NavLink, Outlet } from 'react-router';

import { SkipLink } from '../../shared/ui';
import { platformApi } from '../api/platform';
import { areaBadgeClass, brandMarkClass, darkLogoutClass, NavTile, sideRowClass, tabRowClass } from './AreaNav';
import { Icon, type IconName } from './icons';
import { LogoutButton } from './LogoutButton';

/** Voci dell'area (12.9–12.10): Riepilogo, Clienti, Amministratori. */
const PLATFORM_NAV: { to: string; end: boolean; icon: IconName; label: string }[] = [
    { to: '/piattaforma', end: true, icon: 'home', label: 'platform.summaryPage.nav' },
    { to: '/piattaforma/clienti', end: false, icon: 'users', label: 'platform.clients' },
    { to: '/piattaforma/amministratori', end: false, icon: 'lock', label: 'platform.admins.nav' },
];

/**
 * Layout dell'area della piattaforma (11.1, ADR-0023; a card in 12.10, ADR-0024), separato dal menu del
 * gestore e con lo stesso schema del pannello:
 * - da 1024 px menu laterale con le tre voci, il richiamo all'area e l'account in fondo;
 * - sotto i 1024 px testata compatta (area, uscita) e barra in basso con le voci; le pagine lasciano
 *   spazio alla barra (pb-24).
 * "Torna al pannello" compare solo a chi è anche gestore di almeno un cliente (ha un tenant), nel colore
 * del pannello. Tutta l'area usa il tema blu `.theme-platform` (theme.css): menu, testata e barra in basso
 * sono blu scuri (AreaNav), con l'etichetta "Dashboard amministratori" in alto; il pannello del gestore ha
 * lo stesso menu in verde. Le pagine (card su fondo grigio chiaro) non cambiano.
 */
export function PlatformLayout() {
    const { t } = useTranslation();
    const session = useQuery({ queryKey: ['platform', 'session'], queryFn: platformApi.session, staleTime: 60_000 });
    const email = session.data?.user.email ?? '';
    const hasTenant = session.data?.has_tenant === true;

    const areaLabel = (testId: string) => (
        <span className={areaBadgeClass} data-testid={testId}>
            {t('platform.adminBadge')}
        </span>
    );

    const brand = (
        <span aria-hidden="true" className={brandMarkClass}>
            <Icon name="shield" />
        </span>
    );

    return (
        <div className="theme-platform min-h-screen bg-app lg:flex" data-testid="platform-area">
            <SkipLink label={t('common.skipToContent')} />

            {/* Menu laterale da 1024 px */}
            <aside className="area-nav hidden w-56 shrink-0 bg-nav text-white lg:block" data-testid="sidebar">
                <div className="sticky top-0 flex h-screen flex-col gap-1 overflow-y-auto px-3.5 py-5">
                    <div className="px-2 pb-5">
                        <p className="mb-3">{areaLabel('area-label')}</p>
                        <div className="flex items-center gap-2.5">
                            {brand}
                            <p className="min-w-0 truncate text-sm font-semibold text-white">{t('app.name')}</p>
                        </div>
                    </div>

                    <nav aria-label={t('platform.nav')}>
                        <ul className="space-y-1">
                            {PLATFORM_NAV.map((item) => (
                                <li key={item.to}>
                                    <NavLink to={item.to} end={item.end} className={({ isActive }) => sideRowClass(isActive)}>
                                        {({ isActive }) => (
                                            <>
                                                <NavTile icon={item.icon} active={isActive} />
                                                <span className="flex-1">{t(item.label)}</span>
                                            </>
                                        )}
                                    </NavLink>
                                </li>
                            ))}
                            {hasTenant && (
                                <li className="mt-3 border-t border-white/15 pt-3">
                                    {/* Colore dell'area di destinazione (verde del pannello). */}
                                    <Link
                                        to="/"
                                        className="flex min-h-tap items-center gap-3 rounded-xl bg-host-700 px-2 text-[0.75rem] font-semibold tracking-[0.08em] text-white uppercase hover:bg-host-800"
                                        data-testid="platform-back-to-panel"
                                    >
                                        <NavTile icon="building" tone="bg-host-600" />
                                        <span className="flex-1">{t('platform.backToPanel')}</span>
                                    </Link>
                                </li>
                            )}
                        </ul>
                    </nav>

                    <div className="mt-auto flex items-center gap-2.5 border-t border-white/15 px-1 pt-3">
                        <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded-full bg-white/15 text-xs font-semibold text-white uppercase">
                            {email.slice(0, 2)}
                        </span>
                        <span className="min-w-0 flex-1 truncate text-xs text-white/80" title={email}>
                            {email}
                        </span>
                        <LogoutButton iconOnly={true} className={darkLogoutClass} />
                    </div>
                </div>
            </aside>

            <div className="min-w-0 flex-1 pb-24 lg:pb-0">
                {/* Testata compatta sotto i 1024 px */}
                <header className="area-nav flex items-center gap-2.5 bg-nav px-4 py-2.5 text-white lg:hidden" data-testid="platform-header">
                    {brand}
                    <div className="min-w-0 flex-1">
                        {areaLabel('area-label-phone')}
                        <p className="truncate text-xs text-white/80" title={email}>
                            {email}
                        </p>
                    </div>
                    <LogoutButton iconOnly={true} className={darkLogoutClass} />
                </header>
                <Outlet />
            </div>

            {/* Barra in basso sotto i 1024 px */}
            <nav aria-label={t('platform.nav')} className="area-nav fixed inset-x-0 bottom-0 z-30 bg-nav px-1.5 pt-1.5 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden" data-testid="platform-tab-bar">
                <ul className={hasTenant ? 'grid grid-cols-4' : 'grid grid-cols-3'}>
                    {PLATFORM_NAV.map((item) => (
                        <li key={item.to} className="min-w-0">
                            <NavLink to={item.to} end={item.end} className={({ isActive }) => tabRowClass(isActive)}>
                                {({ isActive }) => (
                                    <>
                                        <NavTile icon={item.icon} active={isActive} bare={true} />
                                        <span className="max-w-full truncate">{t(item.label)}</span>
                                    </>
                                )}
                            </NavLink>
                        </li>
                    ))}
                    {hasTenant && (
                        <li className="min-w-0">
                            {/* Colore dell'area di destinazione (verde del pannello). */}
                            <Link to="/" className={`${tabRowClass(false)} bg-host-700`} data-testid="platform-tab-back-to-panel">
                                <NavTile icon="building" bare={true} />
                                <span className="max-w-full truncate">{t('platform.backToPanel')}</span>
                            </Link>
                        </li>
                    )}
                </ul>
            </nav>
        </div>
    );
}

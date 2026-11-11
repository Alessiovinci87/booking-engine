import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link, NavLink, Outlet } from 'react-router';

import { SkipLink } from '../../shared/ui';
import { platformApi } from '../api/platform';
import { Icon, type IconName } from './icons';
import { LogoutButton } from './LogoutButton';

/** Voci dell'area (12.9–12.10): Riepilogo, Clienti, Amministratori. */
const PLATFORM_NAV: { to: string; end: boolean; icon: IconName; label: string }[] = [
    { to: '/piattaforma', end: true, icon: 'home', label: 'platform.summaryPage.nav' },
    { to: '/piattaforma/clienti', end: false, icon: 'users', label: 'platform.clients' },
    { to: '/piattaforma/amministratori', end: false, icon: 'lock', label: 'platform.admins.nav' },
];

const sideLinkClass = ({ isActive }: { isActive: boolean }) =>
    `flex min-h-tap items-center gap-3 rounded-xl px-3 text-[0.9375rem] ${isActive ? 'bg-brand-50 font-semibold text-brand-800' : 'text-slate-700 hover:bg-surface-muted'}`;

const tabLinkClass = ({ isActive }: { isActive: boolean }) =>
    `flex h-[3.25rem] flex-col items-center justify-center gap-1 rounded-xl text-[0.75rem] ${isActive ? 'font-semibold text-brand-800' : 'text-muted'}`;

/**
 * Layout dell'area della piattaforma (11.1, ADR-0023; a card in 12.10, ADR-0024), separato dal menu del
 * gestore e con lo stesso schema del pannello:
 * - da 1024 px menu laterale con le tre voci, il richiamo all'area e l'account in fondo;
 * - sotto i 1024 px testata compatta (area, uscita) e barra in basso con le voci; le pagine lasciano
 *   spazio alla barra (pb-24).
 * "Torna al pannello" compare solo a chi è anche gestore di almeno un cliente (ha un tenant), nel colore
 * del pannello. Tutta l'area usa il tema blu `.theme-platform` (theme.css), con l'etichetta "Dashboard
 * amministratori" in alto: si distingue a colpo d'occhio dal pannello del gestore.
 */
export function PlatformLayout() {
    const { t } = useTranslation();
    const session = useQuery({ queryKey: ['platform', 'session'], queryFn: platformApi.session, staleTime: 60_000 });
    const email = session.data?.user.email ?? '';
    const hasTenant = session.data?.has_tenant === true;

    const areaLabel = (testId: string) => (
        <span className="inline-flex rounded-full bg-brand-700 px-2 py-0.5 text-[0.6875rem] font-semibold text-white" data-testid={testId}>
            {t('platform.adminBadge')}
        </span>
    );

    const brand = (
        <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-brand-700 text-white">
            <Icon name="shield" />
        </span>
    );

    return (
        <div className="theme-platform min-h-screen bg-app lg:flex" data-testid="platform-area">
            <SkipLink label={t('common.skipToContent')} />

            {/* Menu laterale da 1024 px */}
            <aside className="hidden w-56 shrink-0 border-r border-line-soft bg-surface lg:block">
                <div className="sticky top-0 flex h-screen flex-col gap-1 overflow-y-auto px-3.5 py-5">
                    <div className="flex items-center gap-2.5 px-2 pb-5">
                        {brand}
                        <div className="min-w-0">
                            <p className="mb-1">{areaLabel('area-label')}</p>
                            <p className="truncate text-sm font-semibold text-ink">{t('app.name')}</p>
                        </div>
                    </div>

                    <nav aria-label={t('platform.nav')}>
                        <ul className="space-y-1">
                            {PLATFORM_NAV.map((item) => (
                                <li key={item.to}>
                                    <NavLink to={item.to} end={item.end} className={sideLinkClass}>
                                        <Icon name={item.icon} size={20} />
                                        <span className="flex-1">{t(item.label)}</span>
                                    </NavLink>
                                </li>
                            ))}
                            {hasTenant && (
                                <li>
                                    <Link
                                        to="/"
                                        className="mt-3 flex min-h-tap items-center gap-3 rounded-xl border border-host-100 bg-host-50 px-3 text-[0.9375rem] font-medium text-host-800 hover:bg-host-100"
                                        data-testid="platform-back-to-panel"
                                    >
                                        <Icon name="building" size={20} />
                                        <span className="flex-1">{t('platform.backToPanel')}</span>
                                    </Link>
                                </li>
                            )}
                        </ul>
                    </nav>

                    <div className="mt-auto flex items-center gap-2.5 border-t border-line-soft px-1 pt-3">
                        <span aria-hidden="true" className="flex size-8 shrink-0 items-center justify-center rounded-full bg-line-soft text-xs font-semibold text-slate-700 uppercase">
                            {email.slice(0, 2)}
                        </span>
                        <span className="min-w-0 flex-1 truncate text-xs text-muted" title={email}>
                            {email}
                        </span>
                        <LogoutButton
                            iconOnly={true}
                            className="flex size-tap shrink-0 items-center justify-center rounded-xl border border-line-soft bg-surface text-muted hover:bg-surface-muted hover:text-ink"
                        />
                    </div>
                </div>
            </aside>

            <div className="min-w-0 flex-1 pb-24 lg:pb-0">
                {/* Testata compatta sotto i 1024 px */}
                <header className="flex items-center gap-2.5 border-b border-line-soft bg-surface px-4 py-2.5 lg:hidden">
                    {brand}
                    <div className="min-w-0 flex-1">
                        {areaLabel('area-label-phone')}
                        <p className="truncate text-xs text-muted" title={email}>
                            {email}
                        </p>
                    </div>
                    <LogoutButton
                        iconOnly={true}
                        className="flex size-tap shrink-0 items-center justify-center rounded-xl border border-line-soft bg-surface text-muted hover:bg-surface-muted hover:text-ink"
                    />
                </header>
                <Outlet />
            </div>

            {/* Barra in basso sotto i 1024 px */}
            <nav aria-label={t('platform.nav')} className="fixed inset-x-0 bottom-0 z-30 border-t border-line-soft bg-surface px-1.5 pt-1.5 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:hidden" data-testid="platform-tab-bar">
                <ul className={hasTenant ? 'grid grid-cols-4' : 'grid grid-cols-3'}>
                    {PLATFORM_NAV.map((item) => (
                        <li key={item.to} className="min-w-0">
                            <NavLink to={item.to} end={item.end} className={tabLinkClass}>
                                <Icon name={item.icon} size={22} />
                                <span className="max-w-full truncate">{t(item.label)}</span>
                            </NavLink>
                        </li>
                    ))}
                    {hasTenant && (
                        <li className="min-w-0">
                            <Link
                                to="/"
                                className="flex h-[3.25rem] flex-col items-center justify-center gap-1 rounded-xl bg-host-50 text-[0.75rem] font-medium text-host-800"
                                data-testid="platform-tab-back-to-panel"
                            >
                                <Icon name="building" size={22} />
                                <span className="max-w-full truncate">{t('platform.backToPanel')}</span>
                            </Link>
                        </li>
                    )}
                </ul>
            </nav>
        </div>
    );
}

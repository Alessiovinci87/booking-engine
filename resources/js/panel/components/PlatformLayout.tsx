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

/**
 * Layout dell'area della piattaforma (11.1, ADR-0023): separato dal menu del gestore, con una barra in
 * alto che dice chiaramente dove si è. Su telefono le voci vanno a capo sotto il titolo.
 */
export function PlatformLayout() {
    const { t } = useTranslation();
    const session = useQuery({ queryKey: ['platform', 'session'], queryFn: platformApi.session, staleTime: 60_000 });
    const email = session.data?.user.email ?? '';

    return (
        <div className="min-h-screen bg-canvas">
            <SkipLink label={t('common.skipToContent')} />
            <header className="border-b border-line-soft bg-surface">
                <div className="mx-auto flex w-full max-w-7xl flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3 sm:px-8">
                    <p className="flex items-center gap-2.5">
                        <span aria-hidden="true" className="flex size-9 items-center justify-center rounded-card bg-ink text-white">
                            <Icon name="shield" />
                        </span>
                        <span>
                            <span className="block text-sm font-bold text-ink">{t('app.name')}</span>
                            <span className="block text-xs text-muted" data-testid="platform-area">
                                {t('platform.area')}
                            </span>
                        </span>
                    </p>
                    <nav aria-label={t('platform.nav')} className="flex flex-1 flex-wrap items-center gap-1">
                        {PLATFORM_NAV.map((item) => (
                            <NavLink
                                key={item.to}
                                to={item.to}
                                end={item.end}
                                className={({ isActive }) =>
                                    `flex min-h-tap items-center gap-2 rounded-control px-3 text-sm ${isActive ? 'bg-brand-50 font-semibold text-brand-800' : 'text-ink hover:bg-surface-muted'}`
                                }
                            >
                                <Icon name={item.icon} />
                                {t(item.label)}
                            </NavLink>
                        ))}
                        {session.data?.has_tenant && (
                            <Link to="/" className="flex min-h-tap items-center gap-2 rounded-control px-3 text-sm text-ink hover:bg-surface-muted">
                                <Icon name="building" />
                                {t('platform.backToPanel')}
                            </Link>
                        )}
                    </nav>
                    <div className="flex min-w-0 items-center gap-2">
                        <span className="truncate text-xs text-muted" title={email}>
                            {email}
                        </span>
                        <LogoutButton
                            iconOnly={true}
                            className="flex size-tap shrink-0 items-center justify-center rounded-control border border-line-soft bg-surface text-muted hover:bg-surface-muted hover:text-ink"
                        />
                    </div>
                </div>
            </header>
            <Outlet />
        </div>
    );
}

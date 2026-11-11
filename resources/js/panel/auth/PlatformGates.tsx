import type { ReactNode } from 'react';
import { Navigate } from 'react-router';

import { Loading } from '../components/Form';
import { NotFoundPage } from '../pages/NotFoundPage';
import { useSessionQuery } from './session';

/**
 * Area della piattaforma (11.1, ADR-0023): solo per gli amministratori della piattaforma. Per gli altri la
 * pagina non esiste, come sul server (404). Si usa dentro AuthGate stage="ready".
 */
export function PlatformGate({ children }: { children: ReactNode }) {
    const session = useSessionQuery();

    if (session.isPending) {
        return <Loading page />;
    }

    return session.data?.platform_admin ? <>{children}</> : <NotFoundPage />;
}

/**
 * Pannello del gestore: un amministratore della piattaforma senza tenant non ha un pannello da vedere e va
 * all'area della piattaforma. Tutti gli altri passano (anche gli operatori di supporto, che il tenant lo
 * ricevono dall'autorizzazione di supporto).
 */
export function TenantGate({ children }: { children: ReactNode }) {
    const session = useSessionQuery();

    if (session.isPending) {
        return <Loading page />;
    }

    if (session.data?.platform_admin && !session.data.has_tenant) {
        return <Navigate to="/piattaforma" replace />;
    }

    return <>{children}</>;
}

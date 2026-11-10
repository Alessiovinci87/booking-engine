/**
 * Area della piattaforma (11.1–11.4, ADR-0023; 07 /admin/platform). Solo per gli amministratori della
 * piattaforma: nessun dato degli ospiti.
 */
import { apiRequest } from './client';

export interface PlatformSession {
    user: { id: string; email: string };
    has_tenant: boolean;
}

export const platformApi = {
    session: () => apiRequest<PlatformSession>('GET', '/platform/session'),
};

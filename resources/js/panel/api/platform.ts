/**
 * Area della piattaforma (11.1–11.4, ADR-0023; 07 /admin/platform). Solo per gli amministratori della
 * piattaforma: nessun dato degli ospiti.
 */
import { apiRequest } from './client';

export interface PlatformSession {
    user: { id: string; email: string };
    has_tenant: boolean;
}

export type OwnerStatus = 'ACTIVE' | 'PENDING';

export interface PlatformClient {
    slug: string;
    name: string;
    status: string;
    created_at: string | null;
    owner: { email: string | null; status: OwnerStatus };
    stripe_connected: boolean;
    published_properties: number;
    dpa: { signed_at: string; version: string } | null;
}

export interface NewPlatformClient {
    name: string;
    owner_email: string;
    slug: string;
}

export interface SlugCheck {
    slug: string;
    valid: boolean;
    available: boolean;
}

export const platformApi = {
    session: () => apiRequest<PlatformSession>('GET', '/platform/session'),
    clients: () => apiRequest<{ data: PlatformClient[] }>('GET', '/platform/clients'),
    client: (slug: string) => apiRequest<{ data: PlatformClient }>('GET', `/platform/clients/${encodeURIComponent(slug)}`),
    slugAvailability: (slug: string) => apiRequest<SlugCheck>('GET', `/platform/slug-availability?slug=${encodeURIComponent(slug)}`),
    createClient: (body: NewPlatformClient) => apiRequest<{ data: PlatformClient }>('POST', '/platform/clients', body),
};

/** Stesse regole di TenantProvisioning::slugIsValid: controllo immediato prima di chiedere al server. */
export const SLUG_PATTERN = /^[a-z0-9]([a-z0-9-]{1,61}[a-z0-9])?$/;

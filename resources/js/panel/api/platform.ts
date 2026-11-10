/**
 * Area della piattaforma (11.1–11.4, ADR-0023; 07 /admin/platform). Solo per gli amministratori della
 * piattaforma: nessun dato degli ospiti.
 */
import { apiRequest } from './client';

export interface PlatformSession {
    user: { id: string; email: string };
    has_tenant: boolean;
    invitation_link_visible: boolean;
}

export type OwnerStatus = 'INVITED' | 'INVITE_EXPIRED' | 'INVITE_REVOKED' | 'PASSWORD_SET' | 'ACTIVE';

export interface PlatformClient {
    slug: string;
    name: string;
    status: string;
    created_at: string | null;
    owner: { email: string | null; status: OwnerStatus; invitation_expires_at: string | null };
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
    summary: () => apiRequest<{ data: PlatformSummary }>('GET', '/platform/summary'),
    clients: () => apiRequest<{ data: PlatformClient[] }>('GET', '/platform/clients'),
    client: (slug: string) => apiRequest<{ data: PlatformClient }>('GET', `/platform/clients/${encodeURIComponent(slug)}`),
    slugAvailability: (slug: string) => apiRequest<SlugCheck>('GET', `/platform/slug-availability?slug=${encodeURIComponent(slug)}`),
    createClient: (body: NewPlatformClient) => apiRequest<{ data: PlatformClient }>('POST', '/platform/clients', body),
    resendInvitation: (slug: string) => apiRequest<{ data: PlatformClient }>('POST', `/platform/clients/${encodeURIComponent(slug)}/invitation`),
    revokeInvitation: (slug: string) => apiRequest<{ data: PlatformClient }>('POST', `/platform/clients/${encodeURIComponent(slug)}/invitation/revoke`),
    recordDpa: (slug: string, version: string, signedAt: string) =>
        apiRequest<{ data: PlatformClient }>('POST', `/platform/clients/${encodeURIComponent(slug)}/dpa`, { version, signed_at: signedAt }),
    invitationLink: (slug: string) => apiRequest<{ url: string }>('GET', `/platform/clients/${encodeURIComponent(slug)}/invitation/link`),
    /** Accettazione dell'invito, senza sessione (non la apre). */
    acceptInvitation: (token: string, password: string, passwordConfirmation: string) =>
        apiRequest<void>('POST', '/auth/invitation/accept', { token, password, password_confirmation: passwordConfirmation }),
};

/** Stesse regole di TenantProvisioning::slugIsValid: controllo immediato prima di chiedere al server. */
export const SLUG_PATTERN = /^[a-z0-9]([a-z0-9-]{1,61}[a-z0-9])?$/;

/** Amministratore della piattaforma nell'elenco (12.8, ADR-0024). */
export type AdminStatus = 'INVITED' | 'INVITE_EXPIRED' | 'PASSWORD_SET' | 'ACTIVE';

export interface PlatformAdmin {
    id: string;
    email: string;
    mfa_enabled: boolean;
    last_login_at: string | null;
    status: AdminStatus;
    invitation_expires_at: string | null;
    is_self: boolean;
}

export const platformAdminsApi = {
    list: () => apiRequest<{ data: PlatformAdmin[] }>('GET', '/platform/admins'),
    invite: (email: string) => apiRequest<{ data: PlatformAdmin }>('POST', '/platform/admins', { email }),
    resend: (id: string) => apiRequest<{ data: PlatformAdmin }>('POST', `/platform/admins/${encodeURIComponent(id)}/invitation`),
    link: (id: string) => apiRequest<{ url: string }>('GET', `/platform/admins/${encodeURIComponent(id)}/invitation/link`),
    revoke: (id: string) => apiRequest<void>('POST', `/platform/admins/${encodeURIComponent(id)}/revoke`),
};

/** Riepilogo della piattaforma (12.9, ADR-0024): solo totali, stati e conteggi. */
export interface PlatformAlert {
    slug: string;
    name: string;
    stripe_missing: boolean;
    dpa_missing: boolean;
    invitation_expiring: boolean;
    calendars_unsynced: number;
    conflicts_open: number;
}

export interface DirectTotals {
    month: string;
    count: number;
    total_cents: number;
}

export interface PlatformSummary {
    clients: { invited: number; active: number; suspended: number; offboarding: number };
    published_properties: number;
    direct_bookings: { month: DirectTotals; previous: DirectTotals };
    alerts: PlatformAlert[];
}

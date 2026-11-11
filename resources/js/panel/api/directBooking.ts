/**
 * Prenotazioni dirette (10.1–10.5, ADR-0022): link della struttura per lingua e provenienza, vista
 * incorporata, script dell'altezza, QR e cartoncino. Contenuto pubblico, nessun dato degli ospiti.
 */
import { apiRequest } from './client';

export type GuestLanguage = 'it' | 'en';
export const directSources = ['sito', 'google', 'instagram', 'facebook', 'whatsapp', 'qr', 'email'] as const;
export type DirectSource = (typeof directSources)[number];

export interface DirectBooking {
    property_id: string;
    property_name: string;
    published: boolean;
    sources: DirectSource[];
    links: Record<GuestLanguage, Record<DirectSource | 'plain', string>>;
    embed: { it: string; en: string; script: string };
}

/** Pagina del gestore con tutte le strutture (11.5, ADR-0023): stessi link, senza struttura. */
export interface TenantDirectBooking {
    tenant_name: string;
    published_count: number;
    sources: DirectSource[];
    links: Record<GuestLanguage, Record<DirectSource | 'plain', string>>;
    embed: { it: string; en: string; script: string };
}

/** Destinazione scelta nella pagina: una struttura o la pagina del gestore. */
export interface DirectTarget {
    key: string;
    name: string;
    published: boolean;
    tenant: boolean;
    /** Percorso API di QR e cartoncino. */
    base: string;
    links: DirectBooking['links'];
    embed: DirectBooking['embed'];
}

/** Valore del percorso /prenotazioni-dirette/{…} per la pagina del gestore. */
export const TENANT_TARGET = 'tutte';

export const directBookingApi = {
    get: (propertyId: string) => apiRequest<{ data: DirectBooking }>('GET', `/properties/${propertyId}/direct-booking`),
    tenant: () => apiRequest<{ data: TenantDirectBooking }>('GET', '/direct-booking/tenant'),
    target: async (key: string): Promise<DirectTarget> => {
        if (key === TENANT_TARGET) {
            const { data } = await directBookingApi.tenant();

            return { key, name: data.tenant_name, published: data.published_count > 0, tenant: true, base: '/direct-booking/tenant', links: data.links, embed: data.embed };
        }
        const { data } = await directBookingApi.get(key);

        return { key, name: data.property_name, published: data.published, tenant: false, base: `/properties/${key}/direct-booking`, links: data.links, embed: data.embed };
    },
};

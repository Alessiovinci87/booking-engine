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

export const directBookingApi = {
    get: (propertyId: string) => apiRequest<{ data: DirectBooking }>('GET', `/properties/${propertyId}/direct-booking`),
};

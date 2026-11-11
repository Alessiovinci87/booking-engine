import { useQueries, useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { Badge, type Tone } from '../../shared/ui';
import { adminApi, type Property, type Unit } from '../api/admin';
import type { ReservationStatus } from '../api/reservations';

/** Tono dello stato di una prenotazione (12.1): parola e colore insieme. */
export const statusTones: Record<ReservationStatus, Tone> = {
    AWAITING_PAYMENT: 'warning',
    AWAITING_APPROVAL: 'warning',
    CAPTURING: 'info',
    CAPTURE_FAILED: 'danger',
    CONFIRMED: 'success',
    REJECTED: 'neutral',
    EXPIRED: 'neutral',
    PAYMENT_FAILED: 'neutral',
    CANCELLED: 'neutral',
};

export function StatusBadge({ status }: { status: ReservationStatus }) {
    const { t } = useTranslation();

    return (
        <Badge tone={statusTones[status]} testId="reservation-status">
            {t(`reservationStatus.${status}`)}
        </Badge>
    );
}

export interface UnitOption {
    unit: Unit;
    property: Property;
}

/** Tutte le unità del tenant, raggruppate per struttura (per i filtri e le scelte del pannello). */
export function useAllUnits(): { options: UnitOption[]; isPending: boolean } {
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const list = properties.data?.data ?? [];
    const units = useQueries({
        queries: list.map((property) => ({ queryKey: ['units', property.id], queryFn: () => adminApi.units(property.id) })),
    });
    const options = list.flatMap((property, index) => (units[index]?.data?.data ?? []).map((unit) => ({ unit, property })));

    return { options, isPending: properties.isPending || units.some((u) => u.isPending) };
}

export function UnitSelect({
    options,
    value,
    onChange,
    allowEmpty,
    className,
}: {
    options: UnitOption[];
    value: string;
    onChange: (unitId: string) => void;
    allowEmpty?: boolean;
    className: string;
}) {
    const { t } = useTranslation();
    const byProperty = new Map<string, UnitOption[]>();

    for (const option of options) {
        byProperty.set(option.property.id, [...(byProperty.get(option.property.id) ?? []), option]);
    }

    return (
        <select className={className} value={value} onChange={(e) => onChange(e.target.value)} name="unit_id">
            {allowEmpty === true && <option value="">{t('reservations.allUnits')}</option>}
            {[...byProperty.values()].map((group) => (
                <optgroup key={group[0]?.property.id} label={group[0]?.property.name}>
                    {group.map(({ unit }) => (
                        <option key={unit.id} value={unit.id}>
                            {unit.name}
                        </option>
                    ))}
                </optgroup>
            ))}
        </select>
    );
}

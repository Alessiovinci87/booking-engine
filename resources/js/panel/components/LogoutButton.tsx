import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';

import { api } from '../api/client';
import { Icon } from './icons';

/** Uscita dal pannello; con `iconOnly` solo l'icona, con il nome accessibile "Esci" (menu laterale, 9.1). */
export function LogoutButton({ className, iconOnly = false }: { className?: string; iconOnly?: boolean }) {
    const { t } = useTranslation();
    const queryClient = useQueryClient();

    const logout = useMutation({
        mutationFn: api.logout,
        onSettled: () => {
            // Nessun dato del tenant resta in memoria dopo l'uscita.
            queryClient.clear();
            window.location.assign('/app/login');
        },
    });

    return (
        <button
            type="button"
            className={className}
            disabled={logout.isPending}
            onClick={() => logout.mutate()}
            aria-label={iconOnly ? t('layout.logout') : undefined}
            title={iconOnly ? t('layout.logout') : undefined}
        >
            {iconOnly ? <Icon name="logout" size={16} /> : t('layout.logout')}
        </button>
    );
}

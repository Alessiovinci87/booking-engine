import { useTranslation } from 'react-i18next';

import { PageHeader, pageClass } from '../../components/PageHeader';

/**
 * Area della piattaforma, pagina "Clienti" (11.1–11.2, ADR-0023): da qui si attivano i clienti. Nessun
 * dato degli ospiti.
 */
export function PlatformClientsPage() {
    const { t } = useTranslation();

    return (
        <main className={pageClass}>
            <PageHeader eyebrow={t('platform.area')} title={t('platform.clients')} description={t('platform.clientsIntro')} />
        </main>
    );
}

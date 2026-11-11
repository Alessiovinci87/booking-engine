import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import { type PlatformAlert, platformApi } from '../../api/platform';
import { useErrorMessage } from '../../auth/session';
import { EmptyState, FormError, Loading } from '../../components/Form';
import { Icon } from '../../components/icons';
import { PageHeader, pageClass } from '../../components/PageHeader';
import { formatMoney } from '../../money';
import { Badge, Card, StatCard, cardClass, stretchedLinkClass } from '../../../shared/ui';

/**
 * Riepilogo della piattaforma, pagina iniziale dell'area (12.9, ADR-0024): clienti per stato, strutture
 * pubblicate, prenotazioni dirette del mese e del precedente (solo i totali) e avvisi per cliente. Nessun
 * dato degli ospiti né singole prenotazioni.
 */
export function PlatformSummaryPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const summary = useQuery({ queryKey: ['platform', 'summary'], queryFn: platformApi.summary });

    if (summary.isPending) {
        return <Loading page />;
    }

    if (summary.isError) {
        return (
            <main className={pageClass}>
                <FormError message={errorMessage(summary.error)} />
            </main>
        );
    }

    const data = summary.data.data;
    const month = data.direct_bookings.month;
    const previous = data.direct_bookings.previous;
    const monthName = (value: string) => new Intl.DateTimeFormat('it-IT', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${value}-01T00:00:00Z`));
    const euro = (cents: number) => formatMoney({ amount_cents: cents, currency: 'EUR' });

    return (
        <main className={pageClass}>
            <PageHeader eyebrow={t('platform.area')} title={t('platform.summaryPage.title')} description={t('platform.summaryPage.intro')} />

            <section aria-labelledby="summary-clients" className="space-y-3">
                <h2 id="summary-clients" className="text-[1.0625rem] font-semibold text-ink">
                    {t('platform.summaryPage.clients')}
                </h2>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-5" data-testid="summary-clients">
                    <StatCard label={t('platform.summaryPage.state.active')} value={data.clients.active} testId="summary-active" />
                    <StatCard label={t('platform.summaryPage.state.invited')} value={data.clients.invited} tone={data.clients.invited > 0 ? 'warning' : 'default'} testId="summary-invited" />
                    <StatCard label={t('platform.summaryPage.state.suspended')} value={data.clients.suspended} testId="summary-suspended" />
                    <StatCard label={t('platform.summaryPage.state.offboarding')} value={data.clients.offboarding} testId="summary-offboarding" />
                    <StatCard label={t('platform.summaryPage.published')} value={data.published_properties} testId="summary-published" />
                </div>
            </section>

            <section aria-labelledby="summary-direct" className="space-y-3">
                <h2 id="summary-direct" className="text-[1.0625rem] font-semibold text-ink">
                    {t('platform.summaryPage.direct')}
                </h2>
                <div className="grid gap-3 sm:grid-cols-2" data-testid="summary-direct">
                    <StatCard
                        label={t('platform.summaryPage.directMonth', { month: monthName(month.month) })}
                        value={euro(month.total_cents)}
                        hint={t('platform.summaryPage.bookings', { count: month.count })}
                        testId="summary-direct-month"
                    />
                    <StatCard
                        label={t('platform.summaryPage.directMonth', { month: monthName(previous.month) })}
                        value={euro(previous.total_cents)}
                        hint={t('platform.summaryPage.bookings', { count: previous.count })}
                        testId="summary-direct-previous"
                    />
                </div>
                <p className="text-sm text-muted">{t('platform.summaryPage.directHint')}</p>
            </section>

            <Card title={t('platform.summaryPage.alerts')} testId="summary-alerts">
                {data.alerts.length === 0 ? (
                    <EmptyState title={t('platform.summaryPage.noAlerts')} />
                ) : (
                    <ul className="grid grid-cols-[minmax(0,1fr)] gap-2.5">
                        {data.alerts.map((alert) => (
                            <AlertRow key={alert.slug} alert={alert} />
                        ))}
                    </ul>
                )}
            </Card>
        </main>
    );
}

function AlertRow({ alert }: { alert: PlatformAlert }) {
    const { t } = useTranslation();
    const badges: string[] = [];

    if (alert.stripe_missing) badges.push(t('platform.summaryPage.alert.stripe'));
    if (alert.dpa_missing) badges.push(t('platform.summaryPage.alert.dpa'));
    if (alert.invitation_expiring) badges.push(t('platform.summaryPage.alert.invitation'));
    if (alert.calendars_unsynced > 0) badges.push(t('platform.summaryPage.alert.calendars', { count: alert.calendars_unsynced }));
    if (alert.conflicts_open > 0) badges.push(t('platform.summaryPage.alert.conflicts', { count: alert.conflicts_open }));

    return (
        <li className={`${cardClass} relative flex items-center gap-3 bg-surface-muted px-4 py-3 shadow-none`} data-testid={`summary-alert-${alert.slug}`}>
            <div className="min-w-0 flex-1">
                <Link to={`/piattaforma/clienti/${encodeURIComponent(alert.slug)}`} className={stretchedLinkClass} aria-label={t('platform.open', { name: alert.name })}>
                    {alert.name}
                </Link>
                <div className="mt-1.5 flex flex-wrap gap-1.5">
                    {badges.map((badge) => (
                        <Badge key={badge} tone="warning">
                            {badge}
                        </Badge>
                    ))}
                </div>
            </div>
            <Icon name="chevron" size={20} className="shrink-0 text-slate-400" />
        </li>
    );
}

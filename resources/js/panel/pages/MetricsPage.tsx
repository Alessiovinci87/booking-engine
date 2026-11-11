import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { metricsApi } from '../api/metrics';
import { useErrorMessage } from '../auth/session';
import { Field, FormError, inputClass, Loading, Section } from '../components/Form';
import { ProtectedDownload } from '../components/ProtectedDownload';
import { today } from '../dates';
import { formatMoney } from '../money';
import { PageHeader, pageClass } from '../components/PageHeader';
import { StatCard } from '../../shared/ui';

function monthBounds(date: string): { from: string; to: string } {
    const [year, month] = date.split('-').map((part) => Number.parseInt(part, 10));
    const last = new Date(Date.UTC(year ?? 2000, month ?? 1, 0)).getUTCDate();
    const prefix = date.slice(0, 7);

    return { from: `${prefix}-01`, to: `${prefix}-${String(last).padStart(2, '0')}` };
}

/** Basis point → percentuale leggibile ("15%", "12,5%"). */
function percent(bps: number): string {
    return `${(bps / 100).toLocaleString('it-IT', { maximumFractionDigits: 2 })}%`;
}

/**
 * Metriche (6.2): fatturato diretto, commissioni OTA teoricamente evitate e beneficio diretto stimato
 * del periodo, con la percentuale OTA usata per ogni struttura e la nota di attendibilità (01); export
 * CSV delle prenotazioni con l'anagrafica.
 */
export function MetricsPage() {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const [period, setPeriod] = useState(() => monthBounds(today()));
    const valid = period.from !== '' && period.to !== '' && period.from.localeCompare(period.to) !== 1;
    const metrics = useQuery({ queryKey: ['metrics', period.from, period.to], queryFn: () => metricsApi.get(period.from, period.to), enabled: valid });
    const data = metrics.data?.data;
    const money = (cents: number) => formatMoney({ amount_cents: cents, currency: data?.currency ?? 'EUR' });

    return (
        <main className={pageClass}>
            <PageHeader title={t('metrics.title')} />

            <Section
                title={t('metrics.period')}
                actions={
                    valid ? (
                        <ProtectedDownload
                            path={metricsApi.csvPath(period.from, period.to)}
                            fallbackName={`prenotazioni-${period.from}-${period.to}.csv`}
                            label={t('metrics.csv')}
                            testId="metrics-csv"
                        />
                    ) : undefined
                }
            >
                <div className="flex flex-wrap gap-4">
                    <Field label={t('metrics.from')}>
                        <input type="date" className={inputClass} value={period.from} onChange={(e) => setPeriod({ ...period, from: e.target.value })} name="from" />
                    </Field>
                    <Field label={t('metrics.to')}>
                        <input type="date" className={inputClass} value={period.to} onChange={(e) => setPeriod({ ...period, to: e.target.value })} name="to" />
                    </Field>
                </div>
                {!valid && <FormError message={t('metrics.invalidPeriod')} />}
                <p className="mt-2 text-sm text-muted">{t('metrics.csvHint')}</p>
            </Section>

            {metrics.isError && <FormError message={errorMessage(metrics.error)} />}
            {valid && data === undefined && !metrics.isError && <Loading />}

            {data !== undefined && (
                <>
                    <section className="grid gap-4 sm:grid-cols-3" data-testid="metrics-summary">
                        <Metric label={t('metrics.directRevenue')} value={money(data.direct_revenue_cents)} testId="metric-revenue" hint={t('metrics.reservationsCount', { count: data.reservations, nights: data.nights })} />
                        <Metric label={t('metrics.otaAvoided')} value={money(data.ota_commission_avoided_cents)} testId="metric-avoided" hint={t('metrics.otaAvoidedHint')} />
                        <Metric label={t('metrics.benefit')} value={money(data.estimated_direct_benefit_cents)} testId="metric-benefit" hint={t('metrics.benefitHint')} />
                    </section>

                    <Section title={t('metrics.breakdown')}>
                        <dl className="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-sm">
                            <dt>{t('metrics.otaAvoided')}</dt>
                            <dd className="text-right">{money(data.ota_commission_avoided_cents)}</dd>
                            <dt>
                                {t('metrics.paymentFees')}
                                {data.payment_fees_estimated && <span className="ml-1 text-amber-700">({t('metrics.estimated')})</span>}
                            </dt>
                            <dd className="text-right">− {money(data.payment_fees_cents)}</dd>
                            <dt>{t('metrics.discounts')}</dt>
                            <dd className="text-right">− {money(data.direct_discounts_cents)}</dd>
                            <dt className="font-semibold">{t('metrics.benefit')}</dt>
                            <dd className="text-right font-semibold">{money(data.estimated_direct_benefit_cents)}</dd>
                        </dl>
                        <p className="mt-4 text-sm text-muted" data-testid="metrics-reliability">
                            {t('metrics.reliability')}
                        </p>
                        {data.payment_fees_estimated && <p className="mt-2 text-sm text-amber-700">{t('metrics.feesEstimatedNote')}</p>}
                    </Section>

                    <Section title={t('metrics.byProperty')}>
                        <div className="relative -mx-1 overflow-x-auto px-1" tabIndex={0}>
                            <table className="w-full min-w-[36rem] text-left text-sm">
                                <thead className="text-muted">
                                    <tr>
                                        <th className="py-1">{t('metrics.property')}</th>
                                        <th className="py-1">{t('metrics.otaPercent')}</th>
                                        <th className="py-1 text-right">{t('metrics.reservations')}</th>
                                        <th className="py-1 text-right">{t('metrics.directRevenue')}</th>
                                        <th className="py-1 text-right">{t('metrics.otaAvoided')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.properties.map((p) => (
                                        <tr key={p.property_id} className="border-t border-slate-100" data-testid="metrics-property">
                                            <td className="py-1">{p.name}</td>
                                            <td className="py-1">{percent(p.ota_commission_bps)}</td>
                                            <td className="py-1 text-right">{p.reservations}</td>
                                            <td className="py-1 text-right">{money(p.direct_revenue_cents)}</td>
                                            <td className="py-1 text-right">{money(p.ota_commission_avoided_cents)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="mt-2 text-sm text-muted">{t('metrics.otaPercentHint')}</p>
                    </Section>

                    <Section title={t('metrics.bySource')}>
                        <p className="mb-3 text-sm text-muted">{t('metrics.bySourceHint')}</p>
                        {data.by_source.every((s) => s.reservations === 0) ? (
                            <p className="text-sm text-muted" data-testid="metrics-by-source-empty">
                                {t('metrics.bySourceEmpty')}
                            </p>
                        ) : (
                            <div className="relative -mx-1 overflow-x-auto px-1" tabIndex={0}>
                                <table className="w-full text-left text-sm" data-testid="metrics-by-source">
                                    <thead className="text-muted">
                                        <tr>
                                            <th className="py-1">{t('directSource.label')}</th>
                                            <th className="py-1 text-right">{t('metrics.reservations')}</th>
                                            <th className="py-1 text-right">{t('metrics.directRevenue')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {data.by_source
                                            .filter((s) => s.reservations > 0)
                                            .sort((a, b) => b.reservations - a.reservations)
                                            .map((s) => (
                                                <tr key={s.source ?? 'none'} className="border-t border-slate-100" data-testid="metrics-source">
                                                    <td className="py-1">{t(`directSource.${s.source ?? 'none'}`)}</td>
                                                    <td className="py-1 text-right">{s.reservations}</td>
                                                    <td className="py-1 text-right">{money(s.direct_revenue_cents)}</td>
                                                </tr>
                                            ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </Section>
                </>
            )}
        </main>
    );
}

function Metric({ label, value, hint, testId }: { label: string; value: string; hint: string; testId: string }) {
    return <StatCard label={label} value={value} hint={hint} testId={testId} />;
}

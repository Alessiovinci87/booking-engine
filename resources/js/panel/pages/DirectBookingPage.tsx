import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Navigate, useNavigate, useParams } from 'react-router';

import { Alert, Card, EmptyState } from '../../shared/ui';
import { adminApi } from '../api/admin';
import { directBookingApi, directSources, type DirectBooking, type DirectSource, type GuestLanguage } from '../api/directBooking';
import { useErrorMessage } from '../auth/session';
import { CopyField } from '../components/CopyField';
import { FormError, inputClass, Loading } from '../components/Form';
import { PageHeader, pageClass } from '../components/PageHeader';
import { BUTTON_COLORS, buttonHtml, buttonStyle, contrast, embedHtml, isHexColor, reactStyle, textColorFor } from '../directBookingCode';

/**
 * Prenotazioni dirette (M10, ADR-0022): tutto quello che serve al gestore per far arrivare gli ospiti
 * alla pagina di prenotazione della struttura, con "Copia" e istruzioni in italiano semplice.
 * Una pagina per struttura: /prenotazioni-dirette/{propertyId}; senza ID si apre la prima struttura.
 */
export function DirectBookingPage() {
    const { t } = useTranslation();
    const { propertyId } = useParams();
    const navigate = useNavigate();
    const properties = useQuery({ queryKey: ['properties'], queryFn: adminApi.properties });
    const list = properties.data?.data ?? [];

    if (properties.isPending) {
        return (
            <main className={pageClass}>
                <PageHeader title={t('directBooking.title')} />
                <Loading page />
            </main>
        );
    }

    if (propertyId === undefined) {
        const first = list[0];

        return first !== undefined ? (
            <Navigate to={`/prenotazioni-dirette/${first.id}`} replace />
        ) : (
            <main className={pageClass}>
                <PageHeader title={t('directBooking.title')} description={t('directBooking.description')} />
                <EmptyState title={t('directBooking.noProperty')} />
            </main>
        );
    }

    return (
        <main className={pageClass}>
            <PageHeader
                title={t('directBooking.title')}
                eyebrow={list.find((p) => p.id === propertyId)?.name}
                description={t('directBooking.description')}
                actions={
                    list.length > 1 ? (
                        <label className="flex items-center gap-2 text-sm text-ink">
                            {t('directBooking.property')}
                            <select className={inputClass} value={propertyId} onChange={(e) => navigate(`/prenotazioni-dirette/${e.target.value}`)} data-testid="direct-property">
                                {list.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    ) : undefined
                }
            />
            <DirectBookingContent propertyId={propertyId} />
        </main>
    );
}

function DirectBookingContent({ propertyId }: { propertyId: string }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const info = useQuery({ queryKey: ['direct-booking', propertyId], queryFn: () => directBookingApi.get(propertyId) });

    if (info.isError) {
        return <FormError message={errorMessage(info.error)} />;
    }

    if (info.data === undefined) {
        return <Loading />;
    }

    const data = info.data.data;

    return (
        <div className="space-y-6" data-testid="direct-booking" data-published={data.published ? '1' : '0'}>
            {!data.published && (
                <Alert tone="warning" testId="direct-unpublished">
                    {t('directBooking.unpublished')}
                </Alert>
            )}
            <LinkSection data={data} />
            <ButtonSection data={data} />
            <CalendarSection data={data} />
        </div>
    );
}

/** Scelta della lingua della pagina di prenotazione, condivisa dalle sezioni. */
export function LanguagePicker({ value, onChange, name }: { value: GuestLanguage; onChange: (language: GuestLanguage) => void; name: string }) {
    const { t } = useTranslation();

    return (
        <fieldset className="flex flex-wrap items-center gap-4 text-sm">
            <legend className="mb-1 font-medium text-ink">{t('directBooking.language')}</legend>
            {(['it', 'en'] as const).map((language) => (
                <label key={language} className="flex items-center gap-2">
                    <input type="radio" name={name} value={language} checked={value === language} onChange={() => onChange(language)} />
                    {t(`directBooking.languages.${language}`)}
                </label>
            ))}
        </fieldset>
    );
}

/** 10.1: link diretto della struttura, in italiano o in inglese, con la provenienza facoltativa. */
function LinkSection({ data }: { data: DirectBooking }) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const [source, setSource] = useState<DirectSource | 'plain'>('sito');
    const link = data.links[language][source];

    return (
        <Card title={t('directBooking.link.title')} testId="direct-link">
            <div className="space-y-4">
                <p className="text-sm text-muted">{t('directBooking.link.intro')}</p>
                <div className="flex flex-wrap items-end gap-6">
                    <LanguagePicker value={language} onChange={setLanguage} name="link-language" />
                    <label className="block text-sm">
                        <span className="mb-1 block font-medium text-ink">{t('directBooking.link.source')}</span>
                        <select className={inputClass} value={source} onChange={(e) => setSource(e.target.value as DirectSource | 'plain')} data-testid="direct-link-source">
                            {directSources.map((s) => (
                                <option key={s} value={s}>
                                    {t(`directSource.${s}`)}
                                </option>
                            ))}
                            <option value="plain">{t('directBooking.link.noSource')}</option>
                        </select>
                    </label>
                </div>
                <CopyField label={t('directBooking.link.label')} value={link} testId="direct-link-value" />
                <p className="text-sm text-muted">{t('directBooking.link.sourceHint')}</p>
            </div>
        </Card>
    );
}

/** 10.2: pulsante "Prenota" in HTML puro, con anteprima e tre colori. */
function ButtonSection({ data }: { data: DirectBooking }) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const [choice, setChoice] = useState<'page' | 'dark' | 'custom'>('page');
    const [custom, setCustom] = useState('#1d4ed8');
    const background = choice === 'custom' ? (isHexColor(custom) ? custom : BUTTON_COLORS.page) : BUTTON_COLORS[choice];
    const label = t(`directBooking.button.text.${language}`);
    const url = data.links[language].sito;
    const lowContrast = contrast(background, textColorFor(background)) < 4.5;

    return (
        <Card title={t('directBooking.button.title')} testId="direct-button">
            <div className="space-y-4">
                <p className="text-sm text-muted">{t('directBooking.button.intro')}</p>
                <div className="flex flex-wrap items-start gap-6">
                    <LanguagePicker value={language} onChange={setLanguage} name="button-language" />
                    <fieldset className="text-sm">
                        <legend className="mb-1 font-medium text-ink">{t('directBooking.button.color')}</legend>
                        <div className="flex flex-wrap items-center gap-4">
                            {(['page', 'dark', 'custom'] as const).map((option) => (
                                <label key={option} className="flex items-center gap-2">
                                    <input type="radio" name="button-color" value={option} checked={choice === option} onChange={() => setChoice(option)} data-testid={`direct-button-color-${option}`} />
                                    {t(`directBooking.button.colors.${option}`)}
                                </label>
                            ))}
                            {choice === 'custom' && (
                                <label className="flex items-center gap-2">
                                    <span className="sr-only">{t('directBooking.button.customLabel')}</span>
                                    <input type="color" value={custom} onChange={(e) => setCustom(e.target.value)} className="h-9 w-12 cursor-pointer rounded border border-line" data-testid="direct-button-custom" />
                                </label>
                            )}
                        </div>
                    </fieldset>
                </div>
                <div>
                    <p className="mb-2 text-sm font-medium text-ink">{t('directBooking.button.preview')}</p>
                    <div className="rounded-card border border-dashed border-line bg-canvas p-6" data-testid="direct-button-preview">
                        <a href={url} target="_blank" rel="noopener noreferrer" style={reactStyle(buttonStyle(background))}>
                            {label}
                        </a>
                    </div>
                    {lowContrast && <p className="mt-2 text-sm text-warning">{t('directBooking.button.lowContrast')}</p>}
                </div>
                <CopyField label={t('directBooking.button.code')} value={buttonHtml(url, label, background)} multiline testId="direct-button-code" />
                <p className="text-sm text-muted">{t('directBooking.button.where')}</p>
            </div>
        </Card>
    );
}

/** 10.3: calendario incorporato (iframe della vista /e/… e script dell'altezza). */
function CalendarSection({ data }: { data: DirectBooking }) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const code = embedHtml(data.embed[language], data.embed.script, t(`directBooking.calendar.frameTitle.${language}`, { name: data.property_name }));

    return (
        <Card title={t('directBooking.calendar.title')} testId="direct-calendar">
            <div className="space-y-4">
                <p className="text-sm text-muted">{t('directBooking.calendar.intro')}</p>
                <LanguagePicker value={language} onChange={setLanguage} name="calendar-language" />
                <CopyField label={t('directBooking.calendar.code')} value={code} multiline testId="direct-calendar-code" />
                <p className="text-sm text-muted">{t('directBooking.calendar.where')}</p>
                <p className="text-sm text-muted">{t('directBooking.calendar.builders')}</p>
            </div>
        </Card>
    );
}


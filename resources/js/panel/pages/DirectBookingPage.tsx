import { useQuery } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Navigate, useNavigate, useParams } from 'react-router';

import { Alert, Card, EmptyState } from '../../shared/ui';
import { adminApi } from '../api/admin';
import { apiDownload } from '../api/client';
import { directBookingApi, directSources, TENANT_TARGET, type DirectSource, type DirectTarget, type GuestLanguage } from '../api/directBooking';
import { useErrorMessage } from '../auth/session';
import { CopyField, Steps } from '../components/CopyField';
import { FormError, inputClass, Loading } from '../components/Form';
import { ProtectedDownload } from '../components/ProtectedDownload';
import { PageHeader, pageClass } from '../components/PageHeader';
import { BUTTON_COLORS, buttonHtml, buttonStyle, contrast, embedHtml, isHexColor, reactStyle, textColorFor } from '../directBookingCode';

/**
 * Prenotazioni dirette (M10, ADR-0022): tutto quello che serve al gestore per far arrivare gli ospiti
 * alla pagina di prenotazione della struttura, con "Copia" e istruzioni in italiano semplice.
 * Una pagina per struttura: /prenotazioni-dirette/{propertyId}; senza ID si apre la prima struttura.
 * Con più strutture c'è anche la pagina del gestore con tutte (/prenotazioni-dirette/tutte, 11.5,
 * ADR-0023): stessi link, pulsante, calendario, QR e cartoncino.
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
                eyebrow={propertyId === TENANT_TARGET ? t('directBooking.tenantTarget') : list.find((p) => p.id === propertyId)?.name}
                description={t('directBooking.description')}
                actions={
                    list.length > 1 ? (
                        <label className="flex items-center gap-2 text-sm text-ink">
                            {t('directBooking.destination')}
                            <select className={inputClass} value={propertyId} onChange={(e) => navigate(`/prenotazioni-dirette/${e.target.value}`)} data-testid="direct-property">
                                <option value={TENANT_TARGET}>{t('directBooking.tenantTarget')}</option>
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
            <DirectBookingContent target={propertyId} />
        </main>
    );
}

function DirectBookingContent({ target }: { target: string }) {
    const { t } = useTranslation();
    const errorMessage = useErrorMessage();
    const info = useQuery({ queryKey: ['direct-booking', target], queryFn: () => directBookingApi.target(target) });

    if (info.isError) {
        return <FormError message={errorMessage(info.error)} />;
    }

    if (info.data === undefined) {
        return <Loading />;
    }

    const data = info.data;

    return (
        <div className="space-y-6" data-testid="direct-booking" data-published={data.published ? '1' : '0'} data-target={data.tenant ? 'tenant' : 'property'}>
            {data.tenant && (
                <p className="text-sm text-muted" data-testid="direct-tenant-intro">
                    {t('directBooking.tenantIntro')}
                </p>
            )}
            {!data.published && (
                <Alert tone="warning" testId="direct-unpublished">
                    {data.tenant ? t('directBooking.tenantUnpublished') : t('directBooking.unpublished')}
                </Alert>
            )}
            <LinkSection data={data} />
            <ButtonSection data={data} />
            <CalendarSection data={data} />
            <QrSection data={data} />
            <GuideSection data={data} />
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
function LinkSection({ data }: { data: DirectTarget }) {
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
function ButtonSection({ data }: { data: DirectTarget }) {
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
function CalendarSection({ data }: { data: DirectTarget }) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const code = embedHtml(data.embed[language], data.embed.script, t(`directBooking.calendar.frameTitle.${language}`, { name: data.name }));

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

/** Anteprima del QR: l'SVG dell'API scaricato con la sessione e mostrato da un URL locale. */
function useQrPreview(base: string, language: GuestLanguage): string | undefined {
    const preview = useQuery({
        queryKey: ['direct-booking-qr', base, language],
        queryFn: async () => URL.createObjectURL((await apiDownload(`${base}/qr.svg?locale=${language}`, 'qr.svg')).blob),
        staleTime: Infinity,
    });

    return preview.data;
}

/** 10.5: QR del link con provenienza "qr" (PNG, SVG) e cartoncino A6 da stampare (PDF). */
function QrSection({ data }: { data: DirectTarget }) {
    const { t } = useTranslation();
    const steps = useSteps();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const preview = useQrPreview(data.base, language);
    const base = data.base;

    return (
        <Card title={t('directBooking.qr.title')} testId="direct-qr">
            <div className="space-y-4">
                <p className="text-sm text-muted">{t('directBooking.qr.intro')}</p>
                <LanguagePicker value={language} onChange={setLanguage} name="qr-language" />
                <div className="flex flex-col gap-6 sm:flex-row sm:items-start">
                    <div className="flex h-44 w-44 shrink-0 items-center justify-center rounded-card border border-line bg-white p-2">
                        {preview !== undefined ? <img src={preview} alt={t('directBooking.qr.previewAlt', { name: data.name })} className="h-full w-full" data-testid="direct-qr-preview" /> : <Loading />}
                    </div>
                    <div className="space-y-3">
                        <ProtectedDownload path={`${base}/card.pdf?locale=${language}`} fallbackName={`cartoncino-${language}.pdf`} label={t('directBooking.qr.card')} testId="direct-qr-card" />
                        <ProtectedDownload path={`${base}/qr.png?locale=${language}`} fallbackName={`qr-${language}.png`} label={t('directBooking.qr.png')} testId="direct-qr-png" />
                        <ProtectedDownload path={`${base}/qr.svg?locale=${language}`} fallbackName={`qr-${language}.svg`} label={t('directBooking.qr.svg')} testId="direct-qr-svg" />
                    </div>
                </div>
                <Steps steps={steps('directBooking.qr.steps')} />
                <CopyField label={t('directBooking.guide.linkFor')} value={data.links[language].qr} testId="direct-qr-link" />
            </div>
        </Card>
    );
}

/** Guida ufficiale di Google sui link delle attività locali (consultata il 09/11/2026, ADR-0022). */
export const GOOGLE_BOOKING_LINKS_GUIDE = 'https://support.google.com/business/answer/6218037?hl=it';

/** Elenco di passi tradotto (array nelle chiavi di traduzione). */
function useSteps(): (key: string) => string[] {
    const { t } = useTranslation();

    return (key: string) => {
        const value: unknown = t(key, { returnObjects: true });

        return Array.isArray(value) ? value.filter((step): step is string => typeof step === 'string') : [];
    };
}

function Destination({ id, title, children }: { id: string; title: string; children: ReactNode }) {
    return (
        <details className="group rounded-card border border-line bg-surface" data-testid={`direct-guide-${id}`}>
            <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-medium text-ink group-open:border-b group-open:border-line [&::-webkit-details-marker]:hidden">
                {title}
                <span aria-hidden="true" className="text-muted transition group-open:rotate-180">
                    ▾
                </span>
            </summary>
            <div className="space-y-4 px-4 py-4">{children}</div>
        </details>
    );
}

function SubTitle({ children }: { children: ReactNode }) {
    return <h4 className="text-sm font-semibold text-ink">{children}</h4>;
}

function Note({ children }: { children: ReactNode }) {
    return <p className="text-sm text-muted">{children}</p>;
}

/** 10.4: istruzioni per destinazione, con il link giusto (provenienza) e lo schema dei passi. */
function GuideSection({ data }: { data: DirectTarget }) {
    const { t } = useTranslation();
    const steps = useSteps();
    const [language, setLanguage] = useState<GuestLanguage>('it');
    const links = data.links[language];
    const linkFor = (source: DirectSource, id: string) => <CopyField label={t('directBooking.guide.linkFor')} value={links[source]} testId={`direct-guide-${id}-link`} />;

    return (
        <Card title={t('directBooking.guide.title')} testId="direct-guide">
            <div className="space-y-4">
                <p className="text-sm text-muted">{t('directBooking.guide.intro')}</p>
                <LanguagePicker value={language} onChange={setLanguage} name="guide-language" />
                <Alert tone="warning" testId="direct-guide-ota-warning">
                    {t('directBooking.guide.otaWarning')}
                </Alert>

                <div className="space-y-3">
                    <Destination id="wordpress" title={t('directBooking.guide.wordpress.title')}>
                        <Note>{t('directBooking.guide.wordpress.intro')}</Note>
                        <SubTitle>{t('directBooking.guide.wordpress.buttonTitle')}</SubTitle>
                        <Steps steps={steps('directBooking.guide.wordpress.buttonSteps')} />
                        <SubTitle>{t('directBooking.guide.wordpress.linkTitle')}</SubTitle>
                        <Steps steps={steps('directBooking.guide.wordpress.linkSteps')} />
                        {linkFor('sito', 'wordpress')}
                        <Note>{t('directBooking.guide.wordpress.note')}</Note>
                    </Destination>

                    <Destination id="wix" title={t('directBooking.guide.wix.title')}>
                        <Steps steps={steps('directBooking.guide.wix.steps')} />
                    </Destination>

                    <Destination id="squarespace" title={t('directBooking.guide.squarespace.title')}>
                        <Steps steps={steps('directBooking.guide.squarespace.steps')} />
                        <Note>{t('directBooking.guide.squarespace.note')}</Note>
                    </Destination>

                    <Destination id="jimdo" title={t('directBooking.guide.jimdo.title')}>
                        <Steps steps={steps('directBooking.guide.jimdo.steps')} />
                        {linkFor('sito', 'jimdo')}
                    </Destination>

                    <Destination id="google" title={t('directBooking.guide.google.title')}>
                        <Steps steps={steps('directBooking.guide.google.steps')} />
                        {linkFor('google', 'google')}
                        <Note>
                            {t('directBooking.guide.google.source')}{' '}
                            <a href={GOOGLE_BOOKING_LINKS_GUIDE} target="_blank" rel="noopener noreferrer" className="font-medium text-brand-700 underline">
                                {t('directBooking.guide.google.sourceLink')}
                            </a>
                        </Note>
                        <Alert tone="info" testId="direct-guide-google-uncertain">
                            {t('directBooking.guide.google.uncertain')}
                        </Alert>
                    </Destination>

                    <Destination id="instagram" title={t('directBooking.guide.instagram.title')}>
                        <Steps steps={steps('directBooking.guide.instagram.steps')} />
                        {linkFor('instagram', 'instagram')}
                    </Destination>

                    <Destination id="facebook" title={t('directBooking.guide.facebook.title')}>
                        <Steps steps={steps('directBooking.guide.facebook.steps')} />
                        {linkFor('facebook', 'facebook')}
                    </Destination>

                    <Destination id="whatsapp" title={t('directBooking.guide.whatsapp.title')}>
                        <Note>{t('directBooking.guide.whatsapp.intro')}</Note>
                        <CopyField
                            label={t('directBooking.guide.whatsapp.messageLabel')}
                            value={t(`directBooking.guide.whatsapp.message.${language}`, { link: links.whatsapp })}
                            multiline
                            testId="direct-guide-whatsapp-message"
                        />
                        <Steps steps={steps('directBooking.guide.whatsapp.steps')} />
                    </Destination>

                    <Destination id="email" title={t('directBooking.guide.email.title')}>
                        <CopyField
                            label={t('directBooking.guide.email.signatureLabel')}
                            value={t(`directBooking.guide.email.signature.${language}`, { link: links.email })}
                            testId="direct-guide-email-signature"
                        />
                        <Steps steps={steps('directBooking.guide.email.steps')} />
                    </Destination>
                </div>
            </div>
        </Card>
    );
}

<?php

use App\Http\Controllers\Api\V1\Admin\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Admin\Auth\LoginController;
use App\Http\Controllers\Api\V1\Admin\Auth\MfaSetupController;
use App\Http\Controllers\Api\V1\Admin\Auth\MfaVerifyController;
use App\Http\Controllers\Api\V1\Admin\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Admin\Auth\SessionController;
use App\Http\Controllers\Api\V1\Admin\Auth\TrustedDeviceController;
use App\Http\Controllers\Api\V1\Admin\BlockController;
use App\Http\Controllers\Api\V1\Admin\CalendarController;
use App\Http\Controllers\Api\V1\Admin\ConflictController;
use App\Http\Controllers\Api\V1\Admin\DirectBookingController;
use App\Http\Controllers\Api\V1\Admin\DisputeController;
use App\Http\Controllers\Api\V1\Admin\ExternalCalendarController;
use App\Http\Controllers\Api\V1\Admin\GuestPrivacyController;
use App\Http\Controllers\Api\V1\Admin\IcsFeedController;
use App\Http\Controllers\Api\V1\Admin\MeController;
use App\Http\Controllers\Api\V1\Admin\MetricsController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformAdminController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformClientController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformDpaController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformInvitationController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformSessionController;
use App\Http\Controllers\Api\V1\Admin\Platform\PlatformSummaryController;
use App\Http\Controllers\Api\V1\Admin\PricePreviewController;
use App\Http\Controllers\Api\V1\Admin\PropertyController;
use App\Http\Controllers\Api\V1\Admin\QuoteController;
use App\Http\Controllers\Api\V1\Admin\RatePlanController;
use App\Http\Controllers\Api\V1\Admin\RefundController;
use App\Http\Controllers\Api\V1\Admin\ReservationController;
use App\Http\Controllers\Api\V1\Admin\StripeAccountController;
use App\Http\Controllers\Api\V1\Admin\SupportAccessController;
use App\Http\Controllers\Api\V1\Admin\TenantOffboardingController;
use App\Http\Controllers\Api\V1\Admin\UnitController;
use App\Http\Controllers\Api\V1\Admin\UnitPhotoController;
use App\Http\Controllers\Api\V1\Public\PropertyController as PublicPropertyController;
use App\Http\Controllers\Api\V1\Public\QuoteController as PublicQuoteController;
use App\Http\Controllers\Api\V1\Public\ReservationController as PublicReservationController;
use App\Http\Controllers\Api\V1\Public\TenantPageController as PublicTenantPageController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Slug dei clienti nell'area della piattaforma (ADR-0023 punto 3): stesso formato di TenantProvisioning.
Route::pattern('slug', '[a-z0-9]([a-z0-9-]{1,61}[a-z0-9])?');

// Identificativi UUID nei percorsi: un valore diverso non trova la rotta (404) e non arriva mai al database.
foreach (['property', 'unit', 'photo', 'season', 'reservation', 'block', 'refund', 'quote', 'guest', 'export', 'feed', 'grant', 'device'] as $parameter) {
    Route::pattern($parameter, '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
}

/*
 * API v1 (07). Prefisso /api/v1 da bootstrap/app.php.
 *
 * Pannello: Sanctum SPA (cookie + CSRF). Le rotte di autenticazione stanno sotto /admin/auth;
 * tutte le altre rotte admin richiedono sessione valida, MFA verificata e contesto tenant.
 */
Route::prefix('admin')->middleware(EnsureFrontendRequestsAreStateful::class)->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('login', LoginController::class)->name('admin.auth.login');
        // Password dimenticata (6.11, ADR-0016): senza sessione; la reimpostazione non apre la sessione.
        Route::post('password/forgot', [PasswordController::class, 'forgot'])->name('admin.auth.password.forgot');
        Route::post('password/reset', [PasswordController::class, 'reset'])->name('admin.auth.password.reset');
        // Invito del gestore (11.3, ADR-0023): come la reimpostazione, senza sessione e senza aprirla.
        Route::post('invitation/accept', [InvitationController::class, 'accept'])->name('admin.auth.invitation.accept');

        Route::middleware(['auth:sanctum', 'panel.fresh'])->group(function (): void {
            Route::get('session', [SessionController::class, 'show'])->name('admin.auth.session');
            Route::post('logout', [SessionController::class, 'destroy'])->name('admin.auth.logout');
            Route::get('mfa/setup', [MfaSetupController::class, 'show'])->name('admin.auth.mfa.setup');
            Route::post('mfa/setup', [MfaSetupController::class, 'store'])->name('admin.auth.mfa.confirm');
            Route::post('mfa/verify', MfaVerifyController::class)->name('admin.auth.mfa.verify');

            Route::post('confirm-password', [SessionController::class, 'confirmPassword'])
                ->middleware('mfa')
                ->name('admin.auth.confirm-password');
            Route::post('password', [PasswordController::class, 'change'])
                ->middleware('mfa')
                ->name('admin.auth.password.change');
            // Dispositivi ricordati per la MFA (ADR-0026), dalla pagina Account.
            Route::middleware('mfa')->group(function (): void {
                Route::get('devices', [TrustedDeviceController::class, 'index'])->name('admin.auth.devices.index');
                Route::post('devices/revoke-all', [TrustedDeviceController::class, 'revokeAll'])->name('admin.auth.devices.revoke-all');
                Route::post('devices/{device}/revoke', [TrustedDeviceController::class, 'revoke'])->name('admin.auth.devices.revoke');
            });
        });
    });

    // Area della piattaforma (11.1, ADR-0023): solo amministratori della piattaforma (404 per chiunque
    // altro), MFA verificata, nessun contesto di tenant. Le azioni chiedono la password confermata.
    Route::prefix('platform')->middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'platform.admin', 'throttle:admin'])->group(function (): void {
        Route::get('session', PlatformSessionController::class)->name('admin.platform.session');
        Route::get('summary', PlatformSummaryController::class)->name('admin.platform.summary');
        Route::get('clients', [PlatformClientController::class, 'index'])->name('admin.platform.clients.index');
        Route::get('clients/{slug}', [PlatformClientController::class, 'show'])->name('admin.platform.clients.show');
        Route::get('slug-availability', [PlatformClientController::class, 'slugAvailability'])->name('admin.platform.slug-availability');
        Route::post('clients', [PlatformClientController::class, 'store'])->middleware(['reauth', 'idempotent'])->name('admin.platform.clients.store');
        Route::post('clients/{slug}/invitation', [PlatformInvitationController::class, 'resend'])->middleware(['reauth', 'idempotent'])->name('admin.platform.invitation.resend');
        Route::post('clients/{slug}/invitation/revoke', [PlatformInvitationController::class, 'revoke'])->middleware(['reauth', 'idempotent'])->name('admin.platform.invitation.revoke');
        Route::post('clients/{slug}/dpa', PlatformDpaController::class)->middleware(['reauth', 'idempotent'])->name('admin.platform.dpa');
        Route::get('clients/{slug}/invitation/link', [PlatformInvitationController::class, 'link'])->middleware('reauth')->name('admin.platform.invitation.link');
        // 12.8 Amministratori della piattaforma (ADR-0024).
        Route::get('admins', [PlatformAdminController::class, 'index'])->name('admin.platform.admins.index');
        Route::post('admins', [PlatformAdminController::class, 'store'])->middleware(['reauth', 'idempotent'])->name('admin.platform.admins.store');
        Route::post('admins/{userId}/invitation', [PlatformAdminController::class, 'resend'])->whereUuid('userId')->middleware(['reauth', 'idempotent'])->name('admin.platform.admins.resend');
        Route::get('admins/{userId}/invitation/link', [PlatformAdminController::class, 'link'])->whereUuid('userId')->middleware('reauth')->name('admin.platform.admins.link');
        Route::post('admins/{userId}/revoke', [PlatformAdminController::class, 'destroy'])->whereUuid('userId')->middleware(['reauth', 'idempotent'])->name('admin.platform.admins.destroy');
    });

    // L'Idempotency-Key (07, I9) precede il middleware tenant: la risposta si salva dopo il commit.
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'idempotent', 'tenant', 'tenant.writable'])->group(function (): void {
        Route::post('properties/{property}/publish', [PropertyController::class, 'publish'])->name('admin.properties.publish');

        Route::post('reservations', [ReservationController::class, 'store'])->name('admin.reservations.store');
        Route::post('reservations/{reservation}/approve', [ReservationController::class, 'approve'])->name('admin.reservations.approve');
        Route::post('reservations/{reservation}/reject', [ReservationController::class, 'reject'])->name('admin.reservations.reject');
        Route::post('reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->middleware('owner')->name('admin.reservations.cancel');
        Route::post('reservations/{reservation}/release-dates', [ReservationController::class, 'releaseDates'])->middleware('owner')->name('admin.reservations.release-dates');
        Route::post('reservations/{reservation}/offline-payments', [ReservationController::class, 'offlinePayment'])->middleware('owner')->name('admin.reservations.offline-payments');
        Route::post('units/{unit}/blocks', [BlockController::class, 'store'])->name('admin.units.blocks.store');
        Route::post('refunds/{refund}/retry', [RefundController::class, 'retry'])->middleware('reauth')->middleware('owner')->name('admin.refunds.retry');
        Route::post('refunds/{refund}/mark-offline', [RefundController::class, 'markOffline'])->middleware('reauth')->middleware('owner')->name('admin.refunds.mark-offline');
        // Anonimizzazione dell'ospite (09, 6.3): irreversibile, con ri-autenticazione (ADR-0014).
        Route::post('guests/{guest}/erase', [GuestPrivacyController::class, 'erase'])->middleware('reauth')->name('admin.guests.erase');
        Route::post('quotes', [QuoteController::class, 'store'])->name('admin.quotes.store');
        Route::post('quotes/{quote}/send', [QuoteController::class, 'send'])->name('admin.quotes.send');
        Route::post('quotes/{quote}/revoke', [QuoteController::class, 'revoke'])->name('admin.quotes.revoke');

        // POST che cambiano lo stato di conflitti, eventi esterni, feed, uscita del cliente e accessi di
        // supporto: Idempotency-Key obbligatoria come per le altre (07, verifica pre-pilota).
        Route::post('external-events/{event}/remove', [ExternalCalendarController::class, 'removeEvent'])->name('admin.external-events.remove');
        Route::post('ics-feeds/{feed}/rotate', [IcsFeedController::class, 'rotate'])->name('admin.ics-feeds.rotate');
        Route::post('conflicts/{conflict}/investigate', [ConflictController::class, 'investigate'])->name('admin.conflicts.investigate');
        Route::post('conflicts/{conflict}/resolve', [ConflictController::class, 'resolve'])->name('admin.conflicts.resolve');
        Route::post('conflicts/{conflict}/ignore', [ConflictController::class, 'ignore'])->name('admin.conflicts.ignore');
        Route::post('external-events/{event}/not-echo', [ConflictController::class, 'notAnEcho'])->name('admin.external-events.not-echo');
        Route::post('tenant/offboarding/start', [TenantOffboardingController::class, 'start'])->middleware('reauth')->middleware('owner')->name('admin.tenant.offboarding.start');
        Route::post('tenant/offboarding/channels/{feed}/confirm-removed', [TenantOffboardingController::class, 'confirmRemoved'])->middleware('reauth')->middleware('owner')->name('admin.tenant.offboarding.confirm-removed');
        Route::post('support-access/{grant}/revoke', [SupportAccessController::class, 'revoke'])->middleware('reauth')->middleware('owner')->name('admin.support-access.revoke');

        // POST che creano risorse di configurazione (ADR-0020, issue #99): Idempotency-Key obbligatoria.
        Route::post('properties', [PropertyController::class, 'store'])->name('admin.properties.store');
        Route::post('properties/{property}/units', [UnitController::class, 'store'])->name('admin.units.store');
        Route::post('units/{unit}/photos', [UnitPhotoController::class, 'store'])->name('admin.units.photos.store');
        Route::post('units/{unit}/seasons', [RatePlanController::class, 'storeSeason'])->name('admin.units.seasons.store');
        Route::post('units/{unit}/calendar-checklist/confirm', [ExternalCalendarController::class, 'confirmChecklist'])->name('admin.units.calendar-checklist.confirm');
        Route::post('units/{unit}/ics-feeds', [IcsFeedController::class, 'store'])->name('admin.units.ics-feeds.store');
        Route::post('tenant/export', [TenantOffboardingController::class, 'export'])->middleware('reauth')->middleware('owner')->name('admin.tenant.export');
    });

    // Chiamate al servizio di pagamento fuori transazione (05): il servizio apre i propri passi.
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'idempotent', 'tenant:panel,steps', 'tenant.writable'])->group(function (): void {
        Route::post('reservations/{reservation}/recovery-link', [ReservationController::class, 'recoveryLink'])->middleware('owner')->name('admin.reservations.recovery-link');
    });

    // Calendari importati (5.6): download con SafeHttpFetcher fuori transazione, il servizio apre i propri passi.
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'idempotent', 'tenant:panel,steps', 'tenant.writable'])->group(function (): void {
        Route::post('units/{unit}/external-calendars', [ExternalCalendarController::class, 'store'])->name('admin.units.external-calendars.store');
        Route::post('external-calendars/{calendar}/sync-now', [ExternalCalendarController::class, 'syncNow'])->name('admin.external-calendars.sync-now');
    });
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'tenant:panel,steps', 'tenant.writable'])->group(function (): void {
        Route::patch('external-calendars/{calendar}', [ExternalCalendarController::class, 'update'])->name('admin.external-calendars.update');
    });

    // Collegamento Stripe (4.1): letture e link di onboarding con chiamate a Stripe fuori transazione.
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'tenant:panel,steps', 'tenant.writable'])->group(function (): void {
        Route::get('stripe/account', [StripeAccountController::class, 'show'])->middleware('owner')->name('admin.stripe.account');
    });
    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'idempotent', 'tenant:panel,steps', 'tenant.writable'])->group(function (): void {
        Route::post('stripe/onboarding-link', [StripeAccountController::class, 'onboardingLink'])->middleware('reauth')->middleware('owner')->name('admin.stripe.onboarding-link');
    });

    Route::middleware(['auth:sanctum', 'panel.fresh', 'mfa', 'support', 'throttle:admin', 'tenant', 'tenant.writable'])->group(function (): void {
        Route::get('me', MeController::class)->name('admin.me');
        Route::get('properties', [PropertyController::class, 'index'])->name('admin.properties.index');
        Route::get('properties/{property}', [PropertyController::class, 'show'])->name('admin.properties.show');
        // Prenotazioni dirette (10.1–10.5, ADR-0022): link, vista incorporata, QR e cartoncino.
        Route::get('properties/{property}/direct-booking', [DirectBookingController::class, 'show'])->name('admin.properties.direct-booking');
        // Pagina del gestore con tutte le strutture (11.5, ADR-0023).
        Route::get('direct-booking/tenant', [DirectBookingController::class, 'tenant'])->name('admin.direct-booking.tenant');
        Route::get('direct-booking/tenant/qr.{format}', [DirectBookingController::class, 'tenantQr'])->whereIn('format', ['png', 'svg'])->name('admin.direct-booking.tenant.qr');
        Route::get('direct-booking/tenant/card.pdf', [DirectBookingController::class, 'tenantCard'])->name('admin.direct-booking.tenant.card');
        Route::get('properties/{property}/direct-booking/qr.{format}', [DirectBookingController::class, 'qr'])->whereIn('format', ['png', 'svg'])->name('admin.properties.direct-booking.qr');
        Route::get('properties/{property}/direct-booking/card.pdf', [DirectBookingController::class, 'card'])->name('admin.properties.direct-booking.card');
        Route::patch('properties/{property}', [PropertyController::class, 'update'])->name('admin.properties.update');

        Route::get('properties/{property}/units', [UnitController::class, 'index'])->name('admin.units.index');
        Route::get('units/{unit}', [UnitController::class, 'show'])->name('admin.units.show');
        Route::patch('units/{unit}', [UnitController::class, 'update'])->name('admin.units.update');
        Route::patch('units/{unit}/sales', [UnitController::class, 'sales'])->name('admin.units.sales');

        Route::get('units/{unit}/photos', [UnitPhotoController::class, 'index'])->name('admin.units.photos.index');
        Route::put('units/{unit}/photos/order', [UnitPhotoController::class, 'reorder'])->name('admin.units.photos.order');
        Route::delete('units/{unit}/photos/{photo}', [UnitPhotoController::class, 'destroy'])->name('admin.units.photos.destroy');

        Route::get('units/{unit}/rate-plan', [RatePlanController::class, 'show'])->name('admin.units.rate-plan.show');
        Route::patch('units/{unit}/rate-plan', [RatePlanController::class, 'update'])->name('admin.units.rate-plan.update');
        Route::get('units/{unit}/seasons', [RatePlanController::class, 'seasons'])->name('admin.units.seasons.index');
        Route::patch('units/{unit}/seasons/{season}', [RatePlanController::class, 'updateSeason'])->name('admin.units.seasons.update');
        Route::delete('units/{unit}/seasons/{season}', [RatePlanController::class, 'destroySeason'])->name('admin.units.seasons.destroy');
        Route::post('units/{unit}/price-preview', PricePreviewController::class)->name('admin.units.price-preview');
        Route::post('reservations/{reservation}/modify-preview', [ReservationController::class, 'previewModify'])->name('admin.reservations.modify-preview');

        Route::get('calendar', CalendarController::class)->name('admin.calendar');
        Route::delete('units/{unit}/blocks/{block}', [BlockController::class, 'destroy'])->name('admin.units.blocks.destroy');
        Route::get('reservations', [ReservationController::class, 'index'])->name('admin.reservations.index');
        Route::get('reservations/{reservation}', [ReservationController::class, 'show'])->name('admin.reservations.show');
        Route::patch('reservations/{reservation}', [ReservationController::class, 'update'])->name('admin.reservations.update');
        Route::get('refunds', [RefundController::class, 'index'])->middleware('owner')->name('admin.refunds.index');
        Route::get('disputes', [DisputeController::class, 'index'])->middleware('owner')->name('admin.disputes.index');

        Route::get('units/{unit}/external-calendars', [ExternalCalendarController::class, 'index'])->name('admin.units.external-calendars.index');
        Route::delete('external-calendars/{calendar}', [ExternalCalendarController::class, 'destroy'])->name('admin.external-calendars.destroy');
        Route::get('external-calendars/{calendar}/runs', [ExternalCalendarController::class, 'runs'])->name('admin.external-calendars.runs');
        Route::get('units/{unit}/calendar-checklist', [ExternalCalendarController::class, 'checklist'])->name('admin.units.calendar-checklist');

        Route::get('units/{unit}/ics-feeds', [IcsFeedController::class, 'index'])->name('admin.units.ics-feeds.index');

        Route::get('conflicts', [ConflictController::class, 'index'])->name('admin.conflicts.index');

        Route::get('quotes', [QuoteController::class, 'index'])->name('admin.quotes.index');

        // Metriche ed export CSV (6.2).
        Route::get('metrics', [MetricsController::class, 'metrics'])->name('admin.metrics');
        // Export con dati personali (08 "export completo", 6.7): password confermata negli ultimi 15 minuti.
        Route::get('guests/{guest}/export', [GuestPrivacyController::class, 'export'])->middleware('reauth')->middleware('owner')->name('admin.guests.export');
        Route::get('exports/reservations.csv', [MetricsController::class, 'reservationsCsv'])->middleware('reauth')->middleware('owner')->name('admin.exports.reservations');

        // Uscita del cliente (7.1; 06, 09, ADR-0018).
        Route::get('tenant/offboarding', [TenantOffboardingController::class, 'show'])->middleware('owner')->name('admin.tenant.offboarding');
        Route::get('tenant/exports', [TenantOffboardingController::class, 'exports'])->middleware('owner')->name('admin.tenant.exports');
        Route::get('tenant/exports/{export}/download', [TenantOffboardingController::class, 'download'])->middleware(['signed:relative', 'reauth'])->middleware('owner')->name('admin.tenant.exports.download');
        Route::get('quotes/{quote}', [QuoteController::class, 'show'])->name('admin.quotes.show');

        // Accessi di supporto (7.5; 08, ADR-0018): elenco visibile al gestore e revoca.
        Route::get('support-access', [SupportAccessController::class, 'index'])->middleware('owner')->name('admin.support-access.index');
    });
});

// Preventivo dalla pagina ospite /q/{token} (07, 5.7): tenant dal token; accettazione con
// Idempotency-Key, limite per IP ed email e passi fuori transazione (sessione di pagamento, 05). Registrate prima di public/{t}/{p}:
// un token di sole minuscole e cifre corrisponderebbe anche a quelle rotte.
Route::prefix('public/quotes/{token}')->where(['token' => '[A-Za-z0-9_-]{43}'])->middleware(['guest.locale'])->group(function (): void {
    Route::get('/', [PublicQuoteController::class, 'show'])
        ->middleware(['throttle:public-read', 'tenant:quote'])
        ->name('public.quotes.show');
    Route::post('accept', [PublicQuoteController::class, 'accept'])
        ->middleware(['throttle:public-booking', 'idempotent', 'tenant:quote,steps'])
        ->name('public.quotes.accept');
});

/*
 * API pubblica (07): nessuna autenticazione, tenant dallo slug nel percorso, lingua da locale o
 * Accept-Language, 120 richieste al minuto per IP.
 */
Route::prefix('public/{tenantSlug}/{propertySlug}')
    ->where(['tenantSlug' => '[a-z0-9-]{1,63}', 'propertySlug' => '[a-z0-9-]{1,100}'])
    ->middleware(['guest.locale'])
    ->group(function (): void {
        Route::middleware(['throttle:public-read', 'tenant:public', 'public.origin'])->group(function (): void {
            Route::get('/', [PublicPropertyController::class, 'show'])->name('public.property.show');
            Route::get('availability', [PublicPropertyController::class, 'availability'])->name('public.property.availability');
            Route::post('quote-price', [PublicPropertyController::class, 'quotePrice'])->name('public.property.quote-price');
        });

        // Avvio della prenotazione (07): Idempotency-Key, limite per IP ed email, passi fuori
        // transazione (la sessione di pagamento si apre fuori, 05).
        Route::post('reservations', [PublicReservationController::class, 'store'])
            ->middleware(['throttle:public-booking', 'idempotent', 'tenant:public,steps', 'public.origin'])
            ->name('public.reservations.store');
    });

// Pagina del gestore (07, 11.5, ADR-0023): strutture pubblicate del tenant con "prezzo da".
Route::get('public/{tenantSlug}', [PublicTenantPageController::class, 'show'])
    ->where('tenantSlug', '[a-z0-9-]{1,63}')
    ->middleware(['guest.locale', 'throttle:public-read', 'tenant:public', 'public.origin'])
    ->name('public.tenant.show');

// Stato della prenotazione per la pagina di ritorno (07): tenant da codice e token.
Route::get('public/reservations/{code}', [PublicReservationController::class, 'show'])
    ->where('code', '[A-Z0-9]{8}')
    ->middleware(['throttle:public-read', 'guest.locale', 'tenant:reservation'])
    ->name('public.reservations.show');

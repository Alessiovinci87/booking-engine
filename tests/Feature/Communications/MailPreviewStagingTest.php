<?php

use App\Domain\Communications\MailPreviewBox;
use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\Outbox\SendReservationEmail;
use App\Domain\Tenancy\Models\OutboxMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/*
 * Staging dimostrativo (ADR-0021): la casella di anteprima /dev/mail è attiva solo con
 * APP_ENV=staging e MAIL_PREVIEW_STAGING=true. I messaggi stanno in uno store della cache condiviso tra
 * web e worker (Redis; qui "array"), non sul disco del worker. La pagina è riservata a un OWNER con
 * MFA verificata nella sessione: chiunque altro riceve 404. In produzione la casella resta spenta.
 */

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    $this->fx = bookableTenant('INSTANT');
    $this->reservation = reservationIn($this->fx, ReservationStatus::CONFIRMED);
    $this->previewDir = storage_path('framework/testing/mail-preview-'.substr(uuid7(), -8));
    Cache::store('array')->flush();
    config([
        'mail.preview.path' => $this->previewDir,
        'mail.preview.store' => 'array',
        'mail.preview.staging' => true,
        'mail.default' => 'log',
    ]);
    app('mail.manager')->forgetMailers();
    app()->forgetInstance(MailPreviewBox::class);
});
afterEach(function () {
    Carbon::setTestNow();
    app()->detectEnvironment(fn () => 'testing');
    app()->forgetInstance(MailPreviewBox::class);
});

function deliverStagingEmail(array $fx, string $type): void
{
    inTenant($fx['tenant'], fn () => app(SendReservationEmail::class)->handle(OutboxMessage::query()->where('type', $type)->sole()));
}

it('staging con MAIL_PREVIEW_STAGING: i messaggi vanno nello store della cache, non sul disco', function () {
    app()->detectEnvironment(fn () => 'staging');
    deliverStagingEmail($this->fx, 'reservation.confirmed');

    $messages = app(MailPreviewBox::class)->all();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['to'])->toBe(['ada@example.test'])
        ->and($messages[0]['text'])->toContain($this->reservation->code)
        ->and(app(MailPreviewBox::class)->find($messages[0]['id']))->toBe($messages[0])
        ->and(is_dir($this->previewDir))->toBeFalse();

    app(MailPreviewBox::class)->clear();
    expect(app(MailPreviewBox::class)->all())->toBe([]);
});

it('staging senza MAIL_PREVIEW_STAGING e produzione: casella spenta, nessun messaggio salvato', function (string $environment, bool $flag) {
    config(['mail.preview.staging' => $flag]);
    app()->detectEnvironment(fn () => $environment);
    deliverStagingEmail($this->fx, 'reservation.confirmed');

    expect(app(MailPreviewBox::class)->enabled())->toBeFalse()
        ->and(app(MailPreviewBox::class)->all())->toBe([]);
})->with([
    'staging senza variabile' => ['staging', false],
    'produzione' => ['production', true],
]);

it('/dev/mail in staging: solo un OWNER con MFA verificata, tutti gli altri 404', function () {
    app()->detectEnvironment(fn () => 'staging');
    deliverStagingEmail($this->fx, 'reservation.confirmed');
    $id = app(MailPreviewBox::class)->all()[0]['id'];

    // Senza sessione.
    $this->get('/dev/mail')->assertNotFound();

    // MFA non verificata nella sessione.
    $owner = panelUser($this->fx['tenant']);
    actingAsPanelUser($this, $owner['user'], mfaVerified: false);
    $this->get('/dev/mail')->assertNotFound();

    // Ruolo diverso da OWNER.
    $staff = panelUser($this->fx['tenant'], role: 'STAFF');
    actingAsPanelUser($this, $staff['user']);
    $this->get('/dev/mail')->assertNotFound();

    // OWNER con MFA verificata.
    actingAsPanelUser($this, $owner['user']);
    $this->get('/dev/mail')->assertOk()->assertSee('ada@example.test');
    $this->get("/dev/mail/{$id}")->assertOk()->assertSee($this->reservation->code);
});

it('/dev/mail in produzione: 404 anche per un OWNER con MFA verificata', function () {
    app()->detectEnvironment(fn () => 'production');
    $owner = panelUser($this->fx['tenant']);
    actingAsPanelUser($this, $owner['user']);

    $this->get('/dev/mail')->assertNotFound();
});

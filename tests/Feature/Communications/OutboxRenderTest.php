<?php

use App\Domain\Reservations\Enums\ReservationStatus;
use App\Domain\Reservations\Outbox\ReservationEmail;
use App\Domain\Reservations\Outbox\SendReservationEmail;
use App\Domain\Tenancy\Models\OutboxMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * Verifica pre-pilota (8k, regola 12 di CLAUDE.md): ogni email dell'outbox, resa davvero dal suo
 * gestore in italiano e in inglese, ha oggetto e testo senza segnaposto rimasti (":code"), senza chiavi
 * di traduzione grezze ("emails.") e nella lingua giusta. Controllo statico in più: ogni segnaposto dei
 * testi IT/EN è tra quelli che il gestore del tipo sostituisce.
 */

/** Segnaposto che ciascun gestore sostituisce (letti dai gestori: app/Domain/<Area>/Outbox). */
const OUTBOX_REPLACEMENTS = [
    'reservation' => ['code', 'property', 'unit', 'check_in', 'check_out', 'amount', 'guest'],
    'calendar' => ['check_in', 'check_out', 'source', 'unit', 'property'],
    'quote' => ['property', 'unit', 'check_in', 'check_out', 'amount', 'expires_at', 'timezone'],
];

function outboxLangKey(string $type): string
{
    return str_starts_with($type, 'reservation.') ? substr($type, strlen('reservation.')) : str_replace('.', '_', $type);
}

function renderedLeftovers(string $text): array
{
    preg_match_all('/(?<![\w:\/]):[a-z_]{3,}\b|\bemails\.[a-z_.]+/u', $text, $matches);

    return $matches[0];
}

beforeEach(function () {
    Carbon::setTestNow('2027-06-01 10:00:00');
    // Capture fallita: lo stato in cui partono tutti i tipi, compreso il promemoria (che altrimenti si salta).
    $this->fx = bookableTenant('REQUEST');
    $this->reservation = reservationIn($this->fx, ReservationStatus::CAPTURE_FAILED);
});
afterEach(fn () => Carbon::setTestNow());

it('ogni email della prenotazione si rende in IT e EN senza segnaposto né chiavi rimasti', function (string $locale) {
    $types = array_keys(array_filter(config('outbox.handlers'), fn (string $handler) => $handler === SendReservationEmail::class));
    expect($types)->toHaveCount(19);

    inTenant($this->fx['tenant'], fn () => DB::table('reservations')->where('id', $this->reservation->id)->update(['guest_locale' => $locale]));
    $problems = [];

    foreach ($types as $type) {
        Mail::fake();

        inTenant($this->fx['tenant'], function () use ($type) {
            $id = uuid7();
            DB::table('outbox_messages')->insert([
                'id' => $id, 'tenant_id' => $this->fx['tenant'], 'type' => $type, 'dedupe_key' => 'render:'.$id,
                'payload' => json_encode(['reservation_id' => $this->reservation->id]), 'status' => 'PENDING',
                'available_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(SendReservationEmail::class)->handle(OutboxMessage::query()->findOrFail($id));
        });

        $sent = Mail::sent(ReservationEmail::class);

        if ($sent->count() !== 1) {
            $problems[] = "{$type}: {$sent->count()} email";

            continue;
        }

        $mail = $sent->first();
        $text = $mail->subjectLine."\n".$mail->render();
        $manager = in_array($type, ['reservation.approval_requested', 'reservation.approval_expired_manager', 'reservation.confirmed_manager', 'reservation.capture_failed',
            'reservation.capture_failed_reminder', 'reservation.dispute_opened', 'reservation.refund_failed', 'reservation.refund_reversed'], true);
        $expected = $manager ? 'it' : $locale;

        if (($leftovers = renderedLeftovers($text)) !== []) {
            $problems[] = "{$type} ({$locale}): ".implode(', ', $leftovers);
        }

        // Lingua: il saluto è quello della lingua attesa (it "Buongiorno", en "Hello").
        if (! str_contains($text, (string) __('emails.greeting', [], $expected))) {
            $problems[] = "{$type} ({$locale}): saluto non in {$expected}";
        }
    }

    expect($problems)->toBe([]);
})->with(['it', 'en']);

it('ogni segnaposto dei testi IT/EN è sostituito dal gestore del suo tipo', function () {
    $problems = [];

    foreach (array_keys(config('outbox.handlers')) as $type) {
        $area = strtok($type, '.');

        if (! isset(OUTBOX_REPLACEMENTS[$area])) {
            continue; // account e offboarding: testi del pannello, coperti dai loro test.
        }

        foreach (['it', 'en'] as $locale) {
            $texts = require lang_path("{$locale}/emails.php");
            $entry = $texts[outboxLangKey($type)] ?? null;

            if (! is_array($entry)) {
                $problems[] = "{$type} ({$locale}): testo assente";

                continue;
            }

            preg_match_all('/:([a-z_]+)/', $entry['subject'].' '.implode(' ', $entry['lines']), $matches);

            foreach (array_diff(array_unique($matches[1]), OUTBOX_REPLACEMENTS[$area]) as $missing) {
                $problems[] = "{$type} ({$locale}): :{$missing} non sostituito";
            }
        }
    }

    expect($problems)->toBe([]);
});

<?php

namespace App\Domain\Tenancy\Platform;

use App\Domain\Tenancy\Database\DbRow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Riepilogo della piattaforma, pagina iniziale dell'area (12.9, ADR-0024): solo totali e stati.
 *
 * - Clienti per stato: *invitato* (cliente attivo, gestore senza MFA), *attivo* (gestore con MFA),
 *   *sospeso*, *in uscita*; i clienti chiusi non contano. Strutture pubblicate. Da app_platform_clients.
 * - Prenotazioni dirette confermate del mese e del mese precedente (mesi di calendario di Europe/Rome sulla
 *   data di conferma): numero e valore totale in centesimi, solo il totale della piattaforma.
 * - Avvisi per cliente (nome e slug, booleani e conteggi): Stripe non collegato, DPA mancante, invito in
 *   scadenza (aperto con meno di 24 ore o scaduto), calendari non sincronizzati, conflitti aperti.
 *
 * I conteggi vengono da app_platform_activity (SECURITY DEFINER, colonne solo numeriche): nessuna singola
 * prenotazione, nessun dato degli ospiti, nessuna email (nemmeno quella del gestore).
 */
final class PlatformSummary
{
    private const TIMEZONE = 'Europe/Rome';

    public function __construct(private readonly PlatformClients $clients) {}

    /** @return array<string, mixed> */
    public function build(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $monthStart = $now->setTimezone(self::TIMEZONE)->startOfMonth();
        $monthEnd = $monthStart->addMonth();
        $previousStart = $monthStart->subMonth();

        $activity = [];

        foreach (DB::select('select * from app_platform_activity(?, ?, ?)', [$monthStart->utc()->toIso8601ZuluString(), $monthEnd->utc()->toIso8601ZuluString(), $previousStart->utc()->toIso8601ZuluString()]) as $row) {
            $activity[(string) $row->tenant_id] = $row;
        }

        $states = ['invited' => 0, 'active' => 0, 'suspended' => 0, 'offboarding' => 0];
        $published = 0;
        $month = ['count' => 0, 'total_cents' => 0];
        $previous = ['count' => 0, 'total_cents' => 0];
        $alerts = [];

        foreach ($this->clients->all() as $client) {
            if ($client->status === 'CLOSED') {
                continue;
            }

            $row = $activity[$client->tenantId] ?? null;
            $month['count'] += $row === null ? 0 : DbRow::int($row, 'direct_month_count');
            $month['total_cents'] += $row === null ? 0 : DbRow::int($row, 'direct_month_cents');
            $previous['count'] += $row === null ? 0 : DbRow::int($row, 'direct_previous_count');
            $previous['total_cents'] += $row === null ? 0 : DbRow::int($row, 'direct_previous_cents');
            $published += $client->publishedProperties;

            $state = match ($client->status) {
                'SUSPENDED' => 'suspended',
                'OFFBOARDING' => 'offboarding',
                default => $client->ownerStatus === OwnerStatus::ACTIVE ? 'active' : 'invited',
            };
            $states[$state]++;

            $alert = [
                'slug' => $client->slug,
                'name' => $client->name,
                'stripe_missing' => ! $client->stripeConnected,
                'dpa_missing' => $client->dpaSignedAt === null,
                'invitation_expiring' => $this->invitationExpiring($client, $now),
                'calendars_unsynced' => $row === null ? 0 : DbRow::int($row, 'calendars_unsynced'),
                'conflicts_open' => $row === null ? 0 : DbRow::int($row, 'conflicts_open'),
            ];

            if ($alert['stripe_missing'] || $alert['dpa_missing'] || $alert['invitation_expiring'] || $alert['calendars_unsynced'] > 0 || $alert['conflicts_open'] > 0) {
                $alerts[] = $alert;
            }
        }

        return [
            'clients' => $states,
            'published_properties' => $published,
            'direct_bookings' => [
                'month' => ['month' => $monthStart->format('Y-m'), ...$month],
                'previous' => ['month' => $previousStart->format('Y-m'), ...$previous],
            ],
            'alerts' => $alerts,
        ];
    }

    private function invitationExpiring(PlatformClient $client, CarbonImmutable $now): bool
    {
        return match ($client->ownerStatus) {
            OwnerStatus::INVITE_EXPIRED => true,
            OwnerStatus::INVITED => $client->invitationExpiresAt !== null && $client->invitationExpiresAt->lessThan($now->addDay()),
            default => false,
        };
    }
}

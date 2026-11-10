<?php

/*
 * Area della piattaforma (11.2, ADR-0023 punto 2; 02 I5, I17): il codice dell'area non usa modelli o
 * servizi degli ospiti, delle prenotazioni, dei pagamenti o dei preventivi. L'elenco dei clienti passa
 * solo da app_platform_clients() con un elenco chiuso di campi.
 */

const PLATFORM_FORBIDDEN = [
    'App\Domain\Reservations',
    'App\Domain\Payments',
    'App\Domain\Quotes',
    'App\Domain\Calendar',
    'App\Domain\Privacy\GuestPrivacyService',
    'App\Domain\Privacy\PersonalData',
    'App\Domain\Privacy\PersonalDataRegistry',
];

arch('il dominio della piattaforma non usa dati di ospiti, prenotazioni o pagamenti')
    ->expect('App\Domain\Tenancy\Platform')
    ->not->toUse(PLATFORM_FORBIDDEN);

arch('i controller della piattaforma non usano dati di ospiti, prenotazioni o pagamenti')
    ->expect('App\Http\Controllers\Api\V1\Admin\Platform')
    ->not->toUse(PLATFORM_FORBIDDEN);

it('la funzione dell\'elenco clienti non nomina tabelle di ospiti, prenotazioni o pagamenti', function (string $migration) {
    $source = (string) file_get_contents(base_path('database/migrations/'.$migration.'.php'));

    foreach (['guests', 'reservations', 'payments', 'refunds', 'quotes', 'email', 'phone'] as $forbidden) {
        expect(preg_match('/\b'.$forbidden.'\b/', $source))->toBe(0, "La funzione dell'elenco clienti nomina «{$forbidden}»");
    }
})->with(['2027_05_13_000100_create_platform_clients_lookup', '2027_05_20_000100_create_tenant_invitations_table']);

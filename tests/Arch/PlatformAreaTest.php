<?php

/*
 * Area della piattaforma (11.2, ADR-0023 punto 2; 02 I5, I17): il codice dell'area non usa modelli o
 * servizi degli ospiti, delle prenotazioni, dei pagamenti o dei preventivi. L'elenco dei clienti passa
 * solo da app_platform_clients() con un elenco chiuso di campi; le funzioni della piattaforma si chiamano
 * solo da App\Domain\Tenancy\Platform (verifica di M12).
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
    // Percorso diretto, non base_path(): la suite Arch può girare da sola, senza l'avvio di Laravel.
    $path = dirname(__DIR__, 2).'/database/migrations/'.$migration.'.php';
    expect(is_file($path))->toBeTrue("Migration mancante: {$migration}");
    $source = (string) file_get_contents($path);

    foreach (['guests', 'reservations', 'payments', 'refunds', 'quotes', 'email', 'phone'] as $forbidden) {
        expect(preg_match('/\b'.$forbidden.'\b/', $source))->toBe(0, "La funzione dell'elenco clienti nomina «{$forbidden}»");
    }
})->with(['2027_05_13_000100_create_platform_clients_lookup', '2027_05_20_000100_create_tenant_invitations_table']);

/*
 * Verifica di M12: le funzioni SECURITY DEFINER dell'area (app_platform_clients, app_platform_activity)
 * leggono tutti i tenant; si chiamano solo da App\Domain\Tenancy\Platform, mai da altri servizi,
 * controller, comandi, job o rotte.
 */
it('le funzioni della piattaforma si chiamano solo da App\Domain\Tenancy\Platform', function () {
    $needles = ['app_platform_clients', 'app_platform_activity'];
    $offenders = [];

    foreach (['app', 'routes', 'config', 'database/seeders'] as $directory) {
        $offenders = [...$offenders, ...sourceFilesContaining($needles, exceptPattern: '#^app/Domain/Tenancy/Platform/#', directory: $directory)];
    }

    expect($offenders)->toBeEmpty("Funzioni della piattaforma chiamate fuori da App\Domain\Tenancy\Platform:\n- ".implode("\n- ", $offenders));

    // Il controllo non è vuoto: le due chiamate ammesse esistono davvero.
    expect((string) file_get_contents(dirname(__DIR__, 2).'/app/Domain/Tenancy/Platform/PlatformClients.php'))->toContain('app_platform_clients(')
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/app/Domain/Tenancy/Platform/PlatformSummary.php'))->toContain('app_platform_activity(');
});

/*
 * Collegamenti all'area dal pannello del gestore: ogni file del pannello che porta a /piattaforma, fuori
 * dall'area stessa (pagine dell'area, layout, guardie), controlla anche il permesso `platform_admin`, così
 * un gestore normale non vede nessun collegamento. Il comportamento è verificato anche negli E2E (p12).
 */
it('nel pannello del gestore i collegamenti all\'area dipendono dal permesso platform_admin', function () {
    $root = dirname(__DIR__, 2).'/resources/js/panel';
    $allowed = ['auth/PlatformGates.tsx', 'components/PlatformLayout.tsx'];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    $checked = 0;

    foreach ($files as $file) {
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

        if (! str_ends_with($relative, '.tsx') || str_starts_with($relative, 'pages/platform/') || in_array($relative, $allowed, true)) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());

        if (preg_match('#["\']/piattaforma["\'/]#', $source) === 1) {
            $checked++;
            expect(str_contains($source, 'platform_admin'))->toBeTrue("{$relative} collega l'area senza controllare platform_admin");
        }
    }

    expect($checked)->toBeGreaterThanOrEqual(2);
});

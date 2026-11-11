<?php

namespace App\Domain\Tenancy\Jobs;

use App\Domain\Tenancy\Auth\TrustedDevices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Ogni notte cancella i dispositivi ricordati scaduti o invalidati da una revoca delle sessioni
 * (ADR-0026 punto 6). Tabella globale, nessun contesto di tenant.
 */
final class PruneTrustedDevicesJob implements ShouldQueue
{
    use Queueable;

    public function handle(TrustedDevices $devices): void
    {
        $devices->prune();
    }
}

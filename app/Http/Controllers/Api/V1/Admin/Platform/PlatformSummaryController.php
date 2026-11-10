<?php

namespace App\Http\Controllers\Api\V1\Admin\Platform;

use App\Domain\Tenancy\Platform\PlatformSummary;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Riepilogo della piattaforma (12.9, ADR-0024; 07 GET /admin/platform/summary): solo totali e stati,
 * nessun dato degli ospiti né singole prenotazioni.
 */
final class PlatformSummaryController extends Controller
{
    public function __invoke(PlatformSummary $summary): JsonResponse
    {
        return new JsonResponse(['data' => $summary->build()]);
    }
}

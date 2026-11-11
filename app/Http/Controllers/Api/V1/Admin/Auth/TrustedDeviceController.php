<?php

namespace App\Http\Controllers\Api\V1\Admin\Auth;

use App\Domain\Tenancy\Auth\TrustedDevices;
use App\Domain\Tenancy\Models\TrustedDevice;
use App\Domain\Tenancy\Models\User;
use App\Http\Api\ApiError;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Dispositivi ricordati dell'utente (ADR-0026), dalla pagina Account: elenco, revoca di uno, revoca di
 * tutti. Revocare non chiede la password: toglie accesso, non lo dà.
 */
final class TrustedDeviceController extends Controller
{
    public function __construct(private readonly TrustedDevices $devices) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $currentId = $this->devices->fromRequest($request)?->id;

        return new JsonResponse([
            'data' => array_map(static fn (TrustedDevice $device): array => [
                'id' => $device->id,
                'browser' => $device->browser,
                'platform' => $device->platform,
                'created_at' => $device->created_at->toIso8601ZuluString(),
                'last_used_at' => $device->last_used_at?->toIso8601ZuluString(),
                'expires_at' => $device->expires_at->toIso8601ZuluString(),
                'current' => $device->id === $currentId,
            ], $this->devices->listFor($user)),
        ]);
    }

    public function revoke(Request $request, string $device): Response|JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $current = $this->devices->fromRequest($request)?->id === $device;

        if (! $this->devices->revoke($user, $device)) {
            return ApiError::response(404, 'NOT_FOUND');
        }

        $response = response()->noContent();

        if ($current) {
            $response->headers->setCookie($this->devices->forgetCookie());
        }

        return $response;
    }

    public function revokeAll(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return ApiError::response(401, 'UNAUTHENTICATED');
        }

        $this->devices->revokeAll($user);

        $response = response()->noContent();
        $response->headers->setCookie($this->devices->forgetCookie());

        return $response;
    }
}

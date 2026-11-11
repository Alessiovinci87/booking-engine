<?php

namespace App\Domain\Tenancy\Auth;

use App\Domain\Tenancy\Audit\AuditActor;
use App\Domain\Tenancy\Audit\AuditLogger;
use App\Domain\Tenancy\Models\TrustedDevice;
use App\Domain\Tenancy\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Dispositivo ricordato (ADR-0026): dopo un codice MFA valido il gestore può far ricordare il browser per
 * `security.mfa.trusted_device_days` giorni. Al login con la password, un cookie valido verifica anche la
 * MFA della sessione. La password resta sempre obbligatoria.
 *
 * - nel cookie un token casuale di 32 byte, nel database solo il suo SHA-256;
 * - valido solo per lo stesso utente, non scaduto e creato dopo `users.sessions_revoked_at`: ogni revoca
 *   delle sessioni (cambio o reimpostazione della password, invito accettato, user:reset-mfa) invalida
 *   anche i dispositivi;
 * - mai per amministratori della piattaforma e operatori di supporto (decisione di Alessio).
 */
final class TrustedDevices
{
    public const COOKIE = 'bk_trusted_device';

    /** Le sole rotte che leggono il cookie: login e gestione dei dispositivi. */
    public const COOKIE_PATH = '/api/v1/admin/auth';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly UserTenants $tenants,
    ) {}

    /** L'utente può usare il dispositivo ricordato (ADR-0026 punto 3). */
    public static function availableFor(User $user): bool
    {
        return $user->hasMfaEnabled() && ! $user->is_platform_admin && ! $user->is_platform_operator;
    }

    public static function days(): int
    {
        return (int) config('security.mfa.trusted_device_days');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Ricorda il dispositivo della richiesta e restituisce il cookie da allegare alla risposta, oppure null
     * se l'utente è escluso.
     */
    public function remember(User $user, Request $request): ?Cookie
    {
        if (! self::availableFor($user)) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $now = CarbonImmutable::now();
        [$browser, $platform] = self::describe($request->userAgent());

        $device = new TrustedDevice;
        $device->forceFill([
            'user_id' => $user->id,
            'token_hash' => self::hash($token),
            'browser' => $browser,
            'platform' => $platform,
            'expires_at' => $now->addDays(self::days()),
            'created_at' => $now,
        ])->save();

        $this->audit->record('auth.trusted_device.created', 'trusted_device', $device->id, ['days' => self::days()], $this->tenants->primaryOf($user->id), AuditActor::user($user->id));

        return $this->cookie($token, $now->addDays(self::days()));
    }

    /**
     * Il dispositivo della richiesta, se valido per l'utente (ADR-0026 punto 2). Ne aggiorna l'ultimo uso.
     */
    public function recognize(User $user, Request $request): ?TrustedDevice
    {
        if (! self::availableFor($user)) {
            return null;
        }

        $device = $this->fromRequest($request);

        if ($device === null || ! $device->isValidFor($user)) {
            return null;
        }

        $device->forceFill(['last_used_at' => CarbonImmutable::now()])->save();

        return $device;
    }

    /** Dispositivo indicato dal cookie della richiesta, di qualsiasi utente. */
    public function fromRequest(Request $request): ?TrustedDevice
    {
        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }

        return TrustedDevice::query()->where('token_hash', self::hash($token))->first();
    }

    /**
     * Dispositivi validi dell'utente, dal più recente.
     *
     * @return list<TrustedDevice>
     */
    public function listFor(User $user): array
    {
        return array_values(TrustedDevice::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (TrustedDevice $device): bool => $device->isValidFor($user))
            ->all());
    }

    /** Revoca un dispositivo dell'utente; false se non esiste o è di un altro utente. */
    public function revoke(User $user, string $deviceId): bool
    {
        $deleted = TrustedDevice::query()->where('user_id', $user->id)->whereKey($deviceId)->delete();

        if ($deleted === 0) {
            return false;
        }

        $this->audit->record('auth.trusted_device.revoked', 'trusted_device', $deviceId, ['all' => false], $this->tenants->primaryOf($user->id), AuditActor::user($user->id));

        return true;
    }

    /** Revoca tutti i dispositivi dell'utente; restituisce quanti erano. */
    public function revokeAll(User $user): int
    {
        $deleted = TrustedDevice::query()->where('user_id', $user->id)->delete();

        $this->audit->record('auth.trusted_device.revoked', 'user', $user->id, ['all' => true, 'count' => $deleted], $this->tenants->primaryOf($user->id), AuditActor::user($user->id));

        return $deleted;
    }

    /**
     * Cancella i dispositivi scaduti e quelli creati prima di una revoca delle sessioni del loro utente
     * (ADR-0026 punto 6: vita della credenziale, non conservazione di dati). Restituisce quanti.
     */
    public function prune(): int
    {
        return DB::table('trusted_devices')
            ->where('expires_at', '<=', CarbonImmutable::now())
            ->orWhereExists(fn ($q) => $q->from('users')
                ->whereColumn('users.id', 'trusted_devices.user_id')
                ->whereNotNull('users.sessions_revoked_at')
                ->whereColumn('trusted_devices.created_at', '<=', 'users.sessions_revoked_at'))
            ->delete();
    }

    /** Cookie che cancella quello del dispositivo nel browser. */
    public function forgetCookie(): Cookie
    {
        return $this->cookie('', CarbonImmutable::now()->subYear());
    }

    private function cookie(string $value, CarbonImmutable $expires): Cookie
    {
        return Cookie::create(
            self::COOKIE,
            $value,
            $expires,
            self::COOKIE_PATH,
            config('session.domain'),
            (bool) config('session.secure'),
            true,
            false,
            Cookie::SAMESITE_STRICT,
        );
    }

    /**
     * Browser e sistema in forma generica, per riconoscere il dispositivo nell'elenco. Lo User-Agent
     * completo non si salva.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public static function describe(?string $userAgent): array
    {
        $ua = (string) $userAgent;

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };

        $platform = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return [$browser, $platform];
    }
}

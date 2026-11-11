<?php

namespace App\Domain\Tenancy\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dispositivo ricordato per la MFA del pannello (ADR-0026): solo l'hash del token del cookie. Tabella
 * globale senza tenant_id. Le scritture passano da App\Domain\Tenancy\Auth\TrustedDevices.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property string|null $browser
 * @property string|null $platform
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $created_at
 */
class TrustedDevice extends Model
{
    use HasUuids;

    /** Microsecondi, per il confronto con `users.sessions_revoked_at` (ADR-0026 punto 2). */
    protected $dateFormat = 'Y-m-d H:i:s.uO';

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Valido per l'utente: non scaduto e creato dopo l'ultima revoca delle sue sessioni. */
    public function isValidFor(User $user): bool
    {
        return $this->user_id === $user->id
            && $this->expires_at->isFuture()
            && ($user->sessions_revoked_at === null || $this->created_at->greaterThan($user->sessions_revoked_at));
    }
}

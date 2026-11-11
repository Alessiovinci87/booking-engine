<?php

namespace App\Domain\Tenancy\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Invito di un amministratore della piattaforma (12.8, ADR-0024): link monouso di 72 ore per scegliere la
 * password, come l'invito del gestore (11.3) ma in una tabella globale, perché l'amministratore non
 * appartiene a nessun tenant. Le scritture passano da PlatformAdmins.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property string|null $token_encrypted
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
class PlatformAdminInvitation extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $hidden = ['token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'token_encrypted' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** Aperto: non accettato, non annullato, non scaduto, con il token ancora disponibile. */
    public function isOpen(?CarbonImmutable $now = null): bool
    {
        return $this->accepted_at === null
            && $this->revoked_at === null
            && $this->token_encrypted !== null
            && $this->expires_at->isAfter($now ?? CarbonImmutable::now());
    }
}

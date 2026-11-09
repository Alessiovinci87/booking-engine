<?php

namespace App\Domain\Privacy\Models;

use App\Domain\Privacy\Enums\RetentionAction;
use App\Domain\Privacy\Enums\RetentionCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Durata di conservazione per categoria di dati (02, 09). Configurazione globale della piattaforma:
 * nessuna durata è scritta nel codice (CLAUDE.md regola 17). La durata è in giorni oppure in mesi di
 * calendario ("24 mesi" di 09 non sono 730 giorni): una sola delle due colonne è valorizzata.
 *
 * @property string $id
 * @property RetentionCategory $category
 * @property int|null $retention_days
 * @property int|null $retention_months
 * @property RetentionAction $action
 * @property string|null $legal_basis_note
 * @property string|null $validated_by
 * @property CarbonImmutable|null $validated_at
 */
class RetentionPolicy extends Model
{
    use HasUuids;

    /** @var list<string> */
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => RetentionCategory::class,
            'retention_days' => 'integer',
            'retention_months' => 'integer',
            'action' => RetentionAction::class,
            'validated_at' => 'immutable_datetime',
        ];
    }

    /** Istante limite: ciò che è anteriore o uguale è oltre la durata di conservazione. */
    public function cutoff(CarbonImmutable $now): CarbonImmutable
    {
        if ($this->retention_months !== null) {
            return $now->subMonthsNoOverflow($this->retention_months);
        }

        if ($this->retention_days !== null) {
            return $now->subDays($this->retention_days);
        }

        throw new LogicException('Politica di conservazione senza durata: '.$this->category->value);
    }

    /**
     * Durata per i rapporti del job e dell'audit: in giorni oppure in mesi.
     *
     * @return array{days: int}|array{months: int}
     */
    public function duration(): array
    {
        return $this->retention_months !== null ? ['months' => $this->retention_months] : ['days' => (int) $this->retention_days];
    }
}

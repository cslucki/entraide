<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogAiConfig extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'generate_enabled',
        'correct_enabled',
        'generate_limit',
        'correct_limit',
    ];

    protected function casts(): array
    {
        return [
            'generate_enabled' => 'boolean',
            'correct_enabled' => 'boolean',
            'generate_limit' => 'integer',
            'correct_limit' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Reglage d'une Organization qui n'a pas encore de ligne. */
    public const DEFAULTS = [
        'generate_enabled' => true,
        'correct_enabled' => true,
        'generate_limit' => 3,
        'correct_limit' => 3,
    ];

    public static function forOrganization(string $orgId): self
    {
        return static::firstOrCreate(['organization_id' => $orgId], self::DEFAULTS);
    }

    /**
     * TASK-1929 — la MEME valeur que `forOrganization()`, sans rien ecrire :
     * la ligne existante, sinon les defauts dans une instance NON enregistree.
     * Pour une page en lecture seule, qui ne doit pas creer de ligne.
     */
    public static function readForOrganization(string $orgId): self
    {
        return static::query()->where('organization_id', $orgId)->first()
            ?? new self(['organization_id' => $orgId] + self::DEFAULTS);
    }
}

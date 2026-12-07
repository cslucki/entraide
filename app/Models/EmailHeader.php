<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-1937 — l'en-tete HTML des emails d'UNE Organization (une ligne au plus par Organization),
 * administree dans Email&Messages > « En-tete email ».
 *
 * @property string $id
 * @property string $organization_id
 * @property string $html
 */
class EmailHeader extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'html'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-1921 — le texte d'une notification Push, modifiable depuis le
 * SuperAdmin (« Template notification système »).
 *
 * `organization_id` vide = modele Global. Un modele d'Organization ACTIF
 * l'emporte sur le Global ; un modele desactive laisse la place au suivant,
 * jusqu'au texte du fichier de langue. Voir `NotificationPushText`.
 *
 * Pas de scope de tenant, comme `SystemEmailTemplate` : le livreur de Push
 * tourne dans un worker, et borne lui-meme sa lecture a l'Organization de la
 * notification.
 */
class SystemNotificationTemplate extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'locale',
        'slug',
        'title',
        'body',
        'enabled',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}

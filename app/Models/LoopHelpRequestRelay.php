<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TASK-1916 C4 — l'envoi d'une demande d'aide dans une Boucle, en attente de
 * validation par le proprietaire de la Boucle ou un administrateur.
 *
 * Pas de scope d'Organization global : chaque lecture pose la borne a la main
 * (le SuperAdmin les lit toutes, et les decisions passent par des routes qui
 * resolvent la ligne avec son Organization).
 */
class LoopHelpRequestRelay extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'organization_id',
        'loop_id',
        'service_request_id',
        'requested_by',
        'status',
        'decided_by',
        'decided_at',
        'loop_message_id',
        // TASK-1935 P2 — relais demande a la MODIFICATION : diffuse sans email.
        'without_email',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'without_email' => 'boolean',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function loop(): BelongsTo
    {
        return $this->belongsTo(Loop::class)->withoutGlobalScopes();
    }

    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class)->withoutGlobalScopes();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withoutGlobalScopes();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withoutGlobalScopes();
    }
}

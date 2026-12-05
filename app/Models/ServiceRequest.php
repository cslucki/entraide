<?php

namespace App\Models;

use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\Traits\HasOrganizationId;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceRequest extends Model
{
    use HasFactory, HasOrganizationId, HasUuids;

    protected $table = 'service_requests';

    /**
     * TASK-1935 P10 — les champs dont le changement est une MODIFICATION de la demande. Le statut
     * n'en fait pas partie : cloturer une demande ne la « modifie » pas.
     *
     * @var list<string>
     */
    public const CHAMPS_DE_CONTENU = [
        'title', 'description', 'category_id', 'skill_id', 'delivery_mode', 'budget_min', 'budget_max', 'deadline',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new BelongsToOrganizationScope);

        // TASK-1935 P10 (demande Cyril, 05/12) — `edited_at` date la derniere modification du
        // CONTENU, affichee sur la page de la demande. Posee ICI et pas dans un controleur : la
        // demande se modifie par deux chemins (son auteur, le superadmin), et la regle ecrite a
        // un seul des deux aurait laisse l'autre muet. Les pieces jointes, qui ne sont pas des
        // colonnes de cette table, sont datees par `RequestController::update()`.
        static::updating(function (self $demande): void {
            if ($demande->isDirty(self::CHAMPS_DE_CONTENU)) {
                $demande->edited_at = $demande->freshTimestamp();
            }
        });
    }

    protected $fillable = [
        'organization_id',
        'user_id',
        'title',
        'description',
        'category_id',
        'skill_id',
        'delivery_mode',
        'budget_min',
        'budget_max',
        'deadline',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'edited_at' => 'datetime',
            'budget_min' => 'integer',
            'budget_max' => 'integer',
        ];
    }

    /**
     * TASK-1935 P12 — le segment d'adresse de la page PUBLIQUE : le slug s'il existe, sinon
     * l'identifiant. Meme idee que `User::profileRouteKey()` ; `getRouteKey()` n'est PAS
     * surcharge (voir `AnnonceSlug`).
     */
    public function publicRouteKey(): string
    {
        return $this->slug ?: (string) $this->id;
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** TASK-1910 C6 — la sous-categorie (une seule) de la demande. */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'request_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(RequestAttachment::class)->orderBy('order');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open')
            ->whereHas('user', fn ($userQuery) => $userQuery->activeAccount());
    }
}

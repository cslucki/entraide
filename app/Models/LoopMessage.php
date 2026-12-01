<?php

namespace App\Models;

use App\Support\Images\ImageVariantResolver;
use Database\Factories\LoopMessageFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LoopMessage extends Model
{
    /** @use HasFactory<LoopMessageFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'loop_id',
        'sender_id',
        'reply_to_id',
        'body',
        'image_path',
        'type',
        'metadata',
        'organization_id',
        'pinned_at',
        'pinned_by_id',
        'edited_at',
        'edited_by',
        'deleted_at',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'pinned_at' => 'datetime',
            'edited_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function loop(): BelongsTo
    {
        return $this->belongsTo(Loop::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'reply_to_id');
    }

    /** TASK-1693 bug Q — qui a modifie ce message, s'il l'a ete. */
    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function pinnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pinned_by_id');
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'reactionable');
    }

    /**
     * TASK-1910 C2 — toutes les images du message (1 a 4), dans l'ordre.
     * `metadata.images` des qu'il y en a deux ; sinon `image_path` seule.
     *
     * @return list<string>
     */
    public function imagePaths(): array
    {
        if ($this->isDeleted()) {
            return [];
        }

        $chemins = $this->metadata['images'] ?? ($this->image_path ? [$this->image_path] : []);

        return array_values(array_filter((array) $chemins, fn ($chemin) => is_string($chemin) && $chemin !== ''));
    }

    /**
     * TASK-1927 — ce que la bulle AFFICHE : la version reduite (480 px) des
     * qu'elle est prete, l'original sinon.
     *
     * @return list<string>
     */
    public function imageUrls(): array
    {
        $resolver = app(ImageVariantResolver::class);

        return array_map(fn (string $chemin) => $resolver->url($chemin, 'cover_sm'), $this->imagePaths());
    }

    /**
     * TASK-1927 — ce que l'agrandissement ouvre : toujours l'original.
     *
     * @return list<string>
     */
    public function originalImageUrls(): array
    {
        return array_map(fn (string $chemin) => Storage::disk('public')->url($chemin), $this->imagePaths());
    }

    public function imageUrl(): ?string
    {
        if ($this->isDeleted()) {
            return null;
        }

        return $this->image_path ? app(ImageVariantResolver::class)->url($this->image_path, 'cover_sm') : null;
    }

    public function originalImageUrl(): ?string
    {
        if ($this->isDeleted()) {
            return null;
        }

        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function scopeForLoop($query, string $loopId)
    {
        return $query->where('loop_id', $loopId);
    }

    public function scopeUserMessages($query, string $userId)
    {
        return $query->where('sender_id', $userId);
    }

    public function scopePinned($query)
    {
        return $query->whereNotNull('pinned_at');
    }

    public function scopeNotDeleted($query)
    {
        return $query->whereNull('deleted_at');
    }

    /**
     * TASK-1864 — un message qu'on peut montrer en apercu : un humain derriere
     * (`sender_id` non nul, donc ni IA ni compte efface) et non supprime.
     * Regle de « Derniers messages » (TASK-1801), nommee une seule fois.
     */
    public function scopeHumanVisible($query)
    {
        return $query->whereNotNull('sender_id')->notDeleted();
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isServiceRequestProjection(): bool
    {
        return $this->type === 'help_request'
            && ($this->metadata['projection_type'] ?? null) === 'service_request'
            && is_string($this->metadata['service_request_id'] ?? null)
            && Str::isUuid($this->metadata['service_request_id']);
    }

    /**
     * TASK-1548 — le message qui porte une correction de memoire.
     *
     * Il reste un message HUMAIN, visible et attribue : c'est la preuve de la
     * correction, et la cacher la rendrait invisible a ceux qu'elle concerne.
     * Mais il s'adresse a la MEMOIRE, pas a l'agent : dans une Boucle
     * `ai_agent`, le laisser declencher une reponse ferait repondre l'agent a
     * une correction qui ne lui etait pas adressee.
     *
     * Meme forme que {@see self::isServiceRequestProjection()} : un marqueur
     * de metadonnees explicite, jamais une heuristique sur le texte.
     */
    public function isClaimCorrection(): bool
    {
        return $this->type === 'user'
            && ($this->metadata['origin'] ?? null) === self::ORIGIN_CLAIM_CORRECTION;
    }

    public const ORIGIN_CLAIM_CORRECTION = 'human_claim_correction';

    public function isEditableBy(User $user): bool
    {
        // TASK-1298 : quand la reponse d'un agent portait `type=user`, son
        // membre (sender_id) pouvait l'editer ; `member_agent` PRESERVE ce
        // droit a l'identique. Le resserrement eventuel est un retrait de
        // capacite : DECISION_REQUIRED_CYRIL, pas pris ici.
        return in_array($this->type, ['user', 'member_agent'], true)
            && ! $this->isDeleted()
            // TASK-1910 C1 — une copie transferee n'est pas modifiable : la
            // mention « Message transfere » doit rester vraie.
            && ! $this->isForwarded()
            && $this->sender_id === $user->id;
    }

    /** TASK-1910 C1 — copie publiee par `LoopMessageForwarder`. */
    public function isForwarded(): bool
    {
        return ! empty($this->metadata['forwarded']);
    }

    public function isPinned(): bool
    {
        return $this->pinned_at !== null;
    }

    public function pin(User $user): void
    {
        $this->pinned_at = now();
        $this->pinned_by_id = $user->id;
        $this->save();
    }

    public function unpin(): void
    {
        $this->pinned_at = null;
        $this->pinned_by_id = null;
        $this->save();
    }
}

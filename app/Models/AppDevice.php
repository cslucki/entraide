<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * TASK-1950 correctif 11 — un appareil sur lequel un membre utilise BouclePro
 * en appli (`play` : appli Google Play ; `pwa` : site installé).
 *
 * `user_id`, `device_key` et `source` viennent de la session et du serveur,
 * jamais d'une affectation de masse.
 *
 * @property string $id
 * @property string $user_id
 * @property string $device_key
 * @property string $source
 * @property string|null $model
 * @property string|null $platform
 * @property string|null $push_subscription_id
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 */
class AppDevice extends Model
{
    use HasUuids;

    public const SOURCE_PLAY = 'play';

    public const SOURCE_PWA = 'pwa';

    public const SOURCES = [self::SOURCE_PLAY, self::SOURCE_PWA];

    /** Au-delà, l'appli est « probablement désinstallée » et les emails reviennent. */
    public const JOURS_D_INACTIVITE = 30;

    protected $fillable = ['model', 'platform'];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pushSubscription(): BelongsTo
    {
        return $this->belongsTo(PushSubscription::class);
    }

    public function estActif(): bool
    {
        return $this->last_seen_at !== null
            && $this->last_seen_at->greaterThanOrEqualTo(now()->subDays(self::JOURS_D_INACTIVITE));
    }
}

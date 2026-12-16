<?php

namespace App\Support\Appli;

use App\Models\AppDevice;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationPreferenceResolver;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * TASK-1950 correctif 11 (demande Cyril, 11/12) — l'appli du membre.
 *
 * Deux questions, à un seul endroit :
 *  - `signaler()` : « cet appareil sert en appli » (appel de la page, au plus
 *    une fois par jour) ;
 *  - `remplaceLEmail()` : « l'appli remplace-t-elle l'email de cette
 *    notification ? » — oui si le membre n'a pas redemandé ses emails, que son
 *    appli a servi depuis moins de 30 jours sur un appareil dont le Push est
 *    actif, et que cette notification part bien en Push pour lui.
 *    Les newsletters et les emails de compte ne passent jamais par ici.
 */
final class AppliDuMembre
{
    public const SESSION_SOURCE = 'appli_source';

    public function __construct(private readonly NotificationPreferenceResolver $preferences) {}

    public function signaler(
        User $membre,
        string $identifiantAppareil,
        string $source,
        ?string $modele,
        ?string $plateforme,
        ?string $empreinteAbonnement,
    ): AppDevice {
        $cle = hash('sha256', $identifiantAppareil);
        $source = in_array($source, AppDevice::SOURCES, true) ? $source : AppDevice::SOURCE_PWA;

        $abonnementId = $empreinteAbonnement === null ? null : PushSubscription::query()
            ->where('user_id', $membre->id)
            ->where('endpoint_hash', $empreinteAbonnement)
            ->value('id');

        $appareil = AppDevice::query()
            ->where('user_id', $membre->id)
            ->where('device_key', $cle)
            ->first();

        if ($appareil === null) {
            $appareil = new AppDevice;
            $appareil->user_id = (string) $membre->id;
            $appareil->device_key = $cle;
            $appareil->first_seen_at = now();
        }

        // Une appli Google Play reconnue le reste : un lancement sans
        // provenance (retour dans une appli déjà ouverte) ne la déclasse pas.
        if ($appareil->source !== AppDevice::SOURCE_PLAY) {
            $appareil->source = $source;
        }

        $appareil->model = $modele !== null && $modele !== '' ? mb_substr($modele, 0, 60) : $appareil->model;
        $appareil->platform = $plateforme !== null && $plateforme !== '' ? mb_substr($plateforme, 0, 30) : $appareil->platform;
        $appareil->push_subscription_id = $abonnementId;
        $appareil->last_seen_at = now();

        try {
            $appareil->save();
        } catch (UniqueConstraintViolationException) {
            // Deux signaux simultanés du même appareil : le premier a gagné.
            return AppDevice::query()->where('user_id', $membre->id)->where('device_key', $cle)->firstOrFail();
        }

        return $appareil;
    }

    public function remplaceLEmail(User $membre, string $cleDeNotification, ?string $loopId = null): bool
    {
        if ($membre->emails_avec_appli) {
            return false;
        }

        if (! config('webpush.enabled') || blank(config('webpush.vapid.public_key'))) {
            return false;
        }

        if (! NotificationCatalogue::allowsChannel($cleDeNotification, NotificationCatalogue::CHANNEL_WEB_PUSH)) {
            return false;
        }

        $appliActive = AppDevice::query()
            ->where('user_id', $membre->id)
            ->whereNotNull('push_subscription_id')
            ->where('last_seen_at', '>=', now()->subDays(AppDevice::JOURS_D_INACTIVITE))
            ->exists();

        return $appliActive
            && $this->preferences->allows($membre, $cleDeNotification, NotificationCatalogue::CHANNEL_WEB_PUSH, $loopId);
    }
}

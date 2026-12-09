<?php

namespace App\Support\Comments;

use App\Models\BlogComment;
use App\Models\EntraideComment;
use App\Models\FeedPostComment;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmissionConflict;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * TASK-1942 (demande Cyril, 09/12) — prévient les personnes mentionnées dans un
 * commentaire d'article ou d'entraide.
 *
 * Une notification par personne, avec un identifiant d'événement DÉTERMINISTE
 * (`uuid5` clé + commentaire + destinataire) : rejouer le même commentaire, ou
 * le réenregistrer après modification, ne prévient jamais deux fois la même
 * personne — l'émetteur relit la notification existante sans replanifier
 * d'envoi. Seules les personnes NOUVELLEMENT mentionnées reçoivent donc
 * quelque chose.
 *
 * Les canaux suivent le catalogue : l'in-app part toujours (non désactivable),
 * le courriel et le Web Push selon les préférences du destinataire.
 *
 * Garde de tenant : seul un membre de l'Organization du commentaire est
 * prévenu, et jamais l'auteur lui-même.
 */
final class CommentMentionNotifier
{
    public function __construct(private readonly NotificationEmitter $emitter) {}

    /**
     * @param  list<string>  $personnes  ids rendus par `CommentMentions::analyser()`
     */
    public function notifier(BlogComment|EntraideComment|FeedPostComment $commentaire, array $personnes, User $auteur): void
    {
        $cle = self::cle($commentaire);
        $organisation = (string) $commentaire->organization_id;

        $destinataires = User::query()
            ->whereIn('id', $personnes)
            ->where('organization_id', $organisation)
            ->whereNull('banned_at')
            ->get();

        foreach ($destinataires as $destinataire) {
            if ((string) $destinataire->id === (string) $auteur->id) {
                continue;
            }

            try {
                $this->emitter->emit(
                    notificationKey: $cle,
                    organization: $organisation,
                    recipient: $destinataire,
                    eventId: self::identifiantEvenement($cle, (string) $commentaire->id, (string) $destinataire->id),
                    objectType: NotificationCatalogue::objectTypeFor($cle),
                    objectId: (string) $commentaire->id,
                    actor: (string) $auteur->organization_id === $organisation ? $auteur : null,
                );
            } catch (NotificationEmissionConflict) {
                // Même événement, contenu divergent : ne rien réémettre.
            } catch (\Throwable $echec) {
                Log::warning('TASK-1942 notification de mention dans un commentaire non emise', [
                    'cle' => $cle,
                    'comment_id' => $commentaire->id,
                    'raison' => $echec->getMessage(),
                ]);
            }
        }

    }

    public static function cle(BlogComment|EntraideComment|FeedPostComment $commentaire): string
    {
        return match (true) {
            $commentaire instanceof BlogComment => NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED,
            // TASK-1942 G — commentaire d'un item du Flux.
            $commentaire instanceof FeedPostComment => NotificationCatalogue::FEED_COMMENT_MENTION_CREATED,
            default => NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED,
        };
    }

    public static function identifiantEvenement(string $cle, string $commentaireId, string $destinataireId): string
    {
        return (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'bouclepro:notification:'.$cle.':'.$commentaireId.':'.$destinataireId);
    }
}

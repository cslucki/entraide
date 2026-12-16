<?php

namespace App\Support\Blog;

use App\Models\BlogPost;
use App\Models\Organization;
use App\Models\User;
use App\Services\Blog\BlogPostReadAccess;
use App\Support\Comments\CommentMentions;
use App\Support\Feed\FeedMentions;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmissionConflict;
use App\Support\Notifications\NotificationEmitter;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

/**
 * TASK-1950 correctif 10 (demande Cyril, 11/12) — les personnes mentionnées
 * (`@Prénom Nom`) dans le TEXTE d'un article publié.
 *
 * - Mentionnables : tous les membres de l'Organization (même annuaire que les
 *   commentaires, `CommentMentions`), que l'article soit lié à des Boucles ou
 *   non ; 10 au plus (`CommentMentions::MAX_PERSONNES`).
 * - Seul un article PUBLIÉ prévient : un brouillon ne prévient personne, sa
 *   publication prévient toutes les personnes mentionnées.
 * - Une notification par personne et par article, identifiant d'événement
 *   DÉTERMINISTE (clé + article + destinataire) : une personne mentionnée
 *   plusieurs fois n'est prévenue qu'une fois, et une modification ne prévient
 *   que les personnes NOUVELLEMENT mentionnées.
 * - Seul un membre qui peut LIRE l'article est prévenu (un article réservé à
 *   une Boucle reste réservé), jamais la personne qui l'écrit.
 */
final class BlogPostMentionNotifier
{
    public function __construct(
        private readonly NotificationEmitter $emitter,
        private readonly CommentMentions $mentions,
        private readonly BlogPostReadAccess $lecture,
    ) {}

    /**
     * Les personnes mentionnées dans un texte d'article (HTML de l'éditeur).
     *
     * @return array{personnes: list<string>, erreur: string|null}
     */
    public function analyser(string $html, Organization $organisation, User $auteur): array
    {
        $texte = FeedMentions::texte($html);
        $personnes = [];

        if (str_contains($texte, '@')) {
            foreach ($this->mentions->mentionnables($organisation, $auteur) as $candidat) {
                if (FeedMentions::contientNom($texte, $candidat['nom'])) {
                    $personnes[] = $candidat['id'];
                }
            }
        }

        $personnes = array_values(array_unique($personnes));

        if (count($personnes) > CommentMentions::MAX_PERSONNES) {
            return ['personnes' => [], 'erreur' => __('feed-post.mentions_too_many', ['max' => CommentMentions::MAX_PERSONNES])];
        }

        return ['personnes' => $personnes, 'erreur' => null];
    }

    public function notifier(BlogPost $post, User $auteur): void
    {
        if (! $post->statusIsPublished() || $post->organization === null) {
            return;
        }

        $analyse = $this->analyser((string) $post->content, $post->organization, $auteur);

        if ($analyse['personnes'] === []) {
            return;
        }

        $organisation = (string) $post->organization_id;
        $cle = NotificationCatalogue::BLOG_POST_MENTION_CREATED;

        $destinataires = User::query()
            ->whereIn('id', $analyse['personnes'])
            ->where('organization_id', $organisation)
            ->whereNull('banned_at')
            ->get();

        foreach ($destinataires as $destinataire) {
            if ((string) $destinataire->id === (string) $auteur->id || ! $this->lecture->allows($post, $destinataire)) {
                continue;
            }

            try {
                $this->emitter->emit(
                    notificationKey: $cle,
                    organization: $organisation,
                    recipient: $destinataire,
                    eventId: self::identifiantEvenement((string) $post->id, (string) $destinataire->id),
                    objectType: NotificationCatalogue::objectTypeFor($cle),
                    objectId: (string) $post->id,
                    actor: (string) $auteur->organization_id === $organisation ? $auteur : null,
                );
            } catch (NotificationEmissionConflict) {
                // Même événement, contenu divergent : ne rien réémettre.
            } catch (\Throwable $echec) {
                Log::warning('TASK-1950 C10 notification de mention dans un article non emise', [
                    'blog_post_id' => $post->id,
                    'raison' => $echec->getMessage(),
                ]);
            }
        }
    }

    public static function identifiantEvenement(string $postId, string $destinataireId): string
    {
        return (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'bouclepro:notification:'.NotificationCatalogue::BLOG_POST_MENTION_CREATED.':'.$postId.':'.$destinataireId,
        );
    }
}

<?php

namespace App\Services\Comments;

use App\Models\BlogComment;
use App\Models\EntraideComment;
use App\Models\FeedPost;
use App\Models\FeedPostComment;
use App\Models\Organization;
use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Comments\CommentMentionNotifier;
use App\Support\Feed\FeedEventRenderer;
use App\Support\Feed\FeedMentions;
use App\Support\Notifications\GabaritEmail;
use Illuminate\Support\Str;

/**
 * TASK-1942 (demande Cyril, 09/12) — le courriel « {Prénom} t'a mentionné dans
 * un commentaire », commun aux commentaires d'article et d'entraide.
 *
 * Même patron que `EntraideCommentMailer` / `BlogCommentMailer` :
 *
 * - le texte vit en base (gabarit GLOBAL `comment_mention_created`, migration +
 *   seeder, réécrit par le SuperAdmin) ; ici, seulement les variables et le
 *   repli de langue (`notifications.email.<clé>`) ;
 * - tout se lit SANS la portée d'Organization (worker, pas d'Organization
 *   courante), puis se borne à la main par `organization_id` ;
 * - l'extrait est écrit par un membre : `$pourJournal` l'expurge pour
 *   `email_logs`.
 */
final class CommentMentionMailer
{
    public const SLUG = 'comment_mention_created';

    public const EXTRAIT_MAX = 400;

    public const EXTRAIT_EXPURGE = '[comment-redacted]';

    /**
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    public function compose(
        BlogComment|EntraideComment|FeedPostComment $commentaire,
        User $destinataire,
        ?User $acteur,
        string $url,
        string $langue,
        bool $pourJournal = false,
    ): array {
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            [$type, $titre] = $this->contenuCommente($commentaire);

            $organization = Organization::query()
                ->withoutGlobalScope(BelongsToOrganizationScope::class)
                ->whereKey($commentaire->organization_id)
                ->first();

            $html = markdown((string) $commentaire->content);
            $corps = trim(html_entity_decode(strip_tags(str_replace(['<br />', '</p>', '</li>'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $extrait = $pourJournal ? self::EXTRAIT_EXPURGE : Str::limit($corps, self::EXTRAIT_MAX);

            $urlReglages = $pourJournal
                ? $url
                : ($organization !== null
                    ? route('organization.notifications.preferences.edit', ['organization' => $organization])
                    : route('notifications.preferences.edit'));

            $prenom = $acteur?->publicFirstName() ?? __('profile.deactivated_user');
            $cle = str_replace('.', '_', CommentMentionNotifier::cle($commentaire));

            return app(GabaritEmail::class)->rendre(
                slug: self::SLUG,
                organizationId: (string) $commentaire->organization_id,
                langue: $langue,
                sender: $acteur,
                vars: [
                    'recipient_name' => $destinataire->publicDisplayName(),
                    'recipient_email' => $destinataire->email,
                    'recipient_first_name' => $destinataire->publicFirstName(),
                    'author_name' => $acteur?->publicDisplayName() ?? __('profile.deactivated_user'),
                    'author_first_name' => $prenom,
                    'author_short_name' => $acteur?->publicShortName() ?? __('profile.deactivated_user'),
                    'organization_name' => $organization?->name ?? '',
                    'content_type' => $type,
                    'content_title' => $titre,
                    'comment_excerpt' => $extrait,
                    'comment_url' => $url,
                    'preferences_url' => $urlReglages,
                    'app_name' => config('app.name'),
                ],
                // L'extrait passe EN DERNIER : il peut contenir « :url ».
                repli: fn () => [
                    'subject' => str_replace(':prenom', $prenom, (string) __('notifications.email.'.$cle.'.subject')),
                    'html' => str_replace(
                        ':extrait',
                        e($extrait),
                        str_replace(
                            [':url', ':reglages', ':prenom', ':titre'],
                            [$url, $urlReglages, e($prenom), e($titre)],
                            (string) __('notifications.email.'.$cle.'.body'),
                        ),
                    ),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    /**
     * Le type lisible (« l’article », « la demande d’aide »…) et le titre du
     * contenu commenté, lus sans portée puis bornés à l'Organization.
     *
     * @return array{0: string, 1: string}
     */
    private function contenuCommente(BlogComment|EntraideComment|FeedPostComment $commentaire): array
    {
        // TASK-1942 G — un item du Flux : son libellé d'événement, son titre,
        // ou le début de son texte (sans balises), comme la carte du Flux.
        if ($commentaire instanceof FeedPostComment) {
            $item = FeedPost::query()
                ->whereKey($commentaire->feed_post_id)
                ->where('organization_id', $commentaire->organization_id)
                ->first();

            $titre = $item === null ? '' : (FeedEventRenderer::libelle($item)
                ?? (filled($item->title) ? (string) $item->title : Str::limit(FeedMentions::texte((string) $item->content), 120)));

            return [(string) __('notifications.comment_mention_type.feed'), (string) $titre];
        }

        if ($commentaire instanceof BlogComment) {
            $article = $commentaire->post()
                ->withoutGlobalScope(BelongsToOrganizationScope::class)
                ->where('organization_id', $commentaire->organization_id)
                ->first();

            return [(string) __('notifications.comment_mention_type.article'), (string) ($article?->title ?? '')];
        }

        $classe = (string) $commentaire->commentable_type;
        $annonce = in_array($classe, EntraideComment::TYPES_COMMENTABLES, true)
            ? $classe::query()
                ->withoutGlobalScope(BelongsToOrganizationScope::class)
                ->whereKey($commentaire->commentable_id)
                ->where('organization_id', $commentaire->organization_id)
                ->first()
            : null;

        $type = match (true) {
            $annonce instanceof ServiceRequest => __('notifications.comment_mention_type.request'),
            $annonce instanceof Service => __('notifications.comment_mention_type.service'),
            default => '',
        };

        return [(string) $type, (string) ($annonce?->title ?? '')];
    }
}

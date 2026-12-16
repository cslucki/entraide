<?php

namespace App\Services\Blog;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Organization;
use App\Models\Scopes\BelongsToOrganizationScope;
use App\Models\User;
use App\Support\Feed\FeedMentions;
use App\Support\Notifications\GabaritEmail;
use Illuminate\Support\Str;

/**
 * TASK-1950 correctif 10 (demande Cyril, 11/12) — « {Prénom} t’a mentionné
 * dans "{titre}" » : gabarit système GLOBAL `blog_post_mention_created` (FR et
 * EN), modifiable dans `/admin/system-email-templates`.
 *
 * Variables propres : le titre (et sa forme courte pour l'objet), le résumé de
 * l'article (à défaut, le début de son texte), sa catégorie et ses Boucles
 * (« Général » s'il n'en a aucune). L'URL mène à la page de l'article.
 *
 * Lu hors requête (worker) : l'Organization et la catégorie sont relues sans
 * portée puis bornées à la main.
 */
final class BlogPostMentionMailer
{
    public const SLUG = 'blog_post_mention_created';

    public const LONGUEUR_TITRE_SUJET = 60;

    public const RESUME_MAX = 400;

    public const RESUME_EXPURGE = '[summary-redacted]';

    /**
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    public function compose(
        BlogPost $post,
        User $destinataire,
        ?User $acteur,
        string $url,
        string $langue,
        bool $pourJournal = false,
    ): array {
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            $organization = Organization::query()
                ->withoutGlobalScope(BelongsToOrganizationScope::class)
                ->whereKey($post->organization_id)
                ->first();

            $titre = (string) $post->title;
            $prenom = $acteur?->publicFirstName() ?? __('profile.deactivated_user');
            $resume = $pourJournal ? self::RESUME_EXPURGE : self::resume($post);
            $categorie = self::categorie($post, $organization);
            $boucles = self::boucles($post);

            $urlReglages = $pourJournal
                ? $url
                : ($organization !== null
                    ? route('organization.notifications.preferences.edit', ['organization' => $organization])
                    : route('notifications.preferences.edit'));

            return app(GabaritEmail::class)->rendre(
                slug: self::SLUG,
                organizationId: (string) $post->organization_id,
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
                    'post_title' => $titre,
                    'post_title_short' => self::titreCourt($titre),
                    'post_summary' => $resume,
                    'post_category' => $categorie,
                    'post_loops' => $boucles,
                    'post_url' => $url,
                    'preferences_url' => $urlReglages,
                    'app_name' => config('app.name'),
                ],
                // Le résumé passe EN DERNIER : il peut contenir « :url ».
                repli: fn () => [
                    'subject' => str_replace([':prenom', ':titre'], [$prenom, self::titreCourt($titre)], (string) __('notifications.email.blog_post_mention_created.subject')),
                    'html' => str_replace(
                        ':resume',
                        e($resume),
                        str_replace(
                            [':url', ':reglages', ':prenom', ':titre', ':categorie', ':boucles'],
                            [$url, $urlReglages, e($prenom), e($titre), e($categorie), e($boucles)],
                            (string) __('notifications.email.blog_post_mention_created.body'),
                        ),
                    ),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    public static function titreCourt(string $titre): string
    {
        return mb_strlen($titre) > self::LONGUEUR_TITRE_SUJET
            ? rtrim(mb_substr($titre, 0, self::LONGUEUR_TITRE_SUJET)).'…'
            : $titre;
    }

    /** Le résumé saisi, sinon le début du texte de l'article. */
    public static function resume(BlogPost $post): string
    {
        $resume = trim((string) $post->summary);

        return Str::limit($resume !== '' ? $resume : FeedMentions::texte((string) $post->content), self::RESUME_MAX);
    }

    private static function categorie(BlogPost $post, ?Organization $organization): string
    {
        $categorie = $post->category_id
            ? Category::query()->whereKey($post->category_id)->first()
            : null;

        if ($categorie === null) {
            return __('blog.mention_email_no_category');
        }

        return (string) ($organization?->blog_naming === 'b2b' ? $categorie->name_b2b : $categorie->name_b2c);
    }

    private static function boucles(BlogPost $post): string
    {
        $noms = $post->linkedLoops()->pluck('name')->filter()->values();

        return $noms->isEmpty() ? __('blog.mention_email_no_loop') : $noms->implode(', ');
    }
}

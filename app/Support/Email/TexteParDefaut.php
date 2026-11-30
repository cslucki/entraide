<?php

namespace App\Support\Email;

use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\EmailerService;
use Illuminate\Support\Facades\Lang;

/**
 * TASK-1922 étape 4 — le TEXTE PAR DÉFAUT d'un gabarit d'email, quand aucune
 * ligne `system_email_templates` ne répond (gabarit supprimé, désactivé, ou en
 * échec de rendu).
 *
 * ## Pourquoi
 *
 * Avant, chaque envoi avait son propre repli : une vue Blade ou une phrase de
 * `lang/*\/notifications.php`, écrite à part, souvent générique (« Quelqu'un
 * répond… », « Une personne… »), parfois en français écrit en dur, et jamais
 * tenue à jour avec le gabarit. Le repli disait donc autre chose que l'email
 * normal.
 *
 * ## Ce que c'est
 *
 * `lang/<locale>/gabarits_email.php` porte, pour chaque gabarit humanisé par
 * T1922, une copie EXACTE du texte du catalogue `SystemEmailTemplateSeeder`
 * (objet et corps, avec les mêmes `{{ variables }}`). Un test garantit
 * l'égalité : les deux textes ne peuvent pas diverger.
 *
 * Le repli est rendu par la MÊME interpolation (`EmailerService`) et dans le
 * MÊME habillage que le gabarit : il dit exactement ce que dirait le gabarit
 * d'origine, dans la langue du destinataire. Les anciens replis restent
 * derrière, en dernier recours, si ce texte manquait.
 *
 * La langue suit l'ordre du résolveur de gabarits : langue demandée, puis
 * langue par défaut de l'organisation, puis `fr`.
 */
final class TexteParDefaut
{
    public const FICHIER = 'gabarits_email';

    /**
     * Le texte par défaut sous forme de gabarit NON enregistré : le code qui
     * rend un gabarit le rend tel quel.
     */
    public static function gabarit(
        string $slug,
        ?string $organizationId = null,
        ?string $locale = null,
        ?string $defaultLocale = null,
    ): ?SystemEmailTemplate {
        [$locale, $defaultLocale] = app(SystemEmailTemplateResolver::class)->langues($organizationId, $locale, $defaultLocale);

        foreach (array_unique([$locale, $defaultLocale, SystemEmailTemplateResolver::FALLBACK_LOCALE]) as $langue) {
            $cle = self::FICHIER.'.'.$slug;

            if (! Lang::has($cle.'.subject', $langue, false) || ! Lang::has($cle.'.body', $langue, false)) {
                continue;
            }

            return (new SystemEmailTemplate)->forceFill([
                'slug' => $slug,
                'locale' => $langue,
                'organization_id' => null,
                'name' => $slug,
                'subject' => (string) trans($cle.'.subject', [], $langue),
                'content_html' => (string) trans($cle.'.body', [], $langue),
                'enabled' => true,
            ]);
        }

        return null;
    }

    /** Même ordre que `SystemEmailTemplateResolver::resolveForNotifiable()`. */
    public static function pourNotifiable(string $slug, object $notifiable): ?SystemEmailTemplate
    {
        if (! $notifiable instanceof User) {
            return null;
        }

        return self::gabarit($slug, $notifiable->organization_id, $notifiable->preferred_locale);
    }

    /**
     * Le texte par défaut rendu avec les variables de l'envoi, ou `null` s'il
     * n'existe pas ou si son rendu échoue (l'appelant passe alors à son
     * ancien repli).
     *
     * @param  array<string, mixed>  $vars
     * @param  list<string>  $extraKeys
     * @return array{subject: string, html: string, locale: string}|null
     */
    public static function rendre(
        string $slug,
        ?string $organizationId,
        ?string $locale,
        array $vars,
        array $extraKeys,
        ?string $defaultLocale = null,
    ): ?array {
        $gabarit = self::gabarit($slug, $organizationId, $locale, $defaultLocale);

        if ($gabarit === null) {
            return null;
        }

        try {
            $emailer = app(EmailerService::class);

            return [
                'subject' => $emailer->interpolateSubject($gabarit->subject, $vars, $extraKeys),
                'html' => $emailer->interpolate($gabarit->content_html, $vars, $extraKeys),
                'locale' => (string) $gabarit->locale,
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}

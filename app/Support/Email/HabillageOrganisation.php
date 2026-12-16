<?php

namespace App\Support\Email;

use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use Illuminate\Support\Facades\Route;

/**
 * TASK-1894 — l'habillage commun des emails, AU NOM DE L'ORGANISATION
 * (arbitrages Cyril du 23/11) :
 *
 * - en-tete et pied : le nom de l'organisation, jamais « BouclePro » ;
 * - signature : « Prenom pour Organisation » (l'administrateur designe,
 *   `organizations.admin_id`) ; sans administrateur : « L'equipe Organisation » ;
 * - « Pour ne plus recevoir cet email, allez dans Reglages des notifications. »
 *   SEULEMENT sur les emails qu'on peut couper : jamais sur l'inscription, le
 *   mot de passe, une invitation ou la liaison de comptes — on y promettrait
 *   un reglage qui n'existe pas. La newsletter a son propre lien de
 *   desinscription : pas de seconde mention.
 */
final class HabillageOrganisation
{
    /** Style UNIQUE des boutons d'email : celui d'`organization_invitation` (choix Cyril, 23/11). */
    public const BOUTON = 'display: inline-block; padding: 12px 20px; border-radius: 10px; background: #4f46e5; color: #ffffff; text-decoration: none; font-weight: 600;';

    /** Gabarits qu'aucun reglage de notification ne coupe. */
    public const NON_DESABONNABLES = [
        'affectation-points-suite-inscription',
        'confirmation-email-suite-inscription',
        'liaison-comptes-confirmation',
        'liaison-comptes-creee',
        'organization_invitation',
        'loop_invitation',
        'referral_invitation',
        'blog_contribution_invitation',
        'ai_budget_exceeded',
        'weekly_help_digest',
        // TASK-1939 — 2e modele de newsletter, meme lien de desinscription.
        'google_play_info',
        'password_reset',
        'verify_email',
        // Aucune preference ne les coupe (verifie : `NewMessageReceived` et
        // `TransactionStatusChanged` ont `via() = ['mail']` sans garde ; les
        // deux suivants partent en `Mail::html()` direct, hors notifications).
        'new_message',
        'transaction_status_changed',
        // TASK-1922 étape 3 — les quatre textes qui le remplacent, même envoi.
        'entraide_accepted_helper',
        'entraide_accepted_helped',
        'entraide_declined',
        'entraide_completed_thanks',
        'entraide_evaluation_invite',
        'entraide_review_received',
        // TASK-1913 C2 — envoye quelle que soit la preference (arbitrage Cyril).
        'loop_join_requests_accepted_grouped',
        // TASK-1925 — comme la newsletter : chaque relance porte SON lien de
        // desinscription, aucune preference de notification ne la coupe.
        'relance_demande_aide',
        'relance_proposition_aide',
        'relance_premiere_entraide',
        'relance_rejoindre_boucle',
        'relance_se_presenter',
    ];

    /**
     * Habille un FRAGMENT HTML (corps de gabarit) pour un envoi direct par
     * `Mail::html()` : meme cadre que les notifications
     * (`emails.notification-shell`), au nom de l'organisation. Un document
     * complet (repli Blade deja habille) est rendu tel quel : jamais de double
     * habillage.
     */
    public static function envelopper(string $html, ?Organization $organisation, string $slug, ?string $langue = null): string
    {
        if (stripos($html, '<html') !== false) {
            return $html;
        }

        return view('emails.notification-shell', self::pour($organisation, $slug, $langue) + [
            'html' => $html,
            'themeCss' => file_get_contents(resource_path('views/vendor/mail/html/themes/bouclepro.css')) ?: '',
        ])->render();
    }

    /**
     * TASK-1950 correctif 8 — le lien « Reglages des notifications » mene au
     * reglage de la notification qui a declenche l'email (ancre du catalogue,
     * `NotificationCatalogue::ancreDeReglage`). Sans cle connue, ou si
     * l'adresse porte deja un fragment, l'adresse reste telle quelle.
     */
    public static function ancrer(?string $reglagesUrl, ?string $cleDeNotification): ?string
    {
        $ancre = NotificationCatalogue::ancreDeReglage($cleDeNotification);

        if ($reglagesUrl === null || $ancre === null || str_contains($reglagesUrl, '#')) {
            return $reglagesUrl;
        }

        return $reglagesUrl.'#'.$ancre;
    }

    public static function desabonnable(string $slug): bool
    {
        return ! in_array($slug, self::NON_DESABONNABLES, true);
    }

    /**
     * @return array{marque: string, marqueUrl: string, signature: string, reglagesUrl: ?string, langue: string}
     */
    public static function pour(?Organization $organisation, string $slug, ?string $langue = null, ?string $reglagesUrl = null, ?string $cleDeNotification = null): array
    {
        $langue = ($langue ?? app()->getLocale()) === 'en' ? 'en' : 'fr';
        $nom = trim((string) $organisation?->name);

        if ($nom === '') {
            // Aucun tenant (cas marginal : compte sans organisation). On ne
            // fabrique pas un nom : l'habillage historique reste en place.
            $nom = (string) config('app.name');
        }

        $admin = $organisation?->admin_id ? User::query()->find($organisation->admin_id) : null;
        $prenom = trim((string) ($admin?->first_name ?: $admin?->publicDisplayName()));

        $signature = $prenom !== ''
            ? ($langue === 'en' ? "{$prenom} for {$nom}" : "{$prenom} pour {$nom}")
            : ($langue === 'en' ? "The {$nom} team" : "L’équipe {$nom}");

        if (self::desabonnable($slug) && $reglagesUrl === null && $organisation !== null && Route::has('organization.notifications.preferences.edit')) {
            $reglagesUrl = route('organization.notifications.preferences.edit', ['organization' => $organisation]);
        }

        return [
            'marque' => $nom,
            'marqueUrl' => $organisation !== null && Route::has('organization.home')
                ? route('organization.home', ['organization' => $organisation])
                : (string) config('app.url'),
            'signature' => $signature,
            'reglagesUrl' => self::desabonnable($slug) ? self::ancrer($reglagesUrl, $cleDeNotification) : null,
            'langue' => $langue,
        ];
    }
}

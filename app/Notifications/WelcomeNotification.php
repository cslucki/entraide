<?php

namespace App\Notifications;

use App\Models\PointLedger;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\EmailerService;
use App\Support\Email\HabillageOrganisation;
use App\Support\Email\SystemEmailTemplateResolver;
use App\Support\Email\TexteParDefaut;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeNotification extends Notification
{
    /**
     * TASK-1694 bug H — le slug dit ce que l'email ANNONCE, plus un moment.
     *
     * « welcome » datait d'une epoque ou il partait a l'inscription. Il annonce
     * en realite l'AFFECTATION DES POINTS, et il part desormais apres la
     * confirmation d'adresse (bug I). Le nouveau slug le dit, et il est
     * symetrique de celui de la confirmation.
     *
     * Une CONSTANTE plutot qu'une chaine repetee : le slug vit maintenant dans
     * le code, les seeders et les tests. Un renommage de plus ne doit pas
     * demander de les retrouver un par un.
     */
    public const SLUG = 'affectation-points-suite-inscription';

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $template = $this->resolveTemplate(self::SLUG, $notifiable);

        if ($template) {
            $emailer = app(EmailerService::class);
            $extraVars = [
                'url' => route('explorer'),
                // TASK-1922 — le prénom du destinataire (repli : nom tel que saisi).
                'recipient_first_name' => $notifiable->publicFirstName(),
                // TASK-1922 (constat E) — les points REELLEMENT credites a
                // l'inscription, lus dans le journal des points. Le reglage
                // `organizations.welcome_points` n'est lu par aucun chemin
                // d'inscription (web, API, invitation : 100 codes en dur) :
                // l'afficher ferait mentir l'email des qu'il change.
                'welcome_points' => (string) ($points = (int) PointLedger::query()
                    ->where('user_id', $notifiable->getKey())
                    ->where('reason', 'welcome_bonus')
                    ->sum('delta')),
                // TASK-1922 — jamais « 0 point de bienvenue » : un compte peut
                // n'en avoir reçu aucun (8 sur 116 dans le jumeau du 30/11).
                'welcome_points_sentence' => trans_choice('notifications.welcome_points_sentence', max(0, $points), [], $template->locale),
            ];
            $vars = array_merge($emailer->availableVariables($notifiable), $extraVars);

            return (new MailMessage)
                ->subject($emailer->interpolateSubject($template->subject, $vars, array_keys($extraVars)))
                // TASK-1694 bug P — `markdown()` et non `view()` : c'est ce chemin
                // qui declenche l'habillage et l'incorporation des styles.
                ->markdown('emails.system-email', [
                    'html' => $emailer->interpolate($template->content_html, $vars, array_keys($extraVars)),
                ] + HabillageOrganisation::pour($notifiable->organization ?? null, self::SLUG, $template->locale));
        }

        // TASK-1694 bug G — le repli nomme l'ORGANIZATION, plus la marque.
        return (new MailMessage)
            ->subject(__('Bienvenue sur :organisation !', [
                // Un destinataire ANONYME (`AnonymousNotifiable`, route mail
                // directe) n'a ni `organization` ni meme la propriete : lire
                // `$notifiable->organization` dessus leverait. Le nom de
                // l'application est le repli — un email sans nom du tout serait
                // pire qu'un nom approximatif.
                'organisation' => ($notifiable instanceof User
                    ? $notifiable->organization?->name
                    : null) ?: config('app.name'),
            ]))
            ->markdown('emails.welcome', [
                'user' => $notifiable,
            ]);
    }

    /**
     * TASK-1694 bug M — la résolution a QUITTÉ ce fichier.
     *
     * Cette méthode était l'une des sept copies de la même logique, et elle ne
     * regardait que les lignes du tenant : une ligne « Global » lui était
     * invisible.
     * `SystemEmailTemplateResolver` est désormais l'autorité unique — six crans,
     * du plus spécifique au Blade. Voir sa documentation.
     */
    private function resolveTemplate(string $slug, object $notifiable): ?SystemEmailTemplate
    {
        // TASK-1922 étape 4 — sans gabarit en base, le texte par défaut du
        // catalogue (`lang/*/gabarits_email.php`), avant la vue Blade.
        return app(SystemEmailTemplateResolver::class)->resolveForNotifiable($slug, $notifiable)
            ?? TexteParDefaut::pourNotifiable($slug, $notifiable);
    }
}

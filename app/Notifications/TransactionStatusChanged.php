<?php

namespace App\Notifications;

use App\Models\SystemEmailTemplate;
use App\Models\Transaction;
use App\Services\EmailerService;
use App\Support\Email\HabillageOrganisation;
use App\Support\Email\SystemEmailTemplateResolver;
use App\Support\Email\TexteParDefaut;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Route;

class TransactionStatusChanged extends Notification
{
    public const SLUG = 'transaction_status_changed';

    /** TASK-1922 étape 3 — à l'aidant : son aide est acceptée. */
    public const SLUG_AIDE_ACCEPTEE = 'entraide_accepted_helper';

    /** TASK-1922 étape 3 — à l'aidé : l'aidant accepte de l'aider. */
    public const SLUG_AIDE_ACCORDEE = 'entraide_accepted_helped';

    /** TASK-1922 étape 3 — à celle ou celui dont la proposition n'est pas retenue. */
    public const SLUG_DECLINEE = 'entraide_declined';

    /** TASK-1922 étape 3 — à l'aidant, quand l'aidé termine l'entraide. */
    public const SLUG_MERCI = 'entraide_completed_thanks';

    public function __construct(public readonly Transaction $transaction) {}

    /**
     * TASK-1922 étape 3 — un texte par situation, au lieu d'un « statut »
     * unique.
     *
     * L'aidant est le `seller_id`, l'aidé le `buyer_id`. Un statut sans texte
     * dédié (chemin hérité `confirm()`, par exemple) garde le texte commun.
     */
    public static function slugPour(Transaction $transaction, object $destinataire): string
    {
        $estAidant = (string) ($destinataire->id ?? '') === (string) $transaction->seller_id;

        return match ($transaction->status) {
            'accepted' => $estAidant ? self::SLUG_AIDE_ACCEPTEE : self::SLUG_AIDE_ACCORDEE,
            'refused' => self::SLUG_DECLINEE,
            'completed' => $estAidant ? self::SLUG_MERCI : self::SLUG,
            default => self::SLUG,
        };
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // TASK-1922 étape 3 — le gabarit de la situation ; s'il manque
        // (organisation qui l'aurait supprimé), le texte commun d'avant.
        $slug = self::slugPour($this->transaction, $notifiable);
        // Étape 4 — en dernier, le texte par défaut du texte dédié
        // (`lang/*/gabarits_email.php`), avant la vue Blade.
        $template = $this->resolveTemplate($slug, $notifiable)
            ?? ($slug !== self::SLUG ? $this->resolveTemplate(self::SLUG, $notifiable) : null)
            ?? TexteParDefaut::pourNotifiable($slug, $notifiable);

        if ($template) {
            $service = $this->transaction->service;
            $title = $service ? $service->title : ($this->transaction->serviceRequest?->title ?? 'Échange');
            $points = (int) ($this->transaction->points_agreed ?? $this->transaction->points_proposed);
            $organisation = $this->transaction->organization;
            // L'AUTRE personne de l'entraide : celle qui vient d'agir.
            $autre = (string) ($notifiable->id ?? '') === (string) $this->transaction->seller_id
                ? $this->transaction->buyer
                : $this->transaction->seller;

            $emailer = app(EmailerService::class);
            $extraVars = [
                'title' => $title,
                'status_label' => $this->transaction->status_label,
                'points' => (string) $points,
                // TASK-1922 constat B — le lien porte l'organisation de
                // l'entraide : `/messages/{id}` seul se rattache à
                // l'organisation par défaut (404 ailleurs). Même correctif
                // que `NewMessageReceived` (T1795).
                'url' => $this->urlDansLOrganisation('messages.show', ['transaction' => $this->transaction->id]),
                'explorer_url' => $this->urlDansLOrganisation('explorer'),
                'organization_name' => (string) ($organisation?->name ?? ''),
                // TASK-1922 — le prénom du destinataire (repli : nom tel que saisi).
                'recipient_first_name' => $notifiable->publicFirstName(),
                'sender_first_name' => $autre?->publicFirstName() ?? __('profile.deactivated_user'),
                'sender_short_name' => $autre?->publicShortName() ?? __('profile.deactivated_user'),
                'points_received_sentence' => $points > 0
                    ? trans_choice('notifications.entraide_points_received_sentence', $points, [], $template->locale ?? null)
                    : __('notifications.entraide_points_received_sentence_offert', [], $template->locale ?? null),
            ];
            $vars = array_merge($emailer->availableVariables($notifiable), $extraVars);

            return (new MailMessage)
                ->subject($emailer->interpolateSubject($template->subject, $vars, array_keys($extraVars)))
                // TASK-1694 bug P — `markdown()` et non `view()` : c'est ce chemin
                // qui declenche l'habillage et l'incorporation des styles.
                ->markdown('emails.system-email', [
                    'html' => $emailer->interpolate($template->content_html, $vars, array_keys($extraVars)),
                ] + HabillageOrganisation::pour($this->transaction->organization, $template->slug, $template->locale));
        }

        return (new MailMessage)
            // TASK-1760 — le sujet aussi etait en francais code en dur.
            ->subject(__('messages.email_exchange.subject', ['statut' => $this->transaction->status_label]))
            ->markdown('emails.transaction_status', [
                'user' => $notifiable,
                'transaction' => $this->transaction,
            ]);
    }

    /**
     * TASK-1922 constat B — la route préfixée par l'organisation de
     * l'entraide, quand elle existe ; sinon la route courte.
     *
     * @param  array<string, mixed>  $parametres
     */
    private function urlDansLOrganisation(string $route, array $parametres = []): string
    {
        $organisation = $this->transaction->organization;

        if ($organisation !== null && Route::has('organization.'.$route)) {
            return route('organization.'.$route, ['organization' => $organisation->slug] + $parametres);
        }

        return route($route, $parametres);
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
        return app(SystemEmailTemplateResolver::class)->resolveForNotifiable($slug, $notifiable);
    }
}

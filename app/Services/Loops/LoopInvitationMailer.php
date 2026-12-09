<?php

namespace App\Services\Loops;

use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\User;
use App\Services\EmailerService;
use App\Services\LoopInvitationService;
use App\Support\Email\SystemEmailTemplateResolver;
use App\Support\Email\TexteParDefaut;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * L'envoi du courriel d'invitation a une Boucle.
 *
 * Ce code vivait en prive dans LoopInvitationController et n'etait donc
 * atteignable que par la route POST. La Card Membres envoie maintenant la meme
 * invitation sans quitter l'ecran : le recopier aurait garanti que les deux
 * chemins divergent — sur le gabarit choisi, sur les variables interpolees, ou
 * sur ce qui est journalise en cas d'echec.
 *
 * Le corps est repris tel quel, y compris son repli sur le gabarit Blade et sa
 * trace en cas de non-remise.
 *
 * ## TASK-1378 — ce mailer ne sert plus les membres de l'Organization
 *
 * Depuis le cutover, une invitation adressee a un membre de l'Organization part
 * par le pipeline Notifications : notification IN_APP, livraison EMAIL, file
 * dediee, preuve dans `email_logs`. Ce mailer reste la voie des INCONNUS — pas
 * de compte, ou un compte dans un autre tenant — pour qui aucune notification
 * ne peut exister.
 *
 * Le garde est ICI, et pas chez les appelants. Deux chemins de production
 * appellent `send()` — le controleur et la Card Membres — et un troisieme
 * arrivera. Poser la condition chez chacun serait une convention : elle tiendrait
 * jusqu'a ce que quelqu'un l'oublie, et l'oubli enverrait un email en double
 * sans rien casser de visible. Ici, le double envoi est structurellement
 * impossible, et tout futur appelant herite de la protection.
 */
class LoopInvitationMailer
{
    public function send(LoopInvitation $invitation): void
    {
        // Une seule autorite decide qui envoie — et elle recalcule en vif, sans
        // faire confiance a `invitation_type`, qui est fige a la creation.
        if (app(LoopInvitationService::class)->emailHandledByNotifications($invitation)) {
            return;
        }

        $compose = $this->compose($invitation);

        $subject = $compose['subject'];
        $html = $compose['body'];
        $fallbackReason = $compose['fallback_reason'];

        $logData = [
            'source' => 'loop-invitation',
            'invitation_id' => $invitation->id,
            'loop_id' => $invitation->loop_id,
            'organization_id' => $invitation->organization_id,
            'invitation_type' => $invitation->invitation_type,
            'recipient_email' => $invitation->recipient_email,
            'template_used' => $fallbackReason === null ? 'system_email_template' : 'blade_fallback',
            'fallback_reason' => $fallbackReason,
        ];

        // TASK-1894 — habille au nom de l'organisation de la Boucle.
        $html = \App\Support\Email\HabillageOrganisation::envelopper($html, $invitation->organization, 'loop_invitation');

        try {
            Mail::html($html, function ($message) use ($invitation, $subject) {
                $message->to($invitation->recipient_email)->subject($subject);
            });

            EmailLog::create([
                'user_id' => $invitation->sender_id,
                'organization_id' => $invitation->organization_id,
                'to_email' => $invitation->recipient_email,
                'subject' => $subject,
                'status' => 'sent',
                'data' => $logData,
            ]);
        } catch (\Throwable $e) {
            // The invitation row is already persisted and its link stays valid,
            // so a delivery failure is recoverable by re-sending; it must be
            // recorded rather than swallowed.
            EmailLog::create([
                'user_id' => $invitation->sender_id,
                'organization_id' => $invitation->organization_id,
                'to_email' => $invitation->recipient_email,
                'subject' => $subject,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'data' => $logData,
            ]);
        }
    }

    /**
     * TASK-1719 — CE QUE DIT un courriel d'invitation a une Boucle, en un seul
     * endroit.
     *
     * Extrait de `send()` sans une ligne de changement, pour une raison
     * precise. Depuis TASK-1378, une invitation adressee a un membre de
     * l'Organization ne passe plus par `send()` mais par le pipeline
     * Notifications. Or ce pipeline composait son corps depuis
     * `lang/<locale>/notifications.php` — un texte generique de cinq lignes — et
     * IGNORAIT le gabarit `loop_invitation` que le SuperAdmin administre dans
     * `/admin/system-email-templates`.
     *
     * Deux textes pour le meme fait, donc, selon que l'invite avait un compte
     * ou non : celui qu'on peut modifier partait aux inconnus, celui qu'on ne
     * peut pas partait aux membres. MASTER : « Reutiliser OBLIGATOIREMENT le
     * template systeme `loop_invitation` ».
     *
     * Rendre cette composition publique est la facon la moins chere de le
     * corriger : `NotificationEmailDeliverer` l'appelle au lieu de recopier
     * dix variables et un repli, et il n'existe plus qu'UNE autorite sur ce
     * texte.
     *
     * `$urlOverride` sert le JOURNAL. Le pipeline archive un corps expurge de
     * son jeton : composer deux fois — une avec le vrai lien, une avec le lien
     * masque — est plus sur que d'essayer de retirer un jeton d'un HTML deja
     * interpole.
     *
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    /**
     * TASK-1719 — le courriel qui dit « on vous a AJOUTE a cette Boucle ».
     *
     * Son PROPRE gabarit, `loop_member_added` (TASK-1720 volet C). Emprunter
     * `loop_invitation` disait « X vous invite a rejoindre » a quelqu'un qui
     * EST deja membre : le texte decrivait une demarche qui n'existe pas.
     *
     * Memes variables, meme resolveur, meme repli. `invitation_url` pointe
     * vers la Boucle elle-meme — il n'y a aucun jeton a suivre.
     *
     * `expires_at` repart vide, et c'est juste : un ajout n'expire pas.
     *
     * Passe par `rendreGabarit()`, qui porte la resolution du gabarit,
     * l'interpolation, le repli et sa trace.
     *
     * `compose()` ne l'emploie PAS : son bloc inline date d'avant et vient
     * d'etre livre tel quel par TASK-1719. L'y faire passer serait une
     * reecriture du chemin d'invitation, qui fonctionne — MASTER : « sans
     * reecrire le systeme d'emails ». La duplication est donc CONNUE et
     * assumee ici, pas ignoree ; elle se resorbera le jour ou un troisieme
     * courriel de Boucle la rendra couteuse.
     *
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    public function composeForMember(
        Loop $loop,
        User $membre,
        ?User $acteur = null,
        ?string $urlOverride = null,
        ?string $locale = null,
    ): array {
        $langue = $locale ?: app()->getLocale();
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            $organization = $loop->organization;
            // TASK-1720 — le SLUG, pas l'identifiant.
            //
            // `workspaceUrl()` rend l'UUID, et reste inchangee : dix appelants
            // l'emploient hors de ce perimetre, dont une garde de TASK-1079
            // qui asserte l'identifiant. Le lien d'un COURRIEL se lit et se
            // colle : il porte le slug, comme les vues depuis TASK-1717.
            //
            // Ce repli ne sert qu'a defaut d'`$urlOverride` — le pipeline de
            // notification en fournit toujours un.
            $url = $urlOverride ?? route('organization.loops.show', [
                'organization' => $loop->organization?->slug ?? $loop->organization_id,
                'loop' => $loop->slug ?: $loop->getKey(),
            ]);

            return $this->rendreGabarit(
                slug: 'loop_member_added',
                organizationId: (string) $loop->organization_id,
                langue: $langue,
                sender: $acteur,
                vars: [
                    'recipient_name' => $membre->publicDisplayName(),
                    'recipient_email' => $membre->email,
                    'sender_name' => $acteur?->fullName ?? '',
                    // TASK-1922 — prénoms (repli : nom tel que saisi) et « Prénom I. ».
                    'recipient_first_name' => $membre->publicFirstName(),
                    'sender_first_name' => $acteur?->publicFirstName() ?? __('profile.deactivated_user'),
                    'sender_short_name' => $acteur?->publicShortName() ?? __('profile.deactivated_user'),
                    'organization_name' => $organization?->name ?? '',
                    'loop_name' => $loop->name ?? '',
                    'loop_tagline' => $loop->tagline ?? '',
                    'personal_message' => __('loops.member_added_default_message', ['loop' => $loop->name]),
                    'invitation_url' => $url,
                    'expires_at' => '',
                    'app_name' => config('app.name'),
                ],
                repli: fn () => [
                    'subject' => __('loops.member_added_mail_subject', ['loop' => $loop->name]),
                    'html' => view('emails.loop-member-added', [
                        'loop' => $loop,
                        'organization' => $organization,
                        'membre' => $membre,
                        'acteur' => $acteur,
                        'url' => $url,
                    ])->render(),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    /**
     * TASK-1725 — le courriel qui dit « votre demande est ACCEPTEE ».
     *
     * ## Son propre gabarit, et pour la meme raison que `loop_member_added`
     *
     * `loop_member_added` dit « X vous a ajoute ». Or ici la personne a FAIT la
     * demarche et attend une reponse : le fait marquant n'est pas qu'on l'ait
     * mise quelque part, c'est qu'on ait dit oui. Emprunter l'autre gabarit
     * effacerait sa demande de l'histoire — et priverait le SuperAdmin de la
     * possibilite d'ecrire a un demandeur ce qu'il ne veut pas ecrire a une
     * personne ajoutee d'office.
     *
     * Memes variables, meme resolveur, meme repli : aucun systeme nouveau.
     * `sender_name` est le decideur, et il peut etre vide — une acceptation
     * automatique n'a personne a nommer, et le gabarit par defaut ne le cite
     * donc pas.
     *
     * `invitation_url` mene a la Boucle. Aucun jeton a suivre : la personne en
     * est membre a l'instant ou elle lit le message.
     *
     * `expires_at` repart vide : une acceptation n'expire pas.
     *
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    public function composeForJoinRequestAccepted(
        Loop $loop,
        User $demandeur,
        ?User $decideur = null,
        ?string $urlOverride = null,
        ?string $locale = null,
    ): array {
        $langue = $locale ?: app()->getLocale();
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            $organization = $loop->organization;

            // Le SLUG, comme `composeForMember()` : un lien de courriel se lit
            // et se colle. Ce repli ne sert qu'a defaut d'`$urlOverride`, que le
            // pipeline de notification fournit toujours.
            $url = $urlOverride ?? route('organization.loops.show', [
                'organization' => $loop->organization?->slug ?? $loop->organization_id,
                'loop' => $loop->slug ?: $loop->getKey(),
            ]);

            return $this->rendreGabarit(
                slug: 'loop_join_request_accepted',
                organizationId: (string) $loop->organization_id,
                langue: $langue,
                sender: $decideur,
                vars: [
                    'recipient_name' => $demandeur->publicDisplayName(),
                    'recipient_email' => $demandeur->email,
                    'sender_name' => $decideur?->fullName ?? '',
                    // TASK-1922 — prénoms (repli : nom tel que saisi) et « Prénom I. ».
                    'recipient_first_name' => $demandeur->publicFirstName(),
                    'sender_first_name' => $decideur?->publicFirstName() ?? __('profile.deactivated_user'),
                    'sender_short_name' => $decideur?->publicShortName() ?? __('profile.deactivated_user'),
                    'organization_name' => $organization?->name ?? '',
                    'loop_name' => $loop->name ?? '',
                    'loop_tagline' => $loop->tagline ?? '',
                    'personal_message' => __('loops.join_request_accepted_default_message', ['loop' => $loop->name]),
                    'invitation_url' => $url,
                    'expires_at' => '',
                    'app_name' => config('app.name'),
                ],
                repli: fn () => [
                    'subject' => __('loops.join_request_accepted_mail_subject', ['loop' => $loop->name]),
                    'html' => view('emails.loop-join-request-accepted', [
                        'loop' => $loop,
                        'organization' => $organization,
                        'demandeur' => $demandeur,
                        'decideur' => $decideur,
                        'url' => $url,
                    ])->render(),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    /**
     * TASK-1761 point 1 — la DEMANDE d'adhesion, pour le PROPRIETAIRE.
     *
     * Sa voisine `composeForJoinRequestAccepted()` porte la DECISION et va au
     * demandeur. Celle-ci porte la DEMANDE et va a celui qui doit decider : les
     * roles sont inverses, et c'est tout l'interet d'une methode distincte
     * plutot qu'un parametre de plus.
     *
     * Le lien mene a la Boucle : c'est de la que le proprietaire accepte ou
     * refuse. `$urlOverride` est toujours fourni par le pipeline de
     * notification — le repli ne sert qu'a un appel direct.
     *
     * @return array{subject: string, body: string}
     */
    public function composeForJoinRequestCreated(
        Loop $loop,
        User $proprietaire,
        ?User $demandeur = null,
        ?string $urlOverride = null,
        ?string $locale = null,
    ): array {
        $langue = $locale ?: app()->getLocale();
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            $organization = $loop->organization;

            $url = $urlOverride ?? route('organization.loops.show', [
                'organization' => $loop->organization?->slug ?? $loop->organization_id,
                'loop' => $loop->slug ?: $loop->getKey(),
            ]);

            return $this->rendreGabarit(
                slug: 'loop_join_request_created',
                organizationId: (string) $loop->organization_id,
                langue: $langue,
                sender: $demandeur,
                vars: [
                    'recipient_name' => $proprietaire->publicDisplayName(),
                    'recipient_email' => $proprietaire->email,
                    'organization_name' => $organization?->name ?? '',
                    'loop_name' => $loop->name ?? '',
                    // `publicDisplayName()` et non `fullName` : le demandeur
                    // peut etre desactive entre la demande et l'envoi, et cette
                    // methode sait le dire.
                    'requester_name' => $demandeur?->publicDisplayName() ?? __('profile.deactivated_user'),
                    // TASK-1922 — prénoms (repli : nom tel que saisi) et « Prénom I. ».
                    'recipient_first_name' => $proprietaire->publicFirstName(),
                    'requester_first_name' => $demandeur?->publicFirstName() ?? __('profile.deactivated_user'),
                    'requester_short_name' => $demandeur?->publicShortName() ?? __('profile.deactivated_user'),
                    'request_url' => $url,
                    'app_name' => config('app.name'),
                ],
                repli: fn () => [
                    'subject' => __('notifications.email.loop_join_request_created.subject'),
                    'html' => __('notifications.email.loop_join_request_created.body', ['url' => $url]),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    /**
     * TASK-1775 (CDC C3) — le courriel « une demande d'aide a ete publiee ».
     *
     * ## Memes variables, meme resolveur, meme repli que `composeForJoinRequestCreated()`
     *
     * Aucun systeme nouveau : ce courriel ne part QUE pour un membre qui a
     * explicitement allume le canal EMAIL pour CETTE Boucle precise —
     * `LoopNotificationPreference::email_enabled` — puisque c'est la seule
     * porte qui rend ce canal autre chose que du bruit de masse (voir le
     * docblock du catalogue). `recipient_name` reste le membre, `requester_name`
     * devient l'AUTEUR de la demande, pas un decideur.
     *
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    public function composeForHelpRequest(
        Loop $loop,
        User $destinataire,
        ?User $auteur = null,
        ?string $urlOverride = null,
        ?string $locale = null,
        string $titreDemande = '',
        // TASK-1942 Q — « Alpha et 2 autres » quand la meme demande est dans
        // d'autres Boucles du destinataire (`BouclesDUnMemeEnvoi::libelle()`).
        ?string $nomDeBoucleAffiche = null,
    ): array {
        $langue = $locale ?: app()->getLocale();
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
            $organization = $loop->organization;

            $url = $urlOverride ?? route('organization.loops.show', [
                'organization' => $loop->organization?->slug ?? $loop->organization_id,
                'loop' => $loop->slug ?: $loop->getKey(),
            ]);

            return $this->rendreGabarit(
                slug: 'loop_help_request_created',
                organizationId: (string) $loop->organization_id,
                langue: $langue,
                sender: $auteur,
                vars: [
                    'recipient_name' => $destinataire->publicDisplayName(),
                    'recipient_email' => $destinataire->email,
                    'organization_name' => $organization?->name ?? '',
                    'loop_name' => $nomDeBoucleAffiche ?? ($loop->name ?? ''),
                    // L'auteur peut avoir ete desactive entre la publication
                    // et l'envoi — meme garde que `composeForJoinRequestCreated()`.
                    'requester_name' => $auteur?->publicDisplayName() ?? __('profile.deactivated_user'),
                    // TASK-1922 — prénoms (repli : nom tel que saisi) et « Prénom I. ».
                    'recipient_first_name' => $destinataire->publicFirstName(),
                    'requester_first_name' => $auteur?->publicFirstName() ?? __('profile.deactivated_user'),
                    'requester_short_name' => $auteur?->publicShortName() ?? __('profile.deactivated_user'),
                    // TASK-1922 — le titre de la demande, pour dire ce qui est demandé.
                    'request_title' => $titreDemande,
                    'request_url' => $url,
                    'app_name' => config('app.name'),
                ],
                repli: fn () => [
                    'subject' => __('notifications.email.loop_help_request_created.subject'),
                    'html' => __('notifications.email.loop_help_request_created.body', ['url' => $url]),
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }
    }

    /**
     * TASK-1719 — resoudre le gabarit `loop_invitation`, l'interpoler, et
     * retomber proprement. En UN seul endroit.
     *
     * Les deux courriels — invitation et ajout direct — partagent ce bloc.
     * L'avoir recopie aurait garanti qu'ils divergent sur le gabarit choisi,
     * sur les variables admises, ou sur ce qui est journalise quand le repli
     * sert.
     *
     * @param  array<string, string>  $vars
     * @param  callable(): array{subject: string, html: string}  $repli
     * @return array{subject: string, body: string, fallback_reason: string|null}
     */
    /**
     * TASK-1751 — le moteur a ete EXTRAIT dans `GabaritEmail`.
     *
     * Une proposition d'echange avait besoin du meme rendu, et composer une
     * transaction depuis une classe nommee « LoopInvitationMailer » aurait
     * menti sur ce que fait le code. Recopier les quarante lignes aurait
     * garanti que les deux copies divergent.
     *
     * Cette methode reste ici parce que trois composeurs de ce fichier
     * l'appellent : elle delegue, sans rien changer au comportement.
     */
    private function rendreGabarit(
        string $slug,
        string $organizationId,
        string $langue,
        ?User $sender,
        array $vars,
        callable $repli,
    ): array {
        return app(\App\Support\Notifications\GabaritEmail::class)
            ->rendre($slug, $organizationId, $langue, $sender, $vars, $repli);
    }

    public function compose(LoopInvitation $invitation, ?string $urlOverride = null, ?string $locale = null): array
    {
        // TASK-1719 — la langue TRAVERSE la composition.
        //
        // Le pipeline Notifications fige la langue du destinataire au moment
        // de l'envoi : c'est la seule qu'on pourra affirmer plus tard. Sans la
        // faire descendre jusqu'ici, le gabarit serait choisi — et le repli
        // traduit — dans la langue de l'EXPEDITEUR, ce qui est la langue de
        // personne. `null` garde le comportement de `send()`, inchange.
        $langue = $locale ?: app()->getLocale();
        $langueOrigine = app()->getLocale();
        app()->setLocale($langue);

        try {
        $loop = $invitation->loop;
        $organization = $invitation->organization;
        $sender = $invitation->sender;
        $landingUrl = $urlOverride ?? route('loop-invitations.show', $invitation->token);
        $personalMessage = filled($invitation->message)
            ? $invitation->message
            : __('loops.invitation_default_message', ['loop' => $loop?->name]);

        // TASK-1694 bug M — la resolution passe par l'autorite unique. Elle ne
        // regardait que les lignes du tenant : une ligne « Global » lui etait
        // invisible. Les crans et leur ordre : voir
        // `SystemEmailTemplateResolver`.
        $resolver = app(SystemEmailTemplateResolver::class);
        $template = $resolver->resolve('loop_invitation', $invitation->organization_id, $langue);

        $emailer = app(EmailerService::class);
        $extraKeys = [
            'recipient_name', 'recipient_email', 'sender_name', 'organization_name',
            'loop_name', 'loop_tagline', 'personal_message', 'invitation_url',
            'expires_at', 'app_name', 'recipient_greeting',
        ];
        $vars = array_merge(
            $sender ? $emailer->availableVariables($sender) : [],
            [
                'recipient_name' => $invitation->recipient_name ?: $invitation->recipient_email,
                // TASK-1922 — « Bonjour Camille, » quand un nom est saisi, sinon
                // « Bonjour, » : jamais l'adresse email dans le salut.
                'recipient_greeting' => filled(trim((string) $invitation->recipient_name))
                    ? __('notifications.greeting_named', ['name' => trim((string) $invitation->recipient_name)])
                    : __('notifications.greeting_anonymous'),
                'recipient_email' => $invitation->recipient_email,
                'sender_name' => $sender?->fullName ?? '',
                'organization_name' => $organization?->name ?? '',
                'loop_name' => $loop?->name ?? '',
                'loop_tagline' => $loop?->tagline ?? '',
                'personal_message' => $personalMessage,
                'invitation_url' => $landingUrl,
                'expires_at' => optional($invitation->expires_at)->isoFormat('LL') ?? '',
                'app_name' => config('app.name'),
            ],
        );

        $fallbackReason = null;

        if ($template) {
            try {
                $subject = $emailer->interpolateSubject($template->subject, $vars, $extraKeys);
                $html = $emailer->interpolate($template->content_html, $vars, $extraKeys);
            } catch (\Throwable $e) {
                $fallbackReason = 'render_error: '.$e->getMessage();
            }
        } else {
            // Le diagnostic interroge LES MEMES crans que la resolution : une
            // question posee sur d'autres lignes que celles reellement
            // consultees produirait un journal faux.
            $fallbackReason = $resolver->diagnoseAbsence('loop_invitation', $invitation->organization_id);
        }

        // TASK-1922 étape 4 — d'abord le texte par défaut du gabarit (copie du
        // catalogue), rendu avec les mêmes variables ; la vue Blade ensuite.
        $parDefaut = $fallbackReason !== null
            ? TexteParDefaut::rendre('loop_invitation', $invitation->organization_id, $langue, $vars, $extraKeys)
            : null;

        if ($parDefaut !== null) {
            Log::warning('loop_invitation e-mail fell back to its default text', [
                'reason' => $fallbackReason,
                'invitation_id' => $invitation->id,
                'organization_id' => $invitation->organization_id,
                'locale' => $langue,
            ]);

            $subject = $parDefaut['subject'];
            $html = $parDefaut['html'];
        } elseif ($fallbackReason !== null) {
            Log::warning('loop_invitation e-mail fell back to the Blade template', [
                'reason' => $fallbackReason,
                'invitation_id' => $invitation->id,
                'organization_id' => $invitation->organization_id,
                'locale' => app()->getLocale(),
            ]);

            $subject = __('loops.invitation_mail_subject', ['loop' => $loop?->name]);
            $html = view('emails.loop-invitation', [
                'invitation' => $invitation,
                'loop' => $loop,
                'organization' => $organization,
                'sender' => $sender,
                'personalMessage' => $personalMessage,
                'landingUrl' => $landingUrl,
            ])->render();
        }


        return [
                'subject' => $subject,
                'body' => $html,
                'fallback_reason' => $fallbackReason,
            ];
        } finally {
            // Restauree quoi qu'il arrive : composer un courriel ne doit pas
            // laisser la requete en cours dans une autre langue.
            app()->setLocale($langueOrigine);
        }
    }
}

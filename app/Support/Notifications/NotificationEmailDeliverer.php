<?php

namespace App\Support\Notifications;

use App\Models\BlogComment;
use App\Models\EmailLog;
use App\Models\EntraideComment;
use App\Models\FeedPost;
use App\Models\FeedPostComment;
use App\Models\Loop;
use App\Models\LoopInvitation;
use App\Models\LoopJoinRequest;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\MemberNotificationDelivery;
use App\Models\Organization;
use App\Models\Transaction;
use App\Models\BlogPost;
use App\Models\BlogTodo;
use App\Models\User;
use App\Services\Blog\BlogCommentMailer;
use App\Services\Comments\CommentMentionMailer;
use App\Services\Entraide\EntraideCommentMailer;
use App\Services\Feed\FeedCommentMailer;
use App\Services\Blog\BlogCoAuthorMailer;
use App\Services\Blog\BlogPostMentionMailer;
use App\Support\Appli\AppliDuMembre;
use App\Services\Blog\BlogTodoAssignedMailer;
use App\Services\Feed\FeedMentionMailer;
use App\Services\Loops\LoopEventMailer;
use App\Services\Loops\LoopInvitationMailer;
use App\Services\Loops\LoopMentionMailer;
use App\Support\Email\HabillageOrganisation;
use App\Services\Transactions\TransactionProposalMailer;
use App\Models\Scopes\BelongsToOrganizationScope;
use App\Support\ScopedReadCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * TASK-1377 — livrer par email, une fois et une seule.
 *
 * ## Tout est RELU au moment du travail
 *
 * Un job attend en file. Ce qu'il transporte est une photo d'un etat passe :
 * entre l'emission et l'envoi, le destinataire a pu quitter l'Organization,
 * couper ses emails, changer de langue, ou l'objet metier a pu etre revoque.
 * Rien de ce qui decide n'est donc lu depuis la charge utile — notification,
 * destinataire, appartenance, langue, preference et cible sont relus ici.
 *
 * ## La prise de travail est ATOMIQUE, et c'est le cœur
 *
 * Un `SELECT` puis un `UPDATE` laissent une fenetre pendant laquelle deux
 * workers voient tous deux `pending` : l'email part deux fois. Ici, une SEULE
 * requete fait la transition, avec l'etat attendu dans son `WHERE`. Le nombre de
 * lignes affectees tranche : 1 = ce worker possede la livraison, 0 = un autre
 * l'a prise. Aucune fenetre, sur les deux moteurs.
 *
 * Cette clause `WHERE status = pending` porte la meme regle que la table de
 * transitions du modele — en version non concurrente. Elle ne l'affaiblit pas :
 * elle est strictement plus forte, parce qu'elle est atomique.
 *
 * ## `ambiguous` protege le destinataire, pas le systeme
 *
 * Si le transport leve APRES qu'on lui a remis le message, personne ne sait s'il
 * est parti. Marquer `failed` inviterait a rejouer, donc a envoyer deux fois ;
 * marquer `sent` affirmerait une livraison peut-etre inexistante. `ambiguous`
 * dit l'ignorance, et n'est jamais rejoue automatiquement.
 *
 * ## FRONTIERE H1 (review Fable, 03/09) — jamais `failed` apres le transport
 *
 * Le defaut trouve : `Mail::html()` peut REUSSIR — SMTP a peut-etre deja
 * accepte le message — et si `tracer()` ou le `save()` de la livraison echoue
 * JUSTE APRES, le code concluait `failed`. Faux : le message est peut-etre deja
 * parti, et `failed` inviterait a le renvoyer — exactement le double envoi que
 * ce pipeline existe pour empecher.
 *
 * La regle, et elle est stricte : AVANT que `Mail::html()` ait ete appele, une
 * exception connue sans remise conclut `failed`. A partir du moment ou l'appel
 * est FRANCHI — qu'il ait reussi ou leve — plus rien ne peut conclure `failed`.
 * `tracerSansEchouer()` et `conclureSansEchouer()` executent cette regle : elles
 * n'echouent JAMAIS vers l'appelant, meme si l'ecriture de secours echoue a son
 * tour. Si meme celle-ci echoue, la livraison reste `sending` — observable via
 * `claimed_at`, pas un silence, et reprise par un humain, jamais par un rejeu
 * automatique.
 *
 * ## `EmailLog` est ecrit EXPLICITEMENT
 *
 * Il n'existe aucun listener global sur l'envoi de mail dans ce depot : `Mail`
 * n'ecrit rien tout seul, seuls les appelants explicites le font. Mesure etablie
 * en T1376. Ce pipeline ecrit donc sa propre preuve — en cas de succes ET en cas
 * d'echec, sinon l'historique ne garderait trace que de ce qui a marche.
 *
 * ## TASK-1378 — le vrai lien part, le jeton n'est JAMAIS archive
 *
 * La cible d'une notification peut etre une URL porteuse d'un jeton d'acces
 * vivant. Elle doit atteindre le destinataire — un email sans son lien ne sert a
 * rien — et ne doit jamais entrer dans `email_logs`, qui est consultable et sans
 * expiration propre : un jeton d'action qui y dort reste utilisable.
 *
 * Le gabarit est donc rendu DEUX FOIS : une fois avec la vraie URL, qui part et
 * qui est hachee, une fois avec un marqueur expurge, qui est archive. Pas une
 * expression reguliere passee apres coup sur le rendu reel : une regex doit
 * deviner ce qui est un jeton, se trompe des que le gabarit change, et echoue en
 * SILENCE. Ici la valeur sensible n'entre simplement jamais dans le rendu
 * archive.
 *
 * Et cette classe ne connait AUCUNE cle metier : elle substitue un parametre
 * `:url` que tout gabarit de ce module recoit. Rien n'est specifique a
 * `loop.invitation`.
 *
 * ## M1 (review Fable) — `error_message` ne contient jamais de texte brut
 *
 * Un message d'exception SMTP peut porter un host, un port, un fragment de DSN
 * ou une reponse serveur brute. `email_logs` est une table CONSULTABLE — par
 * l'Explorer, par un futur ecran d'administration — donc pas l'endroit ou
 * stocker cela, meme pour du diagnostic interne. Seul un CODE STABLE y est
 * ecrit ; le `Throwable` complet part vers `report()`, hors de toute trace
 * durable consultable.
 */
final class NotificationEmailDeliverer
{
    /**
     * La file DEDIEE.
     *
     * La file `default` porte un historique qui ne doit etre ni draine ni
     * consomme par cette tranche. Un worker borne a cette file-ci ne peut pas y
     * toucher, meme par erreur.
     */
    public const QUEUE = 'notifications-email';

    /** La largeur de `member_notification_deliveries.diagnostic`. */
    private const DIAGNOSTIC_MAX = 120;

    /**
     * La largeur DEFENSIVE de `email_logs.error_message`.
     *
     * La colonne est `text`, donc sans limite technique — precisement pourquoi
     * une borne applicative est necessaire : rien d'autre n'empecherait un
     * futur appelant d'y glisser un texte long. Les codes ecrits ici font tous
     * moins de 40 caracteres ; la marge est large a dessein.
     */
    private const ERROR_MESSAGE_MAX = 200;

    /**
     * Le marqueur qui remplace la cible dans le corps ARCHIVE.
     *
     * TASK-1378 — la cible peut porter un jeton d'action vivant. Il doit
     * atteindre le destinataire et ne jamais entrer dans `email_logs`, table
     * consultable et sans expiration propre. Voir `rendre()`.
     */
    private const LIEN_EXPURGE = '[action-link-redacted]';

    /**
     * Le transport a ete sollicite, et son issue est INCONNUE — qu'il ait leve
     * ou que la remise ait reussi sans que la suite ait pu le confirmer.
     */
    private const ERROR_TRANSPORT_OUTCOME_UNKNOWN = 'transport_outcome_unknown';

    /**
     * Le transport a REUSSI, mais la journalisation ou la conclusion qui suit a
     * echoue. Voir la section H1 du docblock de la classe.
     */
    private const ERROR_POST_TRANSPORT_PERSISTENCE_FAILED = 'post_transport_persistence_failed';

    public function __construct(
        private readonly NotificationPreferenceResolver $preferences,
        private readonly NotificationTargetResolver $cibles,
    ) {}

    public function deliver(string $notificationId): void
    {
        $notification = MemberNotification::query()->whereKey($notificationId)->first();

        // La notification a disparu : la livraison a suivi par cascade. Il n'y a
        // rien a livrer, et ce n'est pas une erreur.
        if ($notification === null) {
            return;
        }

        $livraison = MemberNotificationDelivery::query()
            ->where('notification_id', $notification->id)
            ->forChannel(NotificationCatalogue::CHANNEL_EMAIL)
            ->first();

        if ($livraison === null) {
            return;
        }

        // La prise de travail decide QUI travaille. Tout ce qui suit n'est
        // execute que par le worker qui l'a obtenue.
        if (! $this->prendre($livraison)) {
            return;
        }

        $livraison->refresh();

        try {
            $this->livrer($notification, $livraison);
        } catch (Throwable $incident) {
            // On n'arrive ici que si quelque chose a echoue HORS remise au
            // transport — la remise, elle, a son propre traitement dans
            // `envoyer()`. Un echec ici n'a rien envoye.
            //
            // Le diagnostic est un CODE STABLE, jamais le message d'exception.
            // Un message de moteur peut depasser la colonne — mesure : 129
            // caracteres pour une violation de contrainte, contre 120 permis —
            // et l'ecriture echouerait alors PAR-DESSUS l'incident d'origine,
            // masquant completement sa cause. Il peut aussi transporter des
            // fragments de requete, donc de donnees.
            $this->conclure($livraison, NotificationDeliveryStatus::FAILED, 'delivery_internal_error');
        }
    }

    /**
     * La transition `pending -> sending`, en UNE requete.
     *
     * @return bool ce worker possede-t-il desormais la livraison ?
     */
    private function prendre(MemberNotificationDelivery $livraison): bool
    {
        $maintenant = now();

        $lignes = DB::table('member_notification_deliveries')
            ->where('id', $livraison->id)
            // L'etat attendu est DANS la clause : c'est ce qui rend la prise
            // atomique. Le relire d'abord en PHP rouvrirait la fenetre.
            ->where('status', NotificationDeliveryStatus::PENDING)
            ->update([
                'status' => NotificationDeliveryStatus::SENDING,
                'claimed_at' => $maintenant,
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => $maintenant,
            ]);

        return $lignes === 1;
    }

    private function livrer(MemberNotification $notification, MemberNotificationDelivery $livraison): void
    {
        $destinataire = User::query()->whereKey($notification->recipient_id)->first();

        if ($destinataire === null || blank($destinataire->email)) {
            $this->conclure($livraison, NotificationDeliveryStatus::SKIPPED_UNREACHABLE, 'recipient_missing_or_no_email');

            return;
        }

        // L'appartenance est relue a la source, sans passer par Eloquent : les
        // portees globales ne resolvent rien sous worker, faute de contexte de
        // requete. Meme raison qu'en T1372.
        $tenant = DB::table('users')->where('id', $destinataire->id)->value('organization_id');

        if ($tenant === null || $tenant !== $notification->organization_id) {
            $this->conclure($livraison, NotificationDeliveryStatus::SKIPPED_UNREACHABLE, 'recipient_left_organization');

            return;
        }

        // La preference COURANTE, pas celle d'au moment de l'emission.
        //
        // TASK-1775 (CDC C2) — « au moment de l'emission » s'entend AUSSI de
        // la sourdine par Boucle : un membre peut l'avoir coupee entre la
        // planification et ce rejeu. `$loopId` n'est fourni que pour la SEULE
        // cle collective concernee — le resolveur l'exige deja, redondant ici
        // par discipline d'appel plutot que par necessite.
        if (! $this->preferences->allows(
            $destinataire,
            (string) $notification->notification_key,
            NotificationCatalogue::CHANNEL_EMAIL,
            $this->loopIdPourPreference($notification),
        )) {
            $this->conclure($livraison, NotificationDeliveryStatus::SKIPPED_PREFERENCE, 'channel_disabled_by_member');

            return;
        }

        // TASK-1950 correctif 11 (decision Cyril, 11/12) — l'appli active avec
        // le Push remplace l'email de cette notification, sauf si le membre a
        // redemande ses emails. Relu ICI, au moment de livrer : une appli
        // inutilisee depuis plus de 30 jours rend l'email.
        if (app(AppliDuMembre::class)->remplaceLEmail(
            $destinataire,
            (string) $notification->notification_key,
            $this->loopIdPourPreference($notification),
        )) {
            $this->conclure($livraison, NotificationDeliveryStatus::SKIPPED_PREFERENCE, 'email_replaced_by_app_push');

            return;
        }

        // La cible COURANTE. Le resolveur verifie l'objet vivant — invitation
        // revoquee, acceptee, expiree — et rend `null` si elle n'est plus
        // atteignable. Envoyer un email vers un lien mort serait pire que ne
        // rien envoyer.
        $cible = $this->cibles->resolve($notification);

        if ($cible === null) {
            $this->conclure($livraison, NotificationDeliveryStatus::SKIPPED_UNREACHABLE, 'target_no_longer_reachable');

            return;
        }

        $this->envoyer($notification, $livraison, $destinataire, $cible);
    }

    private function envoyer(
        MemberNotification $notification,
        MemberNotificationDelivery $livraison,
        User $destinataire,
        string $cible,
    ): void {
        // La langue COURANTE du destinataire, figee ici : c'est la seule qu'on
        // pourra affirmer plus tard, la preference ayant pu changer depuis.
        $locale = (string) ($destinataire->preferred_locale ?: config('app.locale'));

        // TASK-1719 — le GABARIT ADMINISTRABLE d'abord, quand il en existe un.
        //
        // Avant : toute notification composait son corps depuis
        // `lang/<locale>/notifications.php`. Pour `loop.invitation`, cela
        // donnait deux textes pour le meme fait — le gabarit
        // `loop_invitation`, modifiable par le SuperAdmin, partait aux
        // inconnus par `LoopInvitationMailer`, et un texte generique de cinq
        // lignes partait aux membres de l'Organization par ce chemin-ci.
        $contenu = $this->rendreDepuisGabarit($notification, $cible, $locale, $destinataire)
            ?? $this->rendre((string) $notification->notification_key, $locale, $cible);

        if ($contenu === null) {
            // Aucune traduction pour cette cle. `__()` rendrait la cle elle-meme,
            // donc un email contenant `notifications.email.…` — ce qui est pire
            // que pas d'email du tout. Fail-closed, et le diagnostic le dit.
            $this->conclure($livraison, NotificationDeliveryStatus::FAILED, 'missing_email_translation');

            return;
        }

        // TASK-1809 (micro-sequence B) — AVANT tout usage de `$contenu` :
        // `Mail::html()`, le hachage et le journal doivent tous voir le MEME
        // corps habille. Voir `habiller()`.
        $contenu = $this->habiller($contenu, $notification, $locale);

        try {
            Mail::html($contenu['body'], function ($message) use ($destinataire, $contenu) {
                $message->to($destinataire->email)->subject($contenu['subject']);
            });
        } catch (Throwable $incident) {
            // Le transport a leve. On ne peut pas savoir si le message est parti
            // avant la coupure : c'est exactement ce que `ambiguous` designe.
            //
            // A partir d'ICI, le transport est FRANCHI — l'appel a eu lieu.
            // `tracerSansEchouer()` et `conclureSansEchouer()` n'echouent donc
            // jamais vers l'appelant : voir la section H1 du docblock de la
            // classe. Le `Throwable` complet part vers `report()` (M1) ; seul un
            // code stable atteint la trace durable.
            report($incident);

            $this->tracerSansEchouer($notification, $destinataire, $contenu, $locale, EmailLog::STATUS_AMBIGUOUS, self::ERROR_TRANSPORT_OUTCOME_UNKNOWN);
            $this->conclureSansEchouer($livraison, NotificationDeliveryStatus::AMBIGUOUS, self::ERROR_TRANSPORT_OUTCOME_UNKNOWN);

            return;
        }

        // FRONTIERE H1 — le transport a REUSSI : `Mail::html()` n'a pas leve.
        // SMTP a peut-etre deja accepte le message. A partir d'ici, plus AUCUNE
        // exception ne peut conclure `failed` — meme une exception levee par
        // `tracer()` ou par le `save()` de la livraison. `failed` inviterait a
        // renvoyer un message peut-etre deja parti : exactement le double envoi
        // que ce pipeline existe pour empecher.
        //
        // Le bloc vit dans un POINT DE SAUVEGARDE, pour la meme raison qu'en
        // T1372 (`NotificationEmitter`) : sur PostgreSQL, une requete qui echoue
        // ABANDONNE la transaction courante, et toute requete suivante echoue en
        // 25P02 tant qu'on n'a pas fait de rollback. Sans ce point de
        // sauvegarde, un echec ici rendrait aussi la connexion inutilisable pour
        // l'ecriture de secours qui suit — la garantie « meme si l'ecriture de
        // secours echoue a son tour » deviendrait fausse des qu'un appelant
        // ouvre sa propre transaction autour de `deliver()`.
        try {
            DB::transaction(function () use ($notification, $livraison, $destinataire, $contenu, $locale) {
                $this->tracer($notification, $destinataire, $contenu, $locale, EmailLog::STATUS_SENT, null);

                $livraison->status = NotificationDeliveryStatus::SENT;
                $livraison->sent_at = now();
                $livraison->save();
            });
        } catch (Throwable $incident) {
            report($incident);

            $this->conclureSansEchouer($livraison, NotificationDeliveryStatus::AMBIGUOUS, self::ERROR_POST_TRANSPORT_PERSISTENCE_FAILED);
        }
    }

    /**
     * TASK-1809 (micro-sequence B) — le corps administrable part HABILLE.
     *
     * Avant ce correctif, `envoyer()` remettait directement
     * `$contenu['body']` — un fragment HTML nu, sans style ni structure en
     * tableau — a `Mail::html()`. Mesure en base sur `bouclepro_prod_work` :
     * c'etait le cas de TOUTES les cles passant par ce pipeline (boucles,
     * echanges, entraide, blog), le chemin le plus emprunte au quotidien.
     *
     * Publier le theme `vendor/mail` (TASK-1809 micro-sequence A) NE SUFFIT
     * PAS ici : ce theme n'habille que ce qui passe par `->markdown()`
     * (notifications natives), jamais un `Mail::html()` direct sur du HTML
     * brut.
     *
     * ## Pourquoi PAS `emails.system-email.blade.php` / `Markdown::parse()`
     *
     * Premier essai, abandonne sur preuve : `Illuminate\Mail\Markdown::parse()`
     * ne traite un bloc `<div>`/`<p>`... comme du HTML brut intact que
     * jusqu'a la premiere LIGNE VIDE ; au-dela, tout redevient du markdown
     * ordinaire. Or les gabarits de repli Blade de ce module
     * (`loop-invitation.blade.php` et semblables) rendent sur plusieurs
     * lignes AVEC des lignes vides entre les balises — sortie Blade normale.
     * Reproduit directement : le marqueur expurge `[action-link-redacted]`
     * disparaissait du rendu, cassant `TASK1378LoopInvitationEmailCutoverTest`.
     * TASK-1694 bug P n'avait verifie qu'un fragment SANS ligne vide — la
     * conclusion de son docbloc ne generalise pas a tous les gabarits de ce
     * pipeline.
     *
     * ## Et PAS `CssToInlineStyles` (donc pas de `DOMDocument`) non plus
     *
     * Deuxieme essai, abandonne sur preuve lui aussi : `CssToInlineStyles`
     * inline bien le theme, mais passe par `DOMDocument::loadHTML()` /
     * `saveHTML()`, qui RE-ENCODE les caracteres qu'il juge invalides dans un
     * attribut `href` — verifie isolement : `[action-link-redacted]` en
     * ressortait `%5Baction-link-redacted%5D`. Le lien REEL ne contient
     * jamais ce genre de caractere et n'est pas affecte, mais le marqueur
     * expurge en est fait, et le corps archive ne devient plus celui qu'on
     * croit. La aussi, `TASK1378LoopInvitationEmailCutoverTest` l'a prouve,
     * pas suppose.
     *
     * La solution REUTILISE `emails.notification-shell.blade.php` (meme
     * structure en tableaux, memes classes CSS que le theme `vendor/mail`)
     * mais incorpore `bouclepro.css` dans un `<style>` du `<head>` — le MEME
     * choix deja accepte dans ce depot par `blog-invitation.blade.php` et
     * `referral-invitation.blade.php` (famille B, voir l'audit T1809) —
     * plutot que de l'inliner. Zero reanalyse du HTML administre : une pure
     * concatenation Blade, aucune bibliotheque ne reparse `$html`.
     *
     * Applique aux DEUX corps (`body` et `body_for_log`) : `body_hash`
     * doit hacher exactement ce qui est remis au transport, et le journal
     * doit rester visuellement coherent avec ce qui est reellement parti.
     *
     * @param  array{subject: string, body: string, body_for_log: string}  $contenu
     * @return array{subject: string, body: string, body_for_log: string}
     */
    private function habiller(array $contenu, ?MemberNotification $notification = null, ?string $locale = null): array
    {
        // TASK-1894 — habillage AU NOM DE L'ORGANISATION de la notification :
        // en-tete, signature « Prenom pour Organisation », lien vers ses
        // reglages (une notification se coupe toujours dans les reglages).
        // Memorise par tenant et langue (meme memoire que TASK-1799) : une
        // mention a N destinataires ne relit ni l'Organization ni son
        // administrateur N fois. Affichage seul, aucune decision d'acces.
        $habillage = $notification?->organization_id
            ? app(ScopedReadCache::class)->souviens(
                'habillage-organisation:'.$notification->organization_id.':'.($locale ?? app()->getLocale()),
                fn (): array => HabillageOrganisation::pour(
                    // Meme cle que NotificationTargetResolver : une seule lecture.
                    app(ScopedReadCache::class)->souviens(
                        'cible-organization:'.$notification->organization_id,
                        fn (): ?Organization => Organization::query()
                            ->withoutGlobalScope(BelongsToOrganizationScope::class)
                            ->whereKey($notification->organization_id)
                            ->first(),
                    ),
                    'notification',
                    $locale,
                ),
            )
            : [];

        // TASK-1950 correctif 8 — la memoire est par tenant et par langue ; le
        // fragment, lui, est propre a la notification : ajoute APRES, il mene
        // au reglage de SA cle sur la page des reglages.
        if (array_key_exists('reglagesUrl', $habillage)) {
            $habillage['reglagesUrl'] = HabillageOrganisation::ancrer(
                $habillage['reglagesUrl'],
                $notification?->notification_key,
            );
        }

        return [
            'subject' => $contenu['subject'],
            'body' => $this->envelopper($contenu['body'], $habillage),
            'body_for_log' => $this->envelopper($contenu['body_for_log'], $habillage),
            // TASK-1884 #7 — facultatif : un sujet qui porte un texte ecrit par
            // un membre (titre de tache) est archive sous sa forme expurgee.
            'subject_for_log' => $contenu['subject_for_log'] ?? $contenu['subject'],
        ];
    }

    /**
     * Garde anti-double-habillage : un corps qui est deja un DOCUMENT HTML
     * complet (balise `<html`) n'est jamais ré-enveloppe. Aucun appelant
     * actuel de `envoyer()` ne produit un tel corps — tous composent des
     * fragments via `GabaritEmail::rendre()` — mais cette garde reste la
     * seule chose qui empecherait un double habillage si un futur appelant
     * en produisait un.
     */
    private function envelopper(string $html, array $habillage = []): string
    {
        if (stripos($html, '<html') !== false) {
            return $html;
        }

        return view('emails.notification-shell', $habillage + [
            'html' => $html,
            'themeCss' => file_get_contents(resource_path('views/vendor/mail/html/themes/bouclepro.css')) ?: '',
        ])->render();
    }

    /**
     * Comme `tracer()`, mais n'echoue JAMAIS vers l'appelant.
     *
     * Reservee a l'APRES-transport : une exception ici ne doit pas remonter
     * jusqu'au `catch` de `deliver()`, qui conclurait `failed` — precisement ce
     * que la frontiere H1 interdit. Le point de sauvegarde protege la meme
     * chose que dans `envoyer()` : voir ce docblock.
     *
     * @param  array{subject: string, body: string}  $contenu
     */
    private function tracerSansEchouer(
        MemberNotification $notification,
        User $destinataire,
        array $contenu,
        string $locale,
        string $status,
        string $erreur,
    ): void {
        try {
            DB::transaction(fn () => $this->tracer($notification, $destinataire, $contenu, $locale, $status, $erreur));
        } catch (Throwable $incident) {
            report($incident);
        }
    }

    /**
     * Comme `conclure()`, mais n'echoue JAMAIS vers l'appelant.
     *
     * Meme raison que `tracerSansEchouer()`. Si cette ecriture de secours
     * echoue elle-meme — y compris a cause d'une transaction deja abandonnee
     * par l'incident qui a mene ici — la livraison reste `sending` : c'est
     * OBSERVABLE via `claimed_at`, pas un silence, et un humain, jamais un
     * rejeu automatique, la reprendra.
     */
    private function conclureSansEchouer(MemberNotificationDelivery $livraison, string $status, string $diagnostic): void
    {
        try {
            DB::transaction(fn () => $this->conclure($livraison, $status, $diagnostic));
        } catch (Throwable $incident) {
            report($incident);
        }
    }

    /**
     * Le sujet et LES DEUX CORPS, dans la langue du destinataire.
     *
     * ## Deux rendus du MEME gabarit, pas une expurgation apres coup
     *
     * TASK-1378 — la cible d'une notification peut etre une URL porteuse d'un
     * jeton d'acces vivant. Elle doit atteindre le destinataire, et ne doit
     * JAMAIS etre archivee : `email_logs` est une table consultable, sans
     * expiration propre, et un jeton d'action qui y dort reste utilisable.
     *
     * Le gabarit est donc rendu DEUX FOIS, avec deux valeurs de `:url` :
     *
     * - `body` — la vraie URL. C'est ce qui part, et ce qui est hache.
     * - `body_for_log` — le meme gabarit avec un marqueur expurge. C'est ce qui
     *   est archive.
     *
     * Deux rendus plutot qu'une expression reguliere passee sur le rendu reel :
     * une regex doit deviner ce qui est un jeton, se trompe des que le gabarit
     * change, et echoue en SILENCE — elle laisserait alors passer exactement ce
     * qu'elle existe pour retirer. Ici, la valeur sensible n'entre simplement
     * jamais dans le second rendu. La donnee ne doit pas ENTRER, pas etre
     * interdite de sortie.
     *
     * ## Cette methode ne connait AUCUNE cle metier
     *
     * Elle ne sait pas ce qu'est une invitation. Elle substitue un parametre
     * `:url` que tout gabarit d'email de ce module recoit, et le marqueur est
     * une constante. Rien ici n'est specifique a `loop.invitation` : le jour ou
     * une autre cle arrive, elle herite de la meme protection sans code
     * supplementaire.
     *
     * @return array{subject: string, body: string, body_for_log: string}|null
     */
    /**
     * TASK-1719 — le corps rendu par l'autorite METIER de cette notification,
     * quand il y en a une.
     *
     * Aujourd'hui une seule cle en a une : `loop.invitation`, dont
     * `LoopInvitationMailer::compose()` connait le gabarit administrable, ses
     * dix variables et son repli Blade. On l'APPELLE plutot que de recopier
     * tout cela ici — deux rendus du meme courriel finiraient par diverger, et
     * c'est exactement le defaut que cette TASK corrige.
     *
     * Le `switch` reste explicite plutot que de deviner un service a partir de
     * la cle : une convention de nommage marcherait jusqu'au jour ou quelqu'un
     * nomme une cle autrement, et echouerait alors en silence sur un email.
     *
     * `null` quand rien ne s'applique : l'appelant retombe sur les clefs de
     * langue, et le fail-closed en dessous n'est pas touche.
     *
     * @return array{subject: string, body: string, body_for_log: string}|null
     */
    private function rendreDepuisGabarit(
        MemberNotification $notification,
        string $cible,
        string $locale,
        User $destinataire,
    ): ?array {
        $cle = (string) $notification->notification_key;
        $mailer = app(LoopInvitationMailer::class);

        // TASK-1719 — l'ajout DIRECT dans une Boucle.
        //
        // Meme gabarit `loop_invitation` (demande MASTER), mais l'objet est la
        // BOUCLE : il n'existe aucune ligne `loop_invitations` sur ce chemin.
        if ($cle === NotificationCatalogue::LOOP_MEMBER_ADDED) {
            $loop = Loop::withoutGlobalScopes()->find((string) $notification->object_id);

            if ($loop === null) {
                return null;
            }

            $acteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            $reel = $mailer->composeForMember($loop, $destinataire, $acteur, $cible, $locale);
            $expurge = $mailer->composeForMember($loop, $destinataire, $acteur, self::LIEN_EXPURGE, $locale);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1802 (demande Cyril) — un Evenement propose dans une Boucle.
        //
        // `object_id` designe la BOUCLE (object_type = OBJECT_LOOP, meme
        // doctrine que LOOP_HELP_REQUEST_CREATED : c'est ce qui permet a la
        // sourdine PAR BOUCLE de s'appliquer). Le FAIT precis vit dans
        // `event_id`, qui porte l'identifiant du MESSAGE d'annonce ChatLoop —
        // `LoopEventMailer` y relit titre/date/description/lieu depuis son
        // `metadata`, sans seconde lecture de l'Evenement.
        if ($cle === NotificationCatalogue::LOOP_EVENT_CREATED) {
            $message = LoopMessage::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->event_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($message === null) {
                return null;
            }

            $acteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            $eventMailer = app(LoopEventMailer::class);
            $reel = $eventMailer->compose($message, $destinataire, $acteur, $cible, $locale);
            $expurge = $eventMailer->compose($message, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1772 — LA MENTION.
        //
        // Cette branche est la piece qu'on oublie, et le depot l'a oubliee
        // DEUX FOIS : T1751 (branche `OBJECT_TRANSACTION` manquante) et T1761
        // (cle et gabarit poses, aucune branche). Le symptome est le meme et
        // il est silencieux : `rendreDepuisGabarit()` rend `null`, l'email
        // **part quand meme** par le repli de langue — sans nom de Boucle ni
        // de personne — et rien ne le signale.
        //
        // L'objet est le MESSAGE (D5) : c'est lui qu'on relit, et c'est de lui
        // qu'on tire la Boucle. Scopes retires puis frontiere de tenant
        // reposee a la main, parce que ce code tourne sous worker.
        // TASK-1784 — le commentaire depose sous un article.
        //
        // Place AVANT la mention sans aucune signification d'ordre : cet
        // aiguillage est une suite de `if` sur des cles disjointes.
        if ($cle === NotificationCatalogue::BLOG_COMMENT_CREATED) {
            // Sans les scopes globaux, puis borne a la main : ce code tourne
            // sous worker, ou `BelongsToOrganizationScope` echoue FERME faute
            // de `current_organization`. Le commentaire ressortirait
            // introuvable, en silence.
            $commentaire = BlogComment::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($commentaire === null) {
                return null;
            }

            // L'AUTEUR DU COMMENTAIRE est l'acteur — pas le destinataire, qui
            // est l'auteur de l'article.
            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $commentaire->user_id);

            $commentMailer = app(BlogCommentMailer::class);
            $reel = $commentMailer->compose($commentaire, $destinataire, $acteur, $cible, $locale);
            // Le sixieme argument expurge AUSSI l'extrait : le courriel porte
            // la phrase ecrite par un membre, et `email_logs` n'a pas a
            // l'archiver (cf. `BlogCommentMailer::EXTRAIT_EXPURGE`).
            $expurge = $commentMailer->compose($commentaire, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1786 — le commentaire depose sous une annonce d'entraide.
        //
        // ## Cette branche est OBLIGATOIRE, et son absence est SILENCIEUSE
        //
        // Le commentaire juste au-dessus de `rendreDepuisGabarit()` consigne que
        // l'oubli s'est produit DEUX fois (T1751, puis T1761), et que le
        // symptome ne se signale pas : sans branche, la methode rend `null`,
        // l'email **part quand meme** par le repli de langue — sans nom de
        // personne ni titre d'annonce — et rien ne proteste.
        //
        // Il y a donc un test dedie qui cherche une chaine que SEUL le gabarit
        // administrable produit. « Email actif par defaut » ne prouverait rien :
        // le repli part aussi.
        if ($cle === NotificationCatalogue::ENTRAIDE_COMMENT_CREATED) {
            // Sans les scopes globaux, puis borne a la main : ce code tourne
            // sous worker, ou `BelongsToOrganizationScope` echoue FERME faute de
            // `current_organization`. Le commentaire ressortirait introuvable,
            // en silence.
            // Pas de `withoutGlobalScopes()` : ce modele ne porte aucune portee
            // d'Organization, et le retrait en bloc emporterait `SoftDeletes` —
            // un commentaire supprime repartirait en courriel.
            $commentaire = EntraideComment::query()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($commentaire === null) {
                return null;
            }

            // L'AUTEUR DU COMMENTAIRE est l'acteur — pas le destinataire, qui
            // est l'auteur de l'annonce.
            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $commentaire->user_id);

            $entraideMailer = app(EntraideCommentMailer::class);
            $reel = $entraideMailer->compose($commentaire, $destinataire, $acteur, $cible, $locale);
            // Le sixieme argument expurge AUSSI l'extrait : le courriel porte la
            // phrase ecrite par un membre, et `email_logs` n'a pas a l'archiver
            // (cf. `EntraideCommentMailer::EXTRAIT_EXPURGE`). Exigence nommee du
            // CDC §8.
            $expurge = $entraideMailer->compose($commentaire, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1810 — le commentaire depose sous un item du Flux.
        //
        // Meme avertissement que les deux branches voisines : sans elle,
        // `rendreDepuisGabarit()` rendrait `null` et l'email partirait quand
        // meme par le repli de langue, sans contexte ni extrait — en silence.
        if ($cle === NotificationCatalogue::FEED_POST_COMMENT_CREATED) {
            // Ni `FeedPostComment` ni `Organization` ne portent de portee
            // d'Organization (confirme par grep) : rien a retirer, la
            // frontiere de tenant est posee a la main par le
            // `where('organization_id', …)` ci-dessous.
            $commentaire = FeedPostComment::query()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($commentaire === null) {
                return null;
            }

            // L'AUTEUR DU COMMENTAIRE est l'acteur — pas le destinataire, qui
            // est la personne evoquee par l'item du Flux.
            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $commentaire->user_id);

            $feedMailer = app(FeedCommentMailer::class);
            $reel = $feedMailer->compose($commentaire, $destinataire, $acteur, $cible, $locale);
            // Le sixieme argument expurge AUSSI l'extrait : le courriel porte
            // la phrase ecrite par un membre, et `email_logs` n'a pas a
            // l'archiver (cf. `FeedCommentMailer::EXTRAIT_EXPURGE`).
            $expurge = $feedMailer->compose($commentaire, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1884 #7 — « {tache} sur « {15 premiers caracteres du titre}… » ».
        // La copie archivee expurge le TITRE DE LA TACHE (ecrit par un membre).
        if ($cle === NotificationCatalogue::BLOG_TODO_ASSIGNED) {
            $todo = BlogTodo::query()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            $post = $todo === null ? null : BlogPost::query()
                ->withoutGlobalScopes()
                ->whereKey($todo->blog_post_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($post === null) {
                return null;
            }

            $acteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            $mailer = app(BlogTodoAssignedMailer::class);
            $reel = $mailer->compose($todo, $post, $destinataire, $acteur, $cible, $locale);
            $journal = $mailer->compose($todo, $post, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $journal['body'],
                'subject_for_log' => $journal['subject'],
            ];
        }

        // TASK-1884 #1 — « {Prenom} vous a nomme co-auteur d'un article ». Sans
        // cette branche, le courriel partirait par le repli de langue, sans nom.
        // Frontiere de tenant posee a la main (job hors requete).
        if ($cle === NotificationCatalogue::BLOG_CO_AUTHOR_ADDED) {
            $post = BlogPost::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($post === null) {
                return null;
            }

            $acteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            $mailer = app(BlogCoAuthorMailer::class);
            $reel = $mailer->compose($post, $destinataire, $acteur, $cible, $locale);
            $journal = $mailer->compose($post, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $journal['body'],
            ];
        }

        // TASK-1950 correctif 10 — la mention dans le TEXTE d'un article. Sans
        // cette branche, l'email partirait par le repli de langue. Frontiere de
        // tenant posee a la main (job hors requete) ; un article retire ou
        // depublie ne part pas.
        if ($cle === NotificationCatalogue::BLOG_POST_MENTION_CREATED) {
            $post = BlogPost::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($post === null || ! $post->statusIsPublished()) {
                return null;
            }

            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $post->user_id);

            $mailer = app(BlogPostMentionMailer::class);
            $reel = $mailer->compose($post, $destinataire, $acteur, $cible, $locale);
            $journal = $mailer->compose($post, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $journal['body'],
            ];
        }

        // TASK-1942 — la mention dans un commentaire d'article ou d'entraide.
        // Sans cette branche, l'email partirait par le repli de langue, en
        // silence. Lecture sans portee globale pour le blog (worker), mais
        // `SoftDeletes` garde : un commentaire supprime ne part pas.
        if ($cle === NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED
            || $cle === NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED
            || $cle === NotificationCatalogue::FEED_COMMENT_MENTION_CREATED) {
            // TASK-1942 G — `FeedPostComment` ne porte aucune portée : borné par `organization_id` ci-dessous.
            $commentaire = match ($cle) {
                NotificationCatalogue::BLOG_COMMENT_MENTION_CREATED => BlogComment::query()->withoutGlobalScope(BelongsToOrganizationScope::class),
                NotificationCatalogue::FEED_COMMENT_MENTION_CREATED => FeedPostComment::query()->where('is_approved', true),
                default => EntraideComment::query(),
            };

            $commentaire = $commentaire
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($commentaire === null) {
                return null;
            }

            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $commentaire->user_id);

            $mentionMailer = app(CommentMentionMailer::class);
            $reel = $mentionMailer->compose($commentaire, $destinataire, $acteur, $cible, $locale);
            $expurge = $mentionMailer->compose($commentaire, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1880 — la mention dans une annonce du Flux. `FeedPost` ne porte
        // aucune portee d'Organization : la frontiere de tenant est posee a la
        // main. Sans cette branche, l'email partirait par le repli de langue.
        if ($cle === NotificationCatalogue::FEED_POST_MENTION_CREATED) {
            $post = FeedPost::query()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($post === null) {
                return null;
            }

            $acteur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $post->user_id);

            $mentionMailer = app(FeedMentionMailer::class);
            $reel = $mentionMailer->compose($post, $destinataire, $acteur, $cible, $locale);
            // Copie archivee : le message de l'annonce est expurge.
            $expurge = $mentionMailer->compose($post, $destinataire, $acteur, self::LIEN_EXPURGE, $locale, pourJournal: true);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        if ($cle === NotificationCatalogue::LOOP_MENTION_CREATED) {
            // TASK-1799 (B1) — le MESSAGE n'est volontairement PAS memorise
            // ici : voir le docblock de `NotificationTargetResolver::
            // loopMessage()` pour la raison (deux tests TASK-1772 exigent
            // qu'une modification du message DANS LA MEME portee reste
            // visible a la relecture suivante).
            $message = LoopMessage::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($message === null) {
                return null;
            }

            // L'AUTEUR du message est l'acteur de la notification — pas le
            // destinataire, qui est la personne mentionnee.
            //
            // TASK-1799 (C1) — `with('organization')` : `GabaritEmail::rendre()`
            // lit `$acteur->organization` (via `EmailerService::availableVariables()`)
            // pour composer les DEUX rendus (reel + journal). Sans
            // precharger, cette relation se charge paresseusement — une
            // requete de plus, par destinataire, pour la MEME Organization
            // que `compose()` lit deja par ailleurs. Aucun controle
            // d'autorisation ne s'appuie sur cette relation : seul l'AFFICHAGE
            // (nom de l'Organization dans le courriel) la consomme.
            //
            // TASK-1799 (B1) — « Auteur, lorsque sûr » : l'auteur du MESSAGE
            // est IDENTIQUE pour tous les destinataires d'une meme mention
            // (@tous ou individuelle), et rien ici ne s'appuie sur cette
            // lecture pour une decision d'autorisation — seul l'AFFICHAGE
            // (nom, Organization) la consomme. La cle inclut le tenant de la
            // notification : un meme `actor_id` relu sous un autre tenant,
            // dans un autre job, repartirait d'une lecture neuve.
            $actorId = (string) ($notification->actor_id ?? $message->sender_id);
            $auteur = app(ScopedReadCache::class)->souviens(
                'cible-acteur:'.$notification->organization_id.':'.$actorId,
                fn (): ?User => User::with('organization')->find($actorId),
            );

            // TASK-1799 (A1) — UN SEUL appel rend les deux variantes (reel +
            // copie expurgee pour `email_logs`) a partir d'UNE SEULE
            // resolution du gabarit administrable : voir le docblock de
            // `LoopMentionMailer::compose()`.
            $paire = app(LoopMentionMailer::class)
                ->compose($message, $destinataire, $auteur, $cible, self::LIEN_EXPURGE, $locale);

            return [
                'subject' => $paire['reel']['subject'],
                'body' => $paire['reel']['body'],
                'body_for_log' => $paire['journal']['body'],
            ];
        }

        // TASK-1761 point 1 — la DEMANDE d'adhesion, cote PROPRIETAIRE.
        //
        // ## Le defaut que cette branche ferme, trouve par la recette de Cyril
        //
        // La cle et le gabarit existaient, mais **aucune branche ne les
        // reliait** : `rendreDepuisGabarit()` rendait `null`, et l'email
        // partait par le repli de langue — sans le nom de la Boucle ni celui du
        // demandeur. Meme famille que la branche `OBJECT_TRANSACTION`
        // manquante de T1751 : ajouter une cle au catalogue ne suffit JAMAIS,
        // il faut aussi la brancher ici.
        //
        // L'objet est la DEMANDE, pas la Boucle : il faut la relire pour
        // l'atteindre. Scopes retires puis frontiere de tenant reposee a la
        // main — ce code tourne sous worker, ou `current_organization`
        // n'existe pas.
        if ($cle === NotificationCatalogue::LOOP_JOIN_REQUEST_CREATED) {
            $demande = LoopJoinRequest::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($demande === null) {
                return null;
            }

            $loop = Loop::withoutGlobalScopes()->find((string) $demande->loop_id);

            if ($loop === null) {
                return null;
            }

            // Le DEMANDEUR est l'acteur de la notification — pas le
            // destinataire, qui est le proprietaire.
            $demandeur = $notification->actor_id
                ? User::find((string) $notification->actor_id)
                : User::find((string) $demande->user_id);

            $reel = $mailer->composeForJoinRequestCreated($loop, $destinataire, $demandeur, $cible, $locale);
            $expurge = $mailer->composeForJoinRequestCreated($loop, $destinataire, $demandeur, self::LIEN_EXPURGE, $locale);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1725 (demande Cyril, 29/10) — la demande d'adhesion ACCEPTEE.
        //
        // L'objet de la notification est la DEMANDE, pas la Boucle : il faut donc
        // la relire pour atteindre la Boucle. Scopes retires puis frontiere de
        // tenant reposee a la main, comme partout sur ce chemin — ce code tourne
        // aussi sous worker, ou `current_organization` n'existe pas et ou le
        // fail-closed du scope rendrait l'objet introuvable.
        if ($cle === NotificationCatalogue::LOOP_JOIN_REQUEST_ACCEPTED) {
            $demande = LoopJoinRequest::query()
                ->withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                // Reverifiee ICI aussi : une notification survit a bien des
                // changements, et une garde qui ne s'applique qu'a l'ecriture
                // n'est pas une garde.
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($demande === null) {
                return null;
            }

            $loop = Loop::withoutGlobalScopes()->find((string) $demande->loop_id);

            if ($loop === null) {
                return null;
            }

            $decideur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            $reel = $mailer->composeForJoinRequestAccepted($loop, $destinataire, $decideur, $cible, $locale);
            $expurge = $mailer->composeForJoinRequestAccepted($loop, $destinataire, $decideur, self::LIEN_EXPURGE, $locale);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1751 — la proposition d'echange.
        //
        // L'objet EST la Transaction : rien a relire pour remonter ailleurs,
        // contrairement aux deux branches ci-dessus. Les scopes sont tout de
        // meme retires et la frontiere de tenant reposee a la main — ce code
        // tourne sous worker, ou `current_organization` n'existe pas et ou le
        // fail-closed du scope rendrait l'objet introuvable.
        if ($cle === NotificationCatalogue::TRANSACTION_PROPOSAL_CREATED) {
            $transaction = Transaction::withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($transaction === null) {
                return null;
            }

            $acteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;
            $composeur = app(TransactionProposalMailer::class);

            $reel = $composeur->compose($transaction, $destinataire, $acteur, $cible, $locale);
            $expurge = $composeur->compose($transaction, $destinataire, $acteur, self::LIEN_EXPURGE, $locale);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        // TASK-1775 (CDC C3) — la demande d'aide. L'objet EST la Boucle : rien
        // a relire pour remonter ailleurs, comme pour `TRANSACTION_PROPOSAL_CREATED`
        // ci-dessus. Sans cette branche, `rendreDepuisGabarit()` rendrait
        // `null` et l'email partirait par le repli de langue SANS nom de
        // Boucle ni d'auteur — exactement le defaut deja ferme deux fois sur
        // ce fichier (T1751, T1761).
        if ($cle === NotificationCatalogue::LOOP_HELP_REQUEST_CREATED) {
            $loop = Loop::withoutGlobalScopes()
                ->whereKey((string) $notification->object_id)
                ->where('organization_id', $notification->organization_id)
                ->first();

            if ($loop === null) {
                return null;
            }

            $auteur = $notification->actor_id ? User::find((string) $notification->actor_id) : null;

            // TASK-1922 — l'email dit CE QUI est demandé. `event_id` est
            // l'identifiant du message de demande (`LoopMessageService::
            // notifierLaDemandeDAide()`), relu dans la même Boucle.
            $demande = LoopMessage::withoutGlobalScopes()
                ->whereKey((string) $notification->event_id)
                ->where('loop_id', $loop->id)
                ->first();
            $titre = $demande === null ? '' : (trim((string) ($demande->metadata['title'] ?? ''))
                ?: Str::limit(trim((string) $demande->body), 140));

            // TASK-1942 Q — la meme demande dans d'autres Boucles du
            // destinataire : un seul email, qui le dit (« Alpha et 2 autres »).
            $boucles = app(BouclesDUnMemeEnvoi::class);
            $nomAffiche = $boucles->libelle((string) $loop->name, $boucles->nombrePour($notification), $locale);

            $reel = $mailer->composeForHelpRequest($loop, $destinataire, $auteur, $cible, $locale, $titre, $nomAffiche);
            $expurge = $mailer->composeForHelpRequest($loop, $destinataire, $auteur, self::LIEN_EXPURGE, $locale, $titre, $nomAffiche);

            return [
                'subject' => $reel['subject'],
                'body' => $reel['body'],
                'body_for_log' => $expurge['body'],
            ];
        }

        if ($cle !== NotificationCatalogue::LOOP_INVITATION) {
            return null;
        }

        $invitation = LoopInvitation::find((string) $notification->object_id);

        if ($invitation === null) {
            return null;
        }

        $reel = app(LoopInvitationMailer::class)->compose($invitation, $cible, $locale);

        // Composé une SECONDE fois avec le lien masque : le journal archive un
        // corps sans jeton, et retirer un jeton d'un HTML deja interpole serait
        // une devinette. Deux rendus, aucune expression reguliere.
        $expurge = app(LoopInvitationMailer::class)->compose($invitation, self::LIEN_EXPURGE, $locale);

        return [
            'subject' => $reel['subject'],
            'body' => $reel['body'],
            'body_for_log' => $expurge['body'],
        ];
    }

    private function rendre(string $notificationKey, string $locale, string $cible): ?array
    {
        // Les points de la cle sont remplaces : `loop.invitation` produirait
        // `notifications.email.loop.invitation.subject`, que le resolveur de
        // traductions lit comme une HIERARCHIE de groupes — le fichier
        // `notifications`, puis `email.loop.invitation.subject`. La cle devient
        // alors introuvable pour une raison qui n'a rien a voir avec son
        // contenu. `loop_invitation` leve l'ambiguite.
        $racine = 'notifications.email.'.str_replace('.', '_', $notificationKey);

        if (! Lang::has($racine.'.subject', $locale) || ! Lang::has($racine.'.body', $locale)) {
            return null;
        }

        return [
            'subject' => (string) __($racine.'.subject', [], $locale),
            'body' => (string) __($racine.'.body', ['url' => e($cible)], $locale),
            'body_for_log' => (string) __($racine.'.body', ['url' => self::LIEN_EXPURGE], $locale),
        ];
    }

    /**
     * La preuve historique, ecrite explicitement.
     *
     * Ecrite aussi quand l'issue est incertaine : un historique qui ne garderait
     * que les succes ne servirait a rien le jour ou il faut comprendre ce qui
     * s'est passe.
     *
     * `$erreur` est un CODE STABLE, jamais un message d'exception brut (M1,
     * review Fable) — voir la section M1 du docblock de la classe. Borne ici
     * DEFENSIVEMENT malgre tout : la colonne est `text`, donc sans limite
     * technique, et rien d'autre n'empecherait un futur appelant d'y glisser un
     * texte long.
     *
     * ## `body_html` archive le corps EXPURGE, `body_hash` hache le corps REEL
     *
     * TASK-1378 — et la dissymetrie est DELIBEREE, c'est tout l'interet :
     *
     * - `body_html` recoit `body_for_log`, ou la cible est remplacee par un
     *   marqueur. Aucun jeton d'action vivant n'entre donc dans une table
     *   consultable et sans expiration propre.
     * - `body_hash` hache `body` — le corps REELLEMENT remis au transport. Un
     *   hachage du corps expurge ne repondrait a rien : la seule question utile
     *   est « le message parti est-il bien celui qu'on croit ? », et elle porte
     *   sur ce qui est parti.
     *
     * Consequence assumee : le hachage ne se verifie pas en recalculant depuis
     * `body_html`. C'est le prix de ne pas archiver le jeton, et c'est le bon
     * cote du compromis.
     *
     * @param  array{subject: string, body: string, body_for_log: string}  $contenu
     */
    private function tracer(
        MemberNotification $notification,
        User $destinataire,
        array $contenu,
        string $locale,
        string $status,
        ?string $erreur,
    ): void {
        $journal = new EmailLog([
            'user_id' => (string) $destinataire->id,
            'to_email' => (string) $destinataire->email,
            'subject' => $contenu['subject_for_log'] ?? $contenu['subject'],
            'status' => $status,
            'error_message' => $erreur === null ? null : mb_substr($erreur, 0, self::ERROR_MESSAGE_MAX),
            'organization_id' => (string) $notification->organization_id,
        ]);

        // Ces colonnes sont hors `fillable` : elles ne viennent jamais d'une
        // requete, seulement d'ici.
        $journal->notification_id = (string) $notification->id;
        $journal->locale = $locale;
        $journal->body_html = $contenu['body_for_log'];
        $journal->body_hash = hash('sha256', $contenu['body']);
        $journal->save();
    }

    /**
     * Pose l'etat de fin.
     *
     * Le diagnostic est borne DEFENSIVEMENT, meme si tous les appelants passent
     * aujourd'hui des codes courts : une ecriture qui deborde la colonne
     * echouerait en cascade et remplacerait l'incident a diagnostiquer par un
     * incident de stockage.
     */
    private function conclure(MemberNotificationDelivery $livraison, string $status, string $diagnostic): void
    {
        $livraison->status = $status;
        $livraison->diagnostic = mb_substr($diagnostic, 0, self::DIAGNOSTIC_MAX);
        $livraison->save();
    }

    /**
     * TASK-1775 — l'identifiant de Boucle a transmettre au resolveur de
     * preference, et SEULEMENT pour la cle collective concernee.
     *
     * TASK-1778 — la regle elle-meme a demenage au catalogue
     * (`loopScopeFor`), ou elle n'est plus ecrite qu'une fois. Elle vivait en
     * quatre copies identiques, et une regle de securite recopiee quatre fois
     * finit par diverger dans la copie qu'on oublie. Cette methode ne garde
     * que l'adaptation du modele vers la regle.
     */
    private function loopIdPourPreference(MemberNotification $notification): ?string
    {
        return NotificationCatalogue::loopScopeFor(
            (string) $notification->notification_key,
            $notification->object_id === null ? null : (string) $notification->object_id,
        );
    }
}

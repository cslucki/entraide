<?php

namespace App\Services;

use App\Http\Controllers\NewsletterSubscriptionController;
use App\Jobs\SendBulkEmailToRecipient;
use App\Models\BugReport;
use App\Models\BulkEmailSend;
use App\Models\BulkEmailSendRecipient;
use App\Models\EmailHeader;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\LoginLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\Email\HabillageOrganisation;
use App\Support\Email\HelpDigestBlocks;
use App\Support\Email\RelancesCiblees;
use App\Support\Devices\DeviceKind;
use App\Support\Email\SystemEmailTemplateResolver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * TASK-1803 — l'outil « Envoi emails » du superadmin.
 *
 * ## TASK-1861 — reservation atomique, envoi deporte vers la Managed Queue
 *
 * `sendNextBatch()` ne telephone plus le SMTP lui-meme : il RESERVE, par
 * lot plafonne a 50 (inchange), les destinataires encore `pending`, puis
 * dispatche UN job par destinataire reserve (`SendBulkEmailToRecipient`,
 * meme famille que `SendLoopInvitationEmail` TASK-1860). La reservation
 * (`claimRecipient()`) reprend A L'IDENTIQUE l'idiome de
 * `NotificationEmailDeliverer::prendre()` (TASK-1377) : une UNIQUE requete
 * UPDATE conditionnee sur l'etat attendu, le nombre de lignes affectees
 * tranchant qui possede la ligne — aucune fenetre de double envoi, meme
 * sous deux declenchements concurrents sur le meme lot.
 *
 * La cible (Organization x filtre membres) reste resolue UNE FOIS a la
 * creation et figee en lignes `bulk_email_send_recipients` : voir le
 * docblock de la migration pour pourquoi (re-resoudre le meme filtre a
 * chaque lot decalerait silencieusement "le lot suivant" si un membre
 * s'inscrit, change d'Organization ou remplit sa bio entre deux clics).
 */
class BulkEmailSendService
{
    /** TASK-1883 — gabarit systeme global de la newsletter. */
    public const NEWSLETTER_SLUG = 'weekly_help_digest';

    /**
     * TASK-1939 point 2 (demande Cyril, 08/12) — les modeles de newsletter que
     * le menu de `/admin/newsletter` propose, dans son ordre ; le premier est
     * le defaut.
     *
     * @var array<string, string> slug du modele systeme => libelle du menu
     */
    public const NEWSLETTER_MODELES = [
        self::NEWSLETTER_SLUG => 'Newsletter d’entraide (weekly_help_digest)',
        self::GOOGLE_PLAY_SLUG => 'Version bêta de l’appli sur Google Play (google_play_info)',
    ];

    /**
     * TASK-1939 point 3 — 2e modele : l'invitation a tester la beta Android sur
     * Google Play. Pas de sections d'entraide : chaque destinataire la recoit,
     * qu'il y ait des nouvelles dans son organisation ou non.
     */
    public const GOOGLE_PLAY_SLUG = 'google_play_info';

    /** TASK-1939 — le lien du bouton de google_play_info quand « URL téléchargement » est vide. */
    public const URL_TELECHARGEMENT_PAR_DEFAUT = 'https://play.google.com/store/apps/details?id=com.bouclepro.app';

    /** La newsletter d'entraide (sections, nouveaux arrivants), et pas un autre modele ? */
    public static function estNewsletterEntraide(?string $slug): bool
    {
        return in_array($slug, [null, '', self::NEWSLETTER_SLUG], true);
    }

    /** Blocs memorises le temps d'une instance (un job). */
    private ?HelpDigestBlocks $blocs = null;

    /** @var array<string, CarbonInterface> TASK-1923 — par (envoi, organisation). */
    private array $debutsArrivants = [];

    public function __construct(private readonly EmailerService $emailer) {}

    /**
     * Les membres cibles par (Organization, filtre de presentation).
     *
     * `$organizationId === null` veut dire « toutes les Organizations » —
     * jamais confondu avec une Organization qui n'existerait pas : c'est
     * l'appelant (le contrôleur) qui valide l'UUID avant d'arriver ici.
     */
    public function resolveRecipients(?string $organizationId, string $memberFilter): Builder
    {
        return User::query()
            ->activeAccount()
            // « Membres des Organizations » : un compte orphelin (SuperAdmin
            // plateforme compris, `organization_id` NULL) n'est membre d'AUCUNE
            // Organization et ne doit jamais recevoir un envoi "toutes les
            // Organizations" — l'exclure ici evite qu'il se glisse par defaut.
            ->whereNotNull('organization_id')
            ->when($organizationId !== null, fn (Builder $q) => $q->where('organization_id', $organizationId))
            ->when(
                $memberFilter === BulkEmailSend::MEMBER_FILTER_NO_PRESENTATION,
                // TASK-1803 — « presentation » = bio remplie, definition canonique
                // de `App\Support\Onboarding\MemberOnboardingSteps::doneFor()`.
                // Aucun drapeau persiste n'existe pour cet etat ; on interroge la
                // MEME colonne, jamais une copie.
                fn (Builder $q) => $q->where(fn (Builder $qq) => $qq->whereNull('bio')->orWhere('bio', '')),
            )
            ->orderBy('id');
    }

    public function countRecipients(?string $organizationId, string $memberFilter): int
    {
        return $this->resolveRecipients($organizationId, $memberFilter)->count();
    }

    /**
     * @param  array<string, mixed>  $data  champs deja valides par le contrôleur
     */
    public function createSend(array $data, User $admin): BulkEmailSend
    {
        return DB::transaction(function () use ($data, $admin) {
            $send = BulkEmailSend::create([
                'organization_id' => $data['organization_id'],
                'member_filter' => $data['member_filter'],
                'content_source' => $data['content_source'],
                'email_template_id' => $data['email_template_id'] ?? null,
                'subject' => $data['subject'] ?? null,
                'content_format' => $data['content_format'] ?? null,
                'content_raw' => $data['content_raw'] ?? null,
                'status' => BulkEmailSend::STATUS_DRAFT,
                'total_recipients' => 0,
                'sent_count' => 0,
                'failed_count' => 0,
                'created_by' => $admin->id,
            ]);

            $userIds = $this->resolveRecipients($data['organization_id'], $data['member_filter'])
                ->pluck('id');

            if ($userIds->isEmpty()) {
                // TASK-1803 — sans ce `total_recipients` explicite ci-dessus,
                // l'instance en memoire ne porterait PAS le defaut `0` de la
                // colonne (Eloquent ne le lit qu'en rechargeant la ligne) :
                // `$send->total_recipients` vaudrait NULL, et la comparaison
                // stricte `=== 0` du contrôleur ne verrait jamais ce cas.
                return $send;
            }

            $now = now();
            $rows = $userIds->map(fn (string $userId) => [
                'id' => (string) Str::orderedUuid(),
                'bulk_email_send_id' => $send->id,
                'user_id' => $userId,
                'status' => BulkEmailSendRecipient::STATUS_PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

            // `insert()` en lot, jamais `create()` ligne a ligne : un envoi a
            // plusieurs centaines de destinataires ne doit pas couter autant de
            // requetes que de lignes.
            foreach (array_chunk($rows, 500) as $chunk) {
                BulkEmailSendRecipient::query()->insert($chunk);
            }

            $send->update([
                'total_recipients' => $userIds->count(),
                'status' => BulkEmailSend::STATUS_SENDING,
            ]);

            return $send->fresh();
        });
    }

    /**
     * Reserve jusqu'a `$batchSize` destinataires encore `pending` et
     * dispatche un job par destinataire effectivement reserve.
     *
     * Ne dit JAMAIS combien ont ete envoyes : l'envoi est deporte, donc
     * inconnu au moment ou cette methode rend la main. `queued` est le seul
     * compte fiable a cet instant precis.
     *
     * @return array{queued: int, remaining: int}
     */
    public function sendNextBatch(BulkEmailSend $send, int $batchSize = 50): array
    {
        $candidateIds = $send->recipients()
            ->where('status', BulkEmailSendRecipient::STATUS_PENDING)
            ->orderBy('created_at')
            ->limit($batchSize)
            ->pluck('id');

        $queued = 0;

        foreach ($candidateIds as $recipientId) {
            if (! $this->claimRecipient($recipientId)) {
                // Un autre declenchement concurrent a deja reserve cette
                // ligne precise entre notre SELECT et cette tentative : on
                // ne la retente pas, exactement ce que cette reservation
                // existe pour empecher.
                continue;
            }

            // `rescue()` rend `null` dans les DEUX branches ici (le
            // dispatch comme la fermeture de rattrapage ne rendent rien) :
            // son resultat ne peut donc pas distinguer succes et echec.
            // Un drapeau capture par reference le peut.
            $dispatched = true;

            rescue(
                fn () => Bus::dispatch(new SendBulkEmailToRecipient((string) $recipientId)),
                function (Throwable $e) use ($recipientId, &$dispatched): void {
                    $dispatched = false;

                    // La mise en file a echoue AVANT tout appel SMTP : on
                    // SAIT avec certitude que rien n'a ete tente, donc il
                    // est sur de revenir a `pending` pour un prochain lot —
                    // contrairement a une panne APRES le transport, ceci
                    // n'est jamais ambigu.
                    BulkEmailSendRecipient::whereKey($recipientId)
                        ->where('status', BulkEmailSendRecipient::STATUS_QUEUED)
                        ->update(['status' => BulkEmailSendRecipient::STATUS_PENDING]);

                    Log::error('Email notification failed after successful business action', [
                        'event' => 'bulk_email_recipient_dispatch_failed',
                        'bulk_email_send_recipient_id' => $recipientId,
                        'exception_class' => $e::class,
                    ]);
                },
                false,
            );

            if ($dispatched) {
                $queued++;
            }
        }

        $remaining = $send->recipients()->where('status', BulkEmailSendRecipient::STATUS_PENDING)->count();

        return ['queued' => $queued, 'remaining' => $remaining];
    }

    /**
     * La transition `pending -> queued`, en UNE requete — meme idiome que
     * `NotificationEmailDeliverer::prendre()` (TASK-1377). L'etat attendu
     * est DANS la clause `WHERE` : c'est ce qui rend la reservation
     * atomique. Le relire d'abord en PHP rouvrirait la fenetre.
     */
    public function claimRecipient(string $recipientId): bool
    {
        return BulkEmailSendRecipient::whereKey($recipientId)
            ->where('status', BulkEmailSendRecipient::STATUS_PENDING)
            ->update(['status' => BulkEmailSendRecipient::STATUS_QUEUED]) === 1;
    }

    /**
     * TASK-1861 (revue MASTER, correctif avant fusion) — la transition
     * `queued -> processing`, EN UNE requete, meme idiome que
     * `claimRecipient()`. Une simple lecture de `$recipient->status` ne
     * suffit PAS : deux workers qui liraient tous deux `queued` avant que
     * l'un d'eux n'ecrive franchiraient tous deux la garde et enverraient
     * deux fois. Seul le nombre de lignes affectees par CETTE requete
     * tranche qui possede desormais la ligne.
     */
    public function claimForProcessing(string $recipientId): bool
    {
        return BulkEmailSendRecipient::whereKey($recipientId)
            ->where('status', BulkEmailSendRecipient::STATUS_QUEUED)
            ->update(['status' => BulkEmailSendRecipient::STATUS_PROCESSING]) === 1;
    }

    /**
     * Le travail d'UN destinataire DEJA reserve — appele par
     * `SendBulkEmailToRecipient::handle()`. Tout est RELU au moment du
     * travail : le destinataire, l'envoi parent et l'utilisateur sont une
     * photo d'un etat passe au moment du dispatch.
     */
    public function processRecipient(string $recipientId): void
    {
        $recipient = BulkEmailSendRecipient::find($recipientId);

        if ($recipient === null) {
            Log::warning('BulkEmailSendService: destinataire introuvable au moment du traitement.', [
                'bulk_email_send_recipient_id' => $recipientId,
            ]);

            return;
        }

        // TASK-1861 (revue MASTER) — prise de travail ATOMIQUE. Remplace la
        // simple lecture `$recipient->status !== QUEUED` : celle-ci laissait
        // une fenetre ou deux executions du MEME job (redelivraison
        // "at-least-once", deux workers) pouvaient toutes deux la franchir
        // avant qu'aucune n'ecrive, et donc envoyer deux fois.
        if (! $this->claimForProcessing($recipientId)) {
            Log::warning('BulkEmailSendService: destinataire non reserve au moment du traitement, ignore.', [
                'bulk_email_send_recipient_id' => $recipientId,
                'status' => $recipient->status,
            ]);

            return;
        }

        $send = BulkEmailSend::find($recipient->bulk_email_send_id);

        if ($send === null) {
            Log::warning('BulkEmailSendService: envoi introuvable au moment du traitement.', [
                'bulk_email_send_recipient_id' => $recipientId,
            ]);

            return;
        }

        // TASK-1883 — une newsletter peut viser plusieurs organisations : le
        // tenant est celui du DESTINATAIRE, jamais celui de l'envoi.
        // TASK-1925 R2 — une relance aussi.
        $contexte = $send->estNewsletter() || $send->estRelance()
            ? User::query()->whereKey($recipient->user_id)->value('organization_id')
            : $send->organization_id;

        $this->withOrganizationContext($contexte, function () use ($recipient, $send): void {
            $user = User::find($recipient->user_id);

            if ($user === null) {
                // Le membre a ete supprime pendant l'envoi : la ligne reste
                // comme trace, mais il n'y a plus personne a qui ecrire.
                // Pre-transport, donc un `failed` propre — jamais ambigu.
                $recipient->update(['status' => BulkEmailSendRecipient::STATUS_FAILED]);
                $send->increment('failed_count');
                $this->maybeComplete($send);

                return;
            }

            // TASK-1883 — desabonne entre-temps, ou plus rien a montrer pour son
            // organisation : rien n'est envoye, la ligne est marquee `skipped`.
            if ($send->estNewsletter() && $this->newsletterPour($user, $send) === null) {
                $recipient->update(['status' => BulkEmailSendRecipient::STATUS_SKIPPED]);
                $this->maybeComplete($send);

                return;
            }

            // TASK-1925 R2 — l'etape faite entre-temps (ou bloque, ou plus de
            // Boucle a rejoindre) : on ne relance pas, la ligne est `skipped`.
            if ($send->estRelance() && $this->relancePour($user, $send) === null) {
                $recipient->update(['status' => BulkEmailSendRecipient::STATUS_SKIPPED]);
                $this->maybeComplete($send);

                return;
            }

            $log = $this->sendOne($user, $send, $send->creator);

            if ($log === null) {
                // TASK-1861 (revue MASTER) — le transport a ete SOLLICITE
                // (reussi ou leve, `sendOne()` l'a deja absorbe), mais la
                // PREUVE elle-meme (`EmailLog::create()`) n'a pas pu
                // s'ecrire. FRONTIERE H1 : a partir de la sollicitation du
                // transport, plus rien ne peut conclure `failed`. On tente
                // `ambiguous` ; si MEME cette ecriture echoue, la ligne
                // reste `processing` — observable, jamais silencieusement
                // perdue, et jamais rejouee automatiquement.
                try {
                    DB::transaction(fn () => $recipient->update(['status' => BulkEmailSendRecipient::STATUS_AMBIGUOUS]));
                } catch (Throwable $e) {
                    report($e);
                    Log::error('BulkEmailSendService: aucune preuve ecrite apres une tentative SMTP, destinataire reste `processing` — reconciliation manuelle necessaire.', [
                        'bulk_email_send_recipient_id' => $recipient->id,
                    ]);

                    return;
                }

                Log::warning('BulkEmailSendService: journal introuvable apres une tentative de transport (echec de persistance), destinataire marque ambigu — reconciliation manuelle necessaire.', [
                    'bulk_email_send_recipient_id' => $recipient->id,
                ]);

                $this->maybeComplete($send);

                return;
            }

            try {
                DB::transaction(fn () => $recipient->update([
                    'status' => match ($log->status) {
                        EmailLog::STATUS_SENT => BulkEmailSendRecipient::STATUS_SENT,
                        EmailLog::STATUS_AMBIGUOUS => BulkEmailSendRecipient::STATUS_AMBIGUOUS,
                        default => BulkEmailSendRecipient::STATUS_FAILED,
                    },
                    'email_log_id' => $log->id,
                ]));
            } catch (Throwable $e) {
                report($e);
                // Le journal EXISTE (voir `email_log_id` ci-dessous) : la
                // reconciliation manuelle part de la, meme si cette
                // ecriture-ci a echoue.
                Log::error('BulkEmailSendService: le destinataire n a pas pu etre mis a jour apres une tentative SMTP, reste `processing` — reconciliation manuelle necessaire.', [
                    'bulk_email_send_recipient_id' => $recipient->id,
                    'email_log_id' => $log->id,
                ]);

                return;
            }

            match ($log->status) {
                EmailLog::STATUS_SENT => $send->increment('sent_count'),
                // `ambiguous` n'est NI confirme envoye NI confirme echoue —
                // ne grossit aucun des deux compteurs, voir le docblock de
                // `BulkEmailSendRecipient`.
                EmailLog::STATUS_AMBIGUOUS => null,
                default => $send->increment('failed_count'),
            };

            $this->maybeComplete($send);
        });
    }

    /**
     * L'envoi passe `completed` quand plus AUCUNE ligne n'est `pending`,
     * `queued` NI `processing` — jamais seulement quand `pending` atteint
     * zero : une ligne `queued`/`processing` est un job en vol ou en cours
     * d'execution, pas un travail termine. Idempotent : deux jobs qui
     * concluent au meme instant ne font que poser la MEME valeur deux fois,
     * sans effet de bord supplementaire.
     */
    private function maybeComplete(BulkEmailSend $send): void
    {
        $remaining = $send->recipients()
            ->whereIn('status', [
                BulkEmailSendRecipient::STATUS_PENDING,
                BulkEmailSendRecipient::STATUS_QUEUED,
                BulkEmailSendRecipient::STATUS_PROCESSING,
            ])
            ->count();

        if ($remaining === 0) {
            $send->update(['status' => BulkEmailSend::STATUS_COMPLETED]);
        }
    }

    /**
     * Idiome repris du reste de la famille (TASK-1854/1855/1857/1858/1860),
     * adapte a la seule particularite de ce modele : `organization_id` NULL
     * est une valeur a part entiere (« toutes les Organizations »), pas une
     * absence a combler.
     *
     * TASK-1861 (revue MASTER, correctif avant fusion) — NULL lie
     * desormais EXPLICITEMENT « aucun tenant », au lieu de ne rien faire.
     * Un worker de Managed Queue persiste entre deux jobs : ne RIEN faire
     * pour un envoi « toutes les Organizations » aurait laisse en place le
     * tenant eventuellement encore lie par le JOB PRECEDENT traite par le
     * MEME worker — une fuite de contexte entre jobs, pas une absence de
     * contexte. `forgetInstance()` ferme cette fenetre.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function withOrganizationContext(?string $organizationId, callable $callback): mixed
    {
        $hadPrevious = app()->bound('current_organization');
        $previous = $hadPrevious ? app('current_organization') : null;

        $organization = $organizationId !== null
            ? Organization::query()->whereKey($organizationId)->first()
            : null;

        if ($organization) {
            app()->instance('current_organization', $organization);
        } else {
            // `organization_id` NULL, OU l'Organization visee a disparu :
            // aucun tenant n'est lie pour CE destinataire — jamais celui,
            // eventuellement perime, d'un job precedent traite par le MEME
            // worker persistant.
            app()->forgetInstance('current_organization');
        }

        try {
            return $callback();
        } finally {
            if ($hadPrevious) {
                app()->instance('current_organization', $previous);
            } else {
                app()->forgetInstance('current_organization');
            }
        }
    }

    /**
     * Un apercu de ce qu'UN destinataire donne recevrait reellement — meme
     * rendu que `sendOne()`, jamais re-derive : l'ecran de confirmation
     * affichait `{{ first_name }}` au mot pres (TASK-1803 correctif), ce
     * qu'aucun test Feature (qui ne regarde jamais le HTML du recapitulatif
     * au pixel pres) ne pouvait voir. Les variables sont REELLES pour ce
     * destinataire precis ; chaque autre destinataire recevra les siennes.
     *
     * @param  array<string, mixed>  $data  champs deja valides par le contrôleur
     * @return array{subject: string, body: string, isHtml: bool}
     */
    public function previewFor(array $data, ?EmailTemplate $template, User $sampleUser): array
    {
        return $this->renderContent(
            $data['content_source'],
            $template,
            $data['subject'] ?? null,
            $data['content_format'] ?? null,
            $data['content_raw'] ?? null,
            $this->emailer->availableVariables($sampleUser),
        );
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array{subject: string, body: string, isHtml: bool}
     */
    private function renderContent(string $contentSource, ?EmailTemplate $template, ?string $subjectRaw, ?string $contentFormat, ?string $contentRaw, array $variables): array
    {
        if ($contentSource === BulkEmailSend::CONTENT_SOURCE_TEMPLATE) {
            $subject = $this->emailer->interpolateSubject($template->subject, $variables);
            $body = $this->emailer->interpolate($template->content_html, $variables);
            $isHtml = true;
        } elseif ($contentFormat === BulkEmailSend::CONTENT_FORMAT_HTML) {
            $subject = $this->emailer->interpolateSubject((string) $subjectRaw, $variables);
            // TASK-1803 — meme conversion que l'affichage de la bio
            // (`resources/views/profile/show.blade.php`), jamais une nouvelle :
            // le composant TipTap reutilise sans modification serialise en
            // Markdown, converti en HTML seulement au moment d'envoyer.
            $body = markdown(
                $this->emailer->interpolateRaw((string) $contentRaw, $variables),
                ['renderer' => ['soft_break' => "<br />\n"]],
            );
            $isHtml = true;
        } else {
            $subject = $this->emailer->interpolateSubject((string) $subjectRaw, $variables);
            $body = $this->emailer->interpolateRaw((string) $contentRaw, $variables);
            $isHtml = false;
        }

        return ['subject' => $subject, 'body' => $body, 'isHtml' => $isHtml];
    }

    /**
     * TASK-1861 (revue MASTER, correctif avant fusion) — rend `null` quand
     * le transport a ete SOLLICITE (reussi ou leve) mais que la PREUVE
     * elle-meme (`EmailLog::create()`) n'a pas pu s'ecrire. Ne laisse
     * JAMAIS une exception de persistance remonter apres le transport :
     * l'appelant (`processRecipient()`) doit pouvoir conclure sans jamais
     * risquer de rejouer un envoi peut-etre deja parti.
     */
    /**
     * TASK-1883 — cree un envoi de newsletter : une ou plusieurs organisations
     * (`$organizationIds` vide = toutes), comptes actifs abonnes, et seulement
     * dans les organisations qui ont quelque chose a montrer.
     *
     * TASK-1923 — `newcomer_count` / `newcomer_since` : les nouveaux arrivants
     * (0 par defaut : aucun ; depuis la derniere newsletter par defaut).
     *
     * @param  array{organization_ids: list<string>, subject: ?string, demand_count: int, offer_count: int, blog_count?: int, event_count?: int, newcomer_count?: int, newcomer_since?: string}  $data
     */
    public function createNewsletterSend(array $data, User $admin): BulkEmailSend
    {
        return DB::transaction(function () use ($data, $admin) {
            $ids = array_values(array_unique($data['organization_ids'] ?? []));

            $send = BulkEmailSend::create([
                'organization_id' => count($ids) === 1 ? $ids[0] : null,
                // TASK-1939 point 3 — modele choisi et public « Android » (google_play_info).
                'member_filter' => BulkEmailSend::filtreDesAppareils(BulkEmailSend::appareilsDuFiltre($data['member_filter'] ?? null)),
                'content_source' => BulkEmailSend::CONTENT_SOURCE_NEWSLETTER,
                'system_template_slug' => array_key_exists((string) ($data['system_template_slug'] ?? ''), self::NEWSLETTER_MODELES) ? $data['system_template_slug'] : self::NEWSLETTER_SLUG,
                'subject' => filled($data['subject'] ?? null) ? $data['subject'] : null,
                // TASK-1937 — signature propre a l'envoi (nulle = automatique).
                'signature' => filled($data['signature'] ?? null) ? trim((string) $data['signature']) : null,
                'signature_tagline' => filled($data['signature_tagline'] ?? null) ? trim((string) $data['signature_tagline']) : null,
                'include_header' => (bool) ($data['include_header'] ?? false),
                'app_download_url' => filled($data['app_download_url'] ?? null) ? trim((string) $data['app_download_url']) : null,
                'demand_count' => $data['demand_count'],
                'offer_count' => $data['offer_count'],
                'blog_count' => (int) ($data['blog_count'] ?? 0),
                'event_count' => (int) ($data['event_count'] ?? 0),
                'newcomer_count' => (int) ($data['newcomer_count'] ?? 0),
                'newcomer_since' => $data['newcomer_since'] ?? BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER,
                'newcomer_full_names' => (bool) ($data['newcomer_full_names'] ?? false),
                // TASK-1924 L5 — envoyee depuis l'admin d'une organisation : son modele.
                'organization_template' => (bool) ($data['organization_template'] ?? false),
                'status' => BulkEmailSend::STATUS_DRAFT,
                'total_recipients' => 0,
                'sent_count' => 0,
                'failed_count' => 0,
                'created_by' => $admin->id,
            ]);

            $send->organizations()->sync($ids);

            $userIds = $this->newsletterRecipients($ids, (int) $data['demand_count'], (int) $data['offer_count'], (int) ($data['blog_count'] ?? 0), (int) ($data['event_count'] ?? 0), (int) $send->newcomer_count, $send)->pluck('id');

            $now = now();
            foreach ($userIds->chunk(500) as $lot) {
                BulkEmailSendRecipient::query()->insert($lot->map(fn (string $userId) => [
                    'id' => (string) Str::orderedUuid(),
                    'bulk_email_send_id' => $send->id,
                    'user_id' => $userId,
                    'status' => BulkEmailSendRecipient::STATUS_PENDING,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            $send->update([
                'total_recipients' => $userIds->count(),
                'status' => $userIds->isEmpty() ? BulkEmailSend::STATUS_COMPLETED : BulkEmailSend::STATUS_SENDING,
            ]);

            return $send->fresh();
        });
    }

    /**
     * Destinataires d'une newsletter : comptes actifs, abonnes, des
     * organisations visees qui ont au moins une demande ou proposition.
     *
     * TASK-1923 — des nouveaux arrivants suffisent. `$send` porte la periode
     * (null : depuis la derniere newsletter). Le seul arrivant d'une
     * organisation sans autre nouvelle reste dans la liste : son email est
     * ecarte au traitement (`newsletterPour()` rend null, ligne `skipped`).
     *
     * @param  list<string>  $organizationIds  vide = toutes
     */
    public function newsletterRecipients(array $organizationIds, int $demandCount, int $offerCount, int $blogCount = 0, int $eventCount = 0, int $newcomerCount = 0, ?BulkEmailSend $send = null): Builder
    {
        $blocs = new HelpDigestBlocks;
        $send ??= new BulkEmailSend;
        $entraide = self::estNewsletterEntraide($send->system_template_slug);
        $avecContenu = Organization::query()
            ->when($organizationIds !== [], fn ($q) => $q->whereIn('id', $organizationIds))
            ->get()
            // TASK-1939 point 3 — un autre modele (google_play_info) n'a pas de sections : toutes les organisations visees.
            ->filter(fn (Organization $org) => ! $entraide || $blocs->aDuContenu($org, $demandCount, $offerCount, $blogCount, $eventCount, $newcomerCount, $newcomerCount > 0 ? $this->arrivesDepuis($send, $org) : null))
            ->pluck('id')
            ->all();

        // TASK-1923 C5 (cahier Newsletter-relances, §5.3 ; arbitrage Cyril,
        // 01/12) — `eligibleForLoop()` plutot que `activeAccount()` : en plus
        // des bannis, ni email non verifie, ni compte en attente de
        // validation. La MEME definition que les nouveaux arrivants
        // (`HelpDigestBlocks`) : la newsletter ne parle qu'a ceux qu'elle
        // presenterait. Jumeau, 01/12 : 0 abonne sur 84 n'est concerne.
        return User::query()
            ->eligibleForLoop()
            ->whereNull('newsletter_unsubscribed_at')
            // TASK-1881 — un membre bloque a la connexion ne pourrait ouvrir aucun lien.
            ->whereNull('login_blocked_at')
            ->whereIn('organization_id', $avecContenu)
            // TASK-1939 — appareils coches (Android, iOS, ordinateur, tablette) : au moins une connexion
            // depuis l'un d'eux, classee comme les compteurs de l'historique des connexions.
            ->when(BulkEmailSend::appareilsDuFiltre($send->member_filter) !== [], fn (Builder $q) => $q->whereIn('id', LoginLog::query()
                ->select('user_id')
                ->whereIn('user_agent', array_merge(...array_map(
                    fn (string $cle) => DeviceKind::agentsPourCle($cle),
                    BulkEmailSend::appareilsDuFiltre($send->member_filter),
                )))))
            ->orderBy('id');
    }

    /**
     * TASK-1883 — l'etat d'une newsletter pour son ecran de progression.
     * TASK-1924 L5 : deplace ici depuis `AdminNewsletterController`, partage
     * avec l'admin d'organisation.
     *
     * @return array<string, int|bool>
     */
    public function progressionNewsletter(BulkEmailSend $send): array
    {
        $parStatut = $send->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $n = fn (string $statut) => (int) ($parStatut[$statut] ?? 0);

        $etat = [
            'total' => (int) $send->total_recipients,
            'pending' => $n(BulkEmailSendRecipient::STATUS_PENDING),
            'queued' => $n(BulkEmailSendRecipient::STATUS_QUEUED) + $n(BulkEmailSendRecipient::STATUS_PROCESSING),
            'sent' => $n(BulkEmailSendRecipient::STATUS_SENT),
            'failed' => $n(BulkEmailSendRecipient::STATUS_FAILED),
            'ambiguous' => $n(BulkEmailSendRecipient::STATUS_AMBIGUOUS),
            'skipped' => $n(BulkEmailSendRecipient::STATUS_SKIPPED),
        ];
        $etat['done'] = $etat['pending'] === 0 && $etat['queued'] === 0;

        return $etat;
    }

    /**
     * TASK-1923 — debut de la periode des nouveaux arrivants, pour CET envoi
     * et CETTE organisation (arbitrage Cyril, 01/12).
     *
     * Tout est compte depuis la creation de l'envoi, jamais depuis l'instant
     * du traitement : le premier et le dernier lot d'un meme envoi montrent la
     * meme periode. Un apercu (envoi pas encore cree) compte depuis
     * maintenant.
     *
     *  - `7` / `14` / `30` : autant de jours avant l'envoi ;
     *  - `last_newsletter` : la creation de la derniere newsletter ANTERIEURE
     *    qui a ete envoyee a au moins un membre de l'organisation (une ligne
     *    `sent`). Une newsletter qui visait d'autres organisations, ou que
     *    personne de celle-ci n'a recue, ne compte pas. Aucune : 7 jours.
     */
    public function arrivesDepuis(BulkEmailSend $send, Organization $org): CarbonInterface
    {
        $reference = $send->created_at ?? now();
        $reglage = (string) ($send->newcomer_since ?: BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER);

        if ($reglage !== BulkEmailSend::NEWCOMER_SINCE_LAST_NEWSLETTER) {
            return $reference->copy()->subDays((int) $reglage);
        }

        $cle = ($send->exists ? $send->getKey() : 'apercu').'|'.$org->getKey().'|'.$reference->getTimestamp();

        return $this->debutsArrivants[$cle] ??= BulkEmailSend::query()
            ->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)
            // TASK-1939 — seule une newsletter d'entraide fixe la periode, jamais google_play_info.
            ->where(fn ($q) => $q->whereNull('system_template_slug')->orWhere('system_template_slug', self::NEWSLETTER_SLUG))
            ->when($send->exists, fn ($q) => $q->whereKeyNot($send->getKey()))
            ->where('created_at', '<', $reference)
            ->whereIn('id', BulkEmailSendRecipient::query()
                ->select('bulk_email_send_id')
                ->where('status', BulkEmailSendRecipient::STATUS_SENT)
                ->whereIn('user_id', User::query()->select('id')->where('organization_id', $org->getKey())))
            ->latest('created_at')
            ->first(['id', 'created_at'])
            ?->created_at
            ?? $reference->copy()->subDays(HelpDigestBlocks::ARRIVANTS_JOURS_PAR_DEFAUT);
    }

    /**
     * Le courriel de newsletter de CE destinataire, ou null s'il ne faut rien
     * envoyer (desabonne, organisation sans contenu, gabarit absent).
     * `$apercu` : rendu meme sans contenu, lien de desinscription inerte.
     *
     * Gabarit GLOBAL pour une newsletter du SuperAdmin : une organisation ne
     * surcharge pas le texte envoye a toutes. TASK-1924 L5 — une newsletter
     * envoyee depuis l'admin d'une organisation (`organization_template`)
     * prend le modele de CETTE organisation s'il est actif, le global sinon. Langue du membre ; blocs developpes AVANT
     * l'interpolation ; habillage `emails.system-email`, comme l'apercu.
     *
     * @return array{subject: string, body: string, unsubscribe_url: string}|null
     */
    public function newsletterPour(User $user, BulkEmailSend $send, bool $apercu = false): ?array
    {
        $org = $user->organization;

        if ($org === null || ($user->newsletter_unsubscribed_at !== null && ! $apercu)) {
            return null;
        }

        $demandes = (int) ($send->demand_count ?? 3);
        $propositions = (int) ($send->offer_count ?? 3);
        $billets = (int) ($send->blog_count ?? 0);
        $evenements = (int) ($send->event_count ?? 0);
        // TASK-1923 — le destinataire ne se voit pas parmi les arrivants ; s'il
        // en est le seul et qu'il n'y a rien d'autre, il n'a rien a lire.
        $arrivants = (int) ($send->newcomer_count ?? 0);
        $depuis = $arrivants > 0 ? $this->arrivesDepuis($send, $org) : null;
        $this->blocs ??= new HelpDigestBlocks;

        if (! $apercu && self::estNewsletterEntraide($send->system_template_slug) && ! $this->blocs->aDuContenu($org, $demandes, $propositions, $billets, $evenements, $arrivants, $depuis, $user)) {
            return null;
        }

        $langue = in_array($user->preferred_locale, ['fr', 'en'], true) ? $user->preferred_locale : 'fr';
        $gabarit = app(SystemEmailTemplateResolver::class)->resolve(
            $send->system_template_slug ?: self::NEWSLETTER_SLUG,
            $send->organization_template ? $send->organization_id : null,
            $langue,
        );

        if ($gabarit === null) {
            Log::warning('[TASK-1883] gabarit global de newsletter introuvable : rien envoye.', ['locale' => $langue]);

            return null;
        }

        // TASK-1891 (Cyril, 23/11) — l'apercu montre le MEME lien que l'envoi :
        // scope a l'organisation, signe. Le membre de l'apercu est fictif : son
        // lien a la bonne forme, mais ne mene a aucun compte (404).
        $desinscription = NewsletterSubscriptionController::urlDesinscription($user);
        $vars = $this->emailer->availableVariables($user) + [
            'recipient_name' => $user->publicDisplayName(),
            // TASK-1922 — le prénom du destinataire (repli : nom tel que saisi).
            'recipient_first_name' => $user->publicFirstName(),
            'organization_name' => (string) $org->name,
            'explorer_url' => $org->is_default ? route('explorer') : route('organization.explorer', ['organization' => $org->slug]),
            'unsubscribe_url' => $desinscription,
            'app_name' => (string) config('app.name'),
            // TASK-1891 (Cyril, 23/11) — « [OFSH] - newsletter du 21/11/26 ».
            'newsletter_date' => now('Europe/Paris')->format($langue === 'en' ? 'm/d/y' : 'd/m/y'),
            // TASK-1939 — « URL téléchargement » de google_play_info (vide : le lien Google Play par defaut).
            'app_download_url' => filled($send->app_download_url) ? (string) $send->app_download_url : self::URL_TELECHARGEMENT_PAR_DEFAUT,
            // TASK-1939 (demande Cyril, 08/12) — liens SCOPES a l'organisation du membre (y compris
            // `main`) : mot de passe oublie (l'application TWA ne le connait pas toujours) et bug.
            'password_reset_url' => route('organization.password.request', ['organization' => $org->slug]),
            'bug_report_url' => route('organization.bug-reports.index', ['organization' => $org->slug, 'category' => BugReport::GOOGLE_PLAY_APP]),
        ];
        $cles = ['recipient_name', 'recipient_first_name', 'organization_name', 'explorer_url', 'unsubscribe_url', 'app_name', 'newsletter_date', 'app_download_url', 'password_reset_url', 'bug_report_url'];

        $html = $this->blocs->developper((string) $gabarit->content_html, $org, $langue, $demandes, $propositions, $billets, $evenements, $arrivants, $depuis, $user, nomsComplets: (bool) $send->newcomer_full_names);
        $html = $this->emailer->interpolate($html, $vars, $cles);

        return [
            'subject' => $this->emailer->interpolateSubject(filled($send->subject) ? $send->subject : (string) $gabarit->subject, $vars, $cles),
            // TASK-1891 — en-tete et pied au nom de l'organisation du membre.
            // TASK-1894 — + signature « Prenom pour Org » ; pas de mention de
            // reglages : la newsletter porte son propre lien de desinscription.
            'body' => (string) app(Markdown::class)->render('emails.system-email', array_merge([
                'html' => $html,
                'marque' => (string) $org->name,
                'marqueUrl' => $vars['explorer_url'],
            ] + HabillageOrganisation::pour($org, 'weekly_help_digest', $langue), array_filter([
                // TASK-1937 — signature sur deux lignes. Ligne 1 : saisie pour CET envoi, sinon le
                // prenom et nom du responsable de l'organisation (sans responsable : la signature
                // automatique). Ligne 2, en italique : saisie, sinon la tagline de l'organisation.
                // Les variables (`{{ organization_name }}`...) sont celles du corps.
                'signature' => filled($send->signature)
                    ? $this->emailer->interpolateSubject((string) $send->signature, $vars, $cles)
                    : $this->nomDuResponsable($org),
                'signatureLigne2' => filled($send->signature_tagline)
                    ? $this->emailer->interpolateSubject((string) $send->signature_tagline, $vars, $cles)
                    : (filled($org->platform_tagline) ? trim((string) $org->platform_tagline) : null),
                // TASK-1937 etape 3 — l'en-tete de l'organisation DU MEMBRE remplace la ligne de titre ;
                // sans en-tete pour elle, l'habillage standard reste.
                'enTete' => $send->include_header ? $this->enTeteDe($org) : null,
            ]))),
            'unsubscribe_url' => $desinscription,
            // TASK-1923 C10 — le contenu avant l'habillage (« Code simple »).
            'simple' => $html,
        ];
    }

    /** TASK-1937 — prenom et nom du responsable (`admin_id`) de l'organisation, ou null. */
    private function nomDuResponsable(Organization $org): ?string
    {
        $nom = $org->admin_id ? trim((string) User::query()->find($org->admin_id)?->fullName) : '';

        return $nom !== '' ? $nom : null;
    }

    /** @var array<string, ?string> en-tete par organisation, lue une fois par envoi de lot */
    private array $enTetes = [];

    /** TASK-1937 — l'en-tete HTML d'une organisation (`email_headers`), ou null. */
    private function enTeteDe(Organization $org): ?string
    {
        if (! array_key_exists($org->id, $this->enTetes)) {
            $this->enTetes[$org->id] = EmailHeader::query()->where('organization_id', $org->id)->value('html');
        }

        return filled($this->enTetes[$org->id]) ? $this->enTetes[$org->id] : null;
    }

    /**
     * TASK-1925 R2 — cree une relance ciblee et FIGE ses destinataires, comme
     * la newsletter. Les options sont gardees avec l'envoi : chaque lot envoie
     * le meme email. Aucun destinataire : l'envoi est cree termine, pour la
     * trace.
     *
     * @param  array{public: string, organization_ids?: list<string>, show_requests?: bool, show_offers?: bool, excluded_loop_ids?: list<string>, organization_template?: bool}  $data
     */
    public function createRelanceSend(array $data, User $admin): BulkEmailSend
    {
        return DB::transaction(function () use ($data, $admin) {
            $ids = array_values(array_unique($data['organization_ids'] ?? []));
            $exclues = array_values(array_unique($data['excluded_loop_ids'] ?? []));
            $public = $data['public'];

            $send = BulkEmailSend::create([
                'organization_id' => count($ids) === 1 ? $ids[0] : null,
                'member_filter' => $public,
                'content_source' => BulkEmailSend::CONTENT_SOURCE_RELANCE,
                'system_template_slug' => RelancesCiblees::modele($public),
                'organization_template' => (bool) ($data['organization_template'] ?? false),
                'reminder_options' => [
                    'show_requests' => (bool) ($data['show_requests'] ?? false),
                    'show_offers' => (bool) ($data['show_offers'] ?? false),
                    'excluded_loop_ids' => $public === RelancesCiblees::SANS_BOUCLE ? $exclues : [],
                ],
                'status' => BulkEmailSend::STATUS_DRAFT,
                'total_recipients' => 0,
                'sent_count' => 0,
                'failed_count' => 0,
                'created_by' => $admin->id,
            ]);

            $send->organizations()->sync($ids);

            $userIds = app(RelancesCiblees::class)
                ->destinataires($ids, $public, $send->optionRelance('excluded_loop_ids', []))
                ->pluck('users.id');

            $now = now();
            foreach ($userIds->chunk(500) as $lot) {
                BulkEmailSendRecipient::query()->insert($lot->map(fn (string $userId) => [
                    'id' => (string) Str::orderedUuid(),
                    'bulk_email_send_id' => $send->id,
                    'user_id' => $userId,
                    'status' => BulkEmailSendRecipient::STATUS_PENDING,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            $send->update([
                'total_recipients' => $userIds->count(),
                'status' => $userIds->isEmpty() ? BulkEmailSend::STATUS_COMPLETED : BulkEmailSend::STATUS_SENDING,
            ]);

            return $send->fresh();
        });
    }

    /**
     * TASK-1925 R2 — la relance de CE destinataire, ou null s'il n'en a plus
     * besoin (`RelancesCiblees::aEncoreBesoin()`). Modele de l'organisation
     * de l'envoi s'il vient de son admin (R4), global sinon.
     *
     * @return array{subject: string, body: string, simple: string, unsubscribe_url: string}|null
     */
    public function relancePour(User $user, BulkEmailSend $send): ?array
    {
        $relances = app(RelancesCiblees::class);
        $public = (string) $send->member_filter;
        $exclues = (array) $send->optionRelance('excluded_loop_ids', []);

        if (! $relances->aEncoreBesoin($user, $public, $exclues)) {
            return null;
        }

        return $relances->pour(
            $user,
            $public,
            $send->organization_template ? $send->organization_id : null,
            (bool) $send->optionRelance('show_requests', false),
            (bool) $send->optionRelance('show_offers', false),
            $exclues,
        );
    }

    private function sendOne(User $user, BulkEmailSend $send, ?User $sender): ?EmailLog
    {
        $newsletter = $send->estNewsletter() ? $this->newsletterPour($user, $send) : null;
        // TASK-1925 R2 — une relance suit le meme chemin que la newsletter.
        $newsletter ??= $send->estRelance() ? $this->relancePour($user, $send) : null;

        if ($newsletter !== null) {
            ['subject' => $subject, 'body' => $body] = $newsletter;
            $isHtml = true;
        } else {
            $variables = $this->emailer->availableVariables($user);

            ['subject' => $subject, 'body' => $body, 'isHtml' => $isHtml] = $this->renderContent(
                $send->content_source,
                $send->content_source === BulkEmailSend::CONTENT_SOURCE_TEMPLATE ? $send->template : null,
                $send->subject,
                $send->content_format,
                $send->content_raw,
                $variables,
            );
        }

        try {
            if ($isHtml) {
                Mail::html($body, function ($message) use ($user, $subject, $sender, $newsletter) {
                    $message->to($user->email, $user->fullName)->subject($subject);
                    if ($sender) {
                        $message->replyTo($sender->email, $sender->fullName);
                    }
                    // Un lien reel seulement (TASK-1925 : `#` tant que la relance n'a pas le sien).
                    if ($newsletter !== null && str_starts_with((string) $newsletter['unsubscribe_url'], 'http')) {
                        $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$newsletter['unsubscribe_url'].'>');
                    }
                });
            } else {
                Mail::raw($body, function ($message) use ($user, $subject, $sender) {
                    $message->to($user->email, $user->fullName)->subject($subject);
                    if ($sender) {
                        $message->replyTo($sender->email, $sender->fullName);
                    }
                });
            }

            $status = EmailLog::STATUS_SENT;
            $error = null;
        } catch (Throwable $e) {
            // TASK-1861 — FRONTIERE H1 (meme discipline que
            // `NotificationEmailDeliverer::envoyer()`) : a partir du moment
            // ou `Mail::html()/raw()` a ete appele, SMTP a peut-etre deja
            // accepte le message. `failed` inviterait a rejouer ce
            // destinataire, donc a l'envoyer deux fois ; `ambiguous` dit
            // l'ignorance et n'est jamais repris automatiquement.
            $status = EmailLog::STATUS_AMBIGUOUS;
            $error = $e->getMessage();
        }

        // TASK-1861 (revue MASTER) — a partir d'ICI, le transport a ete
        // SOLLICITE (reussi ou leve ci-dessus) : cette ecriture ne doit
        // JAMAIS laisser une exception remonter. Une panne de persistance
        // APRES un transport reussi ne doit surtout pas ressembler a un
        // echec PRE-transport pour l'appelant — `null` le dit sans ambiguite.
        //
        // Le bloc vit dans un POINT DE SAUVEGARDE (`DB::transaction()`),
        // meme raison que `NotificationEmailDeliverer::tracer()` : sur
        // PostgreSQL, une requete qui echoue ABANDONNE la transaction
        // courante (25P02), et toute requete suivante echoue tant qu'un
        // ROLLBACK n'a pas eu lieu — un simple `catch` PHP n'en fait pas
        // un. Capture par la CI PostgreSQL elle-meme (PR #869, shard 3/6) :
        // sans ce point de sauvegarde, jusqu'au `Schema::rename()` de
        // restauration du test de sabotage echouait a son tour.
        try {
            return DB::transaction(fn () => EmailLog::create([
                'template_id' => $send->content_source === BulkEmailSend::CONTENT_SOURCE_TEMPLATE
                    ? $send->email_template_id
                    : null,
                'user_id' => $user->id,
                'organization_id' => $user->organization_id,
                'to_email' => $user->email,
                'subject' => $subject,
                'status' => $status,
                'error_message' => $error,
                'body_html' => $body,
                'body_hash' => hash('sha256', $body),
                'data' => $send->estRelance() ? [
                    // TASK-1925 R2 — relance ciblee : son public et son modele.
                    'source' => 'relance',
                    'sender_id' => $sender?->id,
                    'bulk_email_send_id' => $send->id,
                    'template_slug' => $send->system_template_slug,
                    'public' => $send->member_filter,
                ] : ($newsletter !== null ? [
                    'source' => 'newsletter',
                    'sender_id' => $sender?->id,
                    'bulk_email_send_id' => $send->id,
                    'template_slug' => $send->system_template_slug,
                    'demand_count' => $send->demand_count,
                    'offer_count' => $send->offer_count,
                    'blog_count' => $send->blog_count,
                    'event_count' => $send->event_count,
                ] : [
                    'source' => 'bulk-email',
                    'sender_id' => $sender?->id,
                    'bulk_email_send_id' => $send->id,
                    'content_format' => $send->content_source === BulkEmailSend::CONTENT_SOURCE_TEMPLATE
                        ? 'template'
                        : $send->content_format,
                    'template_slug' => $send->content_source === BulkEmailSend::CONTENT_SOURCE_TEMPLATE
                        ? $send->template?->slug
                        : null,
                ]),
            ]));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}

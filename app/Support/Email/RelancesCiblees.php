<?php

namespace App\Support\Email;

use App\Http\Controllers\RelanceSubscriptionController;
use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\User;
use App\Services\EmailerService;
use App\Support\Onboarding\MemberOnboardingSteps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Markdown;
use InvalidArgumentException;

/**
 * TASK-1925 (cahier Newsletter-relances, §4 ; demandes de Cyril du 01/12) —
 * les relances ciblees : un email envoye a la main aux membres a qui il
 * manque une etape, depuis la page « Relances » (rail Email&Messages).
 *
 * Un public = une etape qui manque = un modele systeme FR/EN. Le texte et les
 * blocs suivent le public : on ne relance pas pour une demande d'aide celui
 * qui en a deja fait une.
 *
 * Les etapes d'entraide et de presentation se lisent par
 * `MemberOnboardingSteps::sansEtape()`, la meme regle que le tableau de bord.
 * « Dans aucune Boucle » ne compte pas la Boucle principale : Cyril y ajoute
 * lui-meme chaque membre (arbitrage du 01/12).
 */
final class RelancesCiblees
{
    public const SANS_DEMANDE = 'no_request';

    public const SANS_PROPOSITION = 'no_offer';

    public const SANS_ENTRAIDE = 'no_help_activity';

    public const SANS_BOUCLE = 'no_loop';

    public const SANS_PRESENTATION = BulkEmailSend::MEMBER_FILTER_NO_PRESENTATION;

    /** Le public et son modele systeme, dans l'ordre de la page. */
    public const MODELES = [
        self::SANS_DEMANDE => 'relance_demande_aide',
        self::SANS_PROPOSITION => 'relance_proposition_aide',
        self::SANS_ENTRAIDE => 'relance_premiere_entraide',
        self::SANS_BOUCLE => 'relance_rejoindre_boucle',
        self::SANS_PRESENTATION => 'relance_se_presenter',
    ];

    /** @var array<string, bool> organisation|exclues => a au moins une Boucle a proposer */
    private array $bouclesProposables = [];

    private ?HelpDigestBlocks $blocs = null;

    public function __construct(
        private readonly MemberOnboardingSteps $etapes,
        private readonly EmailerService $emailer,
    ) {}

    public static function modele(string $public): string
    {
        return self::MODELES[$public] ?? throw new InvalidArgumentException("Public de relance inconnu : [{$public}].");
    }

    /**
     * Les membres a qui l'etape manque, dans les organisations visees (vide :
     * toutes), avant les exclusions. Un compte sans organisation (superadmin
     * de plateforme) n'est membre de rien : jamais relance.
     *
     * @param  list<string>  $organisations
     * @return Builder<User>
     */
    public function concernes(array $organisations, string $public): Builder
    {
        $membres = User::query()
            ->whereNotNull('users.organization_id')
            ->when($organisations !== [], fn (Builder $q) => $q->whereIn('users.organization_id', $organisations));

        return match ($public) {
            self::SANS_DEMANDE => $this->etapes->sansEtape($membres, MemberOnboardingSteps::STEP_REQUEST),
            self::SANS_PROPOSITION => $this->etapes->sansEtape($membres, MemberOnboardingSteps::STEP_SERVICE),
            self::SANS_ENTRAIDE => $this->etapes->sansEtape(
                $this->etapes->sansEtape($membres, MemberOnboardingSteps::STEP_REQUEST),
                MemberOnboardingSteps::STEP_SERVICE,
            ),
            self::SANS_PRESENTATION => $this->etapes->sansEtape($membres, MemberOnboardingSteps::STEP_PRESENTATION),
            self::SANS_BOUCLE => $membres->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('loop_members')
                ->join('loops', 'loops.id', '=', 'loop_members.loop_id')
                ->whereColumn('loop_members.user_id', 'users.id')
                ->whereColumn('loops.organization_id', 'users.organization_id')
                ->where('loop_members.status', 'active')
                ->where('loops.status', 'active')
                ->whereNull('loops.archived_at')
                // La Boucle principale ne compte pas (arbitrage Cyril, 01/12).
                ->whereNotExists(fn ($p) => $p->selectRaw('1')->from('organizations')
                    ->whereColumn('organizations.id', 'loops.organization_id')
                    ->whereColumn('organizations.primary_loop_id', 'loops.id'))),
            default => throw new InvalidArgumentException("Public de relance inconnu : [{$public}]."),
        };
    }

    /**
     * Ceux qui recoivent la relance : les concernes qui peuvent agir.
     * `eligibleForLoop()` (ni banni, ni email non verifie, ni compte en
     * attente de validation) et non bloques a la connexion — la regle de la
     * newsletter (TASK-1923 C5). Ni desinscrit des relances (R3). Relance
     * « Boucles » : seulement dans une
     * organisation qui a une Boucle a proposer, hors Boucles exclues (C2).
     *
     * @param  list<string>  $organisations
     * @param  list<string>  $bouclesExclues
     * @return Builder<User>
     */
    public function destinataires(array $organisations, string $public, array $bouclesExclues = []): Builder
    {
        return $this->concernes($organisations, $public)
            ->eligibleForLoop()
            ->whereNull('users.login_blocked_at')
            ->whereNull('users.reminders_unsubscribed_at')
            ->when($public === self::SANS_BOUCLE, fn (Builder $q) => $q->whereIn('users.organization_id', $this->organisationsAvecBoucle($organisations, $bouclesExclues)))
            ->orderBy('users.id');
    }

    /**
     * Les concernes ecartes, par raison, pour les afficher en chiffres. Chacun
     * n'est compte qu'une fois : bloque d'abord, puis desinscrit des relances
     * (R3, parmi ceux qui pourraient la recevoir), puis email non verifie, puis
     * compte en attente, puis organisation sans Boucle a proposer.
     *
     * @param  list<string>  $organisations
     * @param  list<string>  $bouclesExclues
     * @return array{bloques: int, desinscrits: int, non_verifies: int, en_attente: int, sans_boucle_ouverte: int}
     */
    public function exclusions(array $organisations, string $public, array $bouclesExclues = []): array
    {
        $bloque = fn (Builder $q) => $q->where(fn ($b) => $b->whereNotNull('users.banned_at')->orWhereNotNull('users.login_blocked_at'));
        $libre = fn (Builder $q) => $q->whereNull('users.banned_at')->whereNull('users.login_blocked_at');

        $enAttente = $this->concernes($organisations, $public)
            ->tap($libre)
            ->whereNotNull('users.email_verified_at')
            ->whereNull('users.approved_at')
            ->whereHas('organization', fn ($o) => $o->where('requires_account_approval', true))
            ->count();

        return [
            'bloques' => $this->concernes($organisations, $public)->tap($bloque)->count(),
            'desinscrits' => $this->concernes($organisations, $public)->eligibleForLoop()->whereNull('users.login_blocked_at')
                ->whereNotNull('users.reminders_unsubscribed_at')->count(),
            'non_verifies' => $this->concernes($organisations, $public)->tap($libre)->whereNull('users.email_verified_at')->count(),
            'en_attente' => $enAttente,
            'sans_boucle_ouverte' => $public === self::SANS_BOUCLE
                ? $this->concernes($organisations, $public)->eligibleForLoop()->whereNull('users.login_blocked_at')
                    ->whereNull('users.reminders_unsubscribed_at')
                    ->whereNotIn('users.organization_id', $this->organisationsAvecBoucle($organisations, $bouclesExclues))->count()
                : 0,
        ];
    }

    /**
     * TASK-1925 R2 — au moment d'envoyer, ce membre a-t-il encore besoin de
     * la relance ? Les destinataires sont figes a la creation de l'envoi ;
     * entre-temps, il a pu faire l'etape (une demande, une Boucle), etre
     * bloque, ou perdre toute Boucle a rejoindre. La MEME regle que
     * `destinataires()`, relue pour lui seul.
     *
     * @param  list<string>  $bouclesExclues
     */
    public function aEncoreBesoin(User $user, string $public, array $bouclesExclues = []): bool
    {
        if ($user->organization_id === null) {
            return false;
        }

        return $this->destinataires([(string) $user->organization_id], $public, $bouclesExclues)
            ->whereKey($user->getKey())
            ->exists();
    }

    /**
     * TASK-1925 C1 (demande Cyril, 01/12) — les listes « en cours » que le
     * modele de cette relance contient, donc les options a proposer :
     * `['demande_aide' => true, 'proposition_aide' => false]`. Lu dans le
     * modele francais (global, ou celui de `$organisationModele` s'il est
     * actif, R4) : un modele modifie fait suivre les options.
     *
     * @return array{demande_aide: bool, proposition_aide: bool}
     */
    public static function listesEnCours(string $public, ?string $organisationModele = null): array
    {
        $modele = app(SystemEmailTemplateResolver::class)->resolve(self::modele($public), $organisationModele, 'fr');
        $cles = HelpDigestBlocks::cles((string) $modele?->content_html);

        return [
            HelpDigestBlocks::DEMANDES => isset($cles[HelpDigestBlocks::DEMANDES]),
            HelpDigestBlocks::PROPOSITIONS => isset($cles[HelpDigestBlocks::PROPOSITIONS]),
        ];
    }

    /**
     * La relance de CE membre, ou null (sans organisation, modele absent).
     * Modele global, ou celui de `$organisationModele` s'il est donne et actif.
     * Langue du membre ; blocs developpes AVANT l'interpolation ; habillage
     * `emails.system-email`, comme la newsletter.
     *
     * TASK-1925 C1 (demande Cyril, 01/12) — `$demandesEnCours` /
     * `$propositionsEnCours` : montrer, ou non, la liste des demandes ou des
     * propositions en cours que le modele contient. Faux par defaut : « il
     * faut qu'on puisse envoyer un email simple ».
     *
     * TASK-1925 C2 — `$bouclesExclues` : les Boucles a ne pas proposer.
     *
     * @param  list<string>  $bouclesExclues
     * @return array{subject: string, body: string, simple: string, unsubscribe_url: string}|null
     */
    public function pour(User $user, string $public, ?string $organisationModele = null, bool $demandesEnCours = false, bool $propositionsEnCours = false, array $bouclesExclues = []): ?array
    {
        $org = $user->organization;
        if ($org === null) {
            return null;
        }

        $slug = self::modele($public);
        $langue = in_array($user->preferred_locale, ['fr', 'en'], true) ? $user->preferred_locale : 'fr';
        $gabarit = app(SystemEmailTemplateResolver::class)->resolve($slug, $organisationModele, $langue);
        if ($gabarit === null) {
            return null;
        }

        $lien = fn (string $route) => $org->is_default
            ? route($route)
            : route('organization.'.$route, ['organization' => $org->slug]);

        // TASK-1925 R3 — lien signe, scope a l'organisation du membre. L'apercu
        // (membre fictif) montre un lien de la bonne forme, qui ne mene a rien.
        $desinscription = RelanceSubscriptionController::urlDesinscription($user);

        $vars = $this->emailer->availableVariables($user) + [
            'recipient_name' => $user->publicDisplayName(),
            'recipient_first_name' => $user->publicFirstName(),
            'organization_name' => (string) $org->name,
            'app_name' => (string) config('app.name'),
            'unsubscribe_url' => $desinscription,
            'explorer_url' => $org->is_default ? route('explorer') : route('organization.explorer', ['organization' => $org->slug]),
            'request_create_url' => $lien('requests.create'),
            'service_create_url' => $lien('services.create'),
            'profile_edit_url' => $lien('profile.edit'),
            'loops_url' => $lien('loops.index'),
        ];
        $cles = ['recipient_name', 'recipient_first_name', 'organization_name', 'app_name', 'unsubscribe_url', 'explorer_url', 'request_create_url', 'service_create_url', 'profile_edit_url', 'loops_url'];

        $this->blocs ??= new HelpDigestBlocks;
        $html = $this->blocs->developper(
            (string) $gabarit->content_html, $org, $langue,
            nDemandes: $demandesEnCours ? null : 0,
            nPropositions: $propositionsEnCours ? null : 0,
            destinataire: $user,
            bouclesExclues: $bouclesExclues,
        );
        $html = $this->emailer->interpolate($html, $vars, $cles);

        return [
            'subject' => $this->emailer->interpolateSubject((string) $gabarit->subject, $vars, $cles),
            'body' => (string) app(Markdown::class)->render('emails.system-email', [
                'html' => $html,
                'marque' => (string) $org->name,
                'marqueUrl' => $vars['explorer_url'],
            ] + HabillageOrganisation::pour($org, $slug, $langue)),
            'simple' => $html,
            'unsubscribe_url' => $desinscription,
        ];
    }

    /**
     * Les organisations visees qui ont au moins une Boucle a proposer (autre
     * que la principale : `HelpDigestBlocks::bouclesARejoindre()`).
     *
     * @param  list<string>  $organisations
     * @param  list<string>  $bouclesExclues
     * @return list<string>
     */
    private function organisationsAvecBoucle(array $organisations, array $bouclesExclues = []): array
    {
        sort($bouclesExclues);
        $cle = implode(',', $bouclesExclues);

        return Organization::query()
            ->when($organisations !== [], fn ($q) => $q->whereIn('id', $organisations))
            ->get(['id', 'primary_loop_id'])
            ->filter(fn (Organization $org) => $this->bouclesProposables[$org->id.'|'.$cle] ??= HelpDigestBlocks::bouclesARejoindre($org, $bouclesExclues)->exists())
            ->pluck('id')
            ->values()
            ->all();
    }
}

<?php

namespace App\Support\Email;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * TASK-1883 (demande Cyril, 22/11) — les blocs `{demande_aide;N}` et
 * `{proposition_aide;N}` de la newsletter.
 *
 * Developpes AVANT `EmailerService::interpolate()`, qui ne connait que
 * `{{ variable }}` et echappe chaque valeur : le bloc est du HTML que l'on
 * construit ici, chaque texte passe par `e()`.
 *
 * Toujours l'organisation du DESTINATAIRE, posee comme tenant le temps de la
 * requete : dans un job de la Managed Queue il n'y a pas de tenant (la portee
 * refuse alors tout), ou c'est celui du job precedent. Un membre ne voit
 * jamais une demande d'une autre organisation.
 *
 * Les blocs sont memorises par (organisation, langue, type, N) le temps d'UNE
 * instance : une instance par job, rien n'est garde d'un job a l'autre. Les
 * nouveaux arrivants le sont AUSSI par date de debut : deux periodes, deux
 * listes.
 */
final class HelpDigestBlocks
{
    public const DEMANDES = 'demande_aide';

    public const PROPOSITIONS = 'proposition_aide';

    /** Demande Cyril (22/11) : les derniers billets de blog, en option. */
    public const BILLETS = 'billets_blog';

    /**
     * TASK-1891 (demande Cyril, 23/11) — les prochains evenements, EN TETE de
     * la newsletter : ceux des Boucles, « sauf les Boucles privees, accessibles
     * sur invitation ». Donc tout evenement d'une Boucle PUBLIQUE, plus ceux
     * qu'un auteur a remontes a toute l'organisation. Le bloc est le meme pour
     * tous les membres : rien d'une Boucle privee n'y entre autrement.
     */
    public const EVENEMENTS = 'evenements';

    /**
     * TASK-1923 (cahier Newsletter-relances, §3) — les membres arrives dans
     * l'organisation du destinataire depuis une date que l'envoi fixe. Le
     * destinataire ne s'y voit jamais (arbitrage Cyril, 01/12).
     */
    public const ARRIVANTS = 'nouveaux_arrivants';

    /**
     * TASK-1925 (demande Cyril, 01/12) — « la totalite des Boucles dans
     * lesquelles la personne ne figure pas », titre et descriptif. Celles du
     * catalogue (`VisibleLoops` : toute Boucle active de l'organisation, une
     * Boucle privee y est decouvrable depuis TASK-1075), moins celles ou le
     * destinataire est membre actif, moins la Boucle principale, ou Cyril
     * ajoute lui-meme chacun. Sans nombre : toutes.
     */
    public const BOUCLES = 'boucles_a_rejoindre';

    /**
     * TASK-1925 (demande Cyril, 01/12) — les categories de competences de
     * l'organisation et leurs competences, « de facon premium », pour aider a
     * preciser une demande ou une proposition. Sans nombre : toutes.
     */
    public const CATEGORIES = 'categories';

    /** `{type}` ou `{type;Titre}` : les blocs qui montrent TOUT, sans nombre (TASK-1925). */
    public const MOTIF_LISTES = '/\{(boucles_a_rejoindre|categories)(?:;([^{}]*))?\}/';

    /** Sans date donnee par l'envoi : les 7 derniers jours (arbitrage Cyril, 01/12). */
    public const ARRIVANTS_JOURS_PAR_DEFAUT = 7;

    public const MAX = 10;

    /**
     * `{type;N}` ou `{type;N;Titre de la section}` — TASK-1923 (arbitrage
     * Cyril, 01/12) : le titre s'ecrit dans le modele, ou se modifie depuis
     * « Templates systeme » ; absent, le titre par defaut de la langue.
     */
    public const MOTIF = '/\{(demande_aide|proposition_aide|billets_blog|evenements|nouveaux_arrivants);(\d{1,2})(?:;([^{}]*))?\}/';

    /** @var array<string, Collection> */
    private array $elements = [];

    /** @var array<string, array{ids: Collection<int, string>, profils: Collection<int, User>}> */
    private array $arrivants = [];

    /** Fixee une fois par instance : la meme periode pour tout le lot. */
    private ?CarbonInterface $depuisParDefaut = null;

    public static function contient(string $html): bool
    {
        // TASK-1925 C1 — les blocs sans nombre comptent aussi : sinon l'apercu
        // de « Templates systeme » montrerait `{boucles_a_rejoindre}` tel quel.
        return preg_match(self::MOTIF, $html) === 1 || preg_match(self::MOTIF_LISTES, $html) === 1;
    }

    /**
     * TASK-1923 C9 (demande Cyril, 01/12) — la clé de chaque section telle
     * qu'elle est écrite dans le modèle (la première de chaque type), pour
     * l'écran /admin/newsletter : `['evenements' => '{evenements;3;Agenda}', …]`.
     *
     * @return array<string, string>
     */
    public static function cles(string $html): array
    {
        preg_match_all(self::MOTIF, $html, $blocs, PREG_SET_ORDER);

        $cles = [];
        foreach ($blocs as $bloc) {
            $cles[$bloc[1]] ??= $bloc[0];
        }

        return $cles;
    }

    /**
     * Remplace chaque bloc. `$nDemandes` / `$nPropositions`, quand ils sont
     * donnes (ecran d'envoi), remplacent le N ecrit dans le gabarit. Un N hors
     * de 1..MAX laisse le bloc tel quel.
     *
     * TASK-1923 (arbitrage Cyril, 01/12) — les cinq blocs se comportent de
     * meme : titre DANS le bloc, et rien du tout (titre compris) a 0 ou sans
     * element a montrer. Chacun finit par son lien « Voir … ».
     *
     * TASK-1923 — `$arrivesDepuis` : debut de la periode des nouveaux
     * arrivants (null : les 7 derniers jours) ; `$destinataire` : le membre
     * qui recoit l'email, retire de sa propre liste. TASK-1934 C1 —
     * `$nomsComplets` : « Prenom NOM » au lieu de « Prenom I. ».
     */
    public function developper(string $html, Organization $organization, string $langue, ?int $nDemandes = null, ?int $nPropositions = null, ?int $nBillets = null, ?int $nEvenements = null, ?int $nArrivants = null, ?CarbonInterface $arrivesDepuis = null, ?User $destinataire = null, array $bouclesExclues = [], bool $nomsComplets = false): string
    {
        $html = preg_replace_callback(self::MOTIF, function (array $m) use ($organization, $langue, $nDemandes, $nPropositions, $nBillets, $nEvenements, $nArrivants, $arrivesDepuis, $destinataire, $nomsComplets) {
            $type = $m[1];
            $n = match ($type) {
                self::DEMANDES => $nDemandes,
                self::PROPOSITIONS => $nPropositions,
                self::EVENEMENTS => $nEvenements,
                self::ARRIVANTS => $nArrivants,
                default => $nBillets,
            } ?? (int) $m[2];
            $titre = $this->titre($m[3] ?? null, $type, $langue !== 'en');

            // 0 demande « rien », titre de section compris (TASK-1923 : les cinq blocs).
            if ($n === 0) {
                return '';
            }

            if ($n < 1 || $n > self::MAX) {
                return $m[0];
            }

            if ($type === self::ARRIVANTS) {
                return $this->blocArrivants($organization, $this->arrivantsPour($organization, $n, $arrivesDepuis, $destinataire), $langue !== 'en', $titre, $nomsComplets);
            }

            return $this->bloc($organization, $langue, $type, $n, $titre, $nomsComplets);
        }, $html);

        // TASK-1925 — les blocs sans nombre : rien a montrer, rien du tout.
        return preg_replace_callback(self::MOTIF_LISTES, function (array $m) use ($organization, $langue, $destinataire, $bouclesExclues) {
            $titre = $this->titre($m[2] ?? null, $m[1], $langue !== 'en');

            return $m[1] === self::BOUCLES
                ? $this->blocBouclesARejoindre($organization, $langue !== 'en', $titre, $destinataire, $bouclesExclues)
                : $this->blocCategories($organization, $langue !== 'en', $titre);
        }, $html);
    }

    /**
     * Vrai si l'organisation a au moins une demande ouverte ou une proposition active a montrer.
     *
     * TASK-1923 — des nouveaux arrivants suffisent (arbitrage Cyril, 01/12),
     * mais pas le destinataire lui-meme : seul arrivant d'une organisation
     * sans autre nouvelle, il n'a rien a lire.
     */
    public function aDuContenu(Organization $organization, int $nDemandes, int $nPropositions, int $nBillets = 0, int $nEvenements = 0, int $nArrivants = 0, ?CarbonInterface $arrivesDepuis = null, ?User $destinataire = null): bool
    {
        return ($nDemandes > 0 && $this->elements($organization, self::DEMANDES, $nDemandes)->isNotEmpty())
            || ($nPropositions > 0 && $this->elements($organization, self::PROPOSITIONS, $nPropositions)->isNotEmpty())
            || ($nBillets > 0 && $this->elements($organization, self::BILLETS, $nBillets)->isNotEmpty())
            || ($nEvenements > 0 && $this->elements($organization, self::EVENEMENTS, $nEvenements)->isNotEmpty())
            || ($nArrivants > 0 && $nArrivants <= self::MAX && $this->arrivantsPour($organization, $nArrivants, $arrivesDepuis, $destinataire)['montres']->isNotEmpty());
    }

    private function bloc(Organization $organization, string $langue, string $type, int $n, string $titre, bool $nomsComplets = false): string
    {
        $elements = $this->elements($organization, $type, $n);
        $fr = $langue !== 'en';

        if ($type === self::BILLETS) {
            return $this->blocBillets($organization, $elements, $fr, $titre);
        }

        if ($type === self::EVENEMENTS) {
            return $this->blocEvenements($organization, $elements, $langue, $titre, $nomsComplets);
        }

        // TASK-1923 (arbitrage Cyril, 01/12) — rien a montrer : la section
        // disparait, titre compris, comme les autres blocs.
        if ($elements->isEmpty()) {
            return '';
        }

        $lignes = $elements->map(function ($element) use ($organization, $type) {
            $url = $this->url($organization, $type, (string) ($element->slug ?: $element->id));
            $auteur = trim((string) ($element->user?->first_name ?: $element->user?->name));
            // Les descriptions sont saisies en Markdown : rendu puis texte brut,
            // sinon `**gras**` et `\*` arrivent tels quels dans le courriel.
            $texte = html_entity_decode(strip_tags(Str::markdown((string) $element->description, ['html_input' => 'strip'])), ENT_QUOTES | ENT_HTML5);
            $resume = Str::limit(trim(preg_replace('/\s+/u', ' ', $texte)), 140);

            return '<li style="margin:0 0 12px">'
                .'<a href="'.e($url).'" style="font-weight:600">'.e((string) $element->title).'</a>'
                .($auteur !== '' ? ' <span style="color:#6b7280">— '.e($auteur).'</span>' : '')
                .($resume !== '' ? '<br><span style="color:#374151">'.e($resume).'</span>' : '')
                .'</li>';
        })->implode('');

        $explorer = $organization->is_default
            ? route('explorer', ['tab' => $type === self::DEMANDES ? 'requests' : 'services'])
            : route('organization.explorer', ['organization' => $organization->slug, 'tab' => $type === self::DEMANDES ? 'requests' : 'services']);
        $voir = $type === self::DEMANDES
            ? ($fr ? 'Voir les demandes d’aide' : 'See all help requests')
            : ($fr ? 'Voir les propositions d’aide' : 'See all help offers');

        return $this->entete($titre)
            .'<ul style="padding-left:18px;margin:8px 0 16px">'.$lignes.'</ul>'
            .$this->voirTout($explorer, $voir);
    }

    /**
     * TASK-1923 — le titre ecrit dans le code du bloc (`{type;N;Titre}`), ou
     * celui de la langue. Le modele est du HTML : ses entites sont decodees,
     * puis le titre est echappe a l'affichage.
     */
    private function titre(?string $ecrit, string $type, bool $fr): string
    {
        $ecrit = trim(html_entity_decode((string) $ecrit, ENT_QUOTES | ENT_HTML5));
        if ($ecrit !== '') {
            return $ecrit;
        }

        return match ($type) {
            self::DEMANDES => $fr ? 'Ils ont besoin d’aide' : 'They need help',
            self::PROPOSITIONS => $fr ? 'Ils proposent leur aide' : 'They offer their help',
            self::BILLETS => $fr ? 'À lire sur le blog' : 'On the blog',
            self::EVENEMENTS => 'Agenda',
            self::BOUCLES => $fr ? 'Les Boucles à rejoindre' : 'Loops you can join',
            self::CATEGORIES => $fr ? 'Les compétences du collectif' : 'The community’s skills',
            default => $fr ? 'Ils viennent de nous rejoindre' : 'They just joined us',
        };
    }

    private function entete(string $titre): string
    {
        return '<h2 style="font-size:18px;margin:24px 0 8px">'.e($titre).'</h2>';
    }

    /** TASK-1923 (demande Cyril, 01/12) — « Voir … » en fin de section, a la place du bouton global. */
    private function voirTout(string $url, string $libelle, string $avant = ''): string
    {
        return '<p style="margin:0 0 16px;color:#374151">'.($avant !== '' ? e($avant).' ' : '')
            .'<a href="'.e($url).'" style="font-weight:600">'.e($libelle).'</a></p>';
    }

    private function elements(Organization $organization, string $type, int $n): Collection
    {
        $cle = $organization->id.'|'.$type.'|'.$n;

        return $this->elements[$cle] ??= $this->dans($organization, fn () => match ($type) {
            // Les plus proches d'abord ; ni annules, ni termines.
            self::EVENEMENTS => LoopEvent::query()
                ->where('organization_id', $organization->id)
                ->where(fn ($q) => $q->where('visibility', LoopEvent::VISIBILITY_ORGANIZATION)
                    ->orWhereHas('loop', fn ($boucle) => $boucle->where('visibility', 'public')))
                ->with(['loop:id,name,slug,visibility,organization_id', 'creator'])
                ->where('status', '!=', LoopEvent::STATUS_CANCELLED)
                ->where(fn ($q) => $q->where('ends_at', '>', now())
                    ->orWhere(fn ($q) => $q->whereNull('ends_at')->where('starts_at', '>', now())))
                ->orderBy('starts_at')
                ->limit($n)
                ->get(['id', 'title', 'description', 'starts_at', 'ends_at', 'timezone', 'format', 'location', 'meeting_url', 'organization_id', 'loop_id', 'created_by', 'status', 'visibility']),
            // Billets publies et listes dans le blog, les plus recents d'abord.
            self::BILLETS => BlogPost::query()->published()
                ->where('organization_id', $organization->id)
                ->with('user')
                ->latest('published_at')
                ->limit($n)
                ->get(['id', 'title', 'slug', 'summary', 'user_id', 'organization_id', 'published_at']),
            default => ($type === self::DEMANDES ? ServiceRequest::query()->open() : Service::query()->active())
                ->where('organization_id', $organization->id)
                ->with('user')
                ->latest()
                ->limit($n)
                ->get(['id', 'title', 'description', 'user_id', 'organization_id', 'created_at']),
        });
    }

    /**
     * TASK-1923 — les arrivants de la periode, du plus recent au plus ancien :
     * comptes qui peuvent entrer dans une Boucle (`eligibleForLoop()` : ni
     * bannis, ni email non verifie, ni approbation en attente) et non bloques
     * a la connexion. Les memes que ceux qu'un membre trouve dans l'annuaire,
     * moins ceux qui ne pourraient encore rien y faire.
     *
     * Une requete d'identifiants par (organisation, periode), puis les N+1
     * premiers profils : de quoi en montrer N meme quand le destinataire est
     * parmi eux. Le destinataire est retire ENSUITE, en memoire : une seule
     * liste par organisation pour tout un lot de destinataires.
     *
     * @return array{montres: Collection<int, User>, autres: int}
     */
    private function arrivantsPour(Organization $organization, int $n, ?CarbonInterface $depuis, ?User $destinataire): array
    {
        $depuis ??= $this->depuisParDefaut ??= now()->subDays(self::ARRIVANTS_JOURS_PAR_DEFAUT);
        $cle = $organization->id.'|'.$n.'|'.$depuis->getTimestamp();

        $liste = $this->arrivants[$cle] ??= $this->dans($organization, function () use ($organization, $n, $depuis) {
            $ids = User::query()
                ->eligibleForLoop()
                ->whereNull('login_blocked_at')
                ->where('organization_id', $organization->id)
                ->where('created_at', '>=', $depuis)
                // L'identifiant departage deux comptes crees dans la meme seconde.
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->pluck('id');
            $premiers = $ids->take($n + 1)->values();

            return [
                'ids' => $ids,
                'profils' => $premiers->isEmpty() ? collect() : User::query()->whereIn('id', $premiers)->get()
                    ->sortBy(fn (User $user) => $premiers->search($user->id))
                    ->values(),
            ];
        });

        $estLui = fn (string $id) => $destinataire !== null && $id === (string) $destinataire->getKey();
        $montres = $liste['profils']->reject(fn (User $user) => $estLui((string) $user->id))->take($n)->values();

        return [
            'montres' => $montres,
            'autres' => max(0, $liste['ids']->reject($estLui)->count() - $montres->count()),
        ];
    }

    /**
     * TASK-1923 — « Ils viennent de nous rejoindre » : « Prenom I. » (ou « Prenom NOM » si `$nomsComplets` ; lien vers
     * le profil), ville, slogan ; au-dela de N, « … et N autres » vers la vue
     * « Nouveaux arrives » de l'annuaire. Titre de section COMPRIS : personne
     * a montrer, rien du tout.
     *
     * @param  array{montres: Collection<int, User>, autres: int}  $arrivants
     */
    private function blocArrivants(Organization $organization, array $arrivants, bool $fr, string $titre, bool $nomsComplets = false): string
    {
        if ($arrivants['montres']->isEmpty()) {
            return '';
        }

        $lignes = $arrivants['montres']->map(function (User $membre) use ($organization, $nomsComplets) {
            $url = $organization->is_default
                ? route('profile.show', ['user' => $membre->profileRouteKey()])
                : route('organization.profile.show', ['organization' => $organization->slug, 'user' => $membre->profileRouteKey()]);
            $ville = trim((string) $membre->city);
            $slogan = Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $membre->slogan))), 140);

            return '<li style="margin:0 0 12px">'
                .'<a href="'.e($url).'" style="font-weight:600">'.e($nomsComplets ? $membre->publicDisplayName() : $membre->publicShortName()).'</a>'
                .($ville !== '' ? ' <span style="color:#6b7280">— '.e($ville).'</span>' : '')
                .($slogan !== '' ? '<br><span style="color:#374151">'.e($slogan).'</span>' : '')
                .'</li>';
        })->implode('');

        $autres = $arrivants['autres'];
        $annuaire = $organization->is_default
            ? route('members.index', ['view' => 'latest'])
            : route('organization.members.index', ['organization' => $organization->slug, 'view' => 'latest']);
        $combien = $autres === 0 ? '' : ($fr
            ? '… et '.$autres.($autres > 1 ? ' autres.' : ' autre.')
            : '… and '.$autres.' more.');

        return $this->entete($titre)
            .'<p style="margin:0 0 8px;color:#374151">'.e($fr ? 'Un petit mot de bienvenue, et ils se sentiront attendus.' : 'A quick hello will make them feel welcome.').'</p>'
            .'<ul style="padding-left:18px;margin:8px 0 16px">'.$lignes.'</ul>'
            .$this->voirTout($annuaire, $fr ? 'Voir l’annuaire' : 'See the directory', $combien);
    }

    /**
     * TASK-1925 — les Boucles a proposer dans l'organisation : actives, hors
     * Boucle principale (voir `BOUCLES`). La MEME requete sert le bloc et le
     * choix des destinataires de la relance « Boucles » : une organisation
     * sans autre Boucle que la principale n'est pas relancee.
     *
     * TASK-1925 C2 (demande Cyril, 01/12) — `$exclues` : les Boucles que
     * l'administrateur a cochees pour ne pas les proposer. Une organisation
     * dont toutes les Boucles sont exclues n'est pas relancee non plus.
     *
     * @param  list<string>  $exclues
     * @return Builder<Loop>
     */
    public static function bouclesARejoindre(Organization $organization, array $exclues = []): Builder
    {
        return Loop::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->when($organization->primary_loop_id, fn ($q, $principale) => $q->whereKeyNot($principale))
            ->when($exclues !== [], fn ($q) => $q->whereKeyNot($exclues));
    }

    /**
     * TASK-1925 — « Les Boucles à rejoindre » : toutes celles ou le
     * destinataire ne figure pas, par nom. Pour chacune : le nom (lien vers la
     * Boucle), membres et acces, ses thematiques, puis son descriptif (repli :
     * l'accroche). Le lien ouvre la Boucle : pas d'adhesion par un lien
     * d'email. Titre de section COMPRIS : aucune Boucle, rien du tout.
     */
    private function blocBouclesARejoindre(Organization $organization, bool $fr, string $titre, ?User $destinataire, array $exclues = []): string
    {
        $boucles = $this->dans($organization, fn () => self::bouclesARejoindre($organization, $exclues)
            ->when($destinataire?->exists, fn ($q) => $q->whereDoesntHave('members', fn ($m) => $m
                ->where('user_id', $destinataire->getKey())
                ->where('status', 'active')))
            ->withCount('activeMembers')
            ->with('categories:categories.id,categories.name_b2c,categories.name_b2b')
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'tagline', 'description', 'access_mode', 'organization_id']));

        if ($boucles->isEmpty()) {
            return '';
        }

        $nom = $organization->transactions_naming === 'b2b' ? 'name_b2b' : 'name_b2c';
        $lignes = $boucles->map(function (Loop $boucle) use ($organization, $fr, $nom) {
            $url = $organization->is_default
                ? route('loops.show', ['loop' => $boucle->getKey()])
                : route('organization.loops.show', ['organization' => $organization->slug, 'loop' => $boucle->getKey()]);
            $n = (int) $boucle->active_members_count;
            $acces = match ($boucle->access_mode) {
                Loop::ACCESS_OPEN => $fr ? 'Entrée libre' : 'Open to all',
                Loop::ACCESS_INVITATION => $fr ? 'Sur invitation' : 'By invitation',
                default => $fr ? 'Sur demande' : 'On request',
            };
            $membres = $fr ? $n.' membre'.($n > 1 ? 's' : '') : $n.' member'.($n > 1 ? 's' : '');
            $themes = $boucle->categories->map(fn ($c) => trim((string) ($c->{$nom} ?: $c->name_b2c)))->filter()->implode(', ');
            // Descriptif saisi en Markdown : rendu puis texte brut.
            $texte = filled($boucle->description) ? (string) $boucle->description : (string) $boucle->tagline;
            $texte = html_entity_decode(strip_tags(Str::markdown($texte, ['html_input' => 'strip'])), ENT_QUOTES | ENT_HTML5);
            $descriptif = Str::limit(trim(preg_replace('/\s+/u', ' ', $texte)), 320);

            return '<li style="margin:0 0 16px">'
                .'<a href="'.e($url).'" style="font-weight:600">'.e((string) $boucle->name).'</a>'
                .' <span style="color:#6b7280">— '.e($membres.', '.mb_strtolower($acces)).'</span>'
                .($themes !== '' ? '<br><span style="color:#6b7280;font-size:13px">'.e($themes).'</span>' : '')
                .($descriptif !== '' ? '<br><span style="color:#374151">'.e($descriptif).'</span>' : '')
                .'</li>';
        })->implode('');

        $toutes = $organization->is_default
            ? route('loops.index')
            : route('organization.loops.index', ['organization' => $organization->slug]);

        return $this->entete($titre)
            .'<ul style="padding-left:18px;margin:8px 0 16px">'.$lignes.'</ul>'
            .$this->voirTout($toutes, $fr ? 'Voir toutes les Boucles' : 'See all Loops');
    }

    /**
     * TASK-1925 (demande Cyril, 01/12) — les categories et leurs competences,
     * « un peu comme /admin/categories mais en plus propre et lisible » : une
     * carte par categorie, sa pastille de couleur, son nom, puis ses
     * competences en etiquettes. Styles en ligne seulement (clients de
     * courriel). Nom de categorie selon `transactions_naming`. Titre de
     * section COMPRIS : aucune categorie, rien du tout.
     */
    private function blocCategories(Organization $organization, bool $fr, string $titre): string
    {
        $categories = $this->elements[$organization->id.'|'.self::CATEGORIES] ??= $this->dans($organization, fn () => Category::query()
            ->where('organization_id', $organization->id)
            ->with(['skills' => fn ($q) => $q->orderBy('name')])
            ->get());

        if ($categories->isEmpty()) {
            return '';
        }

        $nom = $organization->transactions_naming === 'b2b' ? 'name_b2b' : 'name_b2c';
        $cartes = $categories
            ->sortBy(fn (Category $c) => mb_strtolower(trim((string) ($c->{$nom} ?: $c->name_b2c))))
            ->map(function (Category $categorie) use ($nom) {
                $couleur = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $categorie->color) ? $categorie->color : '#6366f1';
                $etiquettes = $categorie->skills->map(fn ($competence) => '<span style="display:inline-block;margin:0 6px 6px 0;padding:4px 10px;border-radius:999px;background:#f3f4f6;color:#374151;font-size:13px;line-height:18px">'.e((string) $competence->name).'</span>')->implode('');

                return '<div style="margin:0 0 10px;padding:12px 14px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff">'
                    .'<p style="margin:0 0 '.($etiquettes !== '' ? '8px' : '0').';font-weight:600;color:#111827">'
                    .'<span style="display:inline-block;width:10px;height:10px;margin-right:8px;border-radius:999px;background:'.$couleur.'"></span>'
                    .e(trim((string) ($categorie->{$nom} ?: $categorie->name_b2c))).'</p>'
                    .($etiquettes !== '' ? '<div>'.$etiquettes.'</div>' : '')
                    .'</div>';
            })->implode('');

        return $this->entete($titre).'<div style="margin:8px 0 16px">'.$cartes.'</div>';
    }

    /** Titre de section COMPRIS : sans billet, rien du tout. */
    private function blocBillets(Organization $organization, Collection $billets, bool $fr, string $titre): string
    {
        if ($billets->isEmpty()) {
            return '';
        }

        $lignes = $billets->map(function (BlogPost $billet) use ($organization) {
            $url = $organization->is_default
                ? route('blog.show', ['post' => $billet->slug])
                : route('organization.blog.show', ['organization' => $organization->slug, 'post' => $billet->slug]);
            $auteur = trim((string) ($billet->user?->first_name ?: $billet->user?->name));
            $resume = Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $billet->summary))), 140);

            return '<li style="margin:0 0 12px">'
                .'<a href="'.e($url).'" style="font-weight:600">'.e((string) $billet->title).'</a>'
                .($auteur !== '' ? ' <span style="color:#6b7280">— '.e($auteur).'</span>' : '')
                .($resume !== '' ? '<br><span style="color:#374151">'.e($resume).'</span>' : '')
                .'</li>';
        })->implode('');

        $blog = $organization->is_default
            ? route('blog.index')
            : route('organization.blog.index', ['organization' => $organization->slug]);

        return $this->entete($titre)
            .'<ul style="padding-left:18px;margin:8px 0 16px">'.$lignes.'</ul>'
            .$this->voirTout($blog, $fr ? 'Voir tout le blog' : 'See the whole blog');
    }

    /**
     * TASK-1891 — section « Agenda » : titre (lien vers l'agenda ou la Boucle
     * publique) — Boucle, date et heure, description, lien de connexion
     * et/ou lieu selon le format. Titre de section COMPRIS : sans evenement, rien du tout.
     */
    private function blocEvenements(Organization $organization, Collection $evenements, string $langue, string $titre, bool $nomsComplets = false): string
    {
        if ($evenements->isEmpty()) {
            return '';
        }

        $fr = $langue !== 'en';
        $agenda = $organization->is_default
            ? route('events.agenda')
            : route('organization.events.agenda', ['organization' => $organization->slug]);

        $lignes = $evenements->map(function (LoopEvent $evenement) use ($organization, $agenda, $langue, $fr, $nomsComplets) {
            // Remonte a toute l'organisation : l'agenda le montre a chacun.
            // Sinon (Boucle publique) : la Boucle, que tout membre peut ouvrir.
            $boucle = $evenement->loop;
            $lien = $evenement->visibility === LoopEvent::VISIBILITY_ORGANIZATION || $boucle === null
                ? $agenda
                : route('organization.loops.show', ['organization' => $organization->slug, 'loop' => $boucle->slug ?: $boucle->getKey()]);
            $quand = $evenement->startsAtLocal()->locale($langue)->isoFormat($fr ? 'dddd D MMMM, HH:mm' : 'dddd, MMMM D, h:mm A');

            // Demande Cyril (23/11) : titre, description, lien de connexion ou lieu.
            $texte = html_entity_decode(strip_tags(Str::markdown((string) $evenement->description, ['html_input' => 'strip'])), ENT_QUOTES | ENT_HTML5);
            $description = Str::limit(trim(preg_replace('/\s+/u', ' ', $texte)), 220);

            $distance = in_array($evenement->format, [LoopEvent::FORMAT_ONLINE, LoopEvent::FORMAT_HYBRID], true);
            $presence = in_array($evenement->format, [LoopEvent::FORMAT_IN_PERSON, LoopEvent::FORMAT_HYBRID], true);
            $connexion = trim((string) $evenement->meeting_url);
            // Seul un lien http(s) devient cliquable (valide a la creation, revalide ici).
            $connexion = $distance && preg_match('#^https?://#i', $connexion) ? $connexion : '';
            $lieu = $presence ? trim((string) $evenement->location) : '';
            $organisateur = $evenement->creator !== null
                ? trim((string) ($nomsComplets ? $evenement->creator->publicDisplayName() : $evenement->creator->publicShortName()))
                : '';

            $acces = '';
            if ($connexion !== '') {
                $acces .= '<br><span style="color:#374151">'.e($fr ? 'Lien de connexion : ' : 'Join link: ')
                    .'<a href="'.e($connexion).'">'.e($connexion).'</a></span>';
            } elseif ($distance) {
                $acces .= '<br><span style="color:#374151">'.e($fr ? 'En ligne' : 'Online').'</span>';
            }
            if ($lieu !== '') {
                $acces .= '<br><span style="color:#374151">'.e(($fr ? 'Lieu : ' : 'Location: ').$lieu).'</span>';
            }

            return '<li style="margin:0 0 14px">'
                .'<a href="'.e($lien).'" style="font-weight:600">'.e((string) $evenement->title).'</a>'
                // TASK-1937 (demande Cyril, 07/12) — « Proposé par » l'organisateur, au lieu du nom de
                // la Boucle ; meme regle de nom que les arrivants (« Prenom I. », ou complet si demande).
                .($organisateur !== '' ? ' <span style="color:#6b7280">— '.e(($fr ? 'Proposé par ' : 'Proposed by ').$organisateur).'</span>' : '')
                .'<br><span style="color:#374151">'.e(Str::ucfirst($quand)).'</span>'
                .($description !== '' ? '<br><span style="color:#374151">'.e($description).'</span>' : '')
                .$acces
                .'</li>';
        })->implode('');

        return $this->entete($titre)
            .'<ul style="padding-left:18px;margin:8px 0 16px">'.$lignes.'</ul>'
            .$this->voirTout($agenda, $fr ? 'Voir l’agenda' : 'See the calendar');
    }

    /**
     * L'organisation du destinataire devient le tenant le temps de la requete :
     * les portees `BelongsToOrganizationScope` (demandes, auteurs) s'appliquent
     * a ELLE, et le tenant precedent est rendu ensuite.
     */
    private function dans(Organization $organization, callable $requete): mixed
    {
        $avait = app()->bound('current_organization');
        $precedent = $avait ? app('current_organization') : null;
        app()->instance('current_organization', $organization);

        try {
            return $requete();
        } finally {
            $avait ? app()->instance('current_organization', $precedent) : app()->forgetInstance('current_organization');
        }
    }

    private function url(Organization $organization, string $type, string $id): string
    {
        $nom = $type === self::DEMANDES ? 'requests.show' : 'services.show';
        $param = $type === self::DEMANDES ? 'request' : 'service';

        return $organization->is_default
            ? route($nom, [$param => $id])
            : route('organization.'.$nom, ['organization' => $organization->slug, $param => $id]);
    }
}

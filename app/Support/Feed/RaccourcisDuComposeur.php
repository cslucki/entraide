<?php

namespace App\Support\Feed;

use App\Models\BlogPost;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\Loops\LoopEventService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * TASK-1942 I (demande Cyril, 09/12) — les quatre cases du bloc « publier » du
 * Flux : un rendez-vous, une question, un article, un service.
 *
 * Chaque case mene au formulaire EXISTANT du module et dit ce qui s'y est passe
 * en dernier (prochain rendez-vous, derniere demande, dernier article, derniere
 * proposition). Une case n'est rendue que si la personne peut creer dans ce
 * module : une case qui mene a un refus est du bruit.
 *
 * TASK-1942 M (demande Cyril, 09/12) — l'element cite est cliquable : `lien`
 * mene a la demande, a l'article, a la proposition, ou a la ligne du rendez-vous
 * dans l'Agenda (ancre `agenda-event-{id}`, comme le Flux : un rendez-vous n'a
 * pas de page a lui). Demandes et propositions sont ouvertes a toute
 * l'Organization ; l'article et le rendez-vous sont deja filtres ci-dessous.
 *
 * Tout est lu avec `organization_id` pose EXPLICITEMENT sur la requete : le
 * composeur vit dans un composant Livewire, ou l'Organization « courante » d'un
 * aller-retour n'est pas une preuve (cf. `CreateFeedPost::org()`).
 */
final class RaccourcisDuComposeur
{
    /** Longueur maximale d'un titre repris dans une case. */
    private const TITRE_MAX = 60;

    public function __construct(private LoopEventService $evenements) {}

    /**
     * La variante du bloc : `teinte` (couleurs du theme de l'Organization) pour
     * les Organizations listees dans `bouclepro_themes.composeur_teinte`,
     * `aplats` (couleurs pleines, les memes partout) pour les autres.
     */
    public static function variante(Organization $organization): string
    {
        return in_array($organization->slug, (array) config('bouclepro_themes.composeur_teinte', []), true)
            ? 'teinte'
            : 'aplats';
    }

    /**
     * @return list<array{cle: string, url: string, titre: ?string, quand: ?CarbonInterface, lien: ?string}>
     */
    public function pour(Organization $organization, User $user, bool $urlPrefixee): array
    {
        $url = fn (string $racine, string $prefixee, array $parametres = []): string => $organization->is_default && ! $urlPrefixee && Route::has($racine)
            ? route($racine, $parametres)
            : route($prefixee, ['organization' => $organization->slug] + $parametres);

        // Une case : son formulaire, et — s'il y a un titre a citer — le lien
        // de l'element cite. Sans titre, pas de lien : rien a cliquer.
        $case = fn (string $cle, string $creer, ?string $titre, ?\Closure $lien, ?CarbonInterface $quand = null): array => [
            'cle' => $cle,
            'url' => $creer,
            'titre' => $titre = $this->titre($titre),
            'quand' => $quand,
            'lien' => $titre !== null && $lien !== null ? $lien() : null,
        ];

        $cases = [];

        if ($this->evenements->creationContextFor($user, $organization->id)['loops']->isNotEmpty()) {
            $prochain = $this->prochainRendezVous($organization, $user);
            $cases[] = $case(
                'agenda',
                $url('events.agenda.create', 'organization.events.agenda.create'),
                $prochain?->title,
                $prochain ? fn (): string => $url('events.agenda', 'organization.events.agenda').'#agenda-event-'.$prochain->getKey() : null,
                $prochain?->startsAtLocal(),
            );
        }

        $demande = ServiceRequest::withoutGlobalScopes()->open()
            ->where('organization_id', $organization->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first(['id', 'title']);
        $cases[] = $case(
            'question',
            $url('requests.create', 'organization.requests.create'),
            $demande?->title,
            $demande ? fn (): string => $url('requests.show', 'organization.requests.show', ['request' => $demande->getKey()]) : null,
        );

        if ($user->organization_id === $organization->id && ! $user->banned_at) {
            // Un Article reserve a une Boucle n'appartient qu'a elle : son
            // titre ne sort pas ici (meme regle que le Flux, TASK-1911).
            $article = BlogPost::query()->published()
                ->where('organization_id', $organization->id)
                ->whereIn('audience', [BlogPost::AUDIENCE_PUBLIC, BlogPost::AUDIENCE_ORGANIZATION])
                ->orderByDesc('published_at')->orderByDesc('id')
                ->first(['id', 'slug', 'title']);
            $cases[] = $case(
                'article',
                $url('blog.create', 'organization.blog.create'),
                $article?->title,
                $article ? fn (): string => $url('blog.show', 'organization.blog.show', ['post' => $article->slug]) : null,
            );
        }

        $service = Service::withoutGlobalScopes()->active()
            ->where('organization_id', $organization->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->first(['id', 'title']);
        $cases[] = $case(
            'service',
            $url('services.create', 'organization.services.create'),
            $service?->title,
            $service ? fn (): string => $url('services.show', 'organization.services.show', ['service' => $service->getKey()]) : null,
        );

        return $cases;
    }

    /**
     * Le prochain rendez-vous que CETTE personne peut voir : ceux remontes au
     * niveau Organization, plus ceux de ses Boucles (meme cloisonnement que
     * `LoopEventService::agendaFor()`, sans charger tout l'agenda).
     */
    private function prochainRendezVous(Organization $organization, User $user): ?LoopEvent
    {
        return LoopEvent::query()
            ->where('loop_events.organization_id', $organization->id)
            ->where('status', LoopEvent::STATUS_SCHEDULED)
            ->where('starts_at', '>', now())
            ->when(! $user->is_admin, fn ($query) => $query->where(fn ($q) => $q
                ->where('visibility', LoopEvent::VISIBILITY_ORGANIZATION)
                ->orWhereIn('loop_id', LoopMember::query()
                    ->where('user_id', $user->id)
                    ->where('status', 'active')
                    ->select('loop_id'))))
            ->orderBy('starts_at')->orderBy('id')
            ->first();
    }

    /**
     * TASK-1942 N (demande Cyril, 09/12) — pas de retour a la ligne sur un
     * guillemet ni sur un signe isole : l'espace qui precede un mot fait
     * uniquement de signes (« ? », « : », « * », « » », « – »...) et celle qui
     * suit un guillemet ouvrant deviennent insecables. « besoin ? * » reste
     * ainsi d'un seul tenant, et « » » ne part jamais seul a la ligne.
     *
     * S'applique a du texte brut (avant echappement) comme a un gabarit deja
     * echappe : seules des espaces sont remplacees.
     */
    public static function insecables(string $texte): string
    {
        return (string) preg_replace(
            ['/ +(?=[^\p{L}\p{N}\s]+(?:\s|$))/u', '/(?<=[«“„(\[]) +/u'],
            "\u{00A0}",
            $texte,
        );
    }

    private function titre(?string $titre): ?string
    {
        $titre = trim((string) $titre);

        return $titre === '' ? null : Str::limit($titre, self::TITRE_MAX, '…');
    }
}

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
     * @return list<array{cle: string, url: string, titre: ?string, quand: ?CarbonInterface}>
     */
    public function pour(Organization $organization, User $user, bool $urlPrefixee): array
    {
        $url = fn (string $racine, string $prefixee): string => $organization->is_default && ! $urlPrefixee && Route::has($racine)
            ? route($racine)
            : route($prefixee, ['organization' => $organization->slug]);

        $cases = [];

        if ($this->evenements->creationContextFor($user, $organization->id)['loops']->isNotEmpty()) {
            $prochain = $this->prochainRendezVous($organization, $user);
            $cases[] = [
                'cle' => 'agenda',
                'url' => $url('events.agenda.create', 'organization.events.agenda.create'),
                'titre' => $this->titre($prochain?->title),
                'quand' => $prochain?->startsAtLocal(),
            ];
        }

        $cases[] = [
            'cle' => 'question',
            'url' => $url('requests.create', 'organization.requests.create'),
            'titre' => $this->titre(
                ServiceRequest::withoutGlobalScopes()->open()
                    ->where('organization_id', $organization->id)
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->value('title')
            ),
            'quand' => null,
        ];

        if ($user->organization_id === $organization->id && ! $user->banned_at) {
            $cases[] = [
                'cle' => 'article',
                'url' => $url('blog.create', 'organization.blog.create'),
                // Un Article reserve a une Boucle n'appartient qu'a elle : son
                // titre ne sort pas ici (meme regle que le Flux, TASK-1911).
                'titre' => $this->titre(
                    BlogPost::query()->published()
                        ->where('organization_id', $organization->id)
                        ->whereIn('audience', [BlogPost::AUDIENCE_PUBLIC, BlogPost::AUDIENCE_ORGANIZATION])
                        ->orderByDesc('published_at')->orderByDesc('id')
                        ->value('title')
                ),
                'quand' => null,
            ];
        }

        $cases[] = [
            'cle' => 'service',
            'url' => $url('services.create', 'organization.services.create'),
            'titre' => $this->titre(
                Service::withoutGlobalScopes()->active()
                    ->where('organization_id', $organization->id)
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->value('title')
            ),
            'quand' => null,
        ];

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

    private function titre(?string $titre): ?string
    {
        $titre = trim((string) $titre);

        return $titre === '' ? null : Str::limit($titre, self::TITRE_MAX, '…');
    }
}

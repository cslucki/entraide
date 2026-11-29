<?php

namespace App\Livewire;

use App\Models\Category;
use App\Models\Favorite;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Entraide\EntraidesRealisees;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Explorer extends Component
{
    use WithPagination;

    #[Locked]
    public ?string $orgId = null;

    /**
     * TASK-1788 correctif 07 — l'Entraide s'ouvre sur les DEMANDES.
     *
     * Demande de Cyril. Une plateforme d'entraide se lit d'abord par ce dont
     * les gens ont besoin, pas par ce qu'on leur propose : l'arrivant voit a
     * qui donner un coup de main avant de voir ce qu'on peut lui vendre.
     *
     * ## Ce que ce changement deplace, et ce qu'il ne touche pas
     *
     * `#[Url]` n'ecrit dans l'adresse que les valeurs DIFFERENTES du defaut :
     * c'est desormais `?tab=services` qui apparait, et `?tab=requests` qui
     * devient implicite. Les deux restent acceptees — aucun lien existant ne
     * casse, ils deviennent simplement explicites ou implicites selon le cas.
     *
     * `filterByTag()` continue de forcer `services` : les etiquettes
     * n'existent que sur les annonces (le filtre `tagFilter` ne vit que dans
     * la branche `services` de `render()`), et cliquer une etiquette depuis
     * les demandes doit donc bien basculer.
     */
    #[Url]
    public string $tab = 'requests';

    #[Url]
    public string $search = '';

    #[Url]
    public array $selectedCategories = [];

    #[Url]
    public string $deliveryMode = '';

    #[Url]
    public string $sortBy = 'latest'; // latest | points_asc | points_desc | rating

    #[Url]
    public string $tagFilter = '';

    #[Url]
    public int $minRating = 0;

    #[Url]
    public array $selectedSkills = [];

    /**
     * TASK-1697 — filtre par AUTEUR, pose depuis l'annuaire.
     *
     * Porte la `profileRouteKey()` de la personne : son slug, ou son uuid a
     * defaut de slug. Meme clef que les URL de profil, donc lisible.
     */
    #[Url]
    public string $member = '';

    public int $perPage = 15;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSelectedCategories(): void
    {
        $this->resetPage();
    }

    public function updatedDeliveryMode(): void
    {
        $this->resetPage();
    }

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedTagFilter(): void
    {
        $this->resetPage();
    }

    public function updatedMinRating(): void
    {
        $this->resetPage();
    }

    public function updatedMember(): void
    {
        $this->resetPage();
    }

    /** Retirer le filtre d'auteur sans quitter l'onglet courant. */
    public function clearMember(): void
    {
        $this->member = '';
        $this->resetPage();
    }

    public function updatedSelectedSkills(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        $this->orgId = currentOrganization()?->id;
    }

    public function switchTab(string $tab): void
    {
        $this->tab = $tab;
        $this->tagFilter = '';
        $this->selectedSkills = [];
        $this->resetPage();
    }

    public function toggleCategory(string $id): void
    {
        if (in_array($id, $this->selectedCategories)) {
            $this->selectedCategories = array_values(array_filter($this->selectedCategories, fn ($c) => $c !== $id));
        } else {
            $this->selectedCategories[] = $id;
        }
        $this->selectedSkills = [];
        $this->resetPage();
    }

    public function toggleSkill(string $id): void
    {
        if (in_array($id, $this->selectedSkills)) {
            $this->selectedSkills = array_values(array_filter($this->selectedSkills, fn ($s) => $s !== $id));
        } else {
            $this->selectedSkills[] = $id;
        }
        $this->resetPage();
    }

    public function filterByTag(string $slug): void
    {
        $this->tagFilter = $this->tagFilter === $slug ? '' : $slug;
        $this->tab = 'services';
        $this->resetPage();
    }

    public function loadMore(): void
    {
        $this->perPage += 15;
    }

    public function render()
    {
        $orgId = $this->orgId && Organization::where('id', $this->orgId)->where('is_active', true)->exists()
            ? $this->orgId
            : null;
        $organization = $orgId ? Organization::find($orgId) : null;
        $categoryNameColumn = $organization?->transactions_naming === 'b2b' ? 'name_b2b' : 'name_b2c';

        // TASK-1697 — resoudre l'auteur filtre, borne a l'Organization.
        //
        // `Str::isUuid()` AVANT de comparer a `id` : sans cette garde, un slug
        // envoye a une colonne uuid leve `22P02` en PostgreSQL — et reste
        // INVISIBLE en SQLite (lecons T1665 et T1683).
        //
        // Et si la clef ne resout personne — slug inconnu, ou membre d'une
        // AUTRE Organization — le filtre ne doit PAS retomber sur « tout
        // montrer ». Il echoue FERME : `$filtreImpossible` vide la liste.
        $membreFiltre = null;
        $filtreImpossible = false;

        if ($this->member !== '') {
            $cle = $this->member;

            $membreFiltre = $orgId
                ? User::withoutGlobalScopes()
                    ->where('organization_id', $orgId)
                    ->where(function ($q) use ($cle) {
                        $q->where('slug', $cle);

                        if (Str::isUuid($cle)) {
                            $q->orWhere('id', $cle);
                        }
                    })
                    ->first()
                : null;

            $filtreImpossible = $membreFiltre === null;
        }

        $categories = Category::with('skills')
            ->where('organization_id', $orgId)
            ->orderBy($categoryNameColumn)
            ->get();

        if ($this->tab === 'services') {
            $query = Service::withoutGlobalScopes()
                ->with(['user', 'category', 'skills', 'tags'])
                ->active()
                ->where('organization_id', $orgId);

            if ($membreFiltre) {
                $query->where('user_id', $membreFiltre->id);
            } elseif ($filtreImpossible) {
                $query->whereRaw('1 = 0');
            }

            if ($this->search) {
                $search = '%'.$this->search.'%';
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', $search)
                        ->orWhere('description', 'like', $search)
                        ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $search));
                });
            }

            if (! empty($this->selectedCategories)) {
                $query->whereIn('category_id', $this->selectedCategories);
            }

            if ($this->deliveryMode) {
                $query->where(function ($q) {
                    $q->where('delivery_mode', $this->deliveryMode)->orWhere('delivery_mode', 'both');
                });
            }

            if ($this->tagFilter) {
                $query->whereHas('tags', fn ($t) => $t->where('slug', $this->tagFilter));
            }

            if (! empty($this->selectedSkills)) {
                $query->whereHas('skills', fn ($q) => $q->whereIn('skills.id', $this->selectedSkills));
            }

            if ($this->minRating > 0) {
                $query->whereHas('user', fn ($u) => $u->where('rating', '>=', $this->minRating));
            }

            $query = match ($this->sortBy) {
                'points_asc' => $query->orderBy('points_cost'),
                'points_desc' => $query->orderByDesc('points_cost'),
                'rating' => $query->join('users', 'users.id', '=', 'services.user_id')
                    ->orderByDesc('users.rating')
                    ->select('services.*'),
                default => $query->latest(),
            };

            $items = $query->paginate($this->perPage);
            $hasMore = $items->hasMorePages();

            // Charger les favoris en une seule requête
            $favoritedIds = auth()->check()
                ? Favorite::where('user_id', auth()->id())
                    ->whereIn('service_id', $items->pluck('id'))
                    ->pluck('service_id')
                    ->flip()
                : collect();
        } elseif ($this->tab === 'completed') {
            // TASK-1916 C3 — « Entraides realisees » : les memes filtres
            // (recherche, categories, sous-categories, mode, membre), toujours
            // la plus recente d'abord ; le tri de l'en-tete n'y est pas propose.
            $page = $orgId
                ? EntraidesRealisees::page($orgId, auth()->user(), $this->perPage, [
                    'search' => $this->search,
                    'categories' => $this->selectedCategories,
                    'skills' => $this->selectedSkills,
                    'delivery' => $this->deliveryMode,
                    'membre' => $membreFiltre?->id,
                    'impossible' => $filtreImpossible,
                ])
                : ['fiches' => collect(), 'aSuivre' => false];

            $items = $page['fiches'];
            $hasMore = $page['aSuivre'];
            $favoritedIds = collect();
        } else {
            $query = ServiceRequest::withoutGlobalScopes()
                ->with(['user', 'category', 'skill'])
                ->open()
                ->where('organization_id', $orgId);

            if ($membreFiltre) {
                $query->where('user_id', $membreFiltre->id);
            } elseif ($filtreImpossible) {
                $query->whereRaw('1 = 0');
            }

            if ($this->search) {
                $search = '%'.$this->search.'%';
                $query->where(fn ($q) => $q->where('title', 'like', $search)->orWhere('description', 'like', $search));
            }

            if (! empty($this->selectedCategories)) {
                $query->whereIn('category_id', $this->selectedCategories);
            }

            if ($this->deliveryMode) {
                $query->where(fn ($q) => $q->where('delivery_mode', $this->deliveryMode)->orWhere('delivery_mode', 'both'));
            }

            // TASK-1910 C6 — une demande porte desormais UNE sous-categorie :
            // le sous-filtre s'applique aussi a cet onglet.
            if (! empty($this->selectedSkills)) {
                $query->whereIn('skill_id', $this->selectedSkills);
            }

            $query = match ($this->sortBy) {
                'points_asc' => $query->orderBy('budget_min'),
                'points_desc' => $query->orderByDesc('budget_min'),
                default => $query->latest(),
            };

            $items = $query->paginate($this->perPage);
            $hasMore = $items->hasMorePages();
            $favoritedIds = collect();
        }

        return view('livewire.explorer', compact('categories', 'items', 'hasMore', 'favoritedIds', 'organization', 'membreFiltre', 'filtreImpossible'));
    }
}

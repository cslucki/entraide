<?php

namespace App\Support\Entraide;

use App\Models\Loop;
use App\Models\LoopMarketplaceLink;
use App\Models\LoopMember;
use App\Models\LoopMessage;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * TASK-1916 C3 — l'onglet « Entraides realisees » de l'Explorer.
 *
 * Une fiche = une demande ou une proposition qui compte au moins UN echange
 * termine (`completed`), meme si la demande reste ouverte a d'autres aidants
 * (arbitrage Cyril du 29/11). Un echange direct, sans demande ni proposition,
 * n'a pas de titre : il n'entre pas. La derniere entraide terminee vient en
 * premier ; `$limite` fiches par appel, `aSuivre` dit s'il en reste.
 *
 * Toutes les requetes portent l'Organization EXPLICITEMENT : sur une requete
 * Livewire de mise a jour (« Afficher plus »), `BelongsToOrganizationScope`
 * n'a pas toujours de contexte et rendrait une liste vide.
 */
final class EntraidesRealisees
{
    /** Au-dela, la fiche dit « et N autres personnes » au lieu de tout lister. */
    public const PERSONNES_AFFICHEES = 5;

    /**
     * @param  array{search?: string, categories?: array, skills?: array, delivery?: string, membre?: ?string, impossible?: bool}  $filtres
     * @return array{fiches: Collection<int, object>, aSuivre: bool}
     */
    public static function page(string $organisationId, ?User $lecteur, int $limite, array $filtres = []): array
    {
        if ($filtres['impossible'] ?? false) {
            return ['fiches' => collect(), 'aSuivre' => false];
        }

        $cles = Transaction::withoutGlobalScopes()
            ->where('organization_id', $organisationId)
            ->where('status', 'completed')
            ->where(fn (Builder $q) => $q
                ->whereIn('request_id', self::demandes($organisationId, $filtres))
                ->orWhereIn('service_id', self::propositions($organisationId, $filtres)))
            ->when($filtres['membre'] ?? null, fn (Builder $q, string $membre) => $q
                ->where(fn (Builder $w) => $w->where('buyer_id', $membre)->orWhere('seller_id', $membre)))
            ->groupBy('request_id', 'service_id')
            ->selectRaw('request_id, service_id, MAX(COALESCE(completed_at, updated_at)) AS derniere')
            ->orderByDesc('derniere')
            ->orderByRaw('COALESCE(request_id, service_id)')
            ->limit($limite + 1)
            ->toBase()
            ->get();

        $aSuivre = $cles->count() > $limite;
        $cles = $cles->take($limite)->values();

        $idsDemandes = $cles->pluck('request_id')->filter()->map(fn ($id) => (string) $id)->values();
        $idsPropositions = $cles->pluck('service_id')->filter()->map(fn ($id) => (string) $id)->values();

        $demandes = ServiceRequest::withoutGlobalScopes()->with(['category', 'skill'])
            ->whereIn('id', $idsDemandes)->get()->keyBy(fn ($d) => (string) $d->id);
        $propositions = Service::withoutGlobalScopes()->with(['category', 'skills'])
            ->whereIn('id', $idsPropositions)->get()->keyBy(fn ($s) => (string) $s->id);

        // Tous les echanges termines de ces fiches, pas seulement ceux qui
        // passent le filtre « membre » : la fiche montre toutes ses personnes.
        $echanges = Transaction::withoutGlobalScopes()
            ->where('organization_id', $organisationId)
            ->where('status', 'completed')
            ->where(fn (Builder $q) => $q->whereIn('request_id', $idsDemandes)->orWhereIn('service_id', $idsPropositions))
            ->orderByRaw('COALESCE(completed_at, updated_at)')
            ->get(['id', 'request_id', 'service_id', 'buyer_id', 'seller_id']);

        // Avis masques ou supprimes par la moderation : ni dans la note, ni cites.
        $avis = Review::withoutGlobalScopes()
            ->whereIn('transaction_id', $echanges->pluck('id'))
            ->whereNull('hidden_at')
            ->whereNull('deleted_at')
            ->orderByDesc('created_at')
            ->get(['transaction_id', 'reviewer_id', 'rating', 'comment']);

        $personnes = User::withoutGlobalScopes()
            ->whereIn('id', $echanges->flatMap(fn ($e) => [$e->buyer_id, $e->seller_id])
                ->merge($demandes->pluck('user_id'))
                ->merge($propositions->pluck('user_id'))
                ->merge($avis->pluck('reviewer_id'))
                ->filter()->unique()->values())
            ->get()
            ->keyBy(fn ($u) => (string) $u->id);

        $boucles = self::boucles($organisationId, $idsDemandes, $idsPropositions, $lecteur);
        $decimale = app()->getLocale() === 'fr' ? ',' : '.';

        $fiches = $cles->map(function ($cle) use ($demandes, $propositions, $echanges, $avis, $personnes, $boucles, $decimale) {
            $estDemande = $cle->request_id !== null;
            $sujet = $estDemande ? $demandes->get((string) $cle->request_id) : $propositions->get((string) $cle->service_id);

            if ($sujet === null) {
                return null;
            }

            $siens = $echanges->filter(fn ($e) => $estDemande
                ? (string) $e->request_id === (string) $sujet->id
                : (string) $e->service_id === (string) $sujet->id);

            // Demande : l'auteur est aide, les autres sont les aidants.
            // Proposition : l'auteur aide, les autres sont les aides.
            $autres = $siens->pluck($estDemande ? 'seller_id' : 'buyer_id')
                ->map(fn ($id) => (string) $id)
                ->reject(fn ($id) => $id === (string) $sujet->user_id)
                ->unique()->values();

            $sesAvis = $avis->whereIn('transaction_id', $siens->pluck('id')->all());
            $moyenne = $sesAvis->isNotEmpty() ? round((float) $sesAvis->avg('rating'), 1) : null;
            $citation = $sesAvis->first(fn ($a) => trim((string) $a->comment) !== '');

            return (object) [
                'cle' => ($estDemande ? 'd-' : 's-').$sujet->id,
                'type' => $estDemande ? 'request' : 'service',
                'titre' => $sujet->title,
                'description' => trim((string) $sujet->description),
                'categorie' => $sujet->category,
                'competences' => $estDemande ? collect([$sujet->skill])->filter()->values() : $sujet->skills->values(),
                'boucles' => $boucles[($estDemande ? 'd:' : 's:').$sujet->id] ?? [],
                'auteur' => $personnes->get((string) $sujet->user_id),
                'nbAutres' => $autres->count(),
                'autres' => $autres->take(self::PERSONNES_AFFICHEES)->map(fn ($id) => $personnes->get($id))->values(),
                'autresEnPlus' => max(0, $autres->count() - self::PERSONNES_AFFICHEES),
                'moyenne' => $moyenne,
                'note' => $moyenne !== null ? number_format($moyenne, 1, $decimale, '') : null,
                'nbAvis' => $sesAvis->count(),
                'citation' => $citation ? trim((string) $citation->comment) : null,
                'citationPar' => $citation ? $personnes->get((string) $citation->reviewer_id) : null,
                'date' => Carbon::parse($cle->derniere),
            ];
        })->filter()->values();

        return ['fiches' => $fiches, 'aSuivre' => $aSuivre];
    }

    /** Une personne qu'on peut nommer : ni absente, ni desactivee. */
    public static function affichable(?User $personne): bool
    {
        return $personne !== null && ! $personne->isDeactivated();
    }

    private static function demandes(string $organisationId, array $filtres): Builder
    {
        return ServiceRequest::withoutGlobalScopes()
            ->select('id')
            ->where('organization_id', $organisationId)
            ->when($filtres['search'] ?? '', function (Builder $q, string $texte) {
                $motif = '%'.$texte.'%';
                $q->where(fn (Builder $w) => $w->where('title', 'like', $motif)->orWhere('description', 'like', $motif));
            })
            ->when($filtres['categories'] ?? [], fn (Builder $q, array $ids) => $q->whereIn('category_id', $ids))
            ->when($filtres['skills'] ?? [], fn (Builder $q, array $ids) => $q->whereIn('skill_id', $ids))
            ->when($filtres['delivery'] ?? '', fn (Builder $q, string $mode) => $q
                ->where(fn (Builder $w) => $w->where('delivery_mode', $mode)->orWhere('delivery_mode', 'both')));
    }

    private static function propositions(string $organisationId, array $filtres): Builder
    {
        // Une proposition SUPPRIMEE par son auteur sort des archives.
        return Service::withoutGlobalScopes()
            ->select('id')
            ->where('organization_id', $organisationId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'deleted')
            ->when($filtres['search'] ?? '', function (Builder $q, string $texte) {
                $motif = '%'.$texte.'%';
                $q->where(fn (Builder $w) => $w->where('title', 'like', $motif)->orWhere('description', 'like', $motif));
            })
            ->when($filtres['categories'] ?? [], fn (Builder $q, array $ids) => $q->whereIn('category_id', $ids))
            ->when($filtres['skills'] ?? [], fn (Builder $q, array $ids) => $q->whereHas('skills', fn ($s) => $s->whereIn('skills.id', $ids)))
            ->when($filtres['delivery'] ?? '', fn (Builder $q, string $mode) => $q
                ->where(fn (Builder $w) => $w->where('delivery_mode', $mode)->orWhere('delivery_mode', 'both')));
    }

    /**
     * Les Boucles de chaque fiche, par clef `d:<id>` / `s:<id>`.
     *
     * Une demande vit dans une Boucle par sa projection dans le fil
     * (`help_request`) ou par un lien de la place de marche ; une proposition
     * par un lien seulement. Le nom d'une Boucle PRIVEE n'est donne qu'a ses
     * membres actifs (arbitrage Cyril du 29/11) : les autres lisent « Boucle
     * privee », une seule fois meme si la fiche en compte plusieurs.
     *
     * TASK-1935 P11 — publique : la page d'une demande affiche les memes Boucles, avec la meme
     * regle de confidentialite (`RequestController::show()`).
     *
     * @return array<string, list<array{nom: ?string, prive: bool}>>
     */
    public static function boucles(string $organisationId, Collection $idsDemandes, Collection $idsPropositions, ?User $lecteur): array
    {
        if ($idsDemandes->isEmpty() && $idsPropositions->isEmpty()) {
            return [];
        }

        $paires = collect();

        if ($idsDemandes->isNotEmpty()) {
            $paires = LoopMessage::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $organisationId)
                ->where('type', 'help_request')
                ->where('metadata->projection_type', 'service_request')
                ->whereIn('metadata->service_request_id', $idsDemandes->all())
                ->get(['loop_id', 'metadata'])
                ->map(fn (LoopMessage $m) => ['d:'.($m->metadata['service_request_id'] ?? ''), (string) $m->loop_id]);
        }

        $paires = $paires->concat(
            LoopMarketplaceLink::query()
                ->where('organization_id', $organisationId)
                ->where(fn ($q) => $q->whereIn('service_request_id', $idsDemandes->all())->orWhereIn('service_id', $idsPropositions->all()))
                ->get(['loop_id', 'service_id', 'service_request_id'])
                ->map(fn (LoopMarketplaceLink $l) => [
                    $l->service_id !== null ? 's:'.$l->service_id : 'd:'.$l->service_request_id,
                    (string) $l->loop_id,
                ])
        );

        if ($paires->isEmpty()) {
            return [];
        }

        $loops = Loop::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organisationId)
            ->where('status', 'active')
            ->whereIn('id', $paires->pluck(1)->unique()->values()->all())
            ->get(['id', 'name', 'visibility'])
            ->keyBy(fn (Loop $l) => (string) $l->id);

        $privees = $loops->filter(fn (Loop $l) => $l->visibility === 'private')->keys();
        $membreDe = $lecteur && $privees->isNotEmpty()
            ? LoopMember::query()
                ->where('user_id', $lecteur->id)
                ->where('status', 'active')
                ->whereIn('loop_id', $privees->all())
                ->pluck('loop_id')
                ->map(fn ($id) => (string) $id)
                ->flip()
            : collect();

        return $paires
            ->groupBy(0)
            ->map(fn ($lignes) => $lignes->pluck(1)->unique()
                ->map(fn ($id) => $loops->get($id))
                ->filter()
                ->map(fn (Loop $l) => $l->visibility === 'private' && ! $membreDe->has((string) $l->id)
                    ? ['nom' => null, 'prive' => true]
                    : ['nom' => $l->name, 'prive' => false])
                ->unique(fn ($b) => $b['prive'] ? '#prive' : $b['nom'])
                ->sortBy(fn ($b) => $b['prive'] ? "\u{FFFF}" : mb_strtolower($b['nom']))
                ->values()
                ->all())
            ->filter()
            ->all();
    }
}

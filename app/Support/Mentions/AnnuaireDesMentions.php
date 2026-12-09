<?php

namespace App\Support\Mentions;

use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use App\Support\Feed\FeedMentions;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * TASK-1942 C6 (demande Cyril, 09/12) — la SEULE source des personnes
 * proposées par les menus de mention (petite liste sous `@` et pop-up
 * « Mentionner membres ») : articles, demandes et propositions d'aide,
 * annonces du Flux ; le Chatloop ensuite.
 *
 * - triées par PRÉNOM ;
 * - recherche sur prénom, nom, structure, ville, insensible à la casse et aux
 *   accents, dès 2 caractères ;
 * - les personnes DÉJÀ nommées dans le texte en cours ne sont plus proposées ;
 * - paginées.
 *
 * Le menu n'autorise rien : chaque module re-analyse le texte à
 * l'enregistrement (plafond, exclus, dédoublonnage).
 */
final class AnnuaireDesMentions
{
    public const PAR_PAGE = 20;

    public const RECHERCHE_MIN = 2;

    public function __construct(private readonly FeedMentions $flux) {}

    /**
     * Les personnes mentionnables du contexte, triées par prénom.
     *
     * @param  list<string>|null  $bouclesChoisies  mode `boucles` : celles cochées par le client
     * @return Collection<int, User>
     */
    public function candidats(ContexteDeMention $contexte, ?array $bouclesChoisies = null): Collection
    {
        $org = Organization::query()->find($contexte->organisationId);

        if ($org === null) {
            return collect();
        }

        $ids = null;

        if ($contexte->mode === ContexteDeMention::BOUCLES) {
            $boucles = array_values(array_intersect($contexte->boucles, $bouclesChoisies ?? $contexte->boucles));

            $ids = $boucles === [] ? [] : LoopMember::query()
                ->where('organization_id', $org->id)
                ->whereIn('loop_id', $boucles)
                ->where('status', 'active')
                ->pluck('user_id')
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();

            if ($ids === []) {
                return collect();
            }
        }

        $ecartes = [$contexte->utilisateurId, ...$contexte->exclus];

        return $this->flux->utilisateursDeLOrganisation($org, $ids)
            ->reject(fn (User $u) => in_array((string) $u->id, $ecartes, true))
            ->reject(fn (User $u) => trim($u->publicDisplayName()) === '')
            ->sortBy(fn (User $u) => self::normaliser((string) ($u->first_name ?: $u->publicDisplayName())).' '.self::normaliser((string) $u->name))
            ->values();
    }

    /**
     * Une page de résultats pour le menu.
     *
     * @param  list<string>|null  $bouclesChoisies
     * @return array{personnes: list<array{id: string, nom: string, avatar: string, detail: string}>, plus: bool, total: int, deja: list<array{id: string, nom: string}>}
     */
    public function chercher(ContexteDeMention $contexte, string $recherche = '', int $page = 1, string $texte = '', ?array $bouclesChoisies = null): array
    {
        $candidats = $this->candidats($contexte, $bouclesChoisies);

        $deja = $texte !== '' && str_contains($texte, '@')
            ? $candidats->filter(fn (User $u) => FeedMentions::contientNom($texte, trim($u->publicDisplayName())))->values()
            : collect();
        $dejaIds = $deja->map(fn (User $u) => (string) $u->id)->all();

        $q = self::normaliser($recherche);
        $restants = $candidats
            ->reject(fn (User $u) => in_array((string) $u->id, $dejaIds, true))
            ->when(mb_strlen($q) >= self::RECHERCHE_MIN, fn (Collection $c) => $c->filter(
                fn (User $u) => str_contains(self::normaliser(implode(' ', [$u->first_name, $u->name, $u->structure, $u->city])), $q),
            ))
            ->values();

        $page = max(1, $page);
        $tranche = $restants->slice(($page - 1) * self::PAR_PAGE, self::PAR_PAGE);

        return [
            'personnes' => $tranche->map(fn (User $u) => [
                'id' => (string) $u->id,
                'nom' => trim($u->publicDisplayName()),
                'avatar' => (string) $u->avatar_url,
                'detail' => implode(' · ', array_filter([trim((string) $u->structure), trim((string) $u->city)])),
            ])->values()->all(),
            'plus' => $restants->count() > $page * self::PAR_PAGE,
            'total' => $candidats->count(),
            'deja' => $deja->map(fn (User $u) => ['id' => (string) $u->id, 'nom' => trim($u->publicDisplayName())])->all(),
        ];
    }

    /** Minuscules, sans accents : « Élodie » = « elodie ». */
    public static function normaliser(string $texte): string
    {
        return Str::lower(Str::ascii(trim($texte)));
    }
}

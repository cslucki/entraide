<?php

namespace App\Services\Loops;

use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopEventResponse;
use App\Models\LoopMember;
use App\Models\User;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventEmitter;
use App\Support\Loops\LoopPermissionResolver;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tout ce qu'on peut faire d'un Evenement — et rien d'autre.
 *
 * Le composant Livewire et la page d'agenda appellent ici ; ils n'ecrivent
 * jamais. Les regles qui comptent — une Boucle privee ne publie pas a
 * l'Organization, un Evenement avec reponses ne se supprime pas, une reponse ne
 * se duplique pas — doivent tenir sur une route appelee directement autant que
 * sur un clic, et elles ne le peuvent que si elles vivent d'un seul cote.
 *
 * **Les dates entrent en heure locale et sortent en UTC.** La conversion est
 * faite ici, une fois, avec le fuseau que l'Evenement declare. Aucun appelant
 * n'a a y penser.
 */
class LoopEventService
{
    public function __construct(private LoopPermissionResolver $permissions) {}

    // ── Autorisations ───────────────────────────────────────────────────────

    public function canView(User $user, Loop $loop): bool
    {
        return $this->permissions->can($user, $loop, 'events.view');
    }

    public function canCreate(User $user, Loop $loop): bool
    {
        return $this->permissions->can($user, $loop, 'events.create');
    }

    public function canRespond(User $user, Loop $loop): bool
    {
        return $this->permissions->can($user, $loop, 'events.respond');
    }

    /**
     * Publier a l'echelle de l'Organization.
     *
     * Deux conditions, et la seconde ne se negocie pas : la permission, **et**
     * une Boucle qui n'est pas privee. Une Boucle privee ne remonte jamais, quel
     * que soit le rang de celui qui demande.
     */
    public function canPublishToOrganization(User $user, Loop $loop): bool
    {
        return ! $loop->isPrivate()
            && $this->permissions->can($user, $loop, 'events.publish_organization');
    }

    /**
     * TASK-1926 C2 (demande Cyril, 01/12) — dupliquer, c'est CREER une
     * nouvelle rencontre a partir d'une autre. Il faut donc le droit de creer
     * dans sa Boucle (et d'en etre membre actif, comme `create()` l'exige), et
     * celui de voir l'original. Etre l'auteur de l'original n'est pas requis.
     */
    public function canDuplicate(User $user, LoopEvent $event, Loop $loop): bool
    {
        return $this->canCreate($user, $loop)
            && $this->isActiveMember($user, $loop)
            && $this->canViewEvent($user, $event, $loop);
    }

    /**
     * Le brouillon d'une copie : tout de l'original, sauf la date.
     *
     * La copie tombe le meme jour de la semaine, a la meme heure, la premiere
     * semaine a venir (une semaine apres l'original s'il est encore a venir).
     * Les heures sont ecrites dans le fuseau DE L'EVENEMENT, comme a la
     * modification : une rencontre a Chicago reste a Chicago.
     *
     * @return array{title: string, description: string, format: string, timezone: string, starts_at: string, ends_at: string, duration_minutes: ?int, location: string, meeting_url: string, visibility: string}
     */
    public function duplicationDraft(LoopEvent $event): array
    {
        $debut = $event->startsAtLocal()->toImmutable();
        $maintenant = CarbonImmutable::now($event->timezone);

        do {
            $debut = $debut->addWeek();
        } while ($debut->lessThanOrEqualTo($maintenant));

        $duree = $event->ends_at !== null ? (int) $event->starts_at->diffInMinutes($event->ends_at) : null;

        return [
            'title' => $event->title,
            'description' => (string) $event->description,
            'format' => $event->format,
            'timezone' => $event->timezone,
            'starts_at' => $debut->format('Y-m-d\TH:i'),
            'ends_at' => $duree !== null ? $debut->addMinutes($duree)->format('Y-m-d\TH:i') : '',
            'duration_minutes' => $duree,
            'location' => (string) $event->location,
            'meeting_url' => (string) $event->meeting_url,
            'visibility' => $event->visibility,
        ];
    }

    /** Piloter *cet* Evenement : son auteur, ou qui gere tous ceux de la Boucle. */
    public function canManageEvent(User $user, LoopEvent $event, Loop $loop): bool
    {
        if ($this->permissions->can($user, $loop, 'events.manage')) {
            return true;
        }

        return $event->created_by === $user->id
            && $this->permissions->can($user, $loop, 'events.create');
    }

    /**
     * TASK-1706 — ou cette personne peut-elle organiser une rencontre, et si
     * nulle part, POURQUOI.
     *
     * Cyril : « sur l'agenda, pas de bouton pour creer un evenement. Il
     * faudrait avoir un bouton […] et bien entendu on selectionne la boucle. »
     *
     * ## Pourquoi cette methode vit ICI
     *
     * L'agenda ne doit pas redeviner qui peut creer. `canCreate()` porte deja
     * TOUTE la regle — la card `core.events`, le role, l'autorite de l'admin
     * d'Organization, la Boucle archivee. La page a seulement besoin de savoir
     * sur quelles Boucles cette reponse est OUI, et quoi dire quand elle est
     * NON partout.
     *
     * ## Les trois raisons, et pourquoi elles ne se confondent pas
     *
     * Cyril en a nomme deux. La mesure en a revele une TROISIEME, et il a
     * tranche qu'elle merite son propre message : etre proprietaire d'une
     * Boucle dont la card « Evenements » est desactivee. Se replier sur le
     * message de role afficherait un texte FAUX pour cette personne — elle a
     * le role, c'est l'outil qui manque.
     *
     * L'ordre d'examen n'est pas indifferent : si au moins une Boucle candidate
     * PORTE la card, alors la card n'est pas ce qui bloque sur celle-la, et
     * c'est bien le role qu'il faut nommer.
     *
     * ## Qui sont les Boucles candidates, et pourquoi l'appartenance compte
     *
     * Celles ou l'adhesion est ACTIVE — **y compris pour un administrateur**.
     * C'est contre-intuitif, et c'est pourtant la seule reponse honnete :
     * `create()` exige `isActiveMember()` en plus de `canCreate()`. Offrir a
     * un administrateur une Boucle dont il n'est pas membre lui ferait remplir
     * un formulaire que le service refuserait ensuite — exactement le defaut
     * que TASK-1684 a corrige sur les Dossiers, ou l'ecran proposait un geste
     * que la regle rejetait.
     *
     * Son autorite s'exerce ailleurs, et pleinement : sur les Boucles dont il
     * est membre, `canPublishToOrganization()` lui ouvre la visibilite « toute
     * l'Organization ». Et c'est bien de cela qu'il s'agit : `loop_events.loop_id`
     * est **NOT NULL**, donc un Evenement appartient TOUJOURS a une Boucle.
     * « Pour toute l'organisation » ne designe pas un Evenement sans Boucle —
     * cela n'existe pas — mais sa VISIBILITE.
     *
     * @return array{loops: Collection<int, Loop>, refus: ?string}
     *                                                             `refus` vaut `no_loop`,
     *                                                             `card` ou `role`, et n'est
     *                                                             pose que si `loops` est vide.
     */
    public function creationContextFor(User $user, string $organizationId): array
    {
        $candidates = $this->candidateLoopsFor($user, $organizationId);

        $creatables = $candidates->filter(fn (Loop $loop) => $this->canCreate($user, $loop))->values();

        if ($creatables->isNotEmpty()) {
            return ['loops' => $creatables, 'refus' => null];
        }

        if ($candidates->isEmpty()) {
            return ['loops' => $creatables, 'refus' => 'no_loop'];
        }

        $registry = app(LoopTypeRegistry::class);

        $avecLaCard = $candidates->filter(
            fn (Loop $loop) => in_array('core.events', $registry->activeCardsFor($loop), true)
        );

        return ['loops' => $creatables, 'refus' => $avecLaCard->isEmpty() ? 'card' : 'role'];
    }

    /**
     * Les Boucles sur lesquelles la question « peut-elle creer ? » a un sens.
     *
     * Ce n'est PAS une autorisation : `canCreate()` tranche ensuite, Boucle par
     * Boucle. C'est seulement l'ensemble a examiner — et le restreindre aux
     * adhesions pour un administrateur lui cacherait les Boucles qu'il
     * administre sans en etre membre.
     *
     * @return Collection<int, Loop>
     */
    private function candidateLoopsFor(User $user, string $organizationId): Collection
    {
        return Loop::where('organization_id', $organizationId)
            ->whereIn('id', LoopMember::where('user_id', $user->id)
                ->where('status', 'active')
                ->pluck('loop_id'))
            // TASK-1814 correctif 02 — meme raison qu'au-dessus : `canCreate()`
            // et `canPublishToOrganization()` sont appeles Boucle par Boucle sur
            // cette collection, et chacun passe par `activeCardsFor()`.
            ->with('cards')
            ->orderBy('name')
            ->get();
    }

    // ── Ecritures ───────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws EventException
     */
    public function create(User $user, Loop $loop, array $data): LoopEvent
    {
        $this->assert($this->canCreate($user, $loop), 'events.error_not_allowed');
        $this->assert($this->isActiveMember($user, $loop), 'events.error_not_member');

        $clean = $this->validated($data, $user, $loop);
        $serie = $this->occurrences($clean, $data);

        // TASK-1926 C2 — une serie, ce sont N vrais evenements, crees ensemble
        // ou pas du tout. Le premier est la rencontre saisie ; les suivants
        // reprennent tout, sauf la date.
        $evenement = DB::transaction(function () use ($clean, $serie, $loop, $user) {
            $seriesId = count($serie['dates']) > 1 ? (string) Str::uuid() : null;

            return collect($serie['dates'])->map(fn (array $dates) => LoopEvent::create([
                'starts_at' => $dates[0],
                'ends_at' => $dates[1],
            ] + $clean + [
                'organization_id' => $loop->organization_id,
                'loop_id' => $loop->id,
                'created_by' => $user->id,
                'status' => LoopEvent::STATUS_SCHEDULED,
                'series_id' => $seriesId,
                'recurrence' => $seriesId !== null ? $serie['recurrence'] : null,
            ]))->first();
        });

        // TASK-1752 — UN seul site pour DEUX ecrans.
        //
        // L'agenda et la Card Evenements creent tous deux par ici, et c'est ce
        // qui rend l'emission honnete : la Card poste en plus un message
        // ChatLoop, l'agenda non. Poser l'emission dans les controleurs aurait
        // donc livre un evenement qui ne se declenche que depuis un ecran sur
        // deux — exactement le defaut de T1693 bug L.
        //
        // L'audience SUIT celle de l'Evenement : il porte deja la distinction
        // `organization` / `loop`, et `canPublishToOrganization()` a deja
        // garanti qu'une Boucle privee ne remonte jamais.
        //
        // TASK-1926 C2 — une serie s'annonce UNE fois, par sa premiere date :
        // dix rencontres hebdomadaires ne valent pas dix lignes de Flux.
        rescue(fn () => app(FeedEventEmitter::class)->emettre(
            FeedEventCatalogue::EVENEMENT_CREE,
            $evenement,
            $user,
            (string) $loop->organization_id,
            $loop,
        ) && $this->accorderAudienceAuFlux($evenement, $loop), report: true);

        return $evenement;
    }

    /**
     * Modifier — sans jamais toucher aux reponses.
     *
     * Elles survivent a tout changement, y compris de date : reinitialiser les
     * participants serait leur retirer une parole qu'ils ont donnee. L'ecran
     * previent, il ne rembobine pas.
     *
     * @param  array<string, mixed>  $data
     * @return array{event: LoopEvent, notable: bool} `notable` dit si le
     *                                                changement merite un message ChatLoop
     *
     * @throws EventException
     */
    public function update(User $user, LoopEvent $event, Loop $loop, array $data): array
    {
        $this->assert($this->canManageEvent($user, $event, $loop), 'events.error_not_allowed');
        $this->assert(! $event->isCancelled(), 'events.error_cancelled');

        $clean = $this->validated($data, $user, $loop, $event);

        return DB::transaction(function () use ($event, $clean) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            $this->assert(! $fresh->isCancelled(), 'events.error_cancelled');

            // Ce qui merite d'etre annonce : la date, le lieu, le lien. Pas une
            // faute de frappe dans la description — une Boucle n'a pas besoin
            // d'un message a chaque virgule.
            $notable = false;
            foreach (['starts_at', 'ends_at', 'location', 'meeting_url', 'timezone', 'format'] as $field) {
                if ((string) ($fresh->{$field} ?? '') !== (string) ($clean[$field] ?? '')) {
                    $notable = true;
                    break;
                }
            }

            $fresh->update($clean);

            return ['event' => $fresh->fresh(), 'notable' => $notable];
        });
    }

    /**
     * Changer la portee.
     *
     * Isole de update() parce que la question posee n'est pas la meme : ici on
     * change *qui voit*, et cela demande sa propre permission et sa propre
     * confirmation a l'ecran.
     *
     * @throws EventException
     */
    public function changeVisibility(User $user, LoopEvent $event, Loop $loop, string $visibility): LoopEvent
    {
        $this->assert($this->canManageEvent($user, $event, $loop), 'events.error_not_allowed');
        $this->assert(in_array($visibility, LoopEvent::VISIBILITIES, true), 'events.error_visibility');
        $this->assert(! $event->isCancelled(), 'events.error_cancelled');

        if ($visibility === LoopEvent::VISIBILITY_ORGANIZATION) {
            // Le refus qui compte le plus de cette tache.
            $this->assert($this->canPublishToOrganization($user, $loop), 'events.error_private_loop');
        }

        $resultat = DB::transaction(function () use ($event, $visibility) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // Les reponses ne bougent pas : quelqu'un qui perd l'acces garde sa
            // reponse dans l'historique, il cesse simplement de voir
            // l'Evenement.
            $fresh->update(['visibility' => $visibility]);

            return $fresh->fresh();
        });

        // TASK-1752 — la promotion SUIT la ligne de Flux deja ecrite.
        //
        // Un Evenement cree « loop » peut devenir « organization » plus tard.
        // Sans cette mise a jour, la ligne de Flux resterait restreinte et le
        // Flux mentirait ; et en creer une seconde est impossible — la
        // contrainte d'unicite la refuserait, ce qui est precisement le
        // comportement voulu.
        rescue(fn () => $this->accorderAudienceAuFlux($resultat, $loop), report: true);

        return $resultat;
    }

    /**
     * Aligne l'audience de la ligne de Flux sur celle de l'Evenement.
     *
     * L'Evenement est l'autorite : il porte deja `visibility`, et le refus
     * d'une Boucle privee a deja ete applique en amont. On ne re-derive pas la
     * regle ici — on la LIT.
     */
    private function accorderAudienceAuFlux(LoopEvent $evenement, Loop $loop): bool
    {
        app(FeedEventEmitter::class)->mettreAJourAudience(
            FeedEventCatalogue::EVENEMENT_CREE,
            $evenement,
            (string) $loop->organization_id,
            $evenement->visibility === LoopEvent::VISIBILITY_ORGANIZATION
                ? FeedEventCatalogue::VISIBILITE_ORGANIZATION
                : FeedEventCatalogue::VISIBILITE_BOUCLE,
            $loop,
        );

        return true;
    }

    /** @throws EventException */
    public function respond(User $user, LoopEvent $event, Loop $loop, string $response): LoopEventResponse
    {
        $this->assert(in_array($response, LoopEventResponse::RESPONSES, true), 'events.error_response');
        $this->assert($this->canRespondTo($user, $event, $loop), 'events.error_not_allowed');

        return DB::transaction(function () use ($user, $event, $response) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // Relu sous verrou : une reponse qui part au moment de l'annulation
            // ne doit pas se glisser entre la lecture du statut et l'ecriture.
            $this->assert(! $fresh->isCancelled(), 'events.error_cancelled');

            // `updateOrCreate` sur la contrainte d'unicite : deux reponses
            // simultanees de la meme personne convergent vers un seul objet.
            return LoopEventResponse::updateOrCreate(
                ['event_id' => $fresh->id, 'user_id' => $user->id],
                ['organization_id' => $fresh->organization_id, 'response' => $response],
            );
        });
    }

    /** @throws EventException */
    public function cancel(User $user, LoopEvent $event, Loop $loop): array
    {
        $this->assert($this->canManageEvent($user, $event, $loop), 'events.error_not_allowed');

        return DB::transaction(function () use ($user, $event) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // Une seconde annulation n'est pas une erreur : l'Evenement est deja
            // dans l'etat voulu. On dit seulement qu'il n'y a rien a annoncer.
            if ($fresh->isCancelled()) {
                return ['event' => $fresh, 'changed' => false];
            }

            $fresh->update([
                'status' => LoopEvent::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $user->id,
            ]);

            return ['event' => $fresh->fresh(), 'changed' => true];
        });
    }

    /**
     * Supprimer un Evenement auquel personne n'a repondu.
     *
     * Des qu'une reponse existe, on annule : effacer effacerait la parole de
     * quelqu'un d'autre.
     *
     * @throws EventException
     */
    public function delete(User $user, LoopEvent $event, Loop $loop): void
    {
        $this->assert($this->canManageEvent($user, $event, $loop), 'events.error_not_allowed');

        DB::transaction(function () use ($event) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();

            $this->assert(! $fresh->hasResponses(), 'events.error_delete_answered');

            $fresh->delete();
        });
    }

    // ── Lectures ────────────────────────────────────────────────────────────

    // ── SuperAdmin (TASK-1913 C10, `/admin/loop-events`) ─────────────────────
    //
    // Modifier et annuler passent par `update()` / `cancel()` : le SuperAdmin y
    // est une autorite plateforme (`LoopPermissionResolver`). Ce qui suit est
    // ce que la Boucle ne permet pas, arbitre par Cyril (29/11) : gerer les
    // reponses des autres, et supprimer meme avec des reponses. Aucune
    // verification de droit ici : la route vit derriere `is_admin`.

    /**
     * Qui peut etre AJOUTE : les membres actifs de la Boucle, et pour un
     * Evenement ouvert a l'Organization, ses membres aussi — jamais un compte
     * banni, jamais quelqu'un qui a deja repondu.
     *
     * @return Collection<int, User>
     */
    public function adminCandidates(LoopEvent $event): Collection
    {
        $membres = LoopMember::query()->where('loop_id', $event->loop_id)->where('status', 'active')->select('user_id');
        $repondu = LoopEventResponse::query()->where('event_id', $event->id)->select('user_id');

        return User::query()
            ->assignable()
            ->where(function ($q) use ($event, $membres) {
                $q->whereIn('id', $membres);

                if ($event->isOrganizationWide()) {
                    $q->orWhere('organization_id', $event->organization_id);
                }
            })
            ->whereNotIn('id', $repondu)
            ->orderBy('name')
            ->get();
    }

    /**
     * Ajouter une personne (parmi `adminCandidates()`) ou changer sa reponse.
     *
     * @throws EventException
     */
    public function adminSetResponse(LoopEvent $event, User $personne, string $response): LoopEventResponse
    {
        $this->assert(in_array($response, LoopEventResponse::RESPONSES, true), 'events.error_response');

        return DB::transaction(function () use ($event, $personne, $response) {
            $fresh = LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $this->assert(! $fresh->isCancelled(), 'events.error_cancelled');

            $existante = LoopEventResponse::query()->where('event_id', $fresh->id)->where('user_id', $personne->id)->first();

            if ($existante === null) {
                $this->assert($this->adminCandidates($fresh)->contains('id', $personne->id), 'admin.loop_events_not_candidate');
            }

            return LoopEventResponse::updateOrCreate(
                ['event_id' => $fresh->id, 'user_id' => $personne->id],
                ['organization_id' => $fresh->organization_id, 'response' => $response],
            );
        });
    }

    public function adminRemoveResponse(LoopEvent $event, string $userId): void
    {
        LoopEventResponse::query()->where('event_id', $event->id)->where('user_id', $userId)->delete();
    }

    /** Les reponses partent avec l'Evenement (cle etrangere en cascade). */
    public function adminDelete(LoopEvent $event): void
    {
        DB::transaction(fn () => LoopEvent::whereKey($event->id)->lockForUpdate()->firstOrFail()->delete());
    }

    /**
     * Les Evenements d'une Boucle.
     *
     * @return Collection<int, LoopEvent>
     */
    public function forLoop(Loop $loop): Collection
    {
        return LoopEvent::where('loop_id', $loop->id)
            ->with('creator')
            ->withCount(['responses as going_count' => fn ($q) => $q->where('response', LoopEventResponse::GOING)])
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * L'agenda d'une personne dans son Organization.
     *
     * Deux ensembles reunis, jamais plus : les Evenements remontes au niveau
     * Organization, et ceux des Boucles dont elle est membre. Un Evenement
     * `loop` d'une Boucle etrangere n'apparait pas, meme si son identifiant est
     * connu.
     *
     * @return Collection<int, LoopEvent>
     */
    public function agendaFor(User $user, string $organizationId): Collection
    {
        $memberLoopIds = LoopMember::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('loop_id');

        // TASK-1658 — le SuperAdmin plateforme voit l'agenda du tenant ENTIER.
        //
        // Le filtre ci-dessous est un filtre d'APPARTENANCE aux Boucles : sans
        // lui, une personne ordinaire verrait les rencontres de Boucles dont
        // elle n'est pas membre. Il reste donc en place pour tout le monde.
        //
        // Mais pour un SuperAdmin il cachait le tenant qu'il vient precisement
        // inspecter : entre dans l'Organization, il n'y aurait vu que les
        // evenements remontes au niveau Organization. Acceder sans voir n'est
        // pas inspecter.
        //
        // Le scope d'Organization, lui, n'est JAMAIS retire — il est pose sur
        // la requete, en dehors de cette condition. C'est lui qui garantit que
        // `/org/<slug>/agenda` ne montre que ce tenant, et le bypass ne
        // l'effleure pas.
        $voitToutLeTenant = (bool) $user->is_admin;

        return LoopEvent::where('loop_events.organization_id', $organizationId)
            ->when(! $voitToutLeTenant, function ($query) use ($memberLoopIds) {
                $query->where(function ($q) use ($memberLoopIds) {
                    $q->where('visibility', LoopEvent::VISIBILITY_ORGANIZATION)
                        ->orWhereIn('loop_id', $memberLoopIds);
                });
            })
            // TASK-1814 correctif 02 — `loop.cards`, et pas seulement `loop`.
            //
            // Le presenteur interroge les permissions pour chaque Evenement, et
            // `LoopPermissionResolver` passe par
            // `LoopTypeRegistry::activeCardsFor()`. Celle-ci PREFERE DEJA la
            // relation `cards` quand elle est chargee (`LoopTypeRegistry:548`)
            // et ne retombe sur une requete que si elle ne l'est pas. Elle ne
            // l'etait jamais ici : mesure du 13/11, **24 lectures de
            // `loop_cards` sur une seule page d'agenda**.
            //
            // Rien d'autre ne change : le registre n'est pas touche, le verdict
            // de permission est le MEME — c'est le meme code qui le rend, avec
            // la meme liste de cards, lue une fois au lieu de vingt-quatre.
            ->with(['loop.cards', 'creator'])
            ->withCount(['responses as going_count' => fn ($q) => $q->where('response', LoopEventResponse::GOING)])
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Qui vient, qui hesite, qui ne vient pas.
     *
     * @return array{going: int, maybe: int, not_going: int}
     */
    public function counts(LoopEvent $event): array
    {
        $rows = LoopEventResponse::where('event_id', $event->id)
            ->selectRaw('response, count(*) as total')
            ->groupBy('response')
            ->pluck('total', 'response');

        return [
            'going' => (int) ($rows[LoopEventResponse::GOING] ?? 0),
            'maybe' => (int) ($rows[LoopEventResponse::MAYBE] ?? 0),
            'not_going' => (int) ($rows[LoopEventResponse::NOT_GOING] ?? 0),
        ];
    }

    /**
     * Les noms, par reponse. Charge a la demande seulement.
     *
     * @return array<string, array<int, string>>
     */
    public function respondents(LoopEvent $event): array
    {
        $out = [LoopEventResponse::GOING => [], LoopEventResponse::MAYBE => [], LoopEventResponse::NOT_GOING => []];

        foreach (LoopEventResponse::where('event_id', $event->id)->with('user')->get() as $row) {
            $out[$row->response][] = $row->user?->publicDisplayName() ?? __('events.unknown_person');
        }

        foreach ($out as &$names) {
            sort($names);
        }

        return $out;
    }

    public function responseOf(User $user, LoopEvent $event): ?string
    {
        return LoopEventResponse::where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->value('response');
    }

    /**
     * Peut-on repondre a cet Evenement ?
     *
     * Un Evenement remonte au niveau Organization se repond par tout membre
     * actif de l'Organization, meme s'il n'est pas dans la Boucle — c'est le
     * sens meme de l'avoir remonte. Mais la Boucle doit rester ecrivable :
     * archivee, plus personne ne repond.
     */
    public function canRespondTo(User $user, LoopEvent $event, Loop $loop): bool
    {
        if ($event->isCancelled() || $loop->isArchived()) {
            return false;
        }

        if ($this->canRespond($user, $loop)) {
            return true;
        }

        return $event->isOrganizationWide()
            && $user->organization_id === $event->organization_id
            && ! $user->isDeactivated();
    }

    /** Cette personne a-t-elle le droit de voir cet Evenement ? */
    public function canViewEvent(User $user, LoopEvent $event, Loop $loop): bool
    {
        if ($this->canView($user, $loop)) {
            return true;
        }

        return $event->isOrganizationWide()
            && $user->organization_id === $event->organization_id
            && ! $user->isDeactivated();
    }

    // ── Interne ─────────────────────────────────────────────────────────────

    private function isActiveMember(User $user, Loop $loop): bool
    {
        return LoopMember::where('loop_id', $loop->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Nettoyer et convertir ce qui arrive du formulaire.
     *
     * C'est ici que l'heure locale devient de l'UTC, une fois, avec le fuseau
     * declare. Les appelants n'ont jamais a convertir eux-memes — c'est ainsi
     * qu'on evite qu'un chemin oublie de le faire.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws EventException
     */
    private function validated(array $data, User $user, Loop $loop, ?LoopEvent $existing = null): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        $this->assert($title !== '', 'events.error_title_required');

        $format = (string) ($data['format'] ?? LoopEvent::FORMAT_IN_PERSON);
        $this->assert(in_array($format, LoopEvent::FORMATS, true), 'events.error_format');

        // Le fuseau est requis : une chaine vide n'est pas un lieu, et un
        // formulaire qui n'en envoie pas est un formulaire casse — pas une
        // occasion de deviner.
        $timezone = trim((string) ($data['timezone'] ?? ''));
        $this->assert($this->isValidTimezone($timezone), 'events.error_timezone');

        $startsAt = $this->toUtc($data['starts_at'] ?? null, $timezone);
        $this->assert($startsAt !== null, 'events.error_start_required');

        $endsAt = $this->toUtc($data['ends_at'] ?? null, $timezone);
        // Egal ne suffit pas : un evenement de duree nulle n'a pas de fin, il
        // n'en a pas.
        $this->assert($endsAt === null || $endsAt->greaterThan($startsAt), 'events.error_end_before_start');

        $location = $this->trimOrNull($data['location'] ?? null);
        $meetingUrl = $this->trimOrNull($data['meeting_url'] ?? null);

        if (in_array($format, [LoopEvent::FORMAT_IN_PERSON, LoopEvent::FORMAT_HYBRID], true)) {
            $this->assert($location !== null, 'events.error_location_required');
        }

        if (in_array($format, [LoopEvent::FORMAT_ONLINE, LoopEvent::FORMAT_HYBRID], true)) {
            $this->assert($meetingUrl !== null, 'events.error_meeting_url_required');
            $this->assert($this->isSafeUrl($meetingUrl), 'events.error_meeting_url_invalid');
        }

        $visibility = (string) ($data['visibility'] ?? $existing?->visibility ?? LoopEvent::VISIBILITY_LOOP);
        $this->assert(in_array($visibility, LoopEvent::VISIBILITIES, true), 'events.error_visibility');

        if ($visibility === LoopEvent::VISIBILITY_ORGANIZATION) {
            $this->assert($this->canPublishToOrganization($user, $loop), 'events.error_private_loop');
        }

        return [
            'title' => Str::limit($title, 255, ''),
            'description' => $this->trimOrNull($data['description'] ?? null),
            'format' => $format,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => $timezone,
            'location' => $location !== null ? Str::limit($location, 255, '') : null,
            'meeting_url' => $meetingUrl,
            'visibility' => $visibility,
        ];
    }

    /**
     * TASK-1926 C2 (demande Cyril, 01/12) — les dates d'une serie.
     *
     * Sans recurrence : la seule rencontre saisie. Avec : la premiere, puis la
     * meme heure LOCALE chaque semaine, toutes les deux semaines ou chaque mois
     * (meme quantieme, ramene au dernier jour d'un mois plus court), jusqu'au
     * jour « jusqu'au » inclus. Calculer dans le fuseau de l'evenement, et non
     * en UTC, garde 19 h a 19 h de part et d'autre d'un changement d'heure. La
     * duree, elle, est reprise telle quelle.
     *
     * @param  array<string, mixed>  $clean  deja passe par validated()
     * @param  array<string, mixed>  $data
     * @return array{dates: list<array{0: CarbonImmutable, 1: ?CarbonImmutable}>, recurrence: ?string}
     *
     * @throws EventException
     */
    private function occurrences(array $clean, array $data): array
    {
        $premiere = [$clean['starts_at'], $clean['ends_at']];
        $recurrence = trim((string) ($data['recurrence'] ?? ''));

        if ($recurrence === '') {
            return ['dates' => [$premiere], 'recurrence' => null];
        }

        $this->assert(in_array($recurrence, LoopEvent::RECURRENCES, true), 'events.error_recurrence');

        $debutLocal = $clean['starts_at']->setTimezone($clean['timezone']);

        try {
            $jusqua = CarbonImmutable::createFromFormat('!Y-m-d', trim((string) ($data['recurrence_until'] ?? '')), $clean['timezone'])->endOfDay();
        } catch (\Throwable) {
            $jusqua = null;
        }

        $this->assert($jusqua instanceof CarbonImmutable, 'events.error_recurrence_until_required');
        $this->assert($jusqua->greaterThanOrEqualTo($debutLocal), 'events.error_recurrence_until_before_start');
        $this->assert(
            $jusqua->lessThanOrEqualTo($debutLocal->addMonthsNoOverflow(LoopEvent::RECURRENCE_MAX_MONTHS)->endOfDay()),
            'events.error_recurrence_until_too_far',
        );

        $duree = $clean['ends_at'] !== null ? (int) $clean['starts_at']->diffInMinutes($clean['ends_at']) : null;
        $dates = [];

        for ($rang = 0; ; $rang++) {
            $local = match ($recurrence) {
                LoopEvent::RECURRENCE_WEEKLY => $debutLocal->addWeeks($rang),
                LoopEvent::RECURRENCE_BIWEEKLY => $debutLocal->addWeeks(2 * $rang),
                LoopEvent::RECURRENCE_MONTHLY => $debutLocal->addMonthsNoOverflow($rang),
            };

            if ($local->greaterThan($jusqua)) {
                break;
            }

            $debut = $local->utc();
            $dates[] = [$debut, $duree !== null ? $debut->addMinutes($duree) : null];
        }

        return ['dates' => $dates, 'recurrence' => $recurrence];
    }

    /**
     * « 2026-08-12 19:00 » a Paris devient l'instant UTC correspondant.
     *
     * Passer par le fuseau plutot que par un decalage fixe est ce qui fait que
     * les changements d'heure se resolvent tout seuls.
     */
    private function toUtc(mixed $value, string $timezone): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value, $timezone)->utc();
        } catch (\Throwable) {
            throw new EventException(__('events.error_date_invalid'));
        }
    }

    /**
     * Un identifiant IANA reconnu par ce PHP.
     *
     * Delegue au modele, qui porte la meme regle pour le formulaire : une seule
     * definition de ce qu'est un fuseau valide. Le navigateur propose, PHP
     * dispose — un decalage brut (`+02:00`), un sigle (`CST`) ou une chaine
     * forgee sont refuses ici, pas plus loin.
     */
    private function isValidTimezone(string $timezone): bool
    {
        return LoopEvent::isValidTimezone($timezone);
    }

    /**
     * Un lien de reunion, pas n'importe quelle chaine.
     *
     * `http` et `https` seulement : `javascript:` et `data:` n'ont rien a faire
     * dans un attribut `href` qu'on rendra cliquable.
     */
    private function isSafeUrl(string $url): bool
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);

        return in_array(strtolower((string) $scheme), ['http', 'https'], true)
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    private function trimOrNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    /** @throws EventException */
    private function assert(bool $condition, string $translationKey): void
    {
        if (! $condition) {
            throw new EventException(__($translationKey));
        }
    }
}

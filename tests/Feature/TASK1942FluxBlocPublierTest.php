<?php

namespace Tests\Feature;

use App\Livewire\CreateFeedPost;
use App\Models\BlogPost;
use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\Feed\RaccourcisDuComposeur;
use App\Support\Loops\LoopTypeRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 I (demande Cyril, 09/12) — le bloc « publier » pose en tete du Flux :
 * - le composeur au repos (Boucles a cocher, invite, barre, « Publier ») ouvre
 *   la fenetre « Nouvelle annonce » ;
 * - dessous, des cases menent aux formulaires des autres modules et reprennent
 *   le prochain rendez-vous, la derniere demande, le dernier article, la
 *   derniere proposition ;
 * - UN seul modele partout (decision Cyril, 09/12, correctif O) : des cases en
 *   aplats, aux couleurs « carte » du theme de l'Organization.
 */
class TASK1942FluxBlocPublierTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Europe/Paris'));

        $this->org = Organization::factory()->create(['is_active' => true, 'feed_post_publish_mode' => 'members']);
        app()->instance('current_organization', $this->org);

        $this->membre = User::factory()->create(['organization_id' => $this->org->id, 'bio' => 'Je me presente en quelques mots.']);
        $this->boucle = $this->boucle($this->org, $this->membre, 'owner');
    }

    private function boucle(Organization $org, ?User $membre = null, string $role = 'member'): Loop
    {
        $boucle = Loop::create([
            'organization_id' => $org->id,
            'name' => 'Boucle '.Str::random(5),
            'slug' => 'boucle-'.Str::lower(Str::random(8)),
            'type' => 'general',
            'status' => 'active',
            'visibility' => 'public',
            'created_by' => $membre?->id ?? User::factory()->create(['organization_id' => $org->id])->id,
        ]);
        app(LoopTypeRegistry::class)->applyPreset($boucle);

        if ($membre !== null) {
            LoopMember::create([
                'organization_id' => $org->id, 'loop_id' => $boucle->id, 'user_id' => $membre->id,
                'role' => $role, 'status' => 'active',
            ]);
        }

        return $boucle;
    }

    private function rendezVous(Organization $org, Loop $boucle, string $titre, string $quand, string $visibilite = LoopEvent::VISIBILITY_LOOP, string $statut = LoopEvent::STATUS_SCHEDULED): LoopEvent
    {
        return LoopEvent::create([
            'organization_id' => $org->id, 'loop_id' => $boucle->id, 'created_by' => $boucle->created_by,
            'status' => $statut, 'title' => $titre, 'format' => LoopEvent::FORMAT_ONLINE,
            'starts_at' => CarbonImmutable::parse($quand, 'Europe/Paris')->utc(),
            'timezone' => 'Europe/Paris', 'location' => '', 'meeting_url' => '', 'visibility' => $visibilite,
        ]);
    }

    private function article(Organization $org, string $titre, string $audience = BlogPost::AUDIENCE_ORGANIZATION): BlogPost
    {
        $article = BlogPost::create([
            'user_id' => User::factory()->create(['organization_id' => $org->id])->id, 'organization_id' => $org->id,
            'title' => $titre, 'slug' => 'article-'.Str::lower(Str::random(8)), 'content' => 'Contenu.',
            'status' => 'published', 'published_at' => now()->subHour(),
        ]);
        $article->forceFill(['audience' => $audience])->save();

        return $article;
    }

    private function composant(?User $qui = null)
    {
        return Livewire::actingAs($qui ?? $this->membre)->test(CreateFeedPost::class, ['integre' => true]);
    }

    public function test_le_bloc_remplace_l_invite_et_garde_la_fenetre_de_saisie(): void
    {
        $this->actingAs($this->membre)
            ->get(route('organization.flux', ['organization' => $this->org->slug]))
            ->assertOk()
            ->assertSee('data-feed-composer-bloc', false)
            ->assertSee('data-feed-composer-trigger', false)
            ->assertSee('data-feed-bloc-publier', false)
            ->assertSee('data-feed-bloc-photo', false)
            ->assertSee('data-feed-bloc-boucles', false)
            ->assertSee('data-feed-composer-sheet', false)
            ->assertDontSee('data-variante-bloc', false);
    }

    public function test_les_boucles_se_cochent_dans_le_bloc_et_le_resume_suit(): void
    {
        $seconde = $this->boucle($this->org, $this->membre);
        // L'ordre attendu est demandé à la base, comme le fait le composant :
        // un tri PHP met les majuscules d'abord, PostgreSQL non (T1947).
        $noms = Loop::whereIn('id', [$this->boucle->id, $seconde->id])->orderBy('name')->get();

        $composant = $this->composant();
        $composant->assertSeeHtml('wire:model.live="allLoops"');
        $this->assertStringContainsString($noms[0]->name, $this->resume($composant->html()));

        $composant->set('selectedLoops', [(string) $noms[0]->id, (string) $noms[1]->id]);
        $this->assertStringContainsString(__('feed-post.all_loops'), $this->resume($composant->html()));

        $composant->set('selectedLoops', []);
        $this->assertStringContainsString(__('feed-post.bloc_boucles_choisir'), $this->resume($composant->html()));
    }

    private function resume(string $html): string
    {
        preg_match('/data-feed-bloc-boucles-resume>([^<]*)</', $html, $trouve);

        return html_entity_decode(trim($trouve[1] ?? ''), ENT_QUOTES);
    }

    public function test_les_cases_menent_aux_formulaires_et_reprennent_le_dernier_contenu(): void
    {
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'Ancienne demande', 'created_at' => now()->subDays(3)]);
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'Cherche un formateur Excel', 'created_at' => now()->subDay()]);
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'Demande close', 'status' => 'closed', 'created_at' => now()]);
        Service::factory()->create(['organization_id' => $this->org->id, 'title' => 'Animer une classe virtuelle', 'created_at' => now()->subDay()]);
        Service::factory()->create(['organization_id' => $this->org->id, 'title' => 'Proposition en pause', 'status' => 'paused', 'created_at' => now()]);
        $this->article($this->org, 'Réussir son audit Qualiopi');
        $this->rendezVous($this->org, $this->boucle, 'Café réseau', '2026-12-17 09:00');
        $this->rendezVous($this->org, $this->boucle, 'Rencontre lointaine', '2027-01-20 14:00');
        $this->rendezVous($this->org, $this->boucle, 'Rencontre annulée', '2026-12-10 09:00', LoopEvent::VISIBILITY_LOOP, LoopEvent::STATUS_CANCELLED);
        $this->rendezVous($this->org, $this->boucle, 'Rencontre passée', '2026-12-01 09:00');

        $slug = ['organization' => $this->org->slug];

        $this->composant()
            ->assertSeeHtml('data-feed-shortcut="agenda"')
            ->assertSeeHtml('href="'.route('organization.events.agenda.create', $slug).'"')
            ->assertSeeHtml('href="'.route('organization.requests.create', $slug).'"')
            ->assertSeeHtml('href="'.route('organization.blog.create', $slug).'"')
            ->assertSeeHtml('href="'.route('organization.services.create', $slug).'"')
            ->assertSee('Un rendez-vous')
            ->assertSee('Une question')
            ->assertSee('Un sujet qui me fascine')
            ->assertSee('Une intervention')
            ->assertSeeHtml('data-feed-shortcut-dernier><b>Café réseau</b></a>, jeudi 17 déc.')
            ->assertSeeHtml("data-feed-shortcut-dernier><b>«\u{00A0}Cherche un formateur Excel\u{00A0}»</b></a>")
            ->assertSeeHtml("data-feed-shortcut-dernier><b>«\u{00A0}Réussir son audit Qualiopi\u{00A0}»</b></a>")
            ->assertSeeHtml("data-feed-shortcut-dernier><b>«\u{00A0}Animer une classe virtuelle\u{00A0}»</b></a>")
            ->assertSeeHtml("Prochain\u{00A0}: <a href=")
            ->assertSeeHtml("Dernière\u{00A0}: <a href=")
            ->assertSeeHtml("Dernier\u{00A0}: <a href=")
            ->assertDontSee('Demande close')
            ->assertDontSee('Proposition en pause')
            ->assertDontSee('Rencontre annulée')
            ->assertDontSee('Rencontre passée');
    }

    /**
     * TASK-1942 O (decision Cyril, 09/12) — le modele en aplats partout, aux
     * couleurs de l'Organization : chaque case prend une couleur « carte » du
     * theme, eclaircie pour garder le texte a l'encre lisible. Plus de liste
     * d'instances, plus de seconde variante, plus de couleur fixe.
     */
    public function test_les_cases_sont_des_aplats_aux_couleurs_du_theme_pour_toute_organization(): void
    {
        $regles = $this->reglesDuBloc($this->composant()->html());
        $bloc = '[data-feed-composer-bloc]';

        foreach (['agenda' => 'loop', 'question' => 'exchange', 'article' => 'news', 'service' => 'directory'] as $cle => $jeton) {
            $this->assertContains($bloc.' .bp-case--'.$cle.'{--c:var(--bp-card-'.$jeton.')}', $regles);
        }

        $case = $regles->first(fn (string $r) => str_starts_with($r, $bloc.' .bp-case{'));
        $this->assertStringContainsString('background:color-mix(in srgb,var(--c) var(--p),#fff)', $case);
        $this->assertStringContainsString('color:#10192b', $case);
        $this->assertContains('.dark '.$bloc.' .bp-case{--p:80%}', $regles);

        $css = $regles->implode("\n");
        foreach (['#ff8d9a', '#5ed3e9', '#f2a93b', '#98e078', 'data-variante-bloc'] as $ancien) {
            $this->assertStringNotContainsString($ancien, $css);
        }

        $this->assertFalse(method_exists(RaccourcisDuComposeur::class, 'variante'));
        $this->assertNull(config('bouclepro_themes.composeur_teinte'));
    }

    /**
     * TASK-1942 J puis O (decisions Cyril, 09/12) — la carte ou l'on ecrit, son
     * menu des Boucles et « Publier » prennent les jetons du theme, pour toute
     * Organization. Aucune couleur Tailwind ne reste sur ces elements : elle
     * l'emporterait sur le theme en mode sombre.
     */
    public function test_la_carte_et_publier_suivent_les_jetons_du_theme(): void
    {
        $html = $this->composant()->html();
        $regles = $this->reglesDuBloc($html);
        $bloc = '[data-feed-composer-bloc]';

        $this->assertContains($bloc.' .bp-carte,'.$bloc.' .bp-menu{background:var(--bp-panel);border:1px solid var(--bp-border)}', $regles);
        $this->assertContains($bloc.' .bp-publier{background:var(--bp-primary);color:#fff}', $regles);
        $this->assertContains('.dark '.$bloc.' .bp-publier{color:var(--bp-panel)}', $regles);

        foreach (['/<div class="(bp-carte [^"]*)">/', '/data-feed-bloc-publier\s+class="(bp-publier [^"]*)"/', '/class="(bp-invite [^"]*)"/', '/class="(bp-barre [^"]*)"/'] as $motif) {
            $this->assertSame(1, preg_match($motif, $html, $classes), $motif);
            $this->assertDoesNotMatchRegularExpression('/\b(bg|text|border)-(white|gray|indigo|emerald|sky)\b/', $classes[1], $motif);
        }
    }

    /**
     * TASK-1942 K (decision Cyril, 09/12) — sur telephone, les cases sont
     * compactes : icone et titre, sans la ligne « Dernier... ». La regle doit
     * venir APRES les regles de base, qui ont la meme specificite.
     */
    public function test_sur_telephone_les_cases_sont_compactes(): void
    {
        $regles = $this->reglesDuBloc($this->composant()->html());
        $telephone = $regles->search('@media (max-width:639.98px){');

        $this->assertNotFalse($telephone);
        $this->assertSame('[data-feed-composer-bloc] .bp-case__echo{display:none}', $regles->slice($telephone)->first(fn (string $r) => str_contains($r, '.bp-case__echo')));
        $this->assertTrue($regles->slice($telephone)->contains(fn (string $r) => str_starts_with($r, '[data-feed-composer-bloc] .bp-case{') && str_contains($r, 'flex-direction:row') && str_contains($r, 'min-height:0')));

        $base = $regles->search(fn (string $r) => str_starts_with($r, '[data-feed-composer-bloc] .bp-case{') && str_contains($r, 'min-height:8.5rem'));
        $this->assertNotFalse($base);
        $this->assertGreaterThan($base, $telephone);
        $this->assertGreaterThan($regles->search('@media (min-width:640px){'), $telephone);
    }

    /**
     * TASK-1942 M (demande Cyril, 09/12) — l'element cite dans une case est
     * cliquable et mene a CET element ; le titre de la case mene toujours au
     * formulaire. Deux liens cote a cote, jamais l'un dans l'autre.
     */
    public function test_l_element_cite_dans_une_case_mene_a_cet_element(): void
    {
        $demande = ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'Cherche un formateur Excel']);
        $service = Service::factory()->create(['organization_id' => $this->org->id, 'title' => 'Animer une classe virtuelle']);
        $article = $this->article($this->org, 'Réussir son audit Qualiopi');
        $cafe = $this->rendezVous($this->org, $this->boucle, 'Café réseau', '2026-12-17 09:00');

        $slug = ['organization' => $this->org->slug];
        $lien = fn (string $url, string $cite): string => '<a href="'.e($url).'" class="bp-case__dernier" data-feed-shortcut-dernier><b>'.$cite.'</b></a>';

        $html = $this->composant()
            ->assertSeeHtml($lien(route('organization.events.agenda', $slug).'#agenda-event-'.$cafe->id, 'Café réseau'))
            ->assertSeeHtml($lien(route('organization.requests.show', $slug + ['request' => $demande->id]), "«\u{00A0}Cherche un formateur Excel\u{00A0}»"))
            ->assertSeeHtml($lien(route('organization.blog.show', $slug + ['post' => $article->slug]), "«\u{00A0}Réussir son audit Qualiopi\u{00A0}»"))
            ->assertSeeHtml($lien(route('organization.services.show', $slug + ['service' => $service->id]), "«\u{00A0}Animer une classe virtuelle\u{00A0}»"))
            ->html();

        $this->assertSame(4, substr_count($html, 'data-feed-shortcut-creer'));
        $this->assertSame(4, substr_count($html, 'data-feed-shortcut-dernier'));

        // Aucun lien dans un lien : entre un <a et son </a>, pas d'autre <a.
        preg_match_all('/<a\b[^>]*>(.*?)<\/a>/s', Str::after($html, 'data-feed-composer-shortcuts'), $liens);
        $this->assertNotEmpty($liens[1]);
        foreach ($liens[1] as $contenu) {
            $this->assertStringNotContainsString('<a', $contenu);
        }

        // Sur l'Organization par defaut, hors `/org/{slug}`, les liens sont ceux de la racine.
        $this->org->forceFill(['is_default' => true])->save();
        $cases = collect(app(RaccourcisDuComposeur::class)->pour($this->org->fresh(), $this->membre, false))->keyBy('cle');

        $this->assertSame(route('events.agenda').'#agenda-event-'.$cafe->id, $cases['agenda']['lien']);
        $this->assertSame(route('requests.show', ['request' => $demande->id]), $cases['question']['lien']);
        $this->assertSame(route('blog.show', ['post' => $article->slug]), $cases['article']['lien']);
        $this->assertSame(route('services.show', ['service' => $service->id]), $cases['service']['lien']);
    }

    /** Sans rien a citer, une case n'a qu'un lien : celui du formulaire. */
    public function test_une_case_sans_contenu_n_a_pas_de_lien_vers_un_element(): void
    {
        $html = $this->composant()->html();

        $this->assertSame(4, substr_count($html, 'data-feed-shortcut-creer'));
        $this->assertSame(0, substr_count($html, 'data-feed-shortcut-dernier'));
    }

    /**
     * TASK-1942 N (demande Cyril, 09/12) — aucun guillemet ni signe isole en
     * debut de ligne : les espaces qui les precedent sont insecables. Le cas
     * vu par Cyril : « De quelle aide as-tu besoin ? * », coupe avant « * » ».
     */
    public function test_la_ligne_citee_ne_se_coupe_ni_sur_un_guillemet_ni_sur_un_signe_isole(): void
    {
        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'De quelle aide as-tu besoin ? *']);

        $this->composant()
            ->assertSeeHtml("Dernière\u{00A0}: <a href=")
            ->assertSeeHtml("<b>«\u{00A0}De quelle aide as-tu besoin\u{00A0}?\u{00A0}*\u{00A0}»</b>");

        $this->assertSame("Prochain\u{00A0}: :fort, :date", RaccourcisDuComposeur::insecables('Prochain : :fort, :date'));
        $this->assertSame("Atelier\u{00A0}– créatif\u{00A0}& numérique\u{00A0}!", RaccourcisDuComposeur::insecables('Atelier – créatif & numérique !'));
        $this->assertSame('Latest request: “Help shape LaunchPals…”', RaccourcisDuComposeur::insecables('Latest request: “Help shape LaunchPals…”'));
        $this->assertSame('Besoin <script>alert(1)</script>', RaccourcisDuComposeur::insecables('Besoin <script>alert(1)</script>'));
    }

    /**
     * TASK-1942 P (choix Cyril, 09/12, proposition 1) — la barre ne porte que
     * « Photo » et « Mentionner », ecrits en toutes lettres, puis « Publier ».
     * Les boutons de mise en forme n'y sont plus : ils ne faisaient qu'ouvrir
     * la fenetre, ou se trouve la vraie mise en forme.
     */
    public function test_la_barre_ne_porte_que_photo_mentionner_et_publier(): void
    {
        $barre = fn (): string => Str::before(Str::after($this->composant()->html(), 'data-feed-bloc-barre'), 'data-feed-composer-shortcuts');

        $fr = $barre();
        $this->assertSame(3, substr_count($fr, '<button'));
        $this->assertMatchesRegularExpression('/data-feed-bloc-photo\b[^>]*class="bp-mot bp-mot--photo[^>]*>.*?<span>Photo<\/span>/s', $fr);
        $this->assertMatchesRegularExpression('/data-feed-bloc-mention\b[^>]*class="bp-mot bp-mot--mention[^>]*>.*?<span>Mentionner<\/span>/s', $fr);
        $this->assertMatchesRegularExpression('/data-feed-bloc-publier\b[^>]*>\s*Publier\s*</s', $fr);

        foreach (['ai.markdown_bold', 'ai.markdown_link', 'ai.markdown_bullet_list', 'ai.markdown_youtube'] as $outil) {
            $this->assertStringNotContainsString('title="'.__($outil).'"', $fr, $outil);
        }
        $this->assertStringNotContainsString('bp-outil', $fr);

        // Telephones etroits : la barre se resserre sous 400 px (les trois
        // boutons debordaient a 360 px) et « Mentionner » devient une icone
        // seule sous 360 px.
        $regles = $this->reglesDuBloc($this->composant()->html());
        $etroit = $regles->search('@media (max-width:399.98px){');
        $tresEtroit = $regles->search('@media (max-width:359.98px){');
        $this->assertNotFalse($etroit);
        $this->assertGreaterThan($etroit, $tresEtroit);
        $this->assertStringStartsWith('[data-feed-composer-bloc] .bp-barre{gap:', $regles[$etroit + 1]);
        $this->assertSame('[data-feed-composer-bloc] .bp-mot--mention span{display:none}', $regles[$tresEtroit + 1]);

        app()->setLocale('en');
        $en = $barre();
        $this->assertStringContainsString('<span>Photo</span>', $en);
        $this->assertStringContainsString('<span>Mention</span>', $en);
    }

    /** Les regles CSS du bloc, une par ligne. */
    private function reglesDuBloc(string $html): Collection
    {
        preg_match('/<style>(.*?)<\/style>/s', Str::after($html, 'data-feed-composer-bloc'), $style);

        return collect(explode("\n", $style[1] ?? ''))->map(fn (string $ligne) => trim($ligne))->filter()->values();
    }

    public function test_sans_contenu_chaque_case_le_dit_et_un_titre_est_echappe(): void
    {
        $this->composant()
            ->assertSee('Aucun rendez-vous à venir')
            ->assertSee('Aucune demande en cours')
            ->assertSee('Aucun article pour l’instant')
            ->assertSee('Aucune proposition pour l’instant');

        ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'title' => 'Besoin <script>alert(1)</script>']);

        $this->composant()
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSeeHtml('Besoin &lt;script&gt;alert(1)&lt;/script&gt;');
    }

    public function test_rien_d_une_autre_organization_ni_d_une_boucle_etrangere_ne_remonte(): void
    {
        $autre = Organization::factory()->create(['is_active' => true]);
        $boucleAutre = $this->boucle($autre);
        ServiceRequest::factory()->create(['organization_id' => $autre->id, 'title' => 'Demande du voisin']);
        Service::factory()->create(['organization_id' => $autre->id, 'title' => 'Proposition du voisin']);
        $this->article($autre, 'Article du voisin');
        $this->rendezVous($autre, $boucleAutre, 'Rencontre du voisin', '2026-12-12 09:00', LoopEvent::VISIBILITY_ORGANIZATION);

        // Meme Organization, mais une Boucle dont le membre n'est pas : son
        // rendez-vous reserve a la Boucle et son Article reserve ne sortent pas.
        $etrangere = $this->boucle($this->org);
        $this->rendezVous($this->org, $etrangere, 'Rencontre réservée', '2026-12-11 09:00');
        $this->rendezVous($this->org, $etrangere, 'Rencontre ouverte à tous', '2026-12-15 09:00', LoopEvent::VISIBILITY_ORGANIZATION);
        $this->article($this->org, 'Manifeste réservé', BlogPost::AUDIENCE_LOOP);

        $this->composant()
            ->assertDontSee('Demande du voisin')
            ->assertDontSee('Proposition du voisin')
            ->assertDontSee('Article du voisin')
            ->assertDontSee('Rencontre du voisin')
            ->assertDontSee('Rencontre réservée')
            ->assertDontSee('Manifeste réservé')
            ->assertSee('Rencontre ouverte à tous');
    }

    public function test_la_case_rendez_vous_disparait_pour_qui_ne_peut_pas_en_creer(): void
    {
        // Un rendez-vous appartient a une Boucle : sans Boucle, on ne peut pas
        // en creer (`creationContextFor()` rend `no_loop`), la case n'est pas la.
        $sansBoucle = User::factory()->create(['organization_id' => $this->org->id, 'bio' => 'Je me presente en quelques mots.']);

        $this->composant($sansBoucle)
            ->assertSeeHtml('data-feed-shortcut="question"')
            ->assertSeeHtml('data-feed-shortcut="article"')
            ->assertSeeHtml('data-feed-shortcut="service"')
            ->assertDontSeeHtml('data-feed-shortcut="agenda"')
            ->assertSeeHtml('style="--n: 3"');

        // Le membre d'une Boucle qui peut organiser a la case, et quatre colonnes.
        $this->composant()
            ->assertSeeHtml('data-feed-shortcut="agenda"')
            ->assertSeeHtml('style="--n: 4"');
    }

    public function test_sans_presentation_le_bloc_n_est_pas_rendu(): void
    {
        $sans = User::factory()->create(['organization_id' => $this->org->id, 'bio' => null]);

        $this->composant($sans)
            ->assertSeeHtml('data-feed-presentation-required')
            ->assertDontSeeHtml('data-feed-composer-bloc');
    }
}

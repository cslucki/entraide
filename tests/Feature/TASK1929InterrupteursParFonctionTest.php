<?php

namespace Tests\Feature;

use App\Models\AiConfig;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Dossier;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use App\Services\Ai\LoopKnowledgeAnswerService;
use App\Services\BlogAiService;
use App\Services\ChatLoop\ChatLoopAiService;
use App\Services\Dossiers\DossierSemanticSearchService;
use App\Services\Knowledge\LoopClaimCompiler;
use App\Services\Knowledge\LoopConversationKnowledgeDeriver;
use App\Services\Loops\LoopDossierAnswerService;
use App\Services\LoopService;
use App\Support\Ai\AiFabContext;
use App\Support\Ai\AiFeature;
use App\Support\Ai\AiFeatureGate;
use App\Support\Ai\AiRefusedException;
use App\Support\Ai\AiSurfaceGate;
use App\Support\Loops\LoopCardRegistry;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * TASK-1929 correctif 4 (decision Q4) — un interrupteur par fonction IA sur
 * la page « IA par Organization » : liste de refus
 * `organization_ai_settings.disabled_ai_features`, une seule autorite
 * `AiFeatureGate`, verifiee au point d'entree serveur de chaque fonction.
 *
 * Ici : la porte et la page. Les refus serveur fonction par fonction sont
 * plus bas, chacun avec son temoin « liste vide = rien ne change ».
 */
#[Group('ai')]
#[Group('sensitive')]
class TASK1929InterrupteursParFonctionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1929-c4', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id, 'email_verified_at' => now(), 'points_balance' => 100]);
        app()->instance('current_organization', $this->org);
        app()->setLocale('fr');

        Http::preventStrayRequests();
    }

    private User $membre;

    /** Socle allume, cle de l'Organization, et la liste de refus donnee. */
    private function reglage(array $refusees = []): OrganizationAiSetting
    {
        $reglage = OrganizationAiSetting::factory()->create([
            'organization_id' => $this->org->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'disabled_ai_features' => $refusees === [] ? null : $refusees,
        ]);

        // `AiSurfaceGate` memorise par requete : une instance fraiche.
        app()->forgetInstance(AiSurfaceGate::class);

        return $reglage;
    }

    /** Le bloc d'une fonction sur la page, de son `<li>` au suivant. */
    private function bloc(string $html, string $fonction): string
    {
        $this->assertSame(1, preg_match('#<li id="feature-'.preg_quote($fonction, '#').'".*?(?=<li id="feature-|</ul>\s*</section>)#s', $html, $m), "bloc {$fonction} absent");

        return $m[0];
    }

    // ------------------------------------------------------------------
    // La porte
    // ------------------------------------------------------------------

    public function test_liste_vide_ou_absente_rien_n_est_coupe(): void
    {
        foreach (AiFeature::ALL as $fonction) {
            $this->assertTrue(AiFeatureGate::allows($this->org, $fonction), "sans ligne : {$fonction}");
        }

        $this->reglage();
        foreach (AiFeature::ALL as $fonction) {
            $this->assertTrue(AiFeatureGate::allows($this->org, $fonction), "liste nulle : {$fonction}");
        }
    }

    public function test_seule_la_fonction_coupee_est_refusee(): void
    {
        $this->reglage([AiFeature::LOOP_AI]);

        $this->assertFalse(AiFeatureGate::allows($this->org, AiFeature::LOOP_AI));
        $this->assertTrue(AiFeatureGate::allows($this->org, AiFeature::LOOP_MEMORY));
        $this->assertTrue(AiFeatureGate::allows(Organization::factory()->create(), AiFeature::LOOP_AI), 'une autre Organization n\'est pas touchee');
    }

    public function test_une_cle_inconnue_est_une_erreur_de_programmation(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AiFeatureGate::allows($this->org, 'inconnue');
    }

    // ------------------------------------------------------------------
    // La page
    // ------------------------------------------------------------------

    public function test_chaque_fonction_se_coupe_et_se_rallume_depuis_la_page(): void
    {
        $this->reglage();

        foreach (AiFeature::ALL as $fonction) {
            $url = route('admin.ai-config-organisation.feature', [$this->org, $fonction]);

            $this->actingAs($this->superAdmin)->put($url, ['enabled' => '0'])
                ->assertRedirect(route('admin.ai-config-organisation', $this->org).'#feature-'.$fonction);
            $this->assertFalse(AiFeatureGate::allows($this->org, $fonction), "{$fonction} coupee");

            $bloc = $this->bloc($this->actingAs($this->superAdmin)->get(route('admin.ai-config-organisation', $this->org))->assertOk()->getContent(), $fonction);
            $this->assertStringContainsString('data-ai-org-config-lock="off_here"', $bloc, "{$fonction} : la page dit « coupee ici »");
            $this->assertStringContainsString(__('admin.ai_org_config.reason.feature_off'), $bloc);
            $this->assertMatchesRegularExpression('#<input type="checkbox" name="enabled" value="1"\s+data-ai-feature-toggle="'.$fonction.'"#', $bloc, "{$fonction} : case decochee");

            $this->actingAs($this->superAdmin)->put($url, ['enabled' => '1'])->assertRedirect();
            $this->assertTrue(AiFeatureGate::allows($this->org, $fonction), "{$fonction} rallumee");
        }

        $this->assertNull(OrganizationAiSetting::query()->where('organization_id', $this->org->id)->value('disabled_ai_features'), 'tout rallume = liste nulle');
    }

    public function test_couper_une_fonction_ne_touche_pas_les_autres(): void
    {
        $this->reglage([AiFeature::DOSSIER_ASK]);

        $this->actingAs($this->superAdmin)->put(route('admin.ai-config-organisation.feature', [$this->org, AiFeature::LOOP_MEMORY]), ['enabled' => '0']);

        $liste = OrganizationAiSetting::query()->where('organization_id', $this->org->id)->first()->disabled_ai_features;
        sort($liste);
        $this->assertSame([AiFeature::DOSSIER_ASK, AiFeature::LOOP_MEMORY], $liste);
    }

    public function test_sans_reglage_ia_rien_n_est_ecrit_et_la_page_le_dit(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('admin.ai-config-organisation.feature', [$this->org, AiFeature::LOOP_AI]), ['enabled' => '0'])
            ->assertRedirect()
            ->assertSessionHas('error', __('admin.ai_org_config.feature_requires_socle'));

        $this->assertSame(0, OrganizationAiSetting::query()->where('organization_id', $this->org->id)->count(), 'aucune ligne creee');

        $bloc = $this->bloc($this->actingAs($this->superAdmin)->get(route('admin.ai-config-organisation', $this->org))->getContent(), AiFeature::LOOP_AI);
        $this->assertStringContainsString('data-ai-feature-requires-socle', $bloc);
        $this->assertMatchesRegularExpression('#data-ai-feature-toggle="loop_ai"#', $bloc);
        $this->assertMatchesRegularExpression('#<input[^>]*disabled[^>]*data-ai-feature-toggle="loop_ai"#', $bloc, 'case desactivee');
    }

    public function test_une_cle_inconnue_ne_route_pas_et_l_admin_d_organization_est_refuse(): void
    {
        $this->reglage();

        $this->actingAs($this->superAdmin)
            ->put('/admin/ai-config-organisation/'.$this->org->slug.'/features/inconnue', ['enabled' => '0'])
            ->assertNotFound();

        $orgAdmin = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $orgAdmin->id]);
        $this->actingAs($orgAdmin)
            ->put(route('admin.ai-config-organisation.feature', [$this->org, AiFeature::LOOP_AI]), ['enabled' => '0'])
            ->assertForbidden();

        $this->assertTrue(AiFeatureGate::allows($this->org, AiFeature::LOOP_AI), 'rien n\'a change');
    }

    // ------------------------------------------------------------------
    // Les refus serveur, fonction par fonction. Chacun a ete lance AVANT les
    // verrous et a echoue (resultat note dans le TASK file).
    // ------------------------------------------------------------------

    private function boucle(): Loop
    {
        return (new LoopService)->createLoop($this->membre, 'Boucle T1929 C4');
    }

    /** Le refus attendu : code `ai_feature_disabled`, aucun appel parti. */
    private function assertRefuseParLInterrupteur(Closure $appel, string $geste): void
    {
        try {
            $appel();
            $this->fail("{$geste} : refus attendu, la fonction est coupee.");
        } catch (AiRefusedException $refus) {
            $this->assertSame(AiRefusedException::CODE_FEATURE_DISABLED, $refus->refusalCode, $geste);
            $this->assertSame(__('ai.refusal_feature_disabled'), $refus->getMessage(), $geste);
        }
    }

    public function test_ia_dans_les_boucles_coupee_refuse_les_cinq_chemins(): void
    {
        $this->reglage([AiFeature::LOOP_AI]);
        $loop = $this->boucle();
        $service = app(ChatLoopAiService::class);
        $declencheur = LoopMessage::create(['loop_id' => $loop->id, 'sender_id' => $this->membre->id, 'body' => 'Une question pour l\'IA.', 'type' => 'user', 'organization_id' => $this->org->id]);

        foreach ([
            'Demander a l\'IA' => fn () => $service->ask($loop, $this->membre, 'Une question ?'),
            'composeur' => fn () => $service->respondInThread($loop, $this->membre, 'Une question ?', $declencheur),
            'repondre' => fn () => $service->answer($loop, $this->membre),
            'resume' => fn () => $service->summarize($loop, $this->membre),
            'suggestion de decision' => fn () => $service->suggestDecision($loop, $this->membre),
            'IA + Dossiers' => fn () => app(LoopKnowledgeAnswerService::class)->answerHybrid($loop, $this->membre, 'Une question ?'),
        ] as $geste => $appel) {
            $this->assertRefuseParLInterrupteur($appel, $geste);
        }

        Http::assertNothingSent();
    }

    public function test_interrogation_des_dossiers_coupee_refuse_la_boucle_et_la_page_du_dossier(): void
    {
        $this->reglage([AiFeature::DOSSIER_ASK]);
        $loop = $this->boucle();

        $this->assertRefuseParLInterrupteur(fn () => app(LoopKnowledgeAnswerService::class)->answer($loop, $this->membre, 'Que disent les Dossiers ?'), 'mode Dossiers');
        $this->assertRefuseParLInterrupteur(fn () => app(LoopKnowledgeAnswerService::class)->answerHybrid($loop, $this->membre, 'Que disent les Dossiers ?'), 'mode IA + Dossiers');
        $this->assertRefuseParLInterrupteur(fn () => app(LoopDossierAnswerService::class)->answer($loop, $this->membre, 'Que disent les Dossiers ?'), 'Consulter les Dossiers');

        $dossier = Dossier::create(['organization_id' => $this->org->id, 'owner_id' => $this->membre->id, 'name' => 'Dossier T1929 C4', 'visibility' => 'private']);
        $parametres = ['organization' => $this->org, 'dossier' => $dossier];

        $this->actingAs($this->membre)
            ->postJson(route('organization.dossiers.answer', $parametres), ['question' => 'Que dit ce Dossier ?'])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_FEATURE_DISABLED)
            ->assertJsonPath('offers_url', null);

        // Un corpus indexe, sinon la synthese repond « rien a synthetiser »
        // (422) avant meme de penser a l'IA.
        $this->mock(DossierSemanticSearchService::class)
            ->shouldReceive('representativeChunksAcrossDossiers')->andReturn([['chunk_id' => 'x']]);

        $this->actingAs($this->membre)
            ->postJson(route('organization.dossiers.insights', $parametres))
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_FEATURE_DISABLED);

        Http::assertNothingSent();
    }

    public function test_clarification_coupee_degrade_vers_le_formulaire_sans_appel(): void
    {
        $this->reglage([AiFeature::CLARIFY]);
        AiConfig::set('clarification_enabled', true);
        config(['ai.clarify.enabled' => true]);
        $loop = $this->boucle();

        $this->actingAs($this->membre)
            ->post(route('loops.help-request.analyze', $loop), ['intention' => 'Je cherche quelqu\'un pour relire mon dossier.'])
            ->assertRedirect(route('organization.requests.create', ['organization' => $this->org->slug]))
            ->assertSessionHas('info', __('loops.help_request_ai_unavailable'));

        $this->assertDatabaseCount('ai_interactions', 0);
        Http::assertNothingSent();
    }

    public function test_aide_a_la_redaction_coupee_refuse_demande_et_proposition(): void
    {
        $this->reglage([AiFeature::REQUEST_FORMULATE, AiFeature::OFFER_FORMULATE]);
        Category::factory()->create(['organization_id' => $this->org->id, 'name_b2c' => 'Musique']);
        $saisie = ['title' => 'Cours de guitare', 'description' => 'Des cours de guitare pour debutants.'];

        $this->actingAs($this->membre)
            ->postJson('/org/'.$this->org->slug.'/requests/ai-formulate', $saisie)
            ->assertStatus(422)
            ->assertJsonPath('code', AiRefusedException::CODE_FEATURE_DISABLED)
            ->assertJsonPath('error', __('ai.refusal_feature_disabled'));

        $this->actingAs($this->membre)
            ->postJson('/org/'.$this->org->slug.'/services/ai-formulate', $saisie)
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_FEATURE_DISABLED);

        Http::assertNothingSent();
    }

    public function test_explorateur_du_blog_coupe_refuse_dialogue_et_choix_de_methode(): void
    {
        $this->reglage([AiFeature::BLOG_EXPLORER]);
        $post = $this->article();

        $this->actingAs($this->membre)
            ->postJson(route('organization.blog.explorer.chat', ['organization' => $this->org->slug, 'post' => $post]), ['message' => 'Que dit cet article ?'])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_FEATURE_DISABLED);

        $this->assertRefuseParLInterrupteur(
            fn () => app(BlogAiService::class)->methodSelection($post, $this->membre, 'clarifier', 'Un passage a clarifier.'),
            'choix de methode',
        );

        Http::assertNothingSent();
    }

    public function test_memoire_de_boucle_coupee_ne_lit_rien_et_n_appelle_rien(): void
    {
        $this->reglage([AiFeature::LOOP_MEMORY]);
        $loop = $this->boucle();
        LoopMessage::create(['loop_id' => $loop->id, 'sender_id' => $this->membre->id, 'body' => str_repeat('Un message assez long pour la memoire. ', 3), 'type' => 'user', 'organization_id' => $this->org->id]);

        $this->assertSame('fonction_coupee', app(LoopClaimCompiler::class)->compile($loop)['raison']);

        DB::enableQueryLog();
        $this->assertNull(app(LoopConversationKnowledgeDeriver::class)->derive($loop));
        $lues = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $q) => str_contains($q, 'loop_messages'));
        DB::disableQueryLog();
        $this->assertCount(0, $lues, 'aucun message relu : la derivation s\'arrete avant la source');

        Http::assertNothingSent();
    }

    public function test_temoin_liste_vide_les_memes_chemins_ne_sont_pas_refuses_par_l_interrupteur(): void
    {
        $this->reglage();
        $loop = $this->boucle();
        LoopMessage::create(['loop_id' => $loop->id, 'sender_id' => $this->membre->id, 'body' => str_repeat('Un message assez long pour la memoire. ', 3), 'type' => 'user', 'organization_id' => $this->org->id]);

        foreach ([
            'Demander a l\'IA' => fn () => app(ChatLoopAiService::class)->ask($loop, $this->membre, 'Une question ?'),
            'mode Dossiers' => fn () => app(LoopKnowledgeAnswerService::class)->answer($loop, $this->membre, 'Une question ?'),
            'choix de methode' => fn () => app(BlogAiService::class)->methodSelection($this->article(), $this->membre, 'clarifier', 'Un passage a clarifier.'),
        ] as $geste => $appel) {
            try {
                $appel();
            } catch (\Throwable $e) {
                // Plus loin, le banc refuse pour d'autres raisons (aucun
                // appel reseau permis) : seul l'interrupteur nous interesse.
                $this->assertFalse($e instanceof AiRefusedException && $e->refusalCode === AiRefusedException::CODE_FEATURE_DISABLED, "{$geste} : refuse par l'interrupteur alors que la liste est vide");
            }
        }

        $this->assertNotSame('fonction_coupee', app(LoopClaimCompiler::class)->compile($loop)['raison']);
    }

    // ------------------------------------------------------------------
    // Les boutons : absents quand la fonction est coupee, presents sinon
    // (mesure dans les deux sens).
    // ------------------------------------------------------------------

    private function article(): BlogPost
    {
        return BlogPost::firstOrCreate(['slug' => 'article-t1929-c4'], [
            'user_id' => $this->membre->id,
            'organization_id' => $this->org->id,
            'title' => 'Article T1929 C4',
            'content' => '<p>'.str_repeat('Un contenu suffisamment long pour etre lu. ', 12).'</p>',
            'summary' => 'Resume',
            'status' => 'draft',
        ]);
    }

    private function page(string $url): string
    {
        app()->forgetInstance(AiSurfaceGate::class);

        return $this->actingAs($this->membre)->get($url)->assertOk()->getContent();
    }

    private function couper(array $refusees): void
    {
        OrganizationAiSetting::query()->where('organization_id', $this->org->id)
            ->update(['disabled_ai_features' => $refusees === [] ? null : json_encode($refusees)]);
        app()->forgetInstance(AiSurfaceGate::class);
    }

    public function test_les_formulaires_de_demande_et_de_proposition_perdent_leur_aide_coupee(): void
    {
        $this->reglage();
        $demande = route('organization.requests.create', ['organization' => $this->org->slug]);
        $proposition = route('organization.services.create', ['organization' => $this->org->slug]);

        $this->assertStringContainsString('data-ai-formulate-block', $this->page($demande));
        $this->assertStringContainsString('data-ai-formulate-block', $this->page($proposition));

        $this->couper([AiFeature::REQUEST_FORMULATE]);
        $this->assertStringNotContainsString('data-ai-formulate-block', $this->page($demande));
        $this->assertStringContainsString('data-ai-formulate-block', $this->page($proposition), 'l\'autre aide reste');

        $this->couper([AiFeature::OFFER_FORMULATE]);
        $this->assertStringContainsString('data-ai-formulate-block', $this->page($demande));
        $this->assertStringNotContainsString('data-ai-formulate-block', $this->page($proposition));
    }

    public function test_l_editeur_perd_l_explorateur_et_la_methode_mais_garde_generer_et_corriger(): void
    {
        $this->reglage();
        $url = route('organization.blog.edit', ['organization' => $this->org->slug, 'post' => $this->article()->slug]);

        $allume = $this->page($url);
        foreach (['data-ai-editor-method', 'data-ai-selection-card', 'data-ai-explorer-notes', e(__('blog.editor_explorer'))] as $marque) {
            $this->assertStringContainsString($marque, $allume);
        }

        $this->couper([AiFeature::BLOG_EXPLORER]);
        $coupe = $this->page($url);
        foreach (['data-ai-editor-method', 'data-ai-selection-card', 'data-ai-explorer-notes', e(__('blog.editor_explorer')), 'blogExplorerModal('] as $marque) {
            $this->assertStringNotContainsString($marque, $coupe, "{$marque} doit partir");
        }
        $this->assertStringContainsString(e(__('blog.btn_generate_ai_editor')), $coupe, 'generer reste');
        $this->assertStringContainsString(e(__('blog.btn_correct_typos')), $coupe, 'corriger reste');
    }

    public function test_le_dossier_perd_la_synthese_et_interroger(): void
    {
        $this->reglage();
        $loop = $this->boucle();
        $dossier = Dossier::query()->where('loop_id', $loop->id)->firstOrFail();
        $url = route('organization.dossiers.show', ['organization' => $this->org->slug, 'dossier' => $dossier]);
        // « Interroger ce Dossier » vit derriere le pilote de recherche
        // semantique : ouvert ici, sinon son absence ne prouverait rien.
        config(['ai.dossiers.semantic_search.enabled' => true, 'ai.dossiers.semantic_search.organization_ids' => [(string) $this->org->id]]);

        $allume = $this->page($url);
        $this->assertStringContainsString('data-ai-insights-block', $allume);
        $this->assertStringContainsString('data-dossier-answer', $allume);

        $this->couper([AiFeature::DOSSIER_ASK]);
        $coupe = $this->page($url);
        $this->assertStringNotContainsString('data-ai-insights-block', $coupe);
        $this->assertStringNotContainsString('data-dossier-answer', $coupe);
        $this->assertStringContainsString(e($dossier->title), $coupe, 'le Dossier reste');
        $this->assertStringContainsString('dossierSemanticArticleSearch(', $coupe, 'la recherche par passages, qui ne genere rien, reste');
    }

    public function test_la_boucle_montre_chaque_moteur_selon_son_interrupteur(): void
    {
        $this->reglage();
        AiConfig::set('clarification_enabled', true);
        $loop = $this->boucle();
        $url = route('loops.show', $loop);

        $tout = $this->page($url);
        $this->assertStringContainsString('data-engine-toggle="ia"', $tout);
        $this->assertStringContainsString('data-engine-toggle="dossiers"', $tout);
        $this->assertStringContainsString('data-hybrid-shortcut', $tout);
        $this->assertStringNotContainsString('data-loop-help-request-direct', $tout);

        $this->couper([AiFeature::LOOP_AI]);
        $sansIa = $this->page($url);
        $this->assertStringNotContainsString('data-engine-toggle="ia"', $sansIa);
        $this->assertStringContainsString('data-engine-toggle="dossiers"', $sansIa);
        $this->assertStringNotContainsString('data-hybrid-shortcut', $sansIa, 'IA + Dossiers demande les deux');

        $this->couper([AiFeature::DOSSIER_ASK]);
        $sansDossiers = $this->page($url);
        $this->assertStringContainsString('data-engine-toggle="ia"', $sansDossiers);
        $this->assertStringNotContainsString('data-engine-toggle="dossiers"', $sansDossiers);
        $this->assertStringNotContainsString('data-hybrid-shortcut', $sansDossiers);

        $this->couper([AiFeature::CLARIFY]);
        $sansClarification = $this->page($url);
        $this->assertStringContainsString('data-loop-help-request-direct', $sansClarification, '« Qui peut m\'aider ? » mene droit au formulaire');
        $this->assertStringContainsString('data-ai-unavailable', $sansClarification, 'le modal degrade, comme sans IA');
    }

    public function test_le_bouton_ia_et_les_cartes_ia_de_la_boucle_suivent_l_interrupteur(): void
    {
        $this->reglage();
        AiConfig::set('clarification_enabled', true);
        $loop = $this->boucle();
        $cles = fn (): array => array_column(app(AiFabContext::class)->loopActions($loop, $this->membre), 'key');

        $this->assertContains(AiFabContext::ACTION_LOOP_ASK, $cles());
        $this->assertContains(AiFabContext::ACTION_LOOP_KNOWLEDGE, $cles());
        $this->assertContains(AiFabContext::ACTION_HELP_REQUEST, $cles());

        $this->couper([AiFeature::LOOP_AI, AiFeature::CLARIFY]);
        $this->assertNotContains(AiFabContext::ACTION_LOOP_ASK, $cles());
        $this->assertNotContains(AiFabContext::ACTION_LOOP_SUMMARY, $cles());
        $this->assertNotContains(AiFabContext::ACTION_HELP_REQUEST, $cles());
        $this->assertContains(AiFabContext::ACTION_LOOP_KNOWLEDGE, $cles());
        $this->assertFalse(
            app(LoopCardRegistry::class)->chatActionCardsFor($loop, $this->membre)->contains('key', 'core.ai_summary'),
            'la carte de resume part avec « IA dans les Boucles »',
        );

        $this->couper([AiFeature::DOSSIER_ASK]);
        $this->assertNotContains(AiFabContext::ACTION_LOOP_KNOWLEDGE, $cles());
        $this->assertContains(AiFabContext::ACTION_LOOP_ASK, $cles());
    }
}

<?php

namespace Tests\Feature;

use App\Ai\Agents\HelpRequestClarifierAgent;
use App\Jobs\GenerateAiAgentResponse;
use App\Livewire\AiAgentChat;
use App\Livewire\AiShell;
use App\Models\AiShellMessage;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\MemberAiProfile;
use App\Models\MemberAiProfileInteraction;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\User;
use App\Services\Ai\AiShellResponder;
use App\Services\Ai\MemberProfileAgentResponder;
use App\Services\BlogAiService;
use App\Support\Ai\AiRefusedException;
use App\Support\Ai\AiShellPageContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\StructuredTextResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * TASK-1929 correctif 3 — les verrous que l'ecran posait sans que le serveur
 * les tienne (cahier §4, V1, V2, V4), et la decision Q7 : « socle coupe »
 * coupe AUSSI les fonctions qui tournent sur la cle de la plateforme.
 *
 * Chaque test ci-dessous a ete lance AVANT le correctif et a echoue (cahier
 * §8, Q6) ; le resultat est note dans le TASK file.
 *
 * - V1 : agent du profil. Le chat visiteur et la reponse automatique en Boucle
 *   agent relisent `ai_profiles_enabled` ET le socle au moment de l'appel.
 * - V2 : assistant BouclePro IA. Un panneau deja ouvert relit
 *   `ai_shell_enabled` et la surface de sa page a chaque tour.
 * - V4 / Q7 : Blog (generer, corriger, methode, explorateur) et aide a la
 *   redaction d'une proposition refusent quand l'interrupteur du socle est
 *   coupe. Seul l'interrupteur compte : ces fonctions n'ont besoin ni du
 *   provider ni de la cle de l'Organization.
 * - Rail OrgAdmin : la section IA suit le socle (et non plus l'assistant), et
 *   les pages IA refusent l'admin d'Organization quand le socle est coupe.
 */
#[Group('ai')]
#[Group('sensitive')]
class TASK1929VerrousServeurSocleTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $owner;

    private User $visitor;

    private User $orgAdmin;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai_pricing.overrides' => [],
            'ai.default_provider' => 'openrouter',
            'ai.default_model' => null,
            'ai.openrouter.enabled' => true,
            'ai.openrouter.api_key' => 'platform-openrouter-key',
            'ai.openrouter.base_url' => 'https://openrouter.test/api/v1',
            'ai.openrouter.model' => 'router/model',
            'ai.openrouter.timeout' => 15,
            'ai.openrouter.max_output_tokens' => 650,
            'ai.openai.supervision_enabled' => false,
            'ai.ollama.enabled' => false,
            'ai.supervision_resolver.economic_guard.monthly_budget_usd' => 2.00,
            'ai.supervision_resolver.economic_guard.monthly_unknown_limit' => 10,
            'ai.blog.economic_guard.monthly_budget_usd' => 2.00,
            'ai.blog.economic_guard.monthly_unknown_limit' => 10,
            // Assistant BouclePro IA (cle de l'Organization).
            'ai.fab.enabled' => true,
            'ai.shell.enabled' => true,
            'ai.clarify.enabled' => true,
            'ai.providers.openai.driver' => 'openai',
            'ai.providers.openai.key' => 'platform-key',
        ]);

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1929-c3',
            'is_active' => true,
            'locale' => 'fr',
            'ai_profiles_enabled' => true,
            'ai_shell_enabled' => true,
        ]);

        $this->owner = User::factory()->complete()->create(['organization_id' => $this->organization->id, 'first_name' => 'Maya', 'email_verified_at' => now()]);
        $this->visitor = User::factory()->complete()->create(['organization_id' => $this->organization->id, 'first_name' => 'Theo', 'email_verified_at' => now()]);
        $this->orgAdmin = User::factory()->complete()->create(['organization_id' => $this->organization->id, 'email_verified_at' => now()]);
        $this->superAdmin = User::factory()->complete()->create(['organization_id' => $this->organization->id, 'is_admin' => true, 'email_verified_at' => now()]);
        $this->organization->update(['admin_id' => $this->orgAdmin->id]);

        app()->instance('current_organization', $this->organization);
        app()->setLocale('fr');

        Http::preventStrayRequests();
    }

    // ------------------------------------------------------------------
    // Fixtures
    // ------------------------------------------------------------------

    /** Socle complet (cle de l'Organization comprise), allume ou coupe. */
    private function socle(bool $enabled): OrganizationAiSetting
    {
        return OrganizationAiSetting::query()->updateOrCreate(
            ['organization_id' => $this->organization->id],
            [
                'provider' => 'openai',
                'model' => 'gpt-4o-mini',
                'api_key' => 'sk-task1929-c3',
                'api_key_updated_at' => now(),
                'monthly_budget_usd' => null,
                'is_enabled' => $enabled,
            ],
        );
    }

    /** Interrupteur allume, mais ni cle ni provider utilisables pour l'Organization. */
    private function socleAllumeSansCle(): void
    {
        OrganizationAiSetting::factory()->withoutCredential()->create([
            'organization_id' => $this->organization->id,
            'provider' => 'openrouter',
            'model' => 'router/model',
            'monthly_budget_usd' => null,
            'is_enabled' => true,
        ]);
    }

    private function fakePlatformAnswer(string $text = 'Reponse de la plateforme.'): void
    {
        Http::fake([
            'openrouter.test/*' => Http::response([
                'model' => 'router/model',
                'choices' => [['message' => ['role' => 'assistant', 'content' => '<p>'.str_repeat($text.' ', 20).'</p>']]],
                'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 150],
            ]),
        ]);
    }

    private function fakeClarifier(): void
    {
        $structured = [
            'title' => 'Relecture',
            'clarified_request' => 'Cadrer la relecture.',
            'help_type' => 'information',
            'suggested_loop_id' => '',
            'suggested_category_id' => '',
            'suggestion_reason' => '',
            'questions_for_user' => [],
            'confidence' => 0.9,
            'needs_human_review' => false,
        ];

        HelpRequestClarifierAgent::fake([
            new StructuredTextResponse($structured, json_encode($structured, JSON_UNESCAPED_UNICODE), new Usage(120, 80), new Meta('openai', 'gpt-4o-mini')),
        ]);
    }

    private function profile(): MemberAiProfile
    {
        return MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->owner->id,
            'skills' => ['SEO'],
            'service_scope' => 'Audit SEO local',
        ]);
    }

    private function article(): BlogPost
    {
        return BlogPost::create([
            'user_id' => $this->owner->id,
            'organization_id' => $this->organization->id,
            'title' => 'Article T1929 C3',
            'slug' => 'article-t1929-c3',
            'content' => '<p>'.str_repeat('Un contenu suffisamment long pour etre lu. ', 12).'</p>',
            'summary' => 'Resume',
            'status' => 'draft',
        ]);
    }

    /** Correctif 3 bis : un texte propre au socle coupe, qui ne renvoie pas vers la cle. */
    private function refusSocleCoupe(): string
    {
        return __('ai.refusal_socle_off');
    }

    // ------------------------------------------------------------------
    // V1 — agent du profil
    // ------------------------------------------------------------------

    public function test_v1_le_chat_visiteur_ouvert_refuse_quand_l_agent_du_profil_est_coupe_ensuite(): void
    {
        $this->socle(true);
        $this->profile();

        $chat = Livewire::actingAs($this->visitor)->test(AiAgentChat::class, ['user' => $this->owner]);

        // Le SuperAdmin coupe l'agent du profil pendant que la conversation est ouverte.
        $this->organization->forceFill(['ai_profiles_enabled' => false])->save();

        $chat->set('question', 'Quelles competences ?')
            ->call('sendMessage')
            ->assertSet('error', __('ai.refusal_feature_disabled'))
            ->assertSet('errorCode', AiRefusedException::CODE_FEATURE_DISABLED);

        Http::assertNothingSent();
    }

    public function test_v1_le_chat_visiteur_refuse_quand_le_socle_est_coupe(): void
    {
        $this->socle(false);
        $this->profile();

        Livewire::actingAs($this->visitor)->test(AiAgentChat::class, ['user' => $this->owner])
            ->set('question', 'Quelles competences ?')
            ->call('sendMessage')
            ->assertSet('error', $this->refusSocleCoupe())
            ->assertSet('errorCode', AiRefusedException::CODE_NOT_CONFIGURED);

        Http::assertNothingSent();
    }

    public function test_v1_le_chat_visiteur_repond_avec_le_socle_allume_meme_sans_cle_de_l_organization(): void
    {
        $this->socleAllumeSansCle();
        $this->profile();
        $this->fakePlatformAnswer('Maya fait des audits SEO.');

        Livewire::actingAs($this->visitor)->test(AiAgentChat::class, ['user' => $this->owner])
            ->set('question', 'Quelles competences ?')
            ->call('sendMessage')
            ->assertSet('error', null);

        Http::assertSentCount(1);
    }

    public function test_v1_la_boucle_agent_ne_repond_plus_quand_l_agent_du_profil_ou_le_socle_est_coupe(): void
    {
        Queue::fake();
        $this->socle(true);
        $this->profile();

        $this->actingAs($this->visitor)->post(route('agent-ia.conversation.start', $this->owner))->assertRedirect();
        $loop = Loop::query()->where('type', 'ai_agent')->firstOrFail();

        foreach (['profils coupes' => fn () => $this->organization->forceFill(['ai_profiles_enabled' => false])->save(),
            'socle coupe' => function (): void {
                $this->organization->forceFill(['ai_profiles_enabled' => true])->save();
                $this->socle(false);
            }] as $cas => $couper) {
            $couper();

            $message = LoopMessage::create([
                'loop_id' => $loop->id,
                'sender_id' => $this->visitor->id,
                'body' => 'Question ('.$cas.')',
                'type' => 'user',
                'organization_id' => $loop->organization_id,
            ]);

            (new GenerateAiAgentResponse($loop->fresh(), $message))->handle(app(MemberProfileAgentResponder::class));

            $this->assertSame(0, LoopMessage::query()->where('loop_id', $loop->id)->where('type', 'member_agent')->count(), "Aucune reponse de l'agent ({$cas}).");
        }

        $this->assertSame(2, MemberAiProfileInteraction::query()->where('status', MemberAiProfileInteraction::STATUS_REFUSED)->count(), 'Chaque refus laisse sa trace au proprietaire.');
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // V2 — assistant BouclePro IA deja ouvert
    // ------------------------------------------------------------------

    public function test_v2_un_assistant_deja_ouvert_refuse_quand_il_est_coupe_pour_l_organization(): void
    {
        $this->socle(true);
        $this->fakeClarifier();

        $shell = Livewire::actingAs($this->visitor)->test(AiShell::class);

        $this->organization->forceFill(['ai_shell_enabled' => false])->save();

        $shell->set('draft', 'Je cherche un relecteur.')
            ->call('send')
            ->assertSet('notice', __('ai.shell_switched_off_notice'))
            ->assertSet('draft', 'Je cherche un relecteur.');

        $this->assertSame(0, AiShellMessage::query()->count());
    }

    public function test_v2_un_assistant_deja_ouvert_refuse_quand_sa_page_est_retiree(): void
    {
        $this->socle(true);
        $this->fakeClarifier();

        // L'assistant s'est ouvert sur le tableau de bord (surface
        // `dashboard`) : ce sont les proprietes que `mount()` pose sur cette
        // page. Le harnais Livewire ne monte pas sur une route nommee, d'ou
        // l'appel direct du composant.
        $shell = new AiShell;
        $shell->organizationId = (string) $this->organization->id;
        $shell->routeName = 'organization.dashboard';
        $shell->contextKind = AiShellPageContext::KIND_OTHER;
        $this->actingAs($this->visitor);

        $this->organization->forceFill(['ai_shell_disabled_surfaces' => ['dashboard']])->save();

        $shell->draft = 'Je cherche un relecteur.';
        $shell->send(app(AiShellResponder::class));

        $this->assertSame(__('ai.shell_switched_off_notice'), $shell->notice);
        $this->assertSame(0, AiShellMessage::query()->count());
    }

    public function test_v2_l_assistant_repond_sur_une_page_encore_permise(): void
    {
        $this->socle(true);
        $this->fakeClarifier();
        $this->organization->forceFill(['ai_shell_disabled_surfaces' => ['agenda']])->save();

        Livewire::actingAs($this->visitor)->test(AiShell::class)
            ->set('draft', 'Je cherche un relecteur.')
            ->call('send')
            ->assertSet('notice', null);

        $this->assertSame(2, AiShellMessage::query()->count());
    }

    // ------------------------------------------------------------------
    // V4 / Q7 — fonctions sur cle plateforme, socle coupe
    // ------------------------------------------------------------------

    public function test_q7_le_blog_refuse_generer_corriger_et_methode_quand_le_socle_est_coupe(): void
    {
        $this->socle(false);
        $post = $this->article();
        $service = app(BlogAiService::class);

        foreach ([
            'generer' => fn () => $service->generate($post, $this->owner, 'Titre', 'Resume'),
            'corriger' => fn () => $service->correct($post, $this->owner),
            'methode' => fn () => $service->methodSelection($post, $this->owner, 'clarifier', 'Un passage a clarifier.'),
        ] as $geste => $appel) {
            try {
                $appel();
                $this->fail("Le Blog ({$geste}) doit refuser quand le socle est coupe.");
            } catch (AiRefusedException $refus) {
                $this->assertSame(AiRefusedException::CODE_NOT_CONFIGURED, $refus->refusalCode, $geste);
                $this->assertSame($this->refusSocleCoupe(), $refus->getMessage(), $geste);
            }
        }

        Http::assertNothingSent();
    }

    public function test_q7_la_route_de_generation_rend_le_refus_code(): void
    {
        $this->socle(false);
        $post = $this->article();

        $this->actingAs($this->owner)
            ->postJson(route('organization.blog.ai-generate', ['organization' => $this->organization->slug]), [
                'post_id' => $post->id,
                'title' => 'Titre',
                'summary' => 'Resume',
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_NOT_CONFIGURED);

        Http::assertNothingSent();
    }

    public function test_q7_le_blog_genere_avec_le_socle_allume_sans_cle_de_l_organization(): void
    {
        $this->socleAllumeSansCle();
        $this->fakePlatformAnswer();

        $result = app(BlogAiService::class)->generate($this->article(), $this->owner, 'Titre', 'Resume');

        $this->assertNotSame('', trim((string) $result['content']));
        Http::assertSentCount(1);
    }

    public function test_q7_l_explorateur_refuse_dialogue_et_note_quand_le_socle_est_coupe(): void
    {
        $this->socle(false);
        $post = $this->article();
        $parametres = ['organization' => $this->organization->slug, 'post' => $post];

        $this->actingAs($this->owner)
            ->postJson(route('organization.blog.explorer.chat', $parametres), ['message' => 'Que dit cet article ?'])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_NOT_CONFIGURED);

        $this->actingAs($this->owner)
            ->postJson(route('organization.blog.explorer.note.generate', $parametres), [
                'messages' => [['role' => 'user', 'text' => 'Resume-moi cet article.']],
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_NOT_CONFIGURED);

        Http::assertNothingSent();
    }

    public function test_q7_l_aide_a_la_redaction_d_une_proposition_refuse_quand_le_socle_est_coupe(): void
    {
        $this->socle(false);
        Category::factory()->create(['organization_id' => $this->organization->id, 'name_b2c' => 'Musique']);

        $this->actingAs($this->owner)
            ->postJson('/org/'.$this->organization->slug.'/services/ai-formulate', [
                'title' => 'Cours de guitare',
                'description' => 'Des cours de guitare pour debutants.',
            ])
            ->assertStatus(429)
            ->assertJsonPath('code', AiRefusedException::CODE_NOT_CONFIGURED);

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // Rail OrgAdmin et garde serveur des pages IA
    // ------------------------------------------------------------------

    /** @return list<string> */
    private function pagesIa(): array
    {
        return ['ai-cockpit', 'ai', 'ai-behavior', 'constitution', 'ai-knowledge', 'ai-consumption', 'ai-quality', 'ai-context-inspector', 'ai-map'];
    }

    public function test_les_pages_ia_refusent_l_admin_d_organization_quand_le_socle_est_coupe(): void
    {
        $this->socle(false);

        foreach ($this->pagesIa() as $page) {
            $this->actingAs($this->orgAdmin)
                ->get(route('organization.admin.'.$page, ['organization' => $this->organization->slug]))
                ->assertNotFound();
        }

        // Et les ecritures de ces pages aussi : la cle, le credit des membres.
        $this->actingAs($this->orgAdmin)
            ->put(route('organization.admin.ai.user-credit.update', ['organization' => $this->organization->slug]), ['user_credit_mode' => 'platform'])
            ->assertNotFound();
    }

    public function test_les_pages_ia_s_ouvrent_quand_le_socle_est_allume_et_restent_ouvertes_au_superadmin(): void
    {
        $this->socle(true);

        foreach ($this->pagesIa() as $page) {
            $this->actingAs($this->orgAdmin)
                ->get(route('organization.admin.'.$page, ['organization' => $this->organization->slug]))
                ->assertOk();
        }

        // Socle coupe : le SuperAdmin y accede toujours (liens de sa page
        // « IA par Organization »).
        $this->socle(false);

        $this->actingAs($this->superAdmin)
            ->get(route('organization.admin.ai', ['organization' => $this->organization->slug]))
            ->assertOk();
    }

    public function test_la_section_ia_du_rail_suit_le_socle_et_non_l_assistant(): void
    {
        $rail = function (): string {
            $html = $this->actingAs($this->orgAdmin)
                ->get(route('organization.admin.dashboard', ['organization' => $this->organization->slug]))
                ->assertOk()->getContent();
            $this->assertSame(1, preg_match('#<aside\b.*?</aside>#s', $html, $trouve));

            return $trouve[0];
        };

        // Assistant coupe, socle allume : la section reste (l'ecran de la cle et du credit y vit).
        $this->socle(true);
        $this->organization->forceFill(['ai_shell_enabled' => false])->save();
        $this->assertStringContainsString('data-org-admin-ia-section', $rail());

        // Socle coupe : la section disparait.
        $this->socle(false);
        $this->assertStringNotContainsString('data-org-admin-ia-section', $rail());
    }

    // ------------------------------------------------------------------
    // Correctif 3 bis — tableau de bord OrgAdmin et textes (decisions du 01/12)
    // ------------------------------------------------------------------

    /**
     * Socle coupe, les pages IA rendent 404 a l'admin d'Organization : son
     * tableau de bord n'y mene plus (bouton « Cockpit IA », trois tuiles IA).
     */
    public function test_le_tableau_de_bord_ne_mene_pas_aux_pages_ia_quand_le_socle_est_coupe(): void
    {
        $tableau = fn (): string => $this->actingAs($this->orgAdmin)
            ->get(route('organization.admin.dashboard', ['organization' => $this->organization->slug]))
            ->assertOk()->getContent();
        $lien = fn (string $page): string => 'href="'.route('organization.admin.'.$page, ['organization' => $this->organization->slug]).'"';
        $actions = function (string $html): string {
            $this->assertSame(1, preg_match('#data-dashboard-actions>(.*?)</div>#s', $html, $bloc));

            return $bloc[1];
        };

        $this->socle(false);
        $html = $tableau();
        foreach (['ai-cockpit', 'ai-consumption', 'ai-quality'] as $page) {
            $this->assertStringNotContainsString($lien($page), $html, "socle coupe : aucun lien vers « {$page} », qui rendrait 404");
        }
        foreach (['ai_spend', 'ai_interactions', 'shell_visitors'] as $tuile) {
            $this->assertStringNotContainsString('data-dashboard-tile="'.$tuile.'"', $html);
        }
        foreach (['users', 'loops', 'services', 'requests', 'logins'] as $tuile) {
            $this->assertStringContainsString('data-dashboard-tile="'.$tuile.'"', $html, 'les autres tuiles restent');
        }
        $this->assertStringContainsString($lien('invitations'), $actions($html), 'le bouton « Inviter » reste');

        $this->socle(true);
        $html = $tableau();
        $this->assertStringContainsString($lien('ai-cockpit'), $actions($html));
        foreach (['ai_spend', 'ai_interactions', 'shell_visitors'] as $tuile) {
            $this->assertStringContainsString('data-dashboard-tile="'.$tuile.'"', $html);
        }
    }

    public function test_les_textes_du_socle_coupe_et_de_l_assistant_indisponible(): void
    {
        foreach (['fr', 'en'] as $langue) {
            $refus = trans('ai.refusal_socle_off', [], $langue);
            $this->assertNotSame('ai.refusal_socle_off', $refus, "refus traduit ({$langue})");
            $this->assertStringNotContainsString('API', $refus, "le refus ne renvoie pas vers la cle ({$langue})");
        }

        // BouclePro tutoie ses membres.
        $this->assertDoesNotMatchRegularExpression('/\b(vous|votre|vos|prévenez)\b/iu', trans('ai.shell_unavailable_notice', [], 'fr'));
    }
}

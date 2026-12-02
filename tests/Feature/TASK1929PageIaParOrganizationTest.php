<?php

namespace Tests\Feature;

use App\Ai\ProviderResolver;
use App\Models\BlogAiConfig;
use App\Models\Organization;
use App\Models\OrganizationAiSetting;
use App\Models\OrganizationGuestShellPolicy;
use App\Models\User;
use App\Services\Ai\AiRerankSettings;
use App\Support\Ai\AiShellPageContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * TASK-1929 correctif 1 — page SuperAdmin « IA par Organization ». L'etat de
 * chaque fonction est DEMANDE aux autorites existantes ; le test pose une
 * situation et lit le verdict affiche (`data-ai-org-config-*`), il ne
 * recalcule pas la regle.
 *
 * Correctif 2 — les reglages s'ecrivent sur cette page, un formulaire par
 * reglage : chacun ecrit SA colonne, et seul le SuperAdmin ecrit.
 */
class TASK1929PageIaParOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'asso-test', 'name' => 'Asso test', 'is_active' => true]);
        $this->superAdmin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);

        // Environnement explicite : l'etat des fonctions ne doit pas dependre du .env local.
        config([
            'ai.clarify.enabled' => true,
            'ai.chatloop.enabled' => true,
            'ai.fab.enabled' => true,
            'ai.shell.enabled' => true,
            'ai.dossiers.semantic_search.enabled' => true,
            'ai.dossiers.semantic_search.organization_ids' => [],
            'ai.dossiers.semantic_search.organization_slugs' => [],
        ]);
    }

    private function page(): string
    {
        return $this->actingAs($this->superAdmin)
            ->get(route('admin.ai-config-organisation', $this->org))
            ->assertOk()
            ->getContent();
    }

    private function statut(string $html, string $fonction): ?string
    {
        return preg_match('/data-ai-org-config-feature="'.preg_quote($fonction, '/').'" data-ai-org-config-status="([a-z_]+)"/', $html, $m) ? $m[1] : null;
    }

    public function test_reservee_au_superadmin(): void
    {
        $membre = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);

        $this->get(route('admin.ai-config-organisation', $this->org))->assertRedirectToRoute('login');
        $this->actingAs($membre)->get(route('admin.ai-config-organisation', $this->org))->assertForbidden();
        $this->actingAs($membre)->get(route('admin.ai-config-organisation'))->assertForbidden();

        $this->actingAs($this->superAdmin)->get(route('admin.ai-config-organisation'))
            ->assertOk()
            ->assertSee('data-ai-org-config-choice="asso-test"', false);
    }

    public function test_socle_coupe_nomme_la_raison_et_coupe_les_fonctions(): void
    {
        OrganizationAiSetting::factory()->disabled()->create(['organization_id' => $this->org->id]);

        $html = $this->page();

        $this->assertStringContainsString('data-ai-org-config-socle-available="0"', $html);
        $this->assertStringContainsString('data-ai-org-config-socle-reason="'.ProviderResolver::UNAVAILABLE_DISABLED.'"', $html);
        // Sur cle de l'Organization comme sur cle plateforme : le socle coupe.
        $this->assertSame('socle_off', $this->statut($html, 'loop_ai'));
        $this->assertSame('socle_off', $this->statut($html, 'profile_agent'));
        $this->assertSame('socle_off', $this->statut($html, 'blog_generate'));
    }

    public function test_socle_sans_cle_et_socle_jamais_configure_sont_distincts(): void
    {
        $resolver = app(ProviderResolver::class);

        $this->assertSame(ProviderResolver::UNAVAILABLE_NOT_CONFIGURED, $resolver->unavailabilityReason((string) $this->org->id));

        OrganizationAiSetting::factory()->withoutCredential()->create(['organization_id' => $this->org->id]);
        $this->assertSame(ProviderResolver::UNAVAILABLE_NO_CREDENTIAL, $resolver->unavailabilityReason((string) $this->org->id));
        $this->assertFalse($resolver->isAvailableFor((string) $this->org->id));
    }

    /**
     * TASK-1929 correctif 6 : interrupteur du socle ALLUME mais sans cle, le
     * badge dit « Socle IA incomplet », pas « Socle IA coupe » ; la raison
     * nomme deja la cle absente. Les trois chemins du badge : verrous du
     * socle (cle de l'Organization et cle plateforme) et Shell Welcome.
     */
    public function test_socle_allume_sans_cle_se_dit_incomplet_et_non_coupe(): void
    {
        OrganizationAiSetting::factory()->withoutCredential()->create(['organization_id' => $this->org->id]);
        $this->org->update(['is_public' => true]);
        $politique = OrganizationGuestShellPolicy::forOrganization($this->org);
        $politique->enabled = true;
        $politique->save();

        $html = $this->page();

        $this->assertStringContainsString('data-ai-org-config-socle-reason="'.ProviderResolver::UNAVAILABLE_NO_CREDENTIAL.'"', $html);
        foreach (['loop_ai', 'profile_agent', 'blog_generate', 'guest_shell'] as $fonction) {
            $this->assertSame('socle_incomplete', $this->statut($html, $fonction), $fonction);
        }
        $this->assertStringContainsString('>'.__('admin.ai_org_config.status.socle_incomplete').'</span>', $html);
        $this->assertStringNotContainsString('data-ai-org-config-status="socle_off"', $html, 'aucune fonction « Socle IA coupé »');
        $this->assertStringNotContainsString('data-ai-org-config-lock="socle_off"', $html, 'aucun verrou « Socle IA coupé »');
    }

    public function test_blog_coupe_ici_et_socle_actif(): void
    {
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);
        BlogAiConfig::forOrganization((string) $this->org->id)->update(['generate_enabled' => false, 'generate_limit' => 2]);

        $html = $this->page();

        $this->assertStringContainsString('data-ai-org-config-socle-available="1"', $html);
        $this->assertSame('off_here', $this->statut($html, 'blog_generate'));
        $this->assertSame('active', $this->statut($html, 'blog_correct'));
        $this->assertSame('active', $this->statut($html, 'loop_ai'));
    }

    /**
     * TASK-1929 correctif 5 (Q5) : hors liste env et case decochee, le RAG
     * est « coupe ici » et se regle sur la page (il etait « pilote par
     * l'environnement » jusqu'au correctif 4).
     */
    public function test_organization_hors_liste_rag_est_coupee_ici_et_se_regle_sur_la_page(): void
    {
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);

        $html = $this->page();

        $this->assertSame('off_here', $this->statut($html, 'rag'));
        $this->assertStringContainsString(__('admin.ai_org_config.reason.rag_off_here'), $html);
        $this->assertStringContainsString('data-ai-semantic-search-form', $html);
    }

    public function test_aucune_cle_dans_le_html(): void
    {
        $secret = 'sk-or-SECRET-'.str_repeat('7', 24);
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id, 'api_key' => $secret]);

        $html = $this->page();

        $this->assertStringNotContainsString($secret, $html);
        $this->assertStringNotContainsString('SECRET', $html);
        $this->assertStringContainsString('data-ai-org-config-socle-key="present"', $html);
    }

    public function test_la_page_n_ecrit_rien(): void
    {
        $this->page();

        // `BlogAiConfig::forOrganization()` creerait une ligne : la page lit sans ecrire.
        $this->assertSame(0, BlogAiConfig::query()->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, DB::table('organization_guest_shell_policies')->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, OrganizationAiSetting::query()->where('organization_id', $this->org->id)->count());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>}> */
    private function ecritures(): array
    {
        $surfaces = array_keys(AiShellPageContext::SURFACE_ROUTES);

        return [
            'socle' => ['PUT', route('admin.ai-config-organisation.socle', $this->org), [
                'provider' => 'ollama', 'model' => 'llama3', 'monthly_budget_usd' => '4.5', 'is_enabled' => '1', 'api_key' => 'sk-c2-socle',
            ]],
            'mode' => ['PUT', route('admin.ai-config-organisation.credential-mode', $this->org), [
                'credential_management_mode' => OrganizationAiSetting::CREDENTIAL_MODE_ORGANIZATION,
            ]],
            'profils' => ['PUT', route('admin.ai-config-organisation.profiles', $this->org), ['ai_profiles_enabled' => '0']],
            'rerank' => ['PUT', route('admin.ai-config-organisation.rerank', $this->org), ['rerank_enabled' => '1']],
            'blog' => ['POST', route('admin.ai-config.blog'), [
                'organization_id' => $this->org->id, 'correct_enabled' => '1', 'generate_limit' => 7, 'correct_limit' => 9,
            ]],
            'assistant' => ['POST', route('admin.ai-config.shell'), [
                'organization_id' => $this->org->id, 'ai_shell_enabled' => '1', 'surfaces' => array_values(array_diff($surfaces, ['blog'])),
            ]],
            'shell_welcome' => ['POST', route('admin.ai-config.guest-shell'), [
                'organization_id' => $this->org->id, 'enabled' => '1', 'display_mode' => 'overlay', 'max_messages' => 12, 'retention_days' => 20, 'guest_monthly_budget_usd' => '1.5',
            ]],
        ];
    }

    public function test_chaque_formulaire_ecrit_sa_colonne_et_revient_sur_la_page(): void
    {
        // Le rerank exige une configuration IA : le socle passe en premier.
        $this->org->update(['ai_profiles_enabled' => true]);
        $page = route('admin.ai-config-organisation', $this->org);

        foreach ($this->ecritures() as $nom => [$verbe, $url, $donnees]) {
            $this->actingAs($this->superAdmin)
                ->call($verbe, $url, $donnees)
                ->assertSessionHasNoErrors()
                ->assertRedirectContains($page.'#');
        }

        $setting = OrganizationAiSetting::query()->where('organization_id', $this->org->id)->firstOrFail();
        $this->assertSame('ollama', $setting->provider);
        $this->assertSame('llama3', $setting->model);
        $this->assertSame('4.50', (string) $setting->monthly_budget_usd);
        $this->assertTrue($setting->is_enabled);
        $this->assertSame('sk-c2-socle', $setting->api_key);
        $this->assertSame(OrganizationAiSetting::CREDENTIAL_MODE_ORGANIZATION, $setting->credential_management_mode);
        $this->assertTrue(app(AiRerankSettings::class)->organizationEnabled((string) $this->org->id));

        $org = $this->org->fresh();
        $this->assertFalse((bool) $org->ai_profiles_enabled);
        $this->assertTrue((bool) $org->ai_shell_enabled);
        $this->assertSame(['blog'], $org->ai_shell_disabled_surfaces);

        $blog = BlogAiConfig::query()->where('organization_id', $this->org->id)->firstOrFail();
        $this->assertFalse((bool) $blog->generate_enabled);
        $this->assertTrue((bool) $blog->correct_enabled);
        $this->assertSame(7, (int) $blog->generate_limit);
        $this->assertSame(9, (int) $blog->correct_limit);

        $policy = OrganizationGuestShellPolicy::query()->where('organization_id', $this->org->id)->firstOrFail();
        $this->assertTrue((bool) $policy->enabled);
        $this->assertSame(12, (int) $policy->max_messages);
        $this->assertSame(20, (int) $policy->retention_days);

        // Et la page relit ce qui vient d'etre ecrit, sans jamais rendre la cle.
        $html = $this->page();
        $this->assertStringNotContainsString('sk-c2-socle', $html);
        $this->assertStringContainsString('data-ai-org-config-socle-key="present"', $html);
    }

    public function test_un_non_superadmin_est_refuse_sur_chaque_ecriture(): void
    {
        $orgAdmin = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $orgAdmin->id, 'ai_profiles_enabled' => true]);
        $avant = $this->org->fresh()->only(['ai_profiles_enabled', 'ai_shell_enabled', 'ai_shell_disabled_surfaces']);

        foreach ($this->ecritures() as $nom => [$verbe, $url, $donnees]) {
            $this->actingAs($orgAdmin)->call($verbe, $url, $donnees)->assertForbidden();
        }

        $this->assertSame($avant, $this->org->fresh()->only(['ai_profiles_enabled', 'ai_shell_enabled', 'ai_shell_disabled_surfaces']));
        $this->assertSame(0, OrganizationAiSetting::query()->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, BlogAiConfig::query()->where('organization_id', $this->org->id)->count());
        $this->assertSame(0, OrganizationGuestShellPolicy::query()->where('organization_id', $this->org->id)->count());
    }

    public function test_la_page_porte_un_seul_formulaire_par_reglage(): void
    {
        OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);
        $html = $this->page();

        foreach ([
            route('admin.ai-config-organisation.socle', $this->org),
            route('admin.ai-config-organisation.credential-mode', $this->org),
            route('admin.ai-config-organisation.profiles', $this->org),
            route('admin.ai-config-organisation.rerank', $this->org),
            route('admin.ai-config.blog'),
            route('admin.ai-config.shell'),
            route('admin.ai-config.guest-shell'),
        ] as $action) {
            $this->assertSame(1, substr_count($html, 'action="'.$action.'"'), $action);
        }

        // Le champ de cle est un champ de remplacement : toujours vide.
        $this->assertSame(1, preg_match_all('/name="api_key"[^>]*value="([^"]*)"/', $html, $m));
        $this->assertSame('', $m[1][0]);
    }

    public function test_les_anciens_ecrans_ne_portent_plus_ces_formulaires(): void
    {
        // `/admin/shell-welcome-config` : supprimee, redirection permanente.
        $this->actingAs($this->superAdmin)->get(route('admin.shell-welcome-config'))
            ->assertStatus(301)
            ->assertRedirect('/admin/ai-organizations');

        // `/admin/ai-config` : reglages plateforme et un renvoi par Organization.
        $config = $this->actingAs($this->superAdmin)->get(route('admin.ai-config'))->assertOk()->getContent();
        $this->assertStringContainsString('data-ai-config-organization-link="asso-test"', $config);
        foreach (['admin.ai-config.blog', 'admin.ai-config.shell', 'admin.ai-config.guest-shell'] as $ecriture) {
            $this->assertStringNotContainsString('action="'.route($ecriture).'"', $config, $ecriture);
        }

        // Fiche de l'Organization : plus de case rerank.
        $this->actingAs($this->superAdmin)->get(route('admin.organizations.edit', $this->org))
            ->assertOk()
            ->assertDontSee('name="rerank_enabled"', false);

        // Les anciennes routes d'ecriture deplacees n'existent plus.
        $this->assertFalse(Route::has('organization.admin.ai.credential-mode.update'));
        $this->assertFalse(Route::has('organization.admin.ai.profiles.update'));
    }

    public function test_l_ecran_ia_de_l_organization_est_en_lecture_sauf_sa_propre_cle(): void
    {
        $orgAdmin = User::factory()->create(['is_admin' => false, 'organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $orgAdmin->id]);
        $setting = OrganizationAiSetting::factory()->create(['organization_id' => $this->org->id]);
        $ecran = route('organization.admin.ai', ['organization' => $this->org->slug]);

        // Mode plateforme : aucun formulaire de socle ni de cle, l'etat en lecture.
        $html = $this->actingAs($orgAdmin)->get($ecran)->assertOk()->getContent();
        $this->assertStringContainsString('data-ai-socle-readonly', $html);
        $this->assertStringNotContainsString('data-ai-credential-form=', $html);
        $this->assertStringNotContainsString('data-ai-credential-mode-panel', $html);
        $this->assertStringNotContainsString('data-ai-org-config-link', $html, 'le lien vers la page SuperAdmin est reserve au SuperAdmin');

        // Le SuperAdmin y voit le lien vers la page qui regle.
        $this->actingAs($this->superAdmin)->get($ecran)->assertOk()
            ->assertSee('data-ai-org-config-link', false)
            ->assertSee(route('admin.ai-config-organisation', $this->org), false);

        // Mode Organization : la cle seule.
        $setting->update(['credential_management_mode' => OrganizationAiSetting::CREDENTIAL_MODE_ORGANIZATION]);
        $html = $this->actingAs($orgAdmin)->get($ecran)->assertOk()->getContent();
        $this->assertStringContainsString('data-ai-credential-form-scope="key"', $html);
        $this->assertStringContainsString('name="api_key"', $html);
        foreach (['name="provider"', 'name="model"', 'name="monthly_budget_usd"', 'name="is_enabled"'] as $champ) {
            $this->assertStringNotContainsString($champ, $html, $champ);
        }
    }

    public function test_rail_cockpit_et_fiche_menent_a_la_page(): void
    {
        $url = route('admin.ai-config-organisation', $this->org);

        $this->actingAs($this->superAdmin)->get(route('admin.ai-organizations'))->assertOk()->assertSee($url, false);
        $this->actingAs($this->superAdmin)->get(route('admin.organizations.edit', $this->org))->assertOk()->assertSee($url, false);
        $this->assertStringContainsString(route('admin.ai-config-organisation'), $this->page());
    }
}

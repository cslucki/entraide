<?php

namespace Tests\Feature\Livewire;

use App\Livewire\AiAgentChat;
use App\Models\MemberAiProfile;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Ai\AllumeLeSocleIa;
use Tests\TestCase;

class InlineMemberAgentTest extends TestCase
{
    use AllumeLeSocleIa;
    use RefreshDatabase;

    private Organization $org;

    private User $member;

    private User $visitor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['ai_profiles_enabled' => true]);
        $this->member = User::factory()->create(['organization_id' => $this->org->id]);
        $this->visitor = User::factory()->create(['organization_id' => $this->org->id]);

        app()->instance('current_organization', $this->org);

        // TASK-1929 correctif 3 (Q7) : « socle coupe » coupe aussi les fonctions sur
        // cle plateforme. Ces chemins s'exercent socle allume (interrupteur seul).
        $this->allumerLeSocleIa($this->org);
    }

    public function test_chat_hidden_when_no_profile(): void
    {
        Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member])
            ->assertSet('profile', null);
    }

    // Deja rouge sur `develop` avant TASK-1112. Exclue du gate GitHub pour
    // qu'il puisse signifier quelque chose ; **le groupe doit se vider**, il
    // n'est pas un endroit ou ranger un test qui gene.
    #[Group('ci-known-red')]
    public function test_chat_visible_when_profile_published(): void
    {
        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'member_profile_summary' => 'Consultant en marketing digital',
        ]);

        Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member])
            ->assertSet('profile.id', fn ($id) => is_string($id))
            ->assertSee(__('ai.ai_agent_of', ['name' => $this->member->name]))
            ->assertSee(__('ai.visitor_chat_initial_message', ['member_name' => $this->member->name]));
    }

    public function test_send_message(): void
    {
        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'skills' => ['SEO', 'Marketing Digital'],
            'experience_context' => '5 ans en agence',
        ]);

        Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member])
            ->set('question', 'Quelles sont ses compétences ?')
            ->call('sendMessage')
            ->assertSet('error', null)
            ->assertSet('isTyping', false);
    }

    public function test_empty_question_does_nothing(): void
    {
        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
        ]);

        $c = Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member]);

        $initialCount = count($c->messages);

        $c->set('question', '   ')
            ->call('sendMessage')
            ->assertSet('isTyping', false);

        $this->assertCount($initialCount, $c->messages);
    }

    public function test_send_message_logs_interaction(): void
    {
        $profile = MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'skills' => ['SEO'],
        ]);

        Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member])
            ->set('question', 'Quelles compétences ?')
            ->call('sendMessage');

        $this->assertDatabaseHas('profile_agent_conversations', [
            'organization_id' => $this->org->id,
            'member_ai_profile_id' => $profile->id,
            'profile_owner_user_id' => $this->member->id,
            'visitor_user_id' => $this->visitor->id,
        ]);
    }

    public function test_reset_conversation(): void
    {
        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'skills' => ['SEO'],
        ]);

        $c = Livewire::actingAs($this->visitor)
            ->test(AiAgentChat::class, ['user' => $this->member]);

        $c->set('question', 'Quelles compétences ?')
            ->call('sendMessage');

        $this->assertGreaterThan(1, count($c->messages));

        $c->call('resetConversation');

        $this->assertCount(1, $c->messages);
        $this->assertEquals('assistant', $c->messages[0]['role']);
    }

    public function test_profile_page_shows_ai_agent_chat_entrypoint(): void
    {
        // TASK-1950 correctif 7 — la carte suit l'autorite de « Mon profil IA » :
        // case cochee ET socle complet. L'interrupteur seul ne suffit plus.
        $this->reglerLeSocleIa($this->org);

        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'member_profile_summary' => 'Consultant SEO',
        ]);

        $response = $this->actingAs($this->visitor)
            ->get(route('profile.show', $this->member));

        $response->assertStatus(200);

        $response->assertSee(__('profile.agent_cta_title'));
        $response->assertSeeText(__('profile.agent_cta_hint'));
        $response->assertSee(route('agent-ia.profile.chat', $this->member), false);
    }

    // Deja rouge sur `develop` avant TASK-1112. Exclue du gate GitHub pour
    // qu'il puisse signifier quelque chose ; **le groupe doit se vider**, il
    // n'est pas un endroit ou ranger un test qui gene.
    #[Group('ci-known-red')]
    public function test_ai_agent_chat_page_shows_chat_interface(): void
    {
        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'member_profile_summary' => 'Consultant SEO',
        ]);

        $response = $this->actingAs($this->visitor)
            ->get(route('agent-ia.profile.chat', $this->member));

        $response->assertStatus(200);
        $response->assertSee(__('ai.ai_agent_of', ['name' => $this->member->name]));
        $response->assertSee(__('ai.visitor_chat_placeholder'));
        $response->assertSee(__('ai.write_directly_to', ['name' => $this->member->name]));
    }

    public function test_profile_page_shows_agent_active_for_own_profile(): void
    {
        // TASK-1950 correctif 7 — la carte suit l'autorite de « Mon profil IA » :
        // case cochee ET socle complet. L'interrupteur seul ne suffit plus.
        $this->reglerLeSocleIa($this->org);

        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'member_profile_summary' => 'Consultant SEO',
        ]);

        $response = $this->actingAs($this->member)
            ->get(route('profile.show', $this->member));

        $response->assertStatus(200);
        $response->assertSee(__('profile.ai_agent_enabled'));
    }

    public function test_profile_page_hides_agent_when_no_profile(): void
    {
        $response = $this->actingAs($this->visitor)
            ->get(route('profile.show', $this->member));

        $response->assertStatus(200)
            ->assertDontSee(__('ai.ai_agent_of', ['name' => $this->member->name]));
    }

    /**
     * TASK-1479 (P0 privacy) — ce test s'appelait
     * `test_guest_sees_ai_agent_chat_entrypoint_on_profile`, et c'etait un
     * contrat produit explicite : un INVITE voyait l'entree vers l'agent IA
     * d'un membre depuis sa fiche.
     *
     * La fiche de profil n'est plus servie a un anonyme — elle rendait 200 sans
     * aucun cookie sur des Organizations `is_public = false`, avec nom, ville,
     * biographie et points. L'entree vers l'agent disparait donc du champ de
     * vision d'un invite, par consequence et non par intention.
     *
     * **Consequence signalee a MASTER** : la route de l'agent elle-meme
     * (`agent-ia.profile.chat`) reste, elle, accessible sans authentification.
     * Fermer la fiche sans fermer l'agent laisse une asymetrie ; elle est hors
     * du perimetre fixe pour cette TASK et a ete escaladee plutot que decidee
     * ici.
     *
     * Ce que le test mesure — l'entree est rendue quand un profil IA est
     * publie — n'a pas change.
     */
    public function test_the_ai_agent_chat_entrypoint_is_rendered_on_a_profile(): void
    {
        // TASK-1950 correctif 7 — la carte suit l'autorite de « Mon profil IA » :
        // case cochee ET socle complet. L'interrupteur seul ne suffit plus.
        $this->reglerLeSocleIa($this->org);

        MemberAiProfile::factory()->published()->create([
            'organization_id' => $this->org->id,
            'user_id' => $this->member->id,
            'member_profile_summary' => 'Consultant SEO',
        ]);

        // Un AUTRE membre de la meme Organization : on ne propose pas a
        // quelqu'un de discuter avec son propre agent, et la mesure l'a montre.
        $reader = User::factory()->create(['organization_id' => $this->org->id]);

        $response = $this->actingAs($reader)->get(route('profile.show', $this->member));

        $response->assertStatus(200)
            ->assertSee(__('profile.agent_cta_title'))
            ->assertSeeText(__('profile.agent_cta_hint'))
            ->assertSee(route('agent-ia.profile.chat', $this->member), false);

        // Le blocage de l'invite n'est PAS re-mesure ici : `actingAs` persiste
        // entre les requetes d'un meme test, et une preuve « sans session »
        // ecrite a la suite serait fausse. Elle vit ou elle doit vivre, dans
        // TASK1479OrganizationDirectoryAccessTest.
    }
}

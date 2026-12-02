<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopEvent;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\User;
use App\Support\Loops\LoopTypeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1926 C3 (demande Cyril, 01/12) — « dans l'agenda, il faut ajouter
 * l'avatar de l'organisateur et un lien vers son profil ».
 */
class TASK1926OrganisateurDansLAgendaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $organisateur;

    private User $lecteur;

    private LoopEvent $evenement;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'slug' => 'org-1926-c3', 'loops_enabled' => true]);
        $admin = User::factory()->create(['organization_id' => $this->org->id]);
        $this->org->update(['admin_id' => $admin->id]);

        $this->organisateur = User::factory()->create([
            'organization_id' => $this->org->id, 'email_verified_at' => now(),
            'first_name' => 'Ines', 'name' => 'Organisatrice',
        ]);
        $this->lecteur = User::factory()->create(['organization_id' => $this->org->id, 'email_verified_at' => now()]);

        $boucle = Loop::create([
            'organization_id' => $this->org->id, 'name' => 'Boucle C3', 'slug' => 'boucle-c3-'.uniqid(),
            'type' => 'general', 'status' => 'active', 'visibility' => 'public', 'created_by' => $admin->id,
        ]);
        app(LoopTypeRegistry::class)->applyPreset($boucle);

        foreach ([$this->organisateur, $this->lecteur] as $membre) {
            LoopMember::create([
                'organization_id' => $this->org->id, 'loop_id' => $boucle->id,
                'user_id' => $membre->id, 'role' => 'member', 'status' => 'active',
            ]);
        }

        $this->evenement = LoopEvent::create([
            'organization_id' => $this->org->id,
            'loop_id' => $boucle->id,
            'created_by' => $this->organisateur->id,
            'title' => 'Rencontre C3',
            'format' => LoopEvent::FORMAT_ONLINE,
            'meeting_url' => 'https://meet.example.org/c3',
            'timezone' => 'Europe/Paris',
            'starts_at' => now()->addWeek(),
            'visibility' => LoopEvent::VISIBILITY_LOOP,
            'status' => LoopEvent::STATUS_SCHEDULED,
        ]);

        app()->instance('current_organization', $this->org);
    }

    private function agenda(): string
    {
        return $this->actingAs($this->lecteur)->get('/org/'.$this->org->slug.'/agenda')->assertOk()->getContent();
    }

    public function test_l_agenda_montre_l_avatar_de_l_organisateur_et_le_lie_a_son_profil(): void
    {
        $profil = route('organization.profile.show', ['organization' => $this->org->slug, 'user' => $this->organisateur->profileRouteKey()]);
        $html = $this->agenda();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote($profil, '#').'"\s+data-event-author-link[^>]*>\s*<span[^>]*>\s*'.preg_quote($this->organisateur->initials, '#').'\s*</span>\s*<span>'.preg_quote(e(__('events.by', ['name' => $this->organisateur->publicDisplayName()])), '#').'</span>#',
            $html,
            'L\'organisateur doit apparaitre avec son avatar, en lien vers son profil.',
        );

        // Le lien ne mene pas a une impasse.
        $this->actingAs($this->lecteur)->get($profil)->assertOk();
    }

    public function test_un_organisateur_banni_garde_un_avatar_neutre_sans_lien(): void
    {
        $this->organisateur->forceFill(['banned_at' => now()])->save();

        $html = $this->agenda();

        $this->assertStringNotContainsString('data-event-author-link', $html);
        $this->assertStringContainsString('data-event-author', $html);
        $this->assertStringContainsString(e(__('events.by', ['name' => __('profile.deactivated_user')])), $html);
    }
}

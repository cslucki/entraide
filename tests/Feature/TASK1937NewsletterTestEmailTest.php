<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * TASK-1937 (demande Cyril, 07/12) — « Test sur un email donné » : la newsletter de l'apercu part
 * tout de suite aux adresses saisies, objet « [TEST] … », sans creer d'envoi.
 */
class TASK1937NewsletterTestEmailTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'OFSH test']);
        $this->admin = User::factory()->create(['is_admin' => true, 'organization_id' => $this->org->id]);
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Sidonie']);
        app()->forgetInstance('current_organization');
    }

    private function formulaire(array $en_plus = []): array
    {
        return $en_plus + ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3, 'newcomer_count' => 6, 'newcomer_since' => '14'];
    }

    /** @return Collection<int, Email> */
    private function envoyes(): Collection
    {
        return collect(app('mailer')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage());
    }

    public function test_le_test_part_aux_adresses_saisies_sans_creer_d_envoi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.test'), $this->formulaire(['test_emails' => 'Un@exemple.test, deux@exemple.test ,un@exemple.test']))
            ->assertRedirect()->assertSessionHas('success');

        $envoyes = $this->envoyes();
        $this->assertCount(2, $envoyes);
        $this->assertSame(['un@exemple.test', 'deux@exemple.test'], $envoyes->map(fn (Email $m) => $m->getTo()[0]->getAddress())->all());
        $this->assertStringStartsWith('[TEST] ', $envoyes->first()->getSubject());
        $this->assertStringContainsString('Sidonie', (string) $envoyes->first()->getHtmlBody());
        $this->assertSame(0, BulkEmailSend::count());
    }

    public function test_l_adresse_d_un_membre_prend_son_prenom(): void
    {
        User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Hortense', 'email' => 'hortense@exemple.test']);

        $this->actingAs($this->admin)->post(route('admin.newsletter.test'), $this->formulaire(['test_emails' => 'hortense@exemple.test']));

        $this->assertStringContainsString('Hortense', (string) $this->envoyes()->first()->getHtmlBody());
    }

    public function test_une_adresse_invalide_n_envoie_rien(): void
    {
        $this->actingAs($this->admin)->post(route('admin.newsletter.test'), $this->formulaire(['test_emails' => 'bon@exemple.test, pas-une-adresse']))
            ->assertSessionHasErrors();

        $this->assertCount(0, $this->envoyes());
    }

    public function test_un_membre_ordinaire_ne_peut_pas_envoyer_de_test(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $this->actingAs($membre)->post(route('admin.newsletter.test'), $this->formulaire(['test_emails' => 'x@exemple.test']))->assertForbidden();

        $this->assertCount(0, $this->envoyes());
    }
}

<?php

namespace Tests\Feature;

use App\Models\BulkEmailSend;
use App\Models\Organization;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1923 C4 — l'ecran /admin/newsletter : nombre de nouveaux arrivants
 * et periode, date de debut dans l'apercu, rappel dans l'historique.
 */
class TASK1923EcranNewsletterArrivantsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true, 'name' => 'Org ecran']);
        $this->admin = User::factory()->create(['organization_id' => $this->org->id, 'is_admin' => true]);
        $this->admin->forceFill(['created_at' => now()->subDays(60)])->save();
    }

    public function test_l_ecran_propose_le_nombre_et_la_periode_avec_leurs_valeurs_par_defaut(): void
    {
        $page = $this->actingAs($this->admin)->get(route('admin.newsletter'))->assertOk();

        $page->assertSee('data-admin-newsletter-newcomer-count', false)
            ->assertSee('name="newcomer_count"', false)
            ->assertSee('arrivants: 6', false)
            ->assertSee("periode: 'last_newsletter'", false)
            ->assertSee('{nouveaux_arrivants;6;Ils viennent de nous rejoindre}', false);

        foreach (BulkEmailSend::NEWCOMER_SINCES as $valeur) {
            $page->assertSee('name="newcomer_since" value="'.$valeur.'"', false);
        }
        $page->assertSee('Depuis la dernière newsletter')->assertSee('30 derniers jours');

        // Demande Cyril (01/12) : l'apercu descend jusqu'au bas du formulaire.
        $page->assertSee('style="height: max(70vh, 1100px)" data-admin-newsletter-preview-frame', false);

        // Demande Cyril (01/12) : un bouton mene au modele, dans la langue de l'apercu.
        $modele = fn (string $langue) => SystemEmailTemplate::query()->whereNull('organization_id')
            ->where('slug', 'weekly_help_digest')->where('locale', $langue)->firstOrFail();
        $page->assertSee('data-admin-newsletter-edit-template', false)
            ->assertSee('href="'.route('admin.system-email-templates.edit', $modele('fr')).'"', false)
            // L'adresse anglaise passe par `@js` : barres echappees, entre apostrophes.
            ->assertSee(str_replace('/', '\\/', route('admin.system-email-templates.edit', $modele('en'))), false)
            ->assertSee('Modifier le texte');
    }

    public function test_l_apercu_donne_la_date_de_debut_et_l_historique_rappelle_les_arrivants(): void
    {
        $nouveau = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Nora', 'name' => 'Petit']);
        $nouveau->forceFill(['created_at' => now()->subDays(2)])->save();
        $formulaire = ['scope' => 'selection', 'organization_ids' => [$this->org->id], 'subject' => '', 'demand_count' => 3, 'offer_count' => 3];

        $apercu = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $formulaire + ['newcomer_count' => 6, 'newcomer_since' => '14', 'locale' => 'fr'])->assertOk()->json();
        $this->assertSame(now('Europe/Paris')->subDays(14)->format('d/m/Y'), $apercu['newcomers_since']);
        $this->assertStringContainsString('Nora P.', $apercu['html']);

        $sans = $this->actingAs($this->admin)->postJson(route('admin.newsletter.preview'), $formulaire + ['newcomer_count' => 0, 'locale' => 'fr'])->assertOk()->json();
        $this->assertNull($sans['newcomers_since']);
        $this->assertStringNotContainsString('Ils viennent de nous rejoindre', $sans['html']);

        $this->actingAs($this->admin)->post(route('admin.newsletter.store'), $formulaire + ['newcomer_count' => 6, 'newcomer_since' => '14'])->assertRedirect();
        $send = BulkEmailSend::query()->where('content_source', BulkEmailSend::CONTENT_SOURCE_NEWSLETTER)->firstOrFail();

        $this->actingAs($this->admin)->get(route('admin.newsletter'))
            ->assertSee('6 nouveaux arrivants, sur 14 jours');
        $this->actingAs($this->admin)->get(route('admin.newsletter.show', $send))
            ->assertSee('6 nouveaux arrivants, sur 14 jours');

        $send->forceFill(['newcomer_count' => 1, 'newcomer_since' => 'last_newsletter'])->save();
        $this->assertSame('1 nouvel arrivant, depuis la dernière newsletter', $send->arrivantsLisibles());
        $send->forceFill(['newcomer_count' => 0])->save();
        $this->assertSame('aucun nouvel arrivant', $send->arrivantsLisibles());
    }
}

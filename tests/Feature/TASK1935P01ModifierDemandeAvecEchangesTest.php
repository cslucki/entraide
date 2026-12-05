<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Message;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * TASK-1935 P1 (demande Cyril, 05/12) — l'aidé peut MODIFIER sa demande même si des échanges
 * sont en cours, et s'il la modifie, les aidants en sont informés par un message dans leur fil
 * (« Cyril a modifié sa demande »).
 */
class TASK1935P01ModifierDemandeAvecEchangesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $aide;

    private Category $categorie;

    private ServiceRequest $demande;

    private const DESCRIPTION = 'Une description suffisamment longue pour passer la règle de validation du formulaire de demande, sans rien dire de plus.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1935p1', 'is_active' => true, 'is_public' => true]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();
        Storage::fake('public');

        $this->aide = $this->membre('Cyril', 'Slucki');
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $this->demande = ServiceRequest::factory()->create([
            'user_id' => $this->aide->id, 'organization_id' => $this->org->id, 'category_id' => $this->categorie->id,
            'status' => 'open', 'title' => 'Témoignages pour la newsletter', 'description' => self::DESCRIPTION,
            'delivery_mode' => 'remote', 'budget_min' => 30, 'budget_max' => 60, 'deadline' => null, 'skill_id' => null,
        ]);
    }

    private function membre(string $prenom, string $nom): User
    {
        return User::factory()->create([
            'organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom,
            'email_verified_at' => now(), 'approved_at' => now(),
        ]);
    }

    private function echange(string $statut): Transaction
    {
        return Transaction::factory()->create([
            'organization_id' => $this->org->id, 'buyer_id' => $this->aide->id, 'seller_id' => $this->membre('Aidant', ucfirst($statut))->id,
            'request_id' => $this->demande->id, 'service_id' => null, 'status' => $statut, 'points_proposed' => 30,
        ]);
    }

    /** @return array<string, mixed> le formulaire tel qu'il est : rien de changé. */
    private function formulaire(array $changements = []): array
    {
        return array_merge([
            'title' => $this->demande->title,
            'description' => self::DESCRIPTION,
            'category_id' => $this->categorie->id,
            'delivery_mode' => 'remote',
            'budget_min' => 30,
            'budget_max' => 60,
        ], $changements);
    }

    private function messagesDeModification(Transaction $echange): int
    {
        return Message::where('transaction_id', $echange->id)->where('type', 'system')
            ->get()->filter(fn (Message $m) => ($m->metadata['system_key'] ?? null) === 'demande_modifiee')->count();
    }

    private function modifier(array $payload): void
    {
        $this->actingAs($this->aide)
            ->put(route('organization.requests.update', [$this->org->slug, $this->demande]), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    public function test_l_aide_garde_modifier_et_peut_ouvrir_le_formulaire_avec_des_echanges_en_cours(): void
    {
        $this->echange('accepted');
        $this->echange('refused');

        $page = $this->actingAs($this->aide)
            ->get(route('organization.requests.show', [$this->org->slug, $this->demande]))->assertOk()->getContent();
        $this->assertStringContainsString(route('organization.requests.edit', [$this->org->slug, $this->demande]), $page);

        $this->actingAs($this->aide)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertOk();

        // Le détail du tableau de bord l'offre aussi, répondants ou non.
        $detail = $this->actingAs($this->aide)
            ->get(route('organization.dashboard.requests.detail', ['organization' => $this->org->slug, 'serviceRequest' => $this->demande]))
            ->assertOk()->getContent();
        $this->assertStringContainsString(route('organization.requests.edit', [$this->org->slug, $this->demande]), $detail);
    }

    public function test_une_modification_previent_les_aidants_des_echanges_vivants_et_eux_seuls(): void
    {
        $accepte = $this->echange('accepted');
        $enAttente = $this->echange('pending');
        $refuse = $this->echange('refused');
        $termine = $this->echange('completed');

        $this->modifier($this->formulaire(['description' => self::DESCRIPTION.' Et une précision ajoutée après coup.']));

        $this->assertStringContainsString('précision ajoutée', $this->demande->fresh()->description);
        $this->assertSame(1, $this->messagesDeModification($accepte));
        $this->assertSame(1, $this->messagesDeModification($enAttente));
        $this->assertSame(0, $this->messagesDeModification($refuse), 'un échange refusé n\'est pas réveillé');
        $this->assertSame(0, $this->messagesDeModification($termine), 'un échange terminé non plus');

        $message = Message::where('transaction_id', $accepte->id)->where('type', 'system')->latest('created_at')->first();
        $this->assertNull($message->sender_id, 'message système');
        $this->assertSame(__('messages.systeme.demande_modifiee', ['prenom' => 'Cyril']), $message->body);
        $this->assertStringContainsString('Cyril a modifié sa demande', $message->body);
    }

    public function test_un_formulaire_renvoye_tel_quel_ne_previent_personne(): void
    {
        $accepte = $this->echange('accepted');

        $this->modifier($this->formulaire());

        $this->assertSame(0, $this->messagesDeModification($accepte));
    }

    public function test_ajouter_une_piece_jointe_compte_comme_une_modification(): void
    {
        $accepte = $this->echange('accepted');

        $this->modifier($this->formulaire(['attachments' => [UploadedFile::fake()->image('photo.jpg')]]));

        $this->assertSame(1, $this->demande->attachments()->count());
        $this->assertSame(1, $this->messagesDeModification($accepte));
    }

    public function test_la_modification_reste_reservee_a_l_auteur(): void
    {
        $this->echange('accepted');
        $autre = $this->membre('Autre', 'Membre');

        $this->actingAs($autre)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertForbidden();
        $this->actingAs($autre)->put(route('organization.requests.update', [$this->org->slug, $this->demande]), $this->formulaire(['title' => 'Un titre piraté par un autre']))
            ->assertForbidden();
        $this->assertSame('Témoignages pour la newsletter', $this->demande->fresh()->title);
    }

    public function test_une_demande_pourvue_ne_se_modifie_pas_elle_se_relance(): void
    {
        $this->echange('completed');
        $this->demande->update(['status' => 'closed']);

        // « Mes demandes » ne propose plus « Modifier » à côté de « Pourvue »…
        $liste = $this->actingAs($this->aide)
            ->get(route('organization.dashboard.requests', ['organization' => $this->org->slug]))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('organization.requests.edit', [$this->org->slug, $this->demande]), $liste);

        // … et l'adresse du formulaire répond par un refus, comme l'enregistrement.
        $this->actingAs($this->aide)->get(route('organization.requests.edit', [$this->org->slug, $this->demande]))->assertForbidden();
        $this->actingAs($this->aide)->put(route('organization.requests.update', [$this->org->slug, $this->demande]), $this->formulaire(['title' => 'Un titre changé après clôture']))
            ->assertForbidden();
        $this->assertSame('Témoignages pour la newsletter', $this->demande->fresh()->title);
    }
}

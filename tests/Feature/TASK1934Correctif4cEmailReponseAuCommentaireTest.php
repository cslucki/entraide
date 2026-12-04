<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Services\Entraide\EntraideCommentMailer;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1934 correctif 4.c (demande Cyril, 04/12) — une reponse a un commentaire
 * previent la personne dont le commentaire recoit la reponse, avec le gabarit
 * global `blog_comment_by_user` (FR et EN). L'auteur de l'annonce garde le
 * message « commentaire sur ton entraide » pour les commentaires des autres.
 */
class TASK1934Correctif4cEmailReponseAuCommentaireTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    private User $aidant;

    private User $tiers;

    private ServiceRequest $demande;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['slug' => 'org-1934-c4c', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->auteur = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Alice', 'name' => 'Martin']);
        $this->aidant = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Bruno', 'name' => 'Durand']);
        $this->tiers = User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Chloé', 'name' => 'Petit']);
        $this->demande = ServiceRequest::factory()->forUser($this->auteur)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id, 'status' => 'open',
        ]);
    }

    private function commentaire(User $auteur, string $texte, ?string $parentId = null): EntraideComment
    {
        return EntraideComment::create([
            'organization_id' => $this->org->id, 'commentable_type' => $this->demande->getMorphClass(), 'commentable_id' => $this->demande->getKey(),
            'user_id' => $auteur->id, 'parent_id' => $parentId, 'content' => $texte, 'is_approved' => true,
        ]);
    }

    private function repondre(User $qui, EntraideComment $racine, string $texte): void
    {
        Livewire::actingAs($qui)->test(EntraideComments::class, ['annonce' => $this->demande])
            ->call('startReply', $racine->id)->set('reponse', $texte)->call('addReply')->assertHasNoErrors();
    }

    private function destinataires(): array
    {
        return MemberNotification::query()->pluck('recipient_id')->map(fn ($id) => (string) $id)->sort()->values()->all();
    }

    public function test_le_gabarit_global_existe_en_francais_et_en_anglais_et_porte_la_bonne_phrase(): void
    {
        foreach (['fr', 'en'] as $locale) {
            $gabarit = SystemEmailTemplate::query()->where('slug', 'blog_comment_by_user')->where('locale', $locale)->whereNull('organization_id')->first();
            $this->assertNotNull($gabarit, "gabarit {$locale} absent");
            $this->assertTrue((bool) $gabarit->enabled);
            $this->assertStringContainsString('{{ comment_excerpt }}', (string) $gabarit->content_html);
        }
    }

    public function test_l_auteur_de_la_demande_qui_repond_a_l_aidant_previent_l_aidant(): void
    {
        $racine = $this->commentaire($this->aidant, 'Je peux aider.');

        $this->repondre($this->auteur, $racine, 'Merci, quand es-tu libre ?');

        $this->assertSame([(string) $this->aidant->id], $this->destinataires(), 'Seul l’aidant est prévenu.');
        $this->assertDatabaseHas('email_logs', ['to_email' => $this->aidant->email, 'status' => 'sent']);
    }

    public function test_l_email_de_reponse_emploie_le_gabarit_blog_comment_by_user(): void
    {
        $racine = $this->commentaire($this->aidant, 'Je peux aider.');
        $reponse = $this->commentaire($this->auteur, 'Merci, quand es-tu libre ?', $racine->id);
        $mailer = app(EntraideCommentMailer::class);

        $this->assertTrue($mailer->estUneReponseAuDestinataire($reponse, $this->aidant));
        $this->assertFalse($mailer->estUneReponseAuDestinataire($reponse, $this->tiers));
        $this->assertFalse($mailer->estUneReponseAuDestinataire($racine, $this->aidant));

        $rendu = $mailer->compose($reponse, $this->aidant, $this->auteur, 'https://exemple.test/c', 'fr');
        $this->assertStringContainsString('a répondu à ton commentaire', $rendu['subject']);
        $this->assertStringContainsString('Alice M.', $rendu['subject']);
        $this->assertStringContainsString('Bonjour Bruno', $rendu['body']);
        $this->assertStringContainsString('Merci, quand es-tu libre ?', $rendu['body']);

        $en = $mailer->compose($reponse, $this->aidant, $this->auteur, 'https://exemple.test/c', 'en');
        $this->assertStringContainsString('replied to your comment', $en['subject']);

        // Le commentaire sur SON annonce garde l'ancien gabarit.
        $commentaire = $mailer->compose($racine, $this->auteur, $this->aidant, 'https://exemple.test/c', 'fr');
        $this->assertStringContainsString('a commenté ta', $commentaire['subject']);
    }

    public function test_un_tiers_qui_repond_previent_l_aidant_e_t_l_auteur_de_la_demande(): void
    {
        $racine = $this->commentaire($this->aidant, 'Je peux aider.');

        $this->repondre($this->tiers, $racine, 'Moi aussi, je suis dispo.');

        $attendus = collect([$this->aidant->id, $this->auteur->id])->map(fn ($id) => (string) $id)->sort()->values()->all();
        $this->assertSame($attendus, $this->destinataires());
    }

    public function test_si_l_auteur_de_la_demande_est_aussi_l_auteur_du_commentaire_un_seul_message(): void
    {
        $racine = $this->commentaire($this->auteur, 'Précision de ma part.');

        $this->repondre($this->aidant, $racine, 'Merci pour la précision.');

        $this->assertSame([(string) $this->auteur->id], $this->destinataires());
        $this->assertSame(1, MemberNotification::count(), 'Pas de doublon pour la même personne.');
    }

    public function test_on_ne_se_previent_pas_soi_meme_en_se_repondant(): void
    {
        $racine = $this->commentaire($this->aidant, 'Je peux aider.');

        $this->repondre($this->aidant, $racine, 'J’ajoute un détail.');

        // L'auteur de la demande est prevenu (commentaire sur son annonce), pas l'aidant.
        $this->assertSame([(string) $this->auteur->id], $this->destinataires());
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\EntraideComments;
use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\Service;
use App\Models\User;
use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use App\Support\Notifications\NotificationCatalogue;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1942 C3 — les mentions dans les commentaires d'entraide, sur le cas de
 * Cyril : Patrick propose, Sylvie commente, Alain mentionne Sylvie et Luis.
 */
class TASK1942EntraideMentionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $patrick;

    private User $sylvie;

    private User $alain;

    private User $luis;

    private Service $proposition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SystemEmailTemplateSeeder::class);
        $this->org = Organization::factory()->create(['is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $membre = fn (string $prenom, string $nom) => User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => $prenom, 'name' => $nom]);
        $this->patrick = $membre('Patrick', 'Auteur');
        $this->sylvie = $membre('Sylvie', 'Commente');
        $this->alain = $membre('Alain', 'Mentionne');
        $this->luis = $membre('Luis', 'Lecteur');

        $this->proposition = Service::factory()->forUser($this->patrick)->create([
            'organization_id' => $this->org->id, 'category_id' => Category::factory()->create()->id,
        ]);
    }

    private function composant(User $qui)
    {
        return Livewire::actingAs($qui)->test(EntraideComments::class, ['annonce' => $this->proposition]);
    }

    private function commentaireDeSylvie(): EntraideComment
    {
        $this->composant($this->sylvie)->set('content', 'Je peux aider.')->call('addComment')->assertHasNoErrors();

        return EntraideComment::query()->where('user_id', $this->sylvie->id)->sole();
    }

    /** @return list<string> les clés reçues par une personne */
    private function recu(User $qui): array
    {
        return MemberNotification::query()->where('recipient_id', $qui->id)->pluck('notification_key')->sort()->values()->all();
    }

    public function test_alain_repond_a_sylvie_et_mentionne_sylvie_et_luis(): void
    {
        $sylvie = $this->commentaireDeSylvie();
        MemberNotification::query()->delete();

        $this->composant($this->alain)
            ->call('startReply', $sylvie->id)
            ->set('reponse', 'Bonne idée @Sylvie Commente, et @Luis Lecteur pourrait aussi aider.')
            ->call('addReply')
            ->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED], $this->recu($this->luis), 'Luis : mentionné');
        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_CREATED], $this->recu($this->sylvie), 'Sylvie : « a répondu à ton commentaire », une seule fois');
        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_CREATED], $this->recu($this->patrick), 'Patrick : « a commenté ta proposition »');
        $this->assertSame([], $this->recu($this->alain));
    }

    public function test_alain_commente_a_part_et_mentionne_sylvie_et_luis(): void
    {
        $this->commentaireDeSylvie();
        MemberNotification::query()->delete();

        $this->composant($this->alain)
            ->set('content', 'Merci @Sylvie Commente et @Luis Lecteur ! Et @Patrick Auteur bien sûr.')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED], $this->recu($this->sylvie));
        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED], $this->recu($this->luis));
        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_CREATED], $this->recu($this->patrick), 'l\'auteur de l\'annonce n\'est jamais mentionné');
    }

    public function test_le_menu_ne_propose_ni_l_auteur_de_l_annonce_ni_soi(): void
    {
        $menu = $this->composant($this->alain)->viewData('menuMentions');

        $noms = collect(app(AnnuaireDesMentions::class)->chercher(ContexteDeMention::depuisJeton($menu['source']['contexte']))['personnes'])->pluck('nom')->all();
        $this->assertContains('Sylvie Commente', $noms);
        $this->assertContains('Luis Lecteur', $noms);
        $this->assertNotContains('Patrick Auteur', $noms);
        $this->assertNotContains('Alain Mentionne', $noms);
    }

    public function test_plus_de_dix_mentions_sont_refusees_sans_rien_publier(): void
    {
        $noms = collect(range(1, 11))
            ->map(fn (int $i) => User::factory()->complete()->create(['organization_id' => $this->org->id, 'first_name' => 'Membre', 'name' => 'Numero'.chr(64 + $i)]))
            ->map(fn (User $u) => '@'.$u->publicDisplayName())
            ->implode(' ');

        $this->composant($this->alain)->set('content', $noms)->call('addComment')->assertHasErrors('content');

        $this->assertSame(0, EntraideComment::query()->count());
        $this->assertSame(0, MemberNotification::query()->count());
    }

    public function test_une_modification_previent_seulement_les_nouveaux_mentionnes(): void
    {
        $this->composant($this->alain)->set('content', 'Merci @Luis Lecteur')->call('addComment')->assertHasNoErrors();
        $commentaire = EntraideComment::query()->where('user_id', $this->alain->id)->sole();

        $this->composant($this->alain)
            ->call('startEdit', $commentaire->id)
            ->set('modifierTexte', 'Merci @Luis Lecteur et @Sylvie Commente')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED], $this->recu($this->luis), 'Luis : une seule fois');
        $this->assertSame([NotificationCatalogue::ENTRAIDE_COMMENT_MENTION_CREATED], $this->recu($this->sylvie), 'Sylvie : ajoutée en modification');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Comments\CommentMentions;
use App\Support\Mentions\AnnuaireDesMentions;
use App\Support\Mentions\ContexteDeMention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1942 C1 — le service commun des mentions de commentaire (articles et
 * entraide) : membres de l'Organization seulement, exclus écartés, 10 au plus (C6).
 */
class TASK1942CommentMentionsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $auteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create();
        $this->auteur = $this->membre('Paul', 'Martin');
    }

    private function membre(string $prenom, string $nom, ?Organization $org = null): User
    {
        return User::factory()->create([
            'organization_id' => ($org ?? $this->org)->id,
            'first_name' => $prenom,
            'name' => $nom,
        ]);
    }

    private function service(): CommentMentions
    {
        return app(CommentMentions::class);
    }

    public function test_seuls_les_membres_actifs_de_l_organization_sont_proposes_hors_auteur_et_exclus(): void
    {
        $alice = $this->membre('Alice', 'Durand');
        $proprietaire = $this->membre('Olga', 'Article');
        $banni = $this->membre('Bruno', 'Banni');
        $banni->forceFill(['banned_at' => now()])->save();
        $ailleurs = $this->membre('Zoe', 'Ailleurs', Organization::factory()->create());

        $ids = array_column($this->service()->mentionnables($this->org, $this->auteur, [$proprietaire->id, null]), 'id');

        $this->assertContains((string) $alice->id, $ids);
        $this->assertNotContains((string) $this->auteur->id, $ids, 'l\'auteur du commentaire');
        $this->assertNotContains((string) $proprietaire->id, $ids, 'un exclu (auteur de l\'article)');
        $this->assertNotContains((string) $banni->id, $ids, 'un compte banni');
        $this->assertNotContains((string) $ailleurs->id, $ids, 'un membre d\'une autre Organization');
    }

    public function test_l_analyse_trouve_les_noms_en_mot_entier_et_ignore_les_exclus_sans_erreur(): void
    {
        $alice = $this->membre('Alice', 'Durand');
        $parent = $this->membre('Rémi', 'Parent');
        $this->membre('Alice', 'Duran');

        $analyse = $this->service()->analyser("Merci **@Alice Durand** et @Rémi Parent !\n\n@Alice Durandal", $this->org, $this->auteur, [$parent->id]);

        $this->assertNull($analyse['erreur']);
        $this->assertSame([(string) $alice->id], $analyse['personnes']);
    }

    /** TASK-1942 C6 — plafond porté à 10 (arbitrage Cyril, 09/12 : comme le Chatloop). */
    public function test_au_dela_de_dix_personnes_l_analyse_refuse(): void
    {
        $noms = collect(range(1, 11))->map(fn (int $i) => $this->membre('Membre', 'Numero'.chr(64 + $i)))->map(fn (User $u) => '@'.$u->publicDisplayName());

        $dix = $this->service()->analyser($noms->take(10)->implode(' '), $this->org, $this->auteur);
        $onze = $this->service()->analyser($noms->implode(' '), $this->org, $this->auteur);

        $this->assertNull($dix['erreur']);
        $this->assertCount(10, $dix['personnes']);
        $this->assertNotNull($onze['erreur']);
        $this->assertSame([], $onze['personnes']);
    }

    public function test_un_meme_membre_nomme_deux_fois_ne_compte_qu_une_fois(): void
    {
        $alice = $this->membre('Alice', 'Durand');

        $analyse = $this->service()->analyser('@Alice Durand puis encore @Alice Durand', $this->org, $this->auteur);

        $this->assertSame([(string) $alice->id], $analyse['personnes']);
    }

    public function test_le_menu_ne_propose_ni_tous_ni_membres(): void
    {
        $this->membre('Alice', 'Durand');

        $menu = $this->service()->configurationDuMenu($this->org, $this->auteur);

        $this->assertSame('organisation', $menu['audience']);
        $this->assertFalse($menu['admin']);
        $this->assertSame([], $menu['animees']);
        $this->assertSame(10, $menu['max']);
        $this->assertArrayNotHasKey('candidats', $menu, 'C6 — la liste vient de l\'annuaire commun, plus de la page');
        $this->assertSame(['Alice Durand'], collect(app(AnnuaireDesMentions::class)->chercher(ContexteDeMention::depuisJeton($menu['source']['contexte']))['personnes'])->pluck('nom')->all());
    }
}

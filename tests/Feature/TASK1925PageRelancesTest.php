<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Skill;
use App\Models\SystemEmailTemplate;
use App\Models\User;
use App\Support\Email\HelpDigestBlocks;
use App\Support\Email\RelancesCiblees;
use App\Support\Onboarding\MemberOnboardingSteps;
use Database\Seeders\SystemEmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TASK-1925 R1 (demande Cyril, 01/12) — « Relances », dans le rail
 * Email&Messages, sur le modele de la page Newsletter : publics,
 * destinataires et ecartes, modeles FR/EN, apercu. Pas encore d'envoi.
 */
class TASK1925PageRelancesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organization::factory()->create(['is_active' => true, 'name' => 'Org Alpha']);
        $this->orgB = Organization::factory()->create(['is_active' => true, 'name' => 'Org Beta']);
        // Avec une demande et une proposition : n'est concerne par aucune relance d'entraide.
        $this->superadmin = User::factory()->create(['organization_id' => $this->orgA->id, 'is_admin' => true, 'bio' => 'Admin', 'preferred_locale' => 'fr']);
        $this->demande($this->superadmin, $this->orgA);
        $this->proposition($this->superadmin, $this->orgA);
    }

    private function demande(User $user, Organization $org, string $titre = 'Besoin d un coup de main'): void
    {
        ServiceRequest::withoutGlobalScopes()->forceCreate(ServiceRequest::factory()->raw([
            'organization_id' => $org->id, 'user_id' => $user->id, 'title' => $titre,
        ]));
    }

    private function proposition(User $user, Organization $org, string $titre = 'Je peux aider'): Service
    {
        return Service::withoutGlobalScopes()->forceCreate(Service::factory()->raw([
            'organization_id' => $org->id, 'user_id' => $user->id, 'title' => $titre, 'status' => 'active',
        ]));
    }

    /** @return list<string> */
    private function ids(array $organisations, string $public, bool $destinataires = false): array
    {
        $relances = app(RelancesCiblees::class);
        $requete = $destinataires ? $relances->destinataires($organisations, $public) : $relances->concernes($organisations, $public);

        return $requete->pluck('users.id')->sort()->values()->all();
    }

    public function test_page_reservee_au_superadmin_et_dans_le_rail_sous_la_newsletter(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->actingAs($membre)->get(route('admin.relances'))->assertForbidden();
        $this->actingAs($membre)->postJson(route('admin.relances.preview'), ['public' => 'no_request', 'scope' => 'all', 'locale' => 'fr'])->assertForbidden();

        $page = $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('data-admin-relances-form', false)
            ->assertSee('data-email-tab="simple"', false)
            ->assertSee('data-email-tab="full"', false)
            ->assertSee('Sans demande d’aide')
            ->assertSee('Ni demande ni proposition')
            ->assertSee('Dans aucune Boucle')
            ->assertSee('Sans présentation')
            ->getContent();

        foreach (array_keys(RelancesCiblees::MODELES) as $public) {
            $this->assertStringContainsString('data-admin-relances-public="'.$public.'"', $page);
        }

        // Rail : « Relances » juste sous « Newsletter ».
        $newsletter = strpos($page, route('admin.newsletter').'"');
        $relances = strpos($page, route('admin.relances').'"');
        $envoi = strpos($page, route('admin.email-bulksending').'"');
        $this->assertNotFalse($relances);
        $this->assertTrue($newsletter < $relances && $relances < $envoi, 'Relances se place entre Newsletter et Envoi emails.');

        // Traduite : la page d'un superadmin anglophone.
        $this->superadmin->forceFill(['preferred_locale' => 'en'])->save();
        $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('Reminders')
            ->assertSee('No help request')
            ->assertSee('Neither request nor offer')
            ->assertSee('In no Loop')
            ->assertDontSee('Sans demande d’aide');
    }

    public function test_les_publics_d_entraide_suivent_done_for_dans_l_organisation_de_chaque_membre(): void
    {
        $demandeur = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->demande($demandeur, $this->orgA);
        $aidant = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->proposition($aidant, $this->orgA);
        $novice = User::factory()->create(['organization_id' => $this->orgA->id]);
        // Une demande dans UNE AUTRE organisation ne compte pas pour la sienne.
        $ailleurs = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->demande($ailleurs, $this->orgB);
        // Une proposition supprimee ne compte pas : la relation l'ignore aussi.
        $retire = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->proposition($retire, $this->orgA)->delete();
        // Membre de B avec une demande dans B : vu depuis le contexte de A, il en a bien une.
        $beta = User::factory()->create(['organization_id' => $this->orgB->id]);
        $this->demande($beta, $this->orgB);

        // Le piege : le superadmin travaille dans le contexte de SON organisation.
        app()->instance('current_organization', $this->orgA);

        $sansDemande = $this->ids([], RelancesCiblees::SANS_DEMANDE);
        $sansProposition = $this->ids([], RelancesCiblees::SANS_PROPOSITION);
        $sansEntraide = $this->ids([], RelancesCiblees::SANS_ENTRAIDE);

        $this->assertNotContains($beta->id, $sansDemande, 'Sa demande est dans SON organisation, meme hors du contexte courant.');
        $this->assertContains($ailleurs->id, $sansDemande);
        $this->assertContains($retire->id, $sansProposition);
        $this->assertEqualsCanonicalizing([$novice->id, $ailleurs->id, $retire->id], array_values(array_diff($sansEntraide, [$beta->id])));

        // La regle SQL et `doneFor()` rendent le meme verdict, membre par membre.
        $etapes = app(MemberOnboardingSteps::class);
        foreach (User::query()->whereNotNull('organization_id')->get() as $membre) {
            app()->instance('current_organization', $membre->organization);
            $fait = $etapes->doneFor($membre, $membre->organization);
            $this->assertSame(! $fait[MemberOnboardingSteps::STEP_REQUEST], in_array($membre->id, $sansDemande, true), 'demande : '.$membre->id);
            $this->assertSame(! $fait[MemberOnboardingSteps::STEP_SERVICE], in_array($membre->id, $sansProposition, true), 'proposition : '.$membre->id);
            $this->assertSame(! $fait[MemberOnboardingSteps::STEP_PRESENTATION], in_array($membre->id, $this->ids([], RelancesCiblees::SANS_PRESENTATION), true), 'presentation : '.$membre->id);
        }
    }

    public function test_le_public_boucles_ignore_la_boucle_principale_et_les_boucles_archivees(): void
    {
        $principale = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open']);
        $this->orgA->forceFill(['primary_loop_id' => $principale->id])->save();
        $ouverte = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open']);
        $archivee = Loop::factory()->create(['organization_id' => $this->orgA->id, 'status' => 'archived', 'archived_at' => now()]);

        $seulementPrincipale = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->create(['loop_id' => $principale->id, 'user_id' => $seulementPrincipale->id]);
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->create(['loop_id' => $ouverte->id, 'user_id' => $membre->id]);
        $proprietaire = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->owner()->create(['loop_id' => $ouverte->id, 'user_id' => $proprietaire->id]);
        $archive = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->create(['loop_id' => $archivee->id, 'user_id' => $archive->id]);
        $enAttente = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->create(['loop_id' => $ouverte->id, 'user_id' => $enAttente->id, 'status' => 'pending']);

        $sansBoucle = $this->ids([$this->orgA->id], RelancesCiblees::SANS_BOUCLE);
        $this->assertContains($seulementPrincipale->id, $sansBoucle, 'La Boucle principale ne compte pas.');
        $this->assertContains($archive->id, $sansBoucle, 'Une Boucle archivee ne compte pas.');
        $this->assertContains($enAttente->id, $sansBoucle, 'Une adhesion en attente ne compte pas.');
        $this->assertNotContains($membre->id, $sansBoucle);
        $this->assertNotContains($proprietaire->id, $sansBoucle, 'Le proprietaire est dans sa Boucle.');

        // B n'a aucune Boucle a proposer : ses membres sont ecartes, et comptes.
        User::factory()->create(['organization_id' => $this->orgB->id]);
        $relances = app(RelancesCiblees::class);
        $this->assertSame([], $this->ids([$this->orgB->id], RelancesCiblees::SANS_BOUCLE, destinataires: true));
        $this->assertSame(1, $relances->exclusions([$this->orgB->id], RelancesCiblees::SANS_BOUCLE)['sans_boucle_ouverte']);
        $this->assertContains($seulementPrincipale->id, $this->ids([$this->orgA->id], RelancesCiblees::SANS_BOUCLE, destinataires: true));
    }

    public function test_les_ecartes_sont_comptes_une_fois_et_ne_recoivent_rien(): void
    {
        $actif = User::factory()->create(['organization_id' => $this->orgA->id]);
        $nonVerifie = User::factory()->create(['organization_id' => $this->orgA->id, 'email_verified_at' => null]);
        $banni = User::factory()->create(['organization_id' => $this->orgA->id, 'banned_at' => now(), 'email_verified_at' => null]);
        $bloque = User::factory()->create(['organization_id' => $this->orgA->id, 'login_blocked_at' => now()]);
        $this->orgB->forceFill(['requires_account_approval' => true])->save();
        $enAttente = User::factory()->create(['organization_id' => $this->orgB->id, 'approved_at' => null]);

        $relances = app(RelancesCiblees::class);
        $destinataires = $this->ids([], RelancesCiblees::SANS_DEMANDE, destinataires: true);

        $this->assertContains($actif->id, $destinataires);
        foreach ([$nonVerifie, $banni, $bloque, $enAttente] as $ecarte) {
            $this->assertNotContains($ecarte->id, $destinataires);
        }
        $this->assertSame(
            ['bloques' => 2, 'desinscrits' => 0, 'non_verifies' => 1, 'en_attente' => 1, 'sans_boucle_ouverte' => 0],
            $relances->exclusions([], RelancesCiblees::SANS_DEMANDE),
            'Le banni non verifie compte une fois, parmi les bloques.',
        );
    }

    public function test_l_apercu_rend_la_relance_choisie_dans_la_langue_choisie_avec_ou_sans_les_demandes_en_cours(): void
    {
        $demandeur = User::factory()->create(['organization_id' => $this->orgA->id, 'first_name' => 'Yves']);
        $this->demande($demandeur, $this->orgA, 'Relecture de mon CV');
        User::factory()->count(2)->create(['organization_id' => $this->orgA->id]);
        $categorie = Category::factory()->create(['organization_id' => $this->orgA->id, 'name_b2c' => 'Trouver un emploi', 'name_b2b' => 'Emploi', 'color' => '#3b82f6']);
        Skill::query()->create(['category_id' => $categorie->id, 'organization_id' => $this->orgA->id, 'name' => 'Préparation entretien', 'slug' => 'preparation-entretien']);
        Category::factory()->create(['organization_id' => $this->orgB->id, 'name_b2c' => 'Categorie de Beta']);

        $apercu = fn (array $plus = []) => $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), $plus + [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->json();

        // Par défaut : un email simple, sans la liste des demandes en cours.
        $simple = $apercu();
        $this->assertSame('Camille, que souhaites-tu recevoir du collectif ?', $simple['subject']);
        $this->assertSame('Org Alpha', $simple['organization']);
        $this->assertStringContainsString('Préciser ce que tu souhaites recevoir du collectif', $simple['html']);
        // Tutoiement (Cyril, 01/12 : « on tutoie, pas vouvoiement »), pied de page compris.
        $this->assertStringContainsString('Tu reçois ce message parce que tu es membre de Org Alpha.', $simple['html']);
        $this->assertDoesNotMatchRegularExpression('/\\b(vous|votre|vos)\\b/iu', strip_tags($simple['simple']));
        $this->assertStringNotContainsString('Demander de l’aide', $simple['html'], 'Pas l’impression de « demander de l’aide ».');
        $this->assertStringNotContainsString('Relecture de mon CV', $simple['html']);
        $this->assertStringNotContainsString('Ce que d’autres membres souhaitent recevoir', $simple['html']);
        // Les catégories et leurs compétences, de cette organisation seulement.
        $this->assertStringContainsString('Les compétences du collectif', $simple['html']);
        $this->assertStringContainsString('Trouver un emploi', $simple['html']);
        $this->assertStringContainsString('Préparation entretien', $simple['html']);
        $this->assertStringContainsString('background: #3b82f6', $simple['html'], 'La pastille de couleur de la catégorie.');
        $this->assertStringNotContainsString('Categorie de Beta', $simple['html']);
        $this->assertStringContainsString('Ne plus recevoir de relances', $simple['simple']);
        $this->assertStringNotContainsString('{{', $simple['html'], 'Toutes les variables sont remplacees.');
        $this->assertStringNotContainsString('{categories', $simple['html']);
        // Le superadmin et Yves ont une demande : les deux autres membres n'en ont pas.
        $this->assertSame(2, $simple['recipients']);
        $this->assertSame(['bloques' => 0, 'desinscrits' => 0, 'non_verifies' => 0, 'en_attente' => 0, 'sans_boucle_ouverte' => 0], $simple['excluded']);

        $avecListe = $apercu(['show_requests' => true]);
        $this->assertStringContainsString('Ce que d’autres membres souhaitent recevoir', $avecListe['html']);
        $this->assertStringContainsString('Relecture de mon CV', $avecListe['html']);

        // Organisation en vocabulaire « b2b » : le nom de catégorie qui va avec.
        $this->orgA->forceFill(['transactions_naming' => 'b2b'])->save();
        $this->assertStringContainsString('>Emploi</p>', $apercu()['html']);

        $en = $apercu(['locale' => 'en', 'scope' => 'all']);
        $this->assertSame('Jordan, what would you like to receive from the community?', $en['subject']);
        $this->assertStringContainsString('Say what you would like to receive from the community', $en['html']);
        $this->assertStringContainsString('The community’s skills', $en['html']);

        $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => 'all', 'scope' => 'all', 'locale' => 'fr',
        ])->assertUnprocessable()->assertJsonValidationErrors('public');
    }

    public function test_la_relance_proposition_offre_l_option_des_propositions_en_cours(): void
    {
        $aidant = User::factory()->create(['organization_id' => $this->orgA->id]);
        $this->proposition($aidant, $this->orgA, 'Cours de guitare');

        $this->assertSame(['demande_aide' => true, 'proposition_aide' => false], RelancesCiblees::listesEnCours(RelancesCiblees::SANS_DEMANDE));
        $this->assertSame(['demande_aide' => false, 'proposition_aide' => true], RelancesCiblees::listesEnCours(RelancesCiblees::SANS_PROPOSITION));
        $this->assertSame(['demande_aide' => true, 'proposition_aide' => true], RelancesCiblees::listesEnCours(RelancesCiblees::SANS_ENTRAIDE));
        $this->assertSame(['demande_aide' => false, 'proposition_aide' => false], RelancesCiblees::listesEnCours(RelancesCiblees::SANS_BOUCLE));

        $apercu = fn (array $plus = []) => $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), $plus + [
            'public' => RelancesCiblees::SANS_PROPOSITION, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->json();

        $simple = $apercu();
        $this->assertSame('Camille, précise tes propositions d’intervention', $simple['subject']);
        $this->assertStringContainsString('Préciser tes propositions d’intervention', $simple['html']);
        $this->assertStringNotContainsString('Cours de guitare', $simple['html']);
        $this->assertStringContainsString('Cours de guitare', $apercu(['show_offers' => true])['html']);
        $this->assertStringNotContainsString('Cours de guitare', $apercu(['show_requests' => true])['html'], 'L’option des demandes ne montre pas les propositions.');

        $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('data-admin-relances-show-requests', false)
            ->assertSee('data-admin-relances-show-offers', false)
            ->assertSee('Montrer les propositions en cours');
    }

    public function test_la_relance_boucles_liste_toutes_les_boucles_ou_le_membre_ne_figure_pas(): void
    {
        $principale = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Boucle d accueil']);
        $this->orgA->forceFill(['primary_loop_id' => $principale->id])->save();
        $jardin = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Jardin partage', 'description' => 'On cultive **ensemble** le potager du quartier.']);
        $theme = Category::factory()->create(['organization_id' => $this->orgA->id, 'name_b2c' => 'Entraide locale']);
        $jardin->categories()->attach($theme->id);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'request', 'name' => 'Atelier velo', 'description' => null, 'tagline' => 'On repare nos velos.']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'private', 'access_mode' => 'request', 'name' => 'Cercle prive', 'description' => 'Un cercle de lecture.']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'private', 'access_mode' => 'invitation', 'name' => 'Sur invitation']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'status' => 'archived', 'archived_at' => now(), 'name' => 'Boucle archivee']);
        Loop::factory()->create(['organization_id' => $this->orgB->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Boucle de Beta']);

        $html = $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_BOUCLE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->json('html');

        $this->assertStringContainsString('Rejoins les Boucles selon tes préférences thématiques.', $html);
        $this->assertStringContainsString('Les Boucles à rejoindre', $html);
        // La totalité, privées et sur invitation comprises (le catalogue les montre aussi).
        foreach (['Jardin partage', 'Atelier velo', 'Cercle prive', 'Sur invitation'] as $presente) {
            $this->assertStringContainsString($presente, $html);
        }
        $this->assertStringContainsString('On cultive ensemble le potager du quartier.', $html, 'Le descriptif, Markdown rendu en texte.');
        $this->assertStringContainsString('On repare nos velos.', $html, 'Sans descriptif : l’accroche.');
        $this->assertStringContainsString('Un cercle de lecture.', $html);
        $this->assertStringContainsString('Entraide locale', $html, 'Les thématiques de la Boucle.');
        $this->assertStringContainsString('entrée libre', $html);
        $this->assertStringContainsString('sur demande', $html);
        $this->assertStringContainsString('sur invitation', $html);
        foreach (['Boucle d accueil', 'Boucle archivee', 'Boucle de Beta'] as $absente) {
            $this->assertStringNotContainsString($absente, $html);
        }

        // L'aperçu de « Templates système » les développe aussi.
        $this->assertTrue(HelpDigestBlocks::contient('<p>x</p>{boucles_a_rejoindre;Titre}'));
        $this->assertTrue(HelpDigestBlocks::contient('{categories}'));

        // Pour un vrai membre : sans les Boucles où il figure déjà.
        $membre = User::factory()->create(['organization_id' => $this->orgA->id]);
        LoopMember::factory()->create(['loop_id' => $jardin->id, 'user_id' => $membre->id]);
        $sien = app(HelpDigestBlocks::class)->developper('{boucles_a_rejoindre}', $this->orgA, 'fr', destinataire: $membre);
        $this->assertStringNotContainsString('Jardin partage', $sien);
        $this->assertStringContainsString('Cercle prive', $sien);

        // Une organisation sans autre Boucle que la principale : bloc vide, titre compris.
        $orgC = Organization::factory()->create(['is_active' => true]);
        $seule = Loop::factory()->create(['organization_id' => $orgC->id, 'visibility' => 'public', 'access_mode' => 'open']);
        $orgC->forceFill(['primary_loop_id' => $seule->id])->save();
        $this->assertSame('<p>avant</p>', app(HelpDigestBlocks::class)->developper('<p>avant</p>{boucles_a_rejoindre;Titre}', $orgC, 'fr'));
    }

    public function test_on_peut_exclure_des_boucles_de_la_relance_boucles(): void
    {
        $principale = Loop::factory()->create(['organization_id' => $this->orgA->id, 'name' => 'Boucle d accueil']);
        $this->orgA->forceFill(['primary_loop_id' => $principale->id])->save();
        $jardin = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Jardin partage']);
        $test = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'private', 'access_mode' => 'invitation', 'name' => 'Boucle de test']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'status' => 'archived', 'archived_at' => now(), 'name' => 'Boucle archivee']);
        $beta = Loop::factory()->create(['organization_id' => $this->orgB->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Boucle de Beta']);
        $sansBoucle = User::factory()->create(['organization_id' => $this->orgA->id]);

        // Le menu, sous « Dans aucune Boucle » : les Boucles proposables, par organisation.
        $page = $this->actingAs($this->superadmin)->get(route('admin.relances'))->assertOk()
            ->assertSee('data-admin-relances-loop-exclusions', false)
            ->assertSee('Exclure des Boucles de l’email')
            ->assertSee('data-admin-relances-exclude-loop="'.$jardin->id.'"', false)
            ->assertSee('data-admin-relances-exclude-loop="'.$test->id.'"', false)
            ->assertSee('data-admin-relances-loop-group="'.$this->orgB->id.'"', false)
            ->assertSee('sur invitation')
            ->assertDontSee('data-admin-relances-exclude-loop="'.$principale->id.'"', false)
            ->assertDontSee('Boucle archivee');
        $this->assertLessThan(strpos($page->getContent(), 'data-admin-relances-public="no_presentation"'), strpos($page->getContent(), 'data-admin-relances-loop-exclusions'), 'Le menu suit « Dans aucune Boucle ».');

        $apercu = fn (array $exclues) => $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_BOUCLE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr', 'excluded_loop_ids' => $exclues,
        ])->assertOk()->json();

        $sansExclusion = $apercu([]);
        $this->assertStringContainsString('Boucle de test', $sansExclusion['html']);
        $this->assertContains($sansBoucle->id, $this->ids([$this->orgA->id], RelancesCiblees::SANS_BOUCLE, destinataires: true));

        $exclue = $apercu([$test->id]);
        $this->assertStringNotContainsString('Boucle de test', $exclue['html']);
        $this->assertStringContainsString('Jardin partage', $exclue['html']);
        $this->assertSame($sansExclusion['recipients'], $exclue['recipients']);

        // Toutes les Boucles de A exclues : A n'est plus relancée, ses membres sont comptés à part.
        $tout = $apercu([$test->id, $jardin->id, $beta->id]);
        $this->assertSame(0, $tout['recipients']);
        $this->assertSame($sansExclusion['recipients'], $tout['excluded']['sans_boucle_ouverte']);

        $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_BOUCLE, 'scope' => 'all', 'locale' => 'fr', 'excluded_loop_ids' => ['pas-un-uuid'],
        ])->assertUnprocessable()->assertJsonValidationErrors('excluded_loop_ids.0');
    }

    public function test_les_modeles_de_la_migration_sont_ceux_du_catalogue(): void
    {
        foreach (RelancesCiblees::MODELES as $slug) {
            foreach (['fr', 'en'] as $langue) {
                $ligne = SystemEmailTemplate::query()->whereNull('organization_id')->where('slug', $slug)->where('locale', $langue)->firstOrFail();
                $catalogue = SystemEmailTemplateSeeder::rowFor($slug, $langue);

                $this->assertTrue($ligne->enabled, $slug.' '.$langue);
                $this->assertSame($catalogue['name'], $ligne->name, $slug.' '.$langue);
                $this->assertSame($catalogue['subject'], $ligne->subject, $slug.' '.$langue);
                $this->assertSame($catalogue['content_html'], $ligne->content_html, $slug.' '.$langue);
            }
        }
    }

    public function test_la_reprise_des_textes_n_ecrase_jamais_un_texte_modifie(): void
    {
        $preciser = require database_path('migrations/2026_12_01_140000_preciser_les_textes_des_relances.php');
        $tutoyer = require database_path('migrations/2026_12_01_150000_tutoyer_les_relances.php');
        $ligne = fn (string $slug, string $langue) => SystemEmailTemplate::query()->whereNull('organization_id')->where('slug', $slug)->where('locale', $langue)->firstOrFail();
        $r1 = '{{ recipient_first_name }}, un coup de main vous serait utile ?';

        $tutoyer->down();
        $this->assertSame('{{ recipient_first_name }}, que souhaitez-vous recevoir du collectif ?', $ligne('relance_demande_aide', 'fr')->subject, 'down() de C3 rend le texte de C1.');
        $this->assertSame('{{ recipient_first_name }}, présentez-vous en quelques lignes', $ligne('relance_se_presenter', 'fr')->subject);
        $preciser->down();
        $this->assertSame($r1, $ligne('relance_demande_aide', 'fr')->subject, 'down() de C1 rend le texte de R1.');

        $ligne('relance_demande_aide', 'fr')->forceFill(['content_html' => '<p>Texte de Cyril</p>'])->save();
        $preciser->up();
        $tutoyer->up();

        $this->assertSame('<p>Texte de Cyril</p>', $ligne('relance_demande_aide', 'fr')->content_html, 'Un texte modifié reste tel quel.');
        $this->assertSame($r1, $ligne('relance_demande_aide', 'fr')->subject);
        $this->assertSame(SystemEmailTemplateSeeder::rowFor('relance_demande_aide', 'en')['content_html'], $ligne('relance_demande_aide', 'en')->content_html);
        foreach (['relance_proposition_aide', 'relance_rejoindre_boucle', 'relance_se_presenter'] as $slug) {
            $this->assertSame(SystemEmailTemplateSeeder::rowFor($slug, 'fr')['subject'], $ligne($slug, 'fr')->subject, $slug);
            $this->assertSame(SystemEmailTemplateSeeder::rowFor($slug, 'fr')['content_html'], $ligne($slug, 'fr')->content_html, $slug);
        }
    }
}

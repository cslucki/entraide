<?php

namespace Tests\Feature;

use App\Models\Loop;
use App\Models\LoopMember;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\SystemEmailTemplate;
use App\Models\User;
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
            ['bloques' => 2, 'non_verifies' => 1, 'en_attente' => 1, 'sans_boucle_ouverte' => 0],
            $relances->exclusions([], RelancesCiblees::SANS_DEMANDE),
            'Le banni non verifie compte une fois, parmi les bloques.',
        );
    }

    public function test_l_apercu_rend_la_relance_choisie_dans_la_langue_choisie(): void
    {
        $aidant = User::factory()->create(['organization_id' => $this->orgA->id, 'first_name' => 'Yves']);
        $this->proposition($aidant, $this->orgA, 'Cours de guitare');
        User::factory()->create(['organization_id' => $this->orgA->id]);

        $fr = $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->json();

        $this->assertSame('Camille, un coup de main vous serait utile ?', $fr['subject']);
        $this->assertSame('Org Alpha', $fr['organization']);
        $this->assertStringContainsString('Faire ma demande d’aide', $fr['html']);
        $this->assertStringContainsString('Ils proposent déjà leur aide', $fr['html']);
        $this->assertStringContainsString('Cours de guitare', $fr['html']);
        $this->assertStringContainsString('Ne plus recevoir de relances', $fr['simple']);
        $this->assertStringNotContainsString('{{', $fr['html'], 'Toutes les variables sont remplacees.');
        // Le superadmin a une demande : l'aidant et l'autre membre n'en ont pas.
        $this->assertSame(2, $fr['recipients']);
        $this->assertSame(['bloques' => 0, 'non_verifies' => 0, 'en_attente' => 0, 'sans_boucle_ouverte' => 0], $fr['excluded']);

        $en = $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_DEMANDE, 'scope' => 'all', 'locale' => 'en',
        ])->assertOk()->json();
        $this->assertSame('Jordan, could you use a hand?', $en['subject']);
        $this->assertStringContainsString('Ask for help', $en['html']);

        $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => 'all', 'scope' => 'all', 'locale' => 'fr',
        ])->assertUnprocessable()->assertJsonValidationErrors('public');
    }

    public function test_l_apercu_boucles_montre_les_boucles_a_rejoindre_et_elles_seules(): void
    {
        $principale = Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Boucle d accueil']);
        $this->orgA->forceFill(['primary_loop_id' => $principale->id])->save();
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Jardin partage']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'request', 'name' => 'Atelier velo']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'private', 'access_mode' => 'request', 'name' => 'Cercle prive']);
        Loop::factory()->create(['organization_id' => $this->orgA->id, 'visibility' => 'public', 'access_mode' => 'invitation', 'name' => 'Sur invitation']);
        Loop::factory()->create(['organization_id' => $this->orgB->id, 'visibility' => 'public', 'access_mode' => 'open', 'name' => 'Boucle de Beta']);

        $html = $this->actingAs($this->superadmin)->postJson(route('admin.relances.preview'), [
            'public' => RelancesCiblees::SANS_BOUCLE, 'scope' => 'selection', 'organization_ids' => [$this->orgA->id], 'locale' => 'fr',
        ])->assertOk()->json('html');

        $this->assertStringContainsString('Des Boucles à rejoindre', $html);
        $this->assertStringContainsString('Jardin partage', $html);
        $this->assertStringContainsString('Entrée libre', $html);
        $this->assertStringContainsString('Atelier velo', $html);
        $this->assertStringContainsString('Sur demande', $html);
        $this->assertStringContainsString('Voir toutes les Boucles', $html);
        foreach (['Boucle d accueil', 'Cercle prive', 'Sur invitation', 'Boucle de Beta'] as $absente) {
            $this->assertStringNotContainsString($absente, $html);
        }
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
}

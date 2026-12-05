<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1935 C5 (demande Cyril, 05/12) — le tableau de bord en bento « Vedette » :
 * parcours d'accueil sur une ligne, « Mes demandes » en grande tuile, Entraide et
 * Messagerie à droite, propositions en bande. Deux consignes : des BOUTONS partout
 * (pas de liens simples), et le mode CLAIR respecté autant que le sombre.
 */
class TASK1935Correctif5DashboardVedetteTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $membre;

    private User $autre;

    private Category $categorie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create([
            'slug' => 'org-1935c5', 'is_active' => true, 'is_public' => true,
            'ai_profiles_enabled' => false, 'subscriptions_enabled' => false,
        ]);
        app()->instance('current_organization', $this->org);
        Http::preventStrayRequests();
        Http::fake();

        $this->membre = User::factory()->complete()->create(['organization_id' => $this->org->id, 'email_verified_at' => now(), 'bio' => null]);
        $this->autre = User::factory()->complete()->create(['organization_id' => $this->org->id, 'email_verified_at' => now(), 'first_name' => 'Christophe', 'name' => 'Fosset']);
        $this->categorie = Category::factory()->create(['organization_id' => $this->org->id]);
    }

    private function demande(string $statut = 'open', string $titre = 'Témoignages'): ServiceRequest
    {
        return ServiceRequest::factory()->create([
            'user_id' => $this->membre->id, 'organization_id' => $this->org->id,
            'category_id' => $this->categorie->id, 'status' => $statut, 'title' => $titre,
        ]);
    }

    private function echange(array $attributs): Transaction
    {
        return Transaction::factory()->create(array_merge([
            'organization_id' => $this->org->id, 'buyer_id' => $this->membre->id, 'seller_id' => $this->autre->id,
            'service_id' => null, 'request_id' => null, 'status' => 'pending', 'points_proposed' => 0,
        ], $attributs));
    }

    private function page(): string
    {
        return $this->actingAs($this->membre)
            ->get(route('organization.dashboard', ['organization' => $this->org->slug]))
            ->assertOk()
            ->getContent();
    }

    /** Le HTML du bento seul (de son ouverture jusqu'aux raccourcis d'administration). */
    private function bento(string $html): string
    {
        $debut = strpos($html, 'data-dashboard-bento="vedette"');
        $this->assertNotFalse($debut, 'le bento « Vedette » doit être rendu');

        return substr($html, $debut);
    }

    // ---- la forme -----------------------------------------------------------------------------

    public function test_mes_demandes_prend_la_grande_tuile_quand_la_colonne_de_droite_existe(): void
    {
        $demande = $this->demande();
        $this->echange(['request_id' => $demande->id, 'status' => 'accepted', 'points_proposed' => 20]);

        $html = $this->page();

        $this->assertMatchesRegularExpression('/<section data-dashboard-card="requests" class="[^"]*lg:col-span-7/', $html);
        $this->assertStringContainsString('data-dashboard-card="exchanges"', $html);
        // Les propositions passent en bande, sous les deux colonnes.
        $this->assertMatchesRegularExpression('/<section data-dashboard-card="services" class="[^"]*lg:col-span-12/', $html);
        $this->assertLessThan(strpos($html, 'data-dashboard-card="services"'), strpos($html, 'data-dashboard-card="exchanges"'));
    }

    public function test_sans_entraide_ni_message_mes_demandes_prend_toute_la_largeur(): void
    {
        $this->demande();

        $html = $this->page();

        $this->assertMatchesRegularExpression('/<section data-dashboard-card="requests" class="[^"]*lg:col-span-12/', $html);
        $this->assertStringNotContainsString('data-dashboard-card="exchanges"', $html);
        $this->assertStringNotContainsString('data-dashboard-card="messages"', $html);
    }

    // ---- des boutons, pas des liens simples ---------------------------------------------------------

    public function test_dans_le_bento_et_le_parcours_chaque_lien_est_un_bouton(): void
    {
        $demande = $this->demande();
        $this->demande('closed', 'Ancienne');
        Service::factory()->create(['user_id' => $this->membre->id, 'organization_id' => $this->org->id, 'category_id' => $this->categorie->id, 'status' => 'active']);
        $this->echange(['request_id' => $demande->id, 'status' => 'accepted', 'points_proposed' => 20]);
        $directe = $this->echange([]);
        Message::query()->create(['transaction_id' => $directe->id, 'sender_id' => $this->autre->id, 'organization_id' => $this->org->id, 'body' => 'Bonjour']);

        $html = $this->page();
        $zones = $this->bento($html);
        $debutParcours = strpos($html, 'data-onboarding-banner');
        $this->assertNotFalse($debutParcours);
        $zones .= substr($html, $debutParcours, strpos($html, 'data-dashboard-bento') - $debutParcours);

        preg_match_all('/<a\b[^>]*>/', $zones, $liens);
        $this->assertGreaterThan(8, count($liens[0]), 'le tableau de bord porte bien ses liens de navigation');
        foreach ($liens[0] as $lien) {
            // Les raccourcis d'administration, sous le bento, sont hors du périmètre.
            if (str_contains($lien, 'border-purple-')) {
                continue;
            }
            // TASK-1935 P25 — le titre d'une proposition est un lien vers sa fiche, à la demande de Cyril.
            if (str_contains($lien, 'data-dashboard-service-open')) {
                continue;
            }
            $this->assertStringContainsString('data-bento-btn=', $lien, 'un lien simple subsiste : '.$lien);
        }

        // Et chaque geste a son bouton (P25 : « Désactiver » remplace « Supprimer »).
        foreach (['Nouvelle demande', 'Nouvelle proposition', 'Écrire', 'Explorer les annonces', 'Ouvrir l’échange', 'Répondre', 'Relancer', 'Modifier', 'Désactiver', 'Clôturer'] as $libelle) {
            $this->assertMatchesRegularExpression('/data-bento-btn="[a-z-]+">\s*(?:<svg[^>]*>.*?<\/svg>\s*)?'.preg_quote(e($libelle), '/').'\s*<\/(?:a|button)>/s', $html, $libelle);
        }
    }

    // ---- clair ET sombre ----------------------------------------------------------------------------

    public function test_chaque_variante_de_bouton_a_ses_couleurs_claires_et_sombres(): void
    {
        foreach (['ghost', 'soft', 'ok', 'danger'] as $variante) {
            $rendu = Blade::render('<x-bento.btn variant="'.$variante.'">X</x-bento.btn>');
            preg_match('/class="([^"]*)"/', $rendu, $m);
            $classes = ' '.$m[1].' ';

            $this->assertMatchesRegularExpression('/ bg-[a-z]+-?\d* /', $classes, "{$variante} : fond clair");
            $this->assertMatchesRegularExpression('/ dark:bg-/', $classes, "{$variante} : fond sombre");
            $this->assertMatchesRegularExpression('/ text-[a-z]+-\d+ /', $classes, "{$variante} : texte clair");
            $this->assertMatchesRegularExpression('/ dark:text-/', $classes, "{$variante} : texte sombre");
            $this->assertMatchesRegularExpression('/ border-[a-z]+-\d+ /', $classes, "{$variante} : bordure claire");
            $this->assertMatchesRegularExpression('/ dark:border-/', $classes, "{$variante} : bordure sombre");
        }

        // Les boutons pleins (texte blanc sur couleur) valent pour les deux modes.
        foreach (['primary', 'ok-solid', 'danger-solid'] as $variante) {
            $rendu = Blade::render('<x-bento.btn variant="'.$variante.'">X</x-bento.btn>');
            $this->assertStringContainsString('text-white', $rendu, $variante);
        }
    }

    public function test_aucune_couleur_sombre_sans_sa_couleur_claire_dans_le_tableau_de_bord(): void
    {
        $demande = $this->demande();
        $this->demande('closed', 'Ancienne');
        Service::factory()->create(['user_id' => $this->membre->id, 'organization_id' => $this->org->id, 'category_id' => $this->categorie->id, 'status' => 'active']);
        $this->echange(['request_id' => $demande->id, 'status' => 'accepted', 'points_proposed' => 20]);

        $html = $this->page();
        $zones = substr($html, strpos($html, 'data-onboarding-banner'));

        preg_match_all('/class="([^"]*dark:[^"]*)"/', $zones, $attributs);
        $this->assertNotEmpty($attributs[1]);

        foreach ($attributs[1] as $classes) {
            $liste = preg_split('/\s+/', trim($classes));
            foreach (['bg', 'text', 'border', 'stroke', 'fill'] as $famille) {
                $sombre = array_filter($liste, fn ($c) => preg_match('/^dark:(?:hover:)?'.$famille.'-(?!opacity)/', $c) === 1 && ! str_contains($c, 'shadow'));
                if ($sombre === []) {
                    continue;
                }
                // Une couleur (pas une taille de texte ni une épaisseur de bordure) posée hors `dark:`.
                $clair = array_filter($liste, fn ($c) => preg_match('/^(?:hover:)?'.$famille.'-(?:white|black|transparent|[a-z]+-\d{2,3})(?:\/\d+)?$/', $c) === 1);
                $this->assertNotEmpty($clair, "« {$famille} » n'a qu'une valeur sombre dans : {$classes}");
            }
        }
    }

    // ---- le parcours d'accueil sur une ligne --------------------------------------------------------

    public function test_le_parcours_montre_la_prochaine_etape_et_son_bouton_et_garde_le_detail_a_un_clic(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('data-onboarding-banner', $html);
        $this->assertStringContainsString('data-onboarding-total="3"', $html);
        // La prochaine étape (la première « à faire ») et SON bouton, visibles d'emblée.
        $this->assertStringContainsString(e(__('dashboard.steps.presentation.title')), $html);
        $this->assertMatchesRegularExpression('/data-onboarding-next="presentation" class="[^"]*bg-indigo-600[^"]*" data-bento-btn="primary">'.preg_quote(e(__('dashboard.steps.presentation.cta_todo')), '/').'</', $html);
        // Le détail des trois étapes est dans la page, replié au départ.
        $this->assertStringContainsString('x-data="{ open: false }" data-onboarding-total="3"', $html);
        $this->assertMatchesRegularExpression('/<div x-show="open" x-cloak data-onboarding-steps/', $html);
        $this->assertSame(3, substr_count($html, 'data-onboarding-step="'));
        $this->assertStringContainsString(e(__('dashboard.onboarding_show_steps', ['count' => 3])), $html);
    }

    public function test_la_prochaine_etape_avance_avec_ce_qui_est_fait(): void
    {
        $this->membre->forceFill(['bio' => 'Ma présentation.'])->save();

        $html = $this->page();

        $this->assertStringContainsString('data-onboarding-next="request"', $html);
        $this->assertStringNotContainsString('data-onboarding-next="presentation"', $html);
    }

    // ---- les lignes -------------------------------------------------------------------------------

    public function test_une_demande_dit_avec_qui_son_entraide_est_en_cours(): void
    {
        $acceptee = $this->demande('open', 'Avec entraide');
        $enAttente = $this->demande('open', 'Seulement proposée');
        $this->echange(['request_id' => $acceptee->id, 'status' => 'accepted', 'points_proposed' => 20]);
        $this->echange(['request_id' => $enAttente->id, 'status' => 'pending', 'points_proposed' => 20]);

        $html = $this->page();

        $this->assertStringContainsString('data-dashboard-request-entraide="'.$acceptee->id.'"', $html);
        $this->assertStringContainsString(e(__('dashboard.exchange_with', ['name' => 'Christophe Fosset'])), $html);
        $this->assertStringNotContainsString('data-dashboard-request-entraide="'.$enAttente->id.'"', $html);
    }

    public function test_une_demande_pourvue_offre_relancer_et_une_ouverte_offre_cloturer(): void
    {
        $ouverte = $this->demande();
        $pourvue = $this->demande('closed', 'Ancienne');

        $html = $this->page();

        $this->assertStringContainsString('data-dashboard-request-close="'.$ouverte->id.'"', $html);
        $this->assertStringNotContainsString('data-dashboard-request-close="'.$pourvue->id.'"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*\?relancer='.$pourvue->id.'" data-dashboard-request-relaunch="'.$pourvue->id.'"/', $html);
        $this->assertStringNotContainsString('data-dashboard-request-relaunch="'.$ouverte->id.'"', $html);
        // Les deux s'ouvrent par un bouton.
        $this->assertSame(2, substr_count($html, 'data-dashboard-request-open="'));
    }

    public function test_la_messagerie_distingue_le_non_lu_et_offre_de_repondre(): void
    {
        $nonLue = $this->echange([]);
        Message::query()->create(['transaction_id' => $nonLue->id, 'sender_id' => $this->autre->id, 'organization_id' => $this->org->id, 'body' => 'Tu es là ?']);
        $lue = $this->echange([]);
        Message::query()->create(['transaction_id' => $lue->id, 'sender_id' => $this->membre->id, 'organization_id' => $this->org->id, 'body' => 'Merci !']);

        $html = $this->page();

        $this->assertStringContainsString('data-dashboard-unread="1"', $html);
        preg_match('/data-dashboard-conversation="'.$nonLue->id.'".*?<\/div>\s*<\/div>/s', $html, $ligneNonLue);
        preg_match('/data-dashboard-conversation="'.$lue->id.'".*?<\/div>\s*<\/div>/s', $html, $ligneLue);
        $this->assertStringContainsString('>'.e(__('dashboard.reply')).'</a>', $ligneNonLue[0] ?? '');
        $this->assertStringContainsString('>'.e(__('dashboard.open')).'</a>', $ligneLue[0] ?? '');
    }
}

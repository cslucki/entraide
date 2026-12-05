<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * TASK-1693, bugs AK puis AO — les cards du tableau de bord s'ouvrent, et
 * defilent au-dela de 4 elements.
 *
 * ## Le defaut
 *
 * Trois des quatre cards arrivaient REPLIEES : « Mes propositions d'aide »,
 * « Mes demandes d'aide » et les messages. Il fallait donc trois gestes pour
 * voir ce qu'un tableau de bord est cense montrer d'emblee.
 *
 * ## Pourquoi l'ascenseur vient AVEC
 *
 * Deplier sans borner deplacerait le defaut : quelqu'un qui porte quinze
 * propositions repousserait tout le reste du tableau de bord sous la ligne de
 * flottaison. La hauteur retenue laisse voir un 5e element coupe — c'est ce
 * qui DIT qu'il y a de la suite.
 *
 * Le seuil est passe de 3 a 4 elements (bug AO) : trois lignes faisaient une
 * card trop basse pour ce que les gens y rangent.
 */
class TASK1693DashboardCardsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $membre;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create([
            'slug' => 'org-1693ak',
            'is_active' => true,
            'is_public' => true,
        ]);

        $this->membre = User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
        ]);

        app()->instance('current_organization', $this->organization);

        Http::preventStrayRequests();
        Http::fake();
    }

    /**
     * TASK-1725 — les quatre cards ont desormais besoin d'AVOIR quelque chose.
     *
     * Depuis la demande Cyril du 29/10, une card vide ne s'affiche plus : un
     * nouvel arrivant ne voit que son On-boarding. Les tests de ce fichier
     * mesurent la FORME des cards — ouvertes, avec leur bouton « Nouveau »,
     * avec ou sans ascenseur — et non leur presence inconditionnelle. Ils
     * doivent donc poser de quoi les faire paraitre.
     *
     * Un seul echange suffit pour DEUX cards : « Entraide » et « Messagerie »
     * lisent le meme perimetre de transactions (c'est l'union posee au bug T).
     */
    private function peupleLesQuatreCards(): void
    {
        Service::factory()->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
            'status' => 'active',
        ]);

        ServiceRequest::factory()->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
            'status' => 'open',
        ]);

        $autre = User::factory()->complete()->create([
            'organization_id' => $this->organization->id,
            'email_verified_at' => now(),
        ]);

        Transaction::factory()->create([
            'organization_id' => $this->organization->id,
            'buyer_id' => $this->membre->id,
            'seller_id' => $autre->id,
            'status' => 'accepted',
        ]);
    }

    private function page(): string
    {
        return $this->actingAs($this->membre)
            ->get(route('organization.dashboard', ['organization' => $this->organization->slug]))
            ->assertOk()
            ->getContent();
    }

    /**
     * LE defaut signale : les quatre cards arrivent OUVERTES.
     *
     * TASK-1935 C5 (bento « Vedette », choisi par Cyril le 05/12) — elles ne sont
     * plus repliables du tout : dans une grille ou les hauteurs se repondent, une
     * tuile repliee laisserait un trou. « Arriver ouverte » devient donc « ne pas
     * pouvoir etre fermee » : la liste de chaque card est rendue sans condition
     * d'affichage.
     */
    public function test_every_card_arrives_open(): void
    {
        $this->peupleLesQuatreCards();

        $html = $this->page();

        foreach (['services', 'requests', 'exchanges', 'messages'] as $card) {
            $this->assertStringContainsString('data-dashboard-card="'.$card.'"', $html, "la card {$card} doit etre rendue");
        }

        $this->assertSame(4, substr_count($html, 'data-dashboard-list'), 'une liste par card');
        // AUCUNE liste n'est soumise a un etat de repli.
        $this->assertDoesNotMatchRegularExpression('/x-show="[^"]*"[^>]*data-dashboard-list/', $html);
        $this->assertStringNotContainsString('{ open: false }" data-dashboard-card', $html);
    }

    /**
     * Sous le seuil : AUCUN ascenseur, la tuile respire.
     *
     * TASK-1935 C5 — le seuil suit la forme de la tuile. « Mes propositions » est une
     * bande de trois tuiles par rangee : deux rangees (6) restent entieres.
     */
    public function test_six_services_or_fewer_get_no_scroller(): void
    {
        Service::factory()->count(6)->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->assertDoesNotMatchRegularExpression('/data-dashboard-list\s+class="[^"]*overflow-y-auto/', $this->page());
    }

    /** Au-dela du seuil, l'ascenseur apparait. */
    public function test_more_than_six_services_get_a_scroller(): void
    {
        Service::factory()->count(7)->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->assertMatchesRegularExpression('/data-dashboard-list\s+class="[^"]*max-h-\[21rem\] overflow-y-auto/', $this->page());
    }

    /**
     * L'ascenseur est posé card par card.
     *
     * Une seule card chargee ne doit pas en borner une autre : la condition
     * porte sur SA collection, pas sur un compte global.
     */
    public function test_the_scroller_is_per_card(): void
    {
        Service::factory()->count(7)->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);
        ServiceRequest::factory()->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);

        $this->assertSame(1, preg_match_all('/data-dashboard-list\s+class="[^"]*overflow-y-auto/', $this->page()),
            'une seule card est bornee : celle qui depasse son seuil');
    }

    /** « Mes demandes », la tuile vedette, en montre davantage avant de defiler (seuil : 6). */
    public function test_the_hero_requests_tile_scrolls_beyond_six(): void
    {
        ServiceRequest::factory()->count(6)->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);
        $this->assertDoesNotMatchRegularExpression('/data-dashboard-list\s+class="[^"]*overflow-y-auto/', $this->page());

        ServiceRequest::factory()->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
        ]);
        $this->assertMatchesRegularExpression('/data-dashboard-list\s+class="[^"]*max-h-\[26rem\] overflow-y-auto/', $this->page());
    }

    // ── Les boutons « Nouveau » (bugs AL et AM) ──────────────────────────────

    /**
     * TASK-1693 bug AL — « Nouveau » cesse d'etre un lien souligne.
     *
     * C'est le geste le plus utile de la card ; il portait exactement le meme
     * poids visuel que « Voir tout », en 12 px souligne.
     */
    public function test_the_new_buttons_are_real_buttons(): void
    {
        $this->peupleLesQuatreCards();

        $html = $this->page();

        foreach (['services', 'requests'] as $card) {
            $this->assertMatchesRegularExpression(
                '/data-dashboard-new="'.$card.'"\s+class="[^"]*bg-indigo-600[^"]*"/',
                $html,
                "le bouton « Nouveau » de la card {$card} doit porter un fond, pas un soulignement",
            );
        }
    }

    /**
     * TASK-1693 bug AM — les cards Echanges et Messagerie en recoivent un.
     *
     * Un echange NAIT d'une rencontre : son geste « nouveau » mene a
     * l'Explorer, il n'existe pas de formulaire de creation directe.
     */
    public function test_exchanges_and_messages_get_their_own_new_button(): void
    {
        $this->peupleLesQuatreCards();

        $html = $this->page();
        $slug = $this->organization->slug;

        $this->assertMatchesRegularExpression(
            '#href="[^"]*/org/'.$slug.'/explorer"\s+data-dashboard-new="exchanges"#',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '#href="[^"]*/org/'.$slug.'/messages"\s+data-dashboard-new="messages"#',
            $html,
        );
    }

    /**
     * Le bouton est POSE A COTE du repli, jamais dedans.
     *
     * Un lien dans un bouton est invalide en HTML : le navigateur le deplace
     * hors de son parent, et aucun test serveur ne le voit (lecon du bug AA).
     */
    public function test_the_new_button_is_never_inside_the_toggle(): void
    {
        $this->peupleLesQuatreCards();

        $html = $this->page();

        foreach (['services', 'requests', 'exchanges', 'messages'] as $card) {
            $position = strpos($html, 'data-dashboard-new="'.$card.'"');
            $this->assertNotFalse($position);

            // Le dernier `<button` AVANT le lien doit etre deja referme.
            $avant = substr($html, 0, $position);
            $this->assertGreaterThan(
                strrpos($avant, '<button'),
                strrpos($avant, '</button>'),
                "le bouton « Nouveau » de la card {$card} est imbrique dans le repli",
            );
        }
    }

    /**
     * TASK-1693 bug AM — la card s'appelle « Messagerie ».
     *
     * « Messages recents » decrivait son contenu ; depuis le bug AL elle porte
     * un bouton qui mene a TOUTE la messagerie, pas aux seuls derniers
     * echanges.
     */
    public function test_the_messages_card_is_named_messaging(): void
    {
        $html = $this->page();

        $this->assertStringContainsString(e(__('dashboard.recent_messages')), $html);
        $this->assertStringNotContainsString('Messages récents', $html);
        $this->assertStringNotContainsString('Recent messages', $html);
    }

    /** Et le contenu reste LA : deplier ne doit rien masquer. */
    public function test_the_items_are_still_rendered(): void
    {
        Service::factory()->forUser($this->membre)->create([
            'organization_id' => $this->organization->id,
            'title' => 'PROPOSITION_VISIBLE_1693AK',
        ]);

        $this->assertStringContainsString('PROPOSITION_VISIBLE_1693AK', $this->page());
    }
}

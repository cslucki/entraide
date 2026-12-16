<?php

namespace Tests\Feature;

use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Email\HabillageOrganisation;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationEmailDeliverer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

/**
 * TASK-1950 correctif 8 — « Pour ne plus recevoir cet email, va dans Réglages
 * des notifications » mène au réglage de la notification qui a déclenché
 * l'email : une ancre stable par carte sur la page des réglages, dérivée de
 * la clé du catalogue (une seule correspondance « type -> ancre »), posée par
 * l'habillage commun des emails (`emails.partials.cloture`).
 */
class TASK1950LienReglagesAncreTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['name' => 'Org 1950c8', 'slug' => 'org-1950c8', 'is_active' => true]);
    }

    public function test_chaque_cle_du_catalogue_a_une_ancre_unique_et_stable(): void
    {
        $ancres = array_map(NotificationCatalogue::ancreDeReglage(...), NotificationCatalogue::keys());

        $this->assertSame(count($ancres), count(array_unique($ancres)), 'deux cartes auraient la même ancre');
        foreach ($ancres as $ancre) {
            $this->assertMatchesRegularExpression('/^reglage-[a-z0-9-]+$/', (string) $ancre);
        }
        $this->assertSame('reglage-loop-mention-created', NotificationCatalogue::ancreDeReglage('loop.mention.created'));
        $this->assertNull(NotificationCatalogue::ancreDeReglage('cle.inconnue'));
        $this->assertNull(NotificationCatalogue::ancreDeReglage(null));
    }

    public function test_le_pied_d_une_notification_mene_au_reglage_de_sa_cle(): void
    {
        $page = route('organization.notifications.preferences.edit', ['organization' => $this->org]);

        foreach (['loop.mention.created', 'feed.post_mention.created', 'blog.comment.created', 'loop.help_request.created'] as $cle) {
            $body = $this->corpsHabille($cle);

            $this->assertStringContainsString(
                'href="'.$page.'#'.NotificationCatalogue::ancreDeReglage($cle).'"',
                $body,
                $cle,
            );
        }
    }

    public function test_sans_cle_connue_le_lien_reste_celui_de_la_page(): void
    {
        $page = route('organization.notifications.preferences.edit', ['organization' => $this->org]);

        $this->assertSame($page, HabillageOrganisation::pour($this->org, 'loop_mention_created', 'fr')['reglagesUrl']);
        $this->assertSame($page, HabillageOrganisation::ancrer($page, 'cle.inconnue'));
        $this->assertSame($page.'#deja', HabillageOrganisation::ancrer($page.'#deja', 'loop.mention.created'));
        $this->assertStringContainsString('href="'.$page.'"', $this->corpsHabille('cle.inconnue'));
    }

    public function test_un_email_qu_on_ne_peut_pas_couper_n_a_toujours_pas_de_lien(): void
    {
        $this->assertNull(HabillageOrganisation::pour($this->org, 'password_reset', 'fr', null, 'loop.mention.created')['reglagesUrl']);
    }

    public function test_le_message_prive_mene_a_son_reglage(): void
    {
        $url = HabillageOrganisation::pour(
            $this->org,
            'private_message_received',
            'fr',
            cleDeNotification: NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED,
        )['reglagesUrl'];

        $this->assertStringEndsWith('#reglage-conversation-private-received', (string) $url);
    }

    public function test_la_page_porte_une_ancre_par_carte_et_le_script_qui_la_deplie(): void
    {
        $membre = User::factory()->create(['organization_id' => $this->org->id]);

        $html = $this->actingAs($membre)
            ->get(route('organization.notifications.preferences.edit', ['organization' => $this->org]))
            ->assertOk()
            ->getContent();

        preg_match_all('/data-preference-key="([^"]+)"\s+id="([^"]+)"/', $html, $cartes, PREG_SET_ORDER);
        $this->assertNotEmpty($cartes);
        foreach ($cartes as [, $cle, $id]) {
            $this->assertSame(NotificationCatalogue::ancreDeReglage($cle), $id, $cle);
        }
        $this->assertSame(substr_count($html, 'data-preference-key="'), count($cartes), 'une carte sans ancre');
        $this->assertStringContainsString('<script data-preferences-anchor>', $html);
        $this->assertStringContainsString('details[data-preference-card]', $html);
    }

    /** Le corps tel que le livreur le remet au transport (habillage compris). */
    private function corpsHabille(string $cle): string
    {
        $notification = (new MemberNotification)->forceFill([
            'organization_id' => $this->org->id,
            'notification_key' => $cle,
        ]);

        $habiller = new ReflectionMethod(NotificationEmailDeliverer::class, 'habiller');

        return $habiller->invoke(
            app(NotificationEmailDeliverer::class),
            ['subject' => 'Sujet', 'body' => '<p>Corps</p>', 'body_for_log' => '<p>Corps</p>'],
            $notification,
            'fr',
        )['body'];
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EntraideComment;
use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationPushText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * TASK-1920 — les Push facon WhatsApp.
 *
 * Arbitrage de Cyril (28/11), qui remplace le CDC notifications §6.4 :
 * le PRENOM de l'acteur et le NOM de la Boucle (meme privee) apparaissent ;
 * sans acteur, le texte generique d'avant revient en entier.
 *
 * TASK-1931 C3 — decision D1 (30/11) : l'APERCU du contenu apparait aussi
 * (debut du message, titre, question, nom de fichier). Le prenom reste seul,
 * jamais le nom de famille.
 */
class TASK1920PushFaconWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $patrick;

    private User $destinataire;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('fr');
        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->patrick = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Patrick', 'name' => 'Nomdefamille']);
        $this->destinataire = User::factory()->create(['organization_id' => $this->org->id]);
        $this->boucle = Loop::factory()->create([
            'organization_id' => $this->org->id,
            'name' => 'Jardin partagé',
            'visibility' => 'private',
            'created_by' => $this->patrick->id,
        ]);
    }

    private function notification(string $cle, ?string $objetId, ?User $acteur, ?string $evenement = null): MemberNotification
    {
        return MemberNotification::create([
            'organization_id' => $this->org->id,
            'recipient_id' => $this->destinataire->id,
            'notification_key' => $cle,
            'event_id' => $evenement ?? (string) Str::uuid(),
            'object_type' => NotificationCatalogue::objectTypeFor($cle),
            'object_id' => $objetId,
            'actor_id' => $acteur?->id,
        ]);
    }

    /** @return array{title: string, body: string} */
    private function texte(MemberNotification $notification): array
    {
        return app(NotificationPushText::class)->pour($notification);
    }

    private function message(array $metadata = [], string $corps = 'Extrait tres confidentiel'): LoopMessage
    {
        return LoopMessage::factory()->create([
            'loop_id' => $this->boucle->id,
            'sender_id' => $this->patrick->id,
            'organization_id' => $this->org->id,
            'body' => $corps,
            'metadata' => $metadata,
        ]);
    }

    public function test_une_action_de_boucle_privee_dit_qui_ou_et_quoi(): void
    {
        $sondage = $this->message(['event' => 'created', 'question' => 'Quel jour ?']);
        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->patrick, $sondage->id));

        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'Lance un sondage : Quel jour ?'], $texte);
        $this->assertStringNotContainsString('Nomdefamille', implode(' ', $texte), 'Le prenom seul, jamais le nom de famille.');
    }

    public function test_une_mention_reprend_le_debut_du_message(): void
    {
        $simple = $this->texte($this->notification(NotificationCatalogue::LOOP_MENTION_CREATED, $this->message()->id, $this->patrick));
        $collective = $this->texte($this->notification(NotificationCatalogue::LOOP_MENTION_CREATED, $this->message(['mention_all' => true])->id, $this->patrick));

        $this->assertSame(['title' => 'Patrick · Jardin partagé', 'body' => 'Extrait tres confidentiel'], $simple);
        $this->assertSame('À tous : Extrait tres confidentiel', $collective['body']);
    }

    public function test_un_depot_donne_le_nombre_de_fichiers_et_le_premier_nom(): void
    {
        $trois = $this->message(['event' => 'uploaded', 'files' => ['bilan-secret.pdf'], 'count' => 3]);
        $un = $this->message(['event' => 'uploaded', 'files' => ['bilan-secret.pdf'], 'count' => 1]);

        $texteTrois = $this->texte($this->notification(NotificationCatalogue::LOOP_DOSSIER_FILE_UPLOADED, $this->boucle->id, $this->patrick, $trois->id));
        // Lu : le second depot n'est pas regroupe avec le premier (TASK-1931 C3 bis).
        MemberNotification::query()->update(['read_at' => now()]);
        $texteUn = $this->texte($this->notification(NotificationCatalogue::LOOP_DOSSIER_FILE_UPLOADED, $this->boucle->id, $this->patrick, $un->id));

        $this->assertSame('A déposé 3 fichiers : bilan-secret.pdf', $texteTrois['body']);
        $this->assertSame('A déposé un fichier : bilan-secret.pdf', $texteUn['body']);
    }

    public function test_sans_acteur_ou_avec_un_compte_desactive_le_texte_generique_revient(): void
    {
        $sansActeur = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, null));

        $this->assertSame(__('notifications.push_title.loop_poll_created'), $sansActeur['title']);
        $this->assertSame('Jardin partagé', $sansActeur['body'], 'Le repli nomme la Boucle, meme privee (regle 2).');

        MemberNotification::query()->update(['read_at' => now()]);
        $this->patrick->forceFill(['banned_at' => now()])->save();
        $desactive = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $this->boucle->id, $this->patrick));

        $this->assertSame($sansActeur, $desactive);
        $this->assertStringNotContainsString('Patrick', implode(' ', $desactive));
    }

    public function test_une_boucle_d_une_autre_organization_n_est_jamais_nommee(): void
    {
        $etrangere = Loop::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Boucle etrangere']);

        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_POLL_CREATED, $etrangere->id, $this->patrick));

        $this->assertSame(__('notifications.push_title.loop_poll_created'), $texte['title']);
        $this->assertStringNotContainsString('etrangere', implode(' ', $texte));
    }

    public function test_un_message_prive_dit_qui_et_le_debut_du_message(): void
    {
        $echange = Transaction::factory()->create(['organization_id' => $this->org->id, 'buyer_id' => $this->patrick->id, 'seller_id' => $this->destinataire->id]);
        \App\Models\Message::query()->create(['transaction_id' => $echange->id, 'sender_id' => $this->patrick->id, 'organization_id' => $this->org->id, 'body' => 'Je passe demain vers 18 h']);

        $texte = $this->texte($this->notification(NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED, $echange->id, $this->patrick));

        $this->assertSame(['title' => 'Patrick', 'body' => 'Je passe demain vers 18 h'], $texte);
    }

    public function test_repondre_a_une_demande_ou_a_une_proposition_ne_se_dit_pas_pareil(): void
    {
        $categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $demande = ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->destinataire->id, 'category_id' => $categorie->id, 'title' => 'Aide pour mon divorce']);
        $proposition = Service::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->destinataire->id, 'title' => 'Cours de piano']);

        $surDemande = Transaction::factory()->create(['organization_id' => $this->org->id, 'request_id' => $demande->id, 'buyer_id' => $this->destinataire->id, 'seller_id' => $this->patrick->id]);
        $surProposition = Transaction::factory()->create(['organization_id' => $this->org->id, 'service_id' => $proposition->id, 'buyer_id' => $this->patrick->id, 'seller_id' => $this->destinataire->id]);

        $texteDemande = $this->texte($this->notification(NotificationCatalogue::TRANSACTION_PROPOSAL_CREATED, $surDemande->id, $this->patrick));
        $texteProposition = $this->texte($this->notification(NotificationCatalogue::TRANSACTION_PROPOSAL_CREATED, $surProposition->id, $this->patrick));

        $this->assertSame('Patrick peut t’aider', $texteDemande['title']);
        $this->assertSame('Patrick répond à ta proposition d’aide', $texteProposition['title']);
        $this->assertStringNotContainsString('divorce', implode(' ', $texteDemande), 'Jamais le titre de l annonce.');
        $this->assertStringNotContainsString('piano', implode(' ', $texteProposition));
    }

    public function test_un_commentaire_d_entraide_dit_demande_ou_proposition_jamais_l_extrait(): void
    {
        $categorie = Category::factory()->create(['organization_id' => $this->org->id]);
        $demande = ServiceRequest::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->destinataire->id, 'category_id' => $categorie->id]);
        $commentaire = EntraideComment::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id,
            'commentable_type' => $demande->getMorphClass(),
            'commentable_id' => $demande->id,
            'user_id' => $this->patrick->id,
            'content' => 'Commentaire tres prive',
        ]);

        $texte = $this->texte($this->notification(NotificationCatalogue::ENTRAIDE_COMMENT_CREATED, $commentaire->id, $this->patrick));

        $this->assertSame(['title' => 'Patrick a commenté ta demande d’aide', 'body' => 'Commentaire tres prive'], $texte);
    }

    public function test_un_ajout_a_une_boucle_nomme_qui_et_la_boucle(): void
    {
        $texte = $this->texte($this->notification(NotificationCatalogue::LOOP_MEMBER_ADDED, $this->boucle->id, $this->patrick));

        $this->assertSame(['title' => 'Patrick t’a ajouté à « Jardin partagé »', 'body' => 'Tu peux maintenant y participer.'], $texte);
    }

    public function test_chaque_cle_poussee_a_son_texte_nomme_sans_contenu_dans_les_deux_locales(): void
    {
        $variantes = [
            'loop_mention_all_created', 'transaction_proposal_created_service',
            'entraide_comment_created_request', 'entraide_comment_created_service',
        ];

        foreach (NotificationCatalogue::keys() as $cle) {
            if (! NotificationCatalogue::allowsChannel($cle, NotificationCatalogue::CHANNEL_WEB_PUSH)) {
                continue;
            }

            $variante = str_replace('.', '_', $cle);
            $variantes[] = $cle === NotificationCatalogue::ENTRAIDE_COMMENT_CREATED ? $variante.'_request' : $variante;
        }

        foreach (array_unique($variantes) as $variante) {
            foreach (['fr', 'en'] as $locale) {
                $chemin = 'notifications.push_named.'.$variante;
                $this->assertTrue(Lang::has($chemin.'.title', $locale) && Lang::has($chemin.'.body', $locale), "[{$locale}] {$variante} sans texte nomme.");

                foreach ((array) Lang::get($chemin, [], $locale) as $partie => $modele) {
                    preg_match_all('/:([a-z_]+)/', (string) $modele, $variables);

                    $this->assertSame([], array_values(array_diff($variables[1], NotificationPushText::VARIABLES_PERMISES)),
                        "[{$locale}] {$variante}.{$partie} porte une variable de CONTENU.");
                }
            }
        }
    }
}

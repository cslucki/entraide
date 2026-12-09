<?php

namespace Tests\Feature;

use App\Models\MemberNotification;
use App\Models\Organization;
use App\Models\User;
use App\Support\Notifications\NotificationCatalogue;
use App\Support\Notifications\NotificationWebPushDeliverer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use ReflectionMethod;
use Tests\TestCase;

/**
 * TASK-1931 C4 — l'avatar de l'auteur dans un Push (Android).
 *
 * La charge porte un CHEMIN signe ; la route rend un PNG carre de 192 px (la
 * photo, ou les initiales) ; le Service Worker ne retient que ce chemin-la.
 */
class TASK1931AvatarPushTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $patrick;

    private User $destinataire;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['is_active' => true]);
        $this->patrick = User::factory()->create(['organization_id' => $this->org->id, 'first_name' => 'Patrick', 'avatar' => null]);
        $this->destinataire = User::factory()->create(['organization_id' => $this->org->id]);
    }

    private function charge(?User $acteur): array
    {
        $notification = MemberNotification::create([
            'organization_id' => $this->org->id,
            'recipient_id' => $this->destinataire->id,
            'notification_key' => NotificationCatalogue::CONVERSATION_PRIVATE_RECEIVED,
            'event_id' => (string) \Illuminate\Support\Str::uuid(),
            'object_type' => NotificationCatalogue::OBJECT_TRANSACTION,
            'object_id' => (string) \Illuminate\Support\Str::uuid(),
            'actor_id' => $acteur?->id,
        ]);
        $methode = new ReflectionMethod(NotificationWebPushDeliverer::class, 'chargeUtile');

        return json_decode((string) $methode->invoke(app(NotificationWebPushDeliverer::class), $notification, '/org/x/messages'), true);
    }

    /** @return array{0: int, 1: int, 2: string} */
    private function dimensions(string $png): array
    {
        $taille = getimagesizefromstring($png);

        return [$taille[0], $taille[1], $taille['mime']];
    }

    public function test_la_charge_porte_un_chemin_signe_vers_l_avatar_de_l_auteur(): void
    {
        $icone = $this->charge($this->patrick)['icon'];

        $this->assertStringStartsWith('/push/avatar/'.$this->patrick->id.'?', $icone, 'un chemin, jamais une URL absolue');
        $this->assertStringContainsString('signature=', $icone);
    }

    public function test_sans_auteur_ou_avec_un_compte_desactive_la_charge_n_a_pas_d_icone(): void
    {
        $this->assertNull($this->charge(null)['icon']);

        $this->patrick->forceFill(['banned_at' => now()])->save();
        $this->assertNull($this->charge($this->patrick)['icon']);
    }

    public function test_la_route_rend_les_initiales_en_png_carre_sans_photo(): void
    {
        $reponse = $this->get($this->charge($this->patrick)['icon'])->assertOk();

        $this->assertSame('image/png', $reponse->headers->get('Content-Type'));
        $this->assertSame([192, 192, 'image/png'], $this->dimensions($reponse->getContent()));
    }

    public function test_la_route_rend_la_photo_redimensionnee_en_carre(): void
    {
        Storage::fake('public');
        $this->patrick->forceFill(['avatar' => UploadedFile::fake()->image('moi.jpg', 640, 400)->store('avatars', 'public')])->save();

        $reponse = $this->get($this->charge($this->patrick)['icon'])->assertOk();

        $this->assertSame([192, 192, 'image/png'], $this->dimensions($reponse->getContent()));
    }

    public function test_une_adresse_non_signee_ou_modifiee_est_refusee(): void
    {
        $this->get('/push/avatar/'.$this->patrick->id)->assertForbidden();

        $icone = $this->charge($this->patrick)['icon'];
        $this->get(str_replace($this->patrick->id, (string) $this->destinataire->id, $icone))->assertForbidden();
    }

    public function test_un_compte_desactive_ou_inconnu_rend_l_icone_de_l_application(): void
    {
        $icone = $this->charge($this->patrick)['icon'];
        $this->patrick->forceFill(['banned_at' => now()])->save();

        $this->assertSame(file_get_contents(public_path('brand/icon-192.png')), $this->get($icone)->assertOk()->getContent());

        $inconnu = URL::temporarySignedRoute('push.avatar', now()->addHour(), ['membre' => (string) \Illuminate\Support\Str::uuid()], absolute: false);
        $this->assertSame(file_get_contents(public_path('brand/icon-192.png')), $this->get($inconnu)->assertOk()->getContent());
    }

    public function test_le_service_worker_ne_retient_que_l_avatar_de_son_origine(): void
    {
        $sw = (string) file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("avatar.origin === self.location.origin && avatar.pathname.indexOf('/push/avatar/') === 0", $sw);
        $this->assertStringContainsString("let icone = '/brand/icon-192.png';", $sw);
        // TASK-1945 — v9 au moins : une version suivante du cache ne doit pas faire rougir ce test.
        $this->assertMatchesRegularExpression('/const CACHE_NAME = \'bouclepro-v(\d+)\';/', $sw);
        preg_match('/const CACHE_NAME = \'bouclepro-v(\d+)\';/', $sw, $version);
        $this->assertGreaterThanOrEqual(9, (int) $version[1], 'le Service Worker change : son cache monte de version');
    }
}

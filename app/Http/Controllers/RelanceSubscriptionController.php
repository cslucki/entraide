<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * TASK-1925 R3 (decision Cyril, 01/12 : « deux desinscriptions ») — ne plus
 * recevoir les relances ciblees (`users.reminders_unsubscribed_at`), sans
 * toucher a la newsletter.
 *
 * Meme circuit que `NewsletterSubscriptionController` : lien SIGNE, sans
 * connexion, scope a l'organisation du membre ; ouvrir le lien n'enregistre
 * rien (les antivirus de messagerie ouvrent les liens), la page demande une
 * confirmation en POST ; un clic de trop s'annule depuis la meme page. Meme
 * ecran (`newsletter.unsubscribe`), avec ses propres textes.
 */
class RelanceSubscriptionController extends Controller
{
    /** Le lien de chaque relance, et de son apercu (membre fictif : bonne forme, 404). */
    public static function urlDesinscription(User $user): string
    {
        return self::url('relances.unsubscribe', $user);
    }

    private static function url(string $nom, User $user): string
    {
        $org = $user->relationLoaded('organization')
            ? $user->organization
            : $user->organization()->withoutGlobalScopes()->first();

        return $org
            ? URL::signedRoute('organization.'.$nom, ['organization' => $org->slug, 'compte' => $user->id])
            : URL::signedRoute($nom, ['compte' => $user->id]);
    }

    public function show(Request $request): View
    {
        $compte = $this->compte($request);

        return $this->ecran($compte, $compte->reminders_unsubscribed_at !== null ? 'desinscrit' : 'question');
    }

    public function destroy(Request $request): View
    {
        $compte = $this->compte($request);

        if ($compte->reminders_unsubscribed_at === null) {
            $compte->forceFill(['reminders_unsubscribed_at' => now()])->save();
        }

        return $this->ecran($compte, 'desinscrit');
    }

    public function resubscribe(Request $request): View
    {
        $compte = $this->compte($request);
        $compte->forceFill(['reminders_unsubscribed_at' => null])->save();

        return $this->ecran($compte, 'reinscrit');
    }

    /** Case de la page des preferences (membre connecte). */
    public function update(Request $request): RedirectResponse
    {
        $recoit = $request->boolean('reminders');

        $request->user()->forceFill(['reminders_unsubscribed_at' => $recoit ? null : now()])->save();

        return back()->with('success', $recoit ? __('relances.unsubscribe.subscribed') : __('relances.unsubscribe.unsubscribed'));
    }

    private function ecran(User $compte, string $etat): View
    {
        if (in_array($compte->preferred_locale, ['fr', 'en'], true)) {
            app()->setLocale($compte->preferred_locale);
        }

        $org = $compte->organization()->withoutGlobalScopes()->first();
        $themes = bp_themes();
        $tokens = $themes['themes'][$org ? bp_organization_theme_key($org) : $themes['default']]['tokens']
            ?? $themes['themes'][$themes['default']]['tokens'];

        return view('newsletter.unsubscribe', [
            'textes' => 'relances.unsubscribe',
            'compte' => $compte,
            'etat' => $etat,
            'organisation' => $org,
            'tokens' => $tokens,
            'accueil' => $org && ! $org->is_default ? route('organization.home', ['organization' => $org->slug]) : url('/'),
            'urlConfirmer' => self::url('relances.unsubscribe.confirm', $compte->setRelation('organization', $org)),
            'urlAnnuler' => self::url('relances.unsubscribe.undo', $compte),
        ]);
    }

    private function compte(Request $request): User
    {
        // `{compte}` et non `{user}` : meme raison que la newsletter (liaison
        // explicite de `{user}` dans l'Organization courante, vide hors session).
        $compte = User::query()->withoutGlobalScopes()->findOrFail((string) $request->route('compte'));

        if ($request->route('organization') !== null) {
            abort_unless(app()->bound('current_organization')
                && $compte->organization_id === app('current_organization')->id, 404);
        }

        return $compte;
    }
}

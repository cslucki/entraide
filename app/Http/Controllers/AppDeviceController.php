<?php

namespace App\Http\Controllers;

use App\Models\AppDevice;
use App\Support\Appli\AppliDuMembre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * TASK-1950 correctif 11 — « cet appareil sert en appli » : appelé par
 * `resources/js/appli-signal.js`, au plus une fois par jour, seulement quand la
 * page tourne en appli (plein écran).
 *
 * La source vient d'abord de la SESSION, posée au lancement par
 * `HomeController` (provenance `android-app://com.bouclepro.app` ou
 * `?source=play`) ; l'indice de la page ne sert qu'à défaut.
 */
class AppDeviceController extends Controller
{
    public function store(Request $request, AppliDuMembre $appli): JsonResponse
    {
        $donnees = $request->validate([
            'device' => ['required', 'string', 'min:16', 'max:64'],
            'source' => ['nullable', 'string', 'in:play,pwa'],
            'model' => ['nullable', 'string', 'max:60'],
            'platform' => ['nullable', 'string', 'max:30'],
            'endpoint_hash' => ['nullable', 'string', 'size:64'],
        ]);

        $source = $request->session()->get(AppliDuMembre::SESSION_SOURCE)
            ?? ($donnees['source'] ?? AppDevice::SOURCE_PWA);

        $appareil = $appli->signaler(
            $request->user(),
            $donnees['device'],
            $source,
            $donnees['model'] ?? null,
            $donnees['platform'] ?? null,
            $donnees['endpoint_hash'] ?? null,
        );

        return response()->json(['source' => $appareil->source]);
    }

    /**
     * Le réglage « Recevoir aussi les emails même quand j'utilise l'appli »,
     * affiché seulement à un membre qui a déjà utilisé l'appli.
     */
    public function updatePreference(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 404);

        $user->forceFill(['emails_avec_appli' => $request->boolean('emails_avec_appli')])->save();

        return back()->with('notification_preferences_saved', __('notifications.appli_emails.saved'));
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Organization;
use App\Services\InvitationResumption;
use App\Services\Users\LoginAccountResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * TASK-1728 (A3) — le formulaire GLOBAL propose un selecteur
     * d'Organization facultatif (arbitrage MASTER D2).
     *
     * La liste ne contient que des Organizations PUBLIQUES et ACTIVES : elle
     * est donc la meme pour tout visiteur et ne dit RIEN de personne. Aucune
     * appartenance individuelle n'y apparait — c'est la condition qui rend ce
     * selecteur acceptable sur une page accessible sans etre authentifie.
     *
     * Rien n'est passe sur `/org/{slug}/login` : l'Organization y est deja
     * celle de la route, et un selecteur y serait au mieux inutile, au pire
     * une invitation a la contredire — ce que le serveur refuse de toute facon
     * (voir `LoginRequest::organizationDeLaTentative()`).
     */
    public function create(Request $request, LoginAccountResolver $comptes): View
    {
        $proposables = $comptes->organizationsProposables();
        $organization = $request->route('organization');

        if ($organization !== null) {
            $slugCourant = $organization instanceof Organization
                ? $organization->slug
                : (string) $organization;

            // TASK-1742 — aucun selecteur POSTE ici : l'Organization vient de
            // la route, et le serveur refuse qu'un champ la contredise
            // (T1728). Mais MASTER veut pouvoir changer d'Organization depuis
            // n'importe quelle page de connexion : on propose donc d'ALLER
            // vers l'autre porte, par une navigation ordinaire.
            //
            // La difference n'est pas cosmetique : une navigation change la
            // ROUTE, donc l'autorite reste exactement la ou T1728 l'a mise.
            //
            // TASK-1915 — l'Organization PAR DEFAUT (`is_default`, unique par
            // index partiel) ne figure dans aucun menu d'une porte : elle porte
            // le nom du produit, et qui arrive par la marque la choisissait au
            // lieu de la sienne. Sur sa propre porte, elle n'est pas non plus
            // rajoutee comme porte courante : la page n'est plus qu'un
            // aiguillage. `/login` garde son selecteur complet (plus bas).
            //
            // La colonne seule, sans le repli de `DefaultOrganizationResolver`
            // (la plus ancienne Organization active) : faute d'Organization
            // marquee, rien n'est masque plutot qu'une vraie Organization.
            $slugParDefaut = Organization::query()->where('is_default', true)->value('slug');

            return view('auth.login', [
                'organizationsProposables' => collect(),
                'organizationsAlternatives' => $proposables
                    ->reject(fn ($o): bool => $o->slug === $slugCourant || $o->slug === $slugParDefaut)
                    ->values(),
                'porteCouranteAuMenu' => $slugCourant !== $slugParDefaut,
            ]);
        }

        return view('auth.login', [
            'organizationsProposables' => $proposables,
            'organizationsAlternatives' => collect(),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        // An invitation (Loop or Blog) parked before login is consumed here,
        // inside the POST: accepting mutates state and must not happen on a GET
        // navigation. The recipient e-mail is re-checked against the freshly
        // authenticated user, so signing in as somebody else cannot claim the
        // token. Returns null when nothing is pending, leaving normal sign-in
        // untouched.
        if ($redirect = app(InvitationResumption::class)->resume($user)) {
            return $redirect;
        }

        return redirect()->intended($user->getLoginRedirectTarget());
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $organization = currentOrganization();

        // TASK-1945 C2 (demande Cyril, 09/12) — se deconnecter ici ne deconnecte
        // QUE cet appareil. `logout()` faisait tourner le `remember_token` du
        // compte : le telephone (PWA, appli Google Play) perdait sa connexion
        // persistante des que la personne se deconnectait sur l'ordinateur, et
        // redemandait ses identifiants a la fin de sa session de deux heures.
        // `logoutCurrentDevice()` efface la session ET le cookie de reconnexion
        // de cet appareil, sans toucher aux autres. Changer de mot de passe
        // fait toujours tourner le jeton (`NewPasswordController`) ; un compte
        // banni ou supprime est toujours deconnecte partout.
        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($organization) {
            return redirect()->route('organization.login', ['organization' => $organization->slug]);
        }

        return redirect('/');
    }
}

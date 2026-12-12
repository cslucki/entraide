{{-- TASK-1950 correctif 4 — « Se connecter sous » ce membre, depuis sa carte de l'annuaire,
     pour voir rapidement ce qu'il voit (demande de Cyril, 11/12).

     Aucune regle neuve : la route et les deux regles sont celles de la liste des membres de
     l'admin d'Organization (`/org/{slug}/admin/users`, TASK-1938 C8).
     - Qui : `OrgAdminMiddleware::autorise()` (calcule une fois par page dans
       `$peutSeConnecterSous`) — l'admin de CETTE Organization ou le SuperAdmin, jamais un
       membre ordinaire.
     - Sous qui : `OrgAdminController::refusConnexionSous()` — ni soi-meme, ni un compte
       banni ou ferme par son proprietaire, ni un administrateur (SuperAdmin ou admin de
       l'Organization), ni en cascade.
     Le bouton ne s'affiche donc que si la route l'acceptera.

     `retour` : la page de l'annuaire ou l'on etait, filtres compris ; le bandeau « Retour
     au compte admin » y ramene, et non a la liste de l'admin. --}}
@if($peutSeConnecterSous && \App\Http\Controllers\Admin\OrgAdminController::refusConnexionSous($organisationAnnuaire, $member, auth()->user()) === null)
<form method="POST" action="{{ route('organization.admin.users.login-as', [$organisationAnnuaire, $member]) }}" class="{{ $classe ?? '' }}">
    @csrf
    <input type="hidden" name="retour" value="{{ $retourAnnuaire }}">
    <button type="submit" data-member-login-as="{{ $member->id }}"
            title="{{ __('directory.login_as', ['name' => $member->fullName]) }}"
            aria-label="{{ __('directory.login_as', ['name' => $member->fullName]) }}"
            class="rounded border border-amber-300 px-2 py-1 text-xs font-medium text-amber-700 transition hover:bg-amber-50 dark:border-amber-700 dark:text-amber-300 dark:hover:bg-amber-900/30">
        {{ __('admin.login_as_action') }}
    </button>
</form>
@endif

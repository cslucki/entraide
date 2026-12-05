{{--
    TASK-1935 correctif 2 (demande Cyril, 05/12) — le bandeau « Connecté sous … »,
    en UN composant.

    Quand un SuperAdmin se connecte sous un membre (`admin.users.login-as`, session
    `admin_original_id`), ce bandeau doit se voir sur TOUTES les pages, sans exception,
    pour qu'on puisse revenir au compte admin quand on le veut. Il n'etait rendu que
    par `layouts/app` : les gabarits admin, org-admin, guest, les homepages autonomes et
    les pages d'erreur ne l'avaient pas.

    Deux entrees, UN seul rendu :
    - `layouts/app` l'inclut (page du membre) ;
    - le middleware `InjectImpersonationBanner` l'injecte apres `<body>` dans toute
      autre page HTML (il s'efface si le marqueur `data-impersonation-banner` est deja la).

    Styles EN LIGNE, volontairement : les homepages autonomes ne chargent ni Tailwind ni
    Alpine, et un bandeau qui dependrait d'eux serait invisible la ou on en a le plus
    besoin. `sticky` + `z-index` maximal : il reste en haut et passe au-dessus d'un en-tete fixe.
--}}
@if(session('admin_original_id') && auth()->check())
<div data-impersonation-banner role="status"
     style="position:sticky;top:0;z-index:2147483000;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:12px;padding:8px 16px;background:#f59e0b;color:#451a03;font:500 14px/1.4 system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;text-align:center">
    <span>Connecté sous <strong>{{ auth()->user()->full_name }}</strong> (mode admin)</span>
    <a href="{{ route('admin.back-to-admin') }}" data-impersonation-back
       style="display:inline-block;padding:4px 12px;border-radius:8px;background:#b45309;color:#fff;text-decoration:none;font-size:12px;font-weight:600;white-space:nowrap">
        Retour au compte admin
    </a>
</div>
@endif

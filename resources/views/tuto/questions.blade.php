{{-- Liens GLOBAUX, sans Organization : `/forgot-password` cherche le compte dans toutes les
     Organizations ; `/report` rattache le signalement a celle du membre connecte. --}}
<div class="questions">
    <details><summary>Google Play indique que je ne suis pas autorisé à installer l’application</summary><div class="reponse">
        <p>Google Play peut aussi afficher que l’application est introuvable. Le plus souvent, il utilise un autre compte. Ouvrez Google Play, touchez votre photo en haut à droite et choisissez le compte communiqué à Cyril.</p>
        <p>Vérifiez aussi que vous avez bien <a href="{{ config('android.beta_optin_url') }}">rejoint le programme de test</a>. Google peut mettre un certain temps à prendre en compte votre inscription : patientez un peu, puis actualisez Google Play.</p></div></details>
    <details><summary>Je ne retrouve pas mon mot de passe BouclePro</summary><div class="reponse">
        <p><a href="{{ route('password.request') }}" data-tuto-mot-de-passe>Demandez un nouveau mot de passe</a> avec l’adresse de votre compte BouclePro, pas celle de votre compte Google si elle est différente.</p></div></details>
    <details><summary>Je ne retrouve pas mon organisation</summary><div class="reponse">
        <p>Sur la <a href="{{ route('login') }}" data-tuto-connexion>page de connexion</a>, choisissez-la dans la liste des organisations. Si elle n’y figure pas, demandez son adresse à la personne qui vous a invité sur BouclePro.</p></div></details>
    <details><summary>Comment signaler un dysfonctionnement ?</summary><div class="reponse">
        <p>Connectez-vous à BouclePro, puis <a href="{{ route('bug-reports.index', ['category' => \App\Models\BugReport::GOOGLE_PLAY_APP]) }}" data-tuto-signalement>envoyez un signalement</a> : la catégorie « Application Google Play » est déjà choisie. Il reste confidentiel.</p></div></details>
    <details><summary>Combien de temps dois-je rester bêta-testeur ?</summary><div class="reponse">
        <p>Au moins 14 jours d’affilée : c’est la durée demandée par Google. Gardez l’application installée et ne quittez pas le programme avant que Cyril vous annonce la fin du test.</p></div></details>
    <p>Une autre difficulté ? Répondez simplement à l’email qui vous a invité à participer au test.</p>
</div>

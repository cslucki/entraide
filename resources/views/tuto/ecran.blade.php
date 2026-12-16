{{-- Une capture et son repere. $nom : fichier de public/img/tuto (copies floutees / anonymisees). --}}
@php
    $captures = [
        'testeur' => ['Page Google Play affichant « You are a tester »', [32, 24.2, 36, 5.9], 823, 1600],
        'installer' => ['Fiche BouclePro dans Google Play avec le bouton Installer', [2, 76.8, 96, 7], 823, 1600],
        'ouvrir' => ['Fiche BouclePro dans Google Play avec le bouton Ouvrir', [50.4, 30.4, 47.6, 7.2], 823, 1600],
        'accueil' => ['Icône BouclePro sur l’écran d’accueil du téléphone', [26, 27, 25, 15], 823, 1600],
        'partager' => ['Un article ouvert sur le téléphone, avec le bouton Partager en bas de l’écran', [58.5, 92.9, 14, 6.6], 823, 1600],
        'choisir' => ['Liste des applications proposées par Android pour partager un lien', [74.4, 82.6, 17.2, 11.8], 786, 1528],
    ];
    [$alt, $r, $l, $h] = $captures[$nom];
    $url = asset('img/tuto/'.$nom.'.webp');
@endphp
<a class="ecran" href="{{ $url }}">
    <img src="{{ $url }}" alt="{{ $alt }}. Toucher pour agrandir." width="{{ $l }}" height="{{ $h }}">
    <span class="repere" style="left:{{ $r[0] }}%;top:{{ $r[1] }}%;width:{{ $r[2] }}%;height:{{ $r[3] }}%;{{ in_array($nom, ['accueil', 'choisir']) ? 'border-radius:1.2rem' : '' }}"></span>
</a>

{{-- TASK-1939 (demande Cyril, 08/12) — lien email OFFUSQUE : l'adresse n'apparait jamais en clair
     dans le code (ni texte, ni `href`). Elle est rangee a l'envers dans `data-courriel` et le
     `mailto:` n'est compose qu'au clic. Le libelle (« Écrire au responsable »…) remplace l'adresse. --}}
@props(['adresse', 'libelle'])
<a href="#" data-courriel="{{ strrev((string) $adresse) }}"
   onclick="this.href='mailto:'+this.dataset.courriel.split('').reverse().join('');"
   {{ $attributes->merge(['class' => 'text-indigo-600 hover:underline dark:text-indigo-400']) }}>{{ $libelle }}</a>

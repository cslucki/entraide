@props(['url', 'nom', 'mime' => null, 'statique' => false])
{{-- TASK-1935 P20 (demande Cyril, 05/12) — UNE piece jointe en visualisation : un carre de 96 px,
     le meme pour une image et pour un fichier (« pas joli et pas uniforme » avant).

     - image : la vignette, recadree ; un clic l'ouvre dans l'apercu (`x-entraide.apercu-piece`) ;
     - PDF   : une feuille au bandeau rouge ; un clic l'ouvre dans l'apercu, DANS le navigateur ;
     - Excel (vert), Word (bleu), autre (ardoise) : la feuille a sa couleur ; un clic la telecharge
       (un navigateur ne sait pas les afficher).

     P22 — un clic sur une image emporte TOUTES les images du groupe (`data-pieces-groupe` : les
     fichiers d'un commentaire, ou les pieces jointes de la demande) : l'apercu les fait defiler.

     TASK-1942 S (demande Cyril, 09/12) — `statique` : la MEME tuile pendant l'envoi d'un
     commentaire (`commentaire-pieces`), sans clic ni survol : le fichier n'est pas encore publie.
     Une image que Livewire ne sait pas previsualiser (pas d'URL) prend la feuille « autre ».

     L'apercu lit `apercu` dans le `x-data` qui englobe la tuile : chaque bloc (fil de commentaires,
     pieces jointes de la demande) porte le sien, et son `x-entraide.apercu-piece`. --}}
@php
    $extension = strtolower(pathinfo((string) $nom, PATHINFO_EXTENSION));
    $genre = match (true) {
        str_starts_with((string) $mime, 'image/') || in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => 'image',
        $mime === 'application/pdf' || $extension === 'pdf' => 'pdf',
        in_array($extension, ['xls', 'xlsx', 'csv'], true) || str_contains((string) $mime, 'spreadsheet') || $mime === 'application/vnd.ms-excel' => 'excel',
        in_array($extension, ['doc', 'docx'], true) || str_contains((string) $mime, 'wordprocessing') || $mime === 'application/msword' => 'word',
        default => 'autre',
    };
    if ($genre === 'image' && blank($url)) {
        $genre = 'autre';
    }
    $teinte = [
        'pdf' => ['bandeau' => 'bg-red-600', 'fond' => 'bg-red-50 dark:bg-red-950/40', 'trait' => 'text-red-200 dark:text-red-900'],
        'excel' => ['bandeau' => 'bg-emerald-700', 'fond' => 'bg-emerald-50 dark:bg-emerald-950/40', 'trait' => 'text-emerald-200 dark:text-emerald-900'],
        'word' => ['bandeau' => 'bg-blue-700', 'fond' => 'bg-blue-50 dark:bg-blue-950/40', 'trait' => 'text-blue-200 dark:text-blue-900'],
        'autre' => ['bandeau' => 'bg-slate-600', 'fond' => 'bg-slate-50 dark:bg-slate-800/60', 'trait' => 'text-slate-200 dark:text-slate-700'],
    ][$genre] ?? null;
    $ouvreLApercu = ! $statique && in_array($genre, ['image', 'pdf'], true);
    $classeTuile = 'group relative block h-24 w-24 flex-shrink-0 overflow-hidden rounded-2xl border border-gray-200 bg-white text-left shadow-sm transition duration-200 hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white motion-reduce:transition-none motion-reduce:hover:translate-y-0 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-indigo-500/60 dark:focus-visible:ring-offset-gray-900';
    $libelle = $genre === 'image' ? __('entraide.pieces.agrandir', ['nom' => $nom])
        : ($genre === 'pdf' ? __('entraide.pieces.ouvrir', ['nom' => $nom]) : __('entraide.pieces.telecharger_nom', ['nom' => $nom]));
@endphp
@if($statique)
<span {{ $attributes->merge(['class' => 'relative block h-24 w-24 flex-shrink-0 overflow-hidden rounded-2xl border border-gray-200 bg-white text-left shadow-sm dark:border-gray-700 dark:bg-gray-800']) }}
      title="{{ $nom }}" data-piece-genre="{{ $genre }}">
@elseif($ouvreLApercu)
<button type="button" {{ $attributes->merge(['class' => $classeTuile]) }}
        x-on:click="const images = @js($genre) === 'image' ? [...($el.closest('[data-pieces-groupe]') ?? $el.parentElement).querySelectorAll('[data-piece-genre=image]')].map((t) => ({ genre: 'image', url: t.dataset.pieceUrl, nom: t.dataset.pieceNom })) : []; apercu = { genre: @js($genre), url: @js($url), nom: @js($nom), images, index: Math.max(0, images.findIndex((i) => i.url === @js($url))) }"
        title="{{ $nom }}" aria-label="{{ $libelle }}" data-piece-genre="{{ $genre }}" data-piece-url="{{ $url }}" data-piece-nom="{{ $nom }}">
@else
<a href="{{ $url }}" download="{{ $nom }}" {{ $attributes->merge(['class' => $classeTuile]) }}
   title="{{ $nom }}" aria-label="{{ $libelle }}" data-piece-genre="{{ $genre }}">
@endif
    @if($genre === 'image')
        <img src="{{ $url }}" alt="{{ $nom }}" loading="lazy" class="h-full w-full object-cover {{ $statique ? '' : 'transition' }} duration-300 group-hover:scale-[1.04] motion-reduce:transition-none motion-reduce:group-hover:scale-100">
    @else
        <span class="flex h-full w-full flex-col items-center px-2 pt-2.5 {{ $teinte['fond'] }}">
            {{-- La feuille : coin plie, trois lignes de texte, et le bandeau du type. --}}
            <span class="relative block h-11 w-9 flex-shrink-0" aria-hidden="true">
                <svg class="absolute inset-0 h-full w-full drop-shadow-sm" viewBox="0 0 36 44" fill="none">
                    <path d="M3 1.5h21.5L34.5 11.5V41a1.5 1.5 0 0 1-1.5 1.5H3A1.5 1.5 0 0 1 1.5 41V3A1.5 1.5 0 0 1 3 1.5Z" class="fill-white stroke-gray-300 dark:fill-gray-100 dark:stroke-gray-400" stroke-width="1"/>
                    <path d="M24.5 1.5V10a1.5 1.5 0 0 0 1.5 1.5h8.5" class="fill-gray-100 stroke-gray-300 dark:fill-gray-300 dark:stroke-gray-400" stroke-width="1"/>
                    <g class="{{ $teinte['trait'] }}" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M7 15h12M7 19.5h20M7 24h16"/></g>
                </svg>
                <span class="absolute -left-1.5 bottom-1.5 rounded-[4px] px-1 py-[1px] text-[9px] font-bold leading-none tracking-wide text-white shadow-sm {{ $teinte['bandeau'] }}">{{ $extension !== '' ? strtoupper($extension) : '?' }}</span>
            </span>
            <span class="mt-1.5 line-clamp-2 w-full break-all text-center text-[10px] font-medium leading-tight text-gray-700 dark:text-gray-200">{{ $nom }}</span>
        </span>
    @endif
@if($statique)
</span>
@elseif($ouvreLApercu)
</button>
@else
</a>
@endif

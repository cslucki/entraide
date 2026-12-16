{{-- TASK-1950 correctif 3 — l'e-mail et le telephone d'un membre, quand il a
     choisi de les montrer (« Confidentialité » : `show_email`, `show_phone`).

     UN seul composant pour le profil public et l'annuaire, demande de Cyril :
     la regle de confidentialite et le calcul du lien `tel:` ne s'ecrivent
     qu'ici et ne peuvent plus diverger d'un ecran a l'autre.

     - `variant="liens"` (profil public) : pictogramme et texte, en lien.
       Un numero illisible reste du texte, sans lien.
     - `variant="icones"` (annuaire) : boutons-icones de 32 px, faciles a
       toucher ; l'adresse ou le numero s'affiche au survol et se lit au
       lecteur d'ecran. Un numero illisible n'a rien a offrir : aucun bouton,
       pas meme grise. Rien de coche, rien d'affiche.

     Le lien `tel:` est au format international (`PhoneLink`), lu avec le pays
     du membre, sinon le pays par defaut de l'Organization courante, sinon la
     France. Le numero affiche reste celui que le membre a saisi.

     Ce qu'on place ENTRE les balises (l'annuaire y met site web et LinkedIn)
     suit les icones dans la meme rangee ; la rangee ne s'ecrit que si elle a
     quelque chose a montrer. --}}
@props(['user', 'variant' => 'liens'])
@php
    $enIcones = $variant === 'icones';
    $email = $user->show_email && filled($user->email) ? $user->email : null;
    $telephone = $user->show_phone && filled($user->phone) ? $user->phone : null;
    $lienTel = $telephone
        ? \App\Support\PhoneLink::href($telephone, $user->country_code, currentOrganization()?->default_country_code)
        : null;

    if ($enIcones && $lienTel === null) {
        $telephone = null;
    }

    $suite = $slot->hasActualContent();
    $classeLien = $enIcones
        ? 'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-white/90 text-gray-500 shadow-sm transition hover:border-indigo-300 hover:text-indigo-600 dark:border-gray-600 dark:bg-gray-800/90 dark:text-gray-400 dark:hover:text-indigo-400'
        : 'inline-flex items-center gap-1 text-blue-600 dark:text-blue-400 hover:underline';
    $classeIcone = $enIcones ? 'h-4 w-4 flex-shrink-0' : 'w-3.5 h-3.5 flex-shrink-0';
@endphp
@if($email || $telephone || $suite)
<div {{ $attributes }}>
    @if($email)
    <a href="mailto:{{ $email }}" data-member-contact="email" class="{{ $classeLien }}"
       @if($enIcones) title="{{ __('directory.contact_email', ['email' => $email]) }}" aria-label="{{ __('directory.contact_email', ['email' => $email]) }}" @endif>
        <svg class="{{ $classeIcone }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
        @unless($enIcones)
        {{ $email }}
        @endunless
    </a>
    @endif
    @if($telephone)
    @if($lienTel)
    <a href="{{ $lienTel }}" data-member-contact="phone" class="{{ $classeLien }}"
       @if($enIcones) title="{{ __('directory.contact_phone', ['phone' => $telephone]) }}" aria-label="{{ __('directory.contact_phone', ['phone' => $telephone]) }}" @endif>
        <svg class="{{ $classeIcone }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
        @unless($enIcones)
        {{ $telephone }}
        @endunless
    </a>
    @else
    <span class="inline-flex items-center gap-1">{{ $telephone }}</span>
    @endif
    @endif
    {{ $slot }}
</div>
@endif

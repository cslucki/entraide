{{-- TASK-1925 R4 — les textes des relances de l'Organization : le texte commun
     tant qu'elle n'a pas le sien ; « Personnaliser » en fait une copie FR/EN. --}}
<section class="mt-8 {{ $carte }}" data-org-relances-templates>
    <h2 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ __('relances.templates_title') }}</h2>
    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('relances.templates_help') }}</p>
    <ul class="mt-3 divide-y divide-gray-100 text-sm dark:divide-gray-700">
        @foreach(\App\Support\Email\RelancesCiblees::MODELES as $public => $slugModele)
            @php
                $siens = $propres->where('slug', $slugModele)->keyBy('locale');
            @endphp
            <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-org-relances-template="{{ $public }}">
                <span class="text-gray-700 dark:text-gray-200">
                    {{ __('relances.publics.'.$public) }}
                    <span class="block text-xs text-gray-500 dark:text-gray-400">
                        @if($siens->isEmpty())
                            {{ __('relances.template_common') }}
                        @else
                            {{ __('relances.template_own') }}@if($siens->contains(fn ($m) => ! $m->enabled)) — {{ __('relances.template_disabled') }}@endif
                        @endif
                    </span>
                </span>
                @if($siens->isEmpty())
                    <form method="POST" action="{{ $creations[$public] }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                                data-org-relances-template-customize="{{ $public }}">{{ __('relances.customize_template') }}</button>
                    </form>
                @else
                    <span class="flex gap-2">
                        @foreach(['fr', 'en'] as $langue)
                            @if($siens->has($langue))
                                <a href="{{ $liensModeles[$public][$langue] }}" class="rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                                   data-org-relances-template-edit="{{ $public }}-{{ $langue }}">{{ __('relances.template_edit_'.$langue) }}</a>
                            @endif
                        @endforeach
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
</section>

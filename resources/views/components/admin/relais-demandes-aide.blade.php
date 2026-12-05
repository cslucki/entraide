@props(['relais', 'organisation' => null, 'lienPage' => null, 'total' => null])
@php
    // TASK-1916 C4 — la carte « Demandes d'aide à valider ». Elle sert trois
    // surfaces : le tableau de bord et la page du SuperAdmin (`organisation`
    // nul : routes `/admin`, toutes Organizations), le tableau de bord et la
    // page de l'administrateur d'Organization, et le bloc du proprietaire dans
    // sa Boucle (`organisation` pose : routes `/org/{org}`).
    $_org = $organisation;
    $_urlValider = fn ($r) => $_org
        ? route('organization.help-relays.approve', ['organization' => $_org->slug, 'relay' => $r->id])
        : route('admin.requests-moderation.approve', ['relay' => $r->id]);
    $_urlRefuser = fn ($r) => $_org
        ? route('organization.help-relays.reject', ['organization' => $_org->slug, 'relay' => $r->id])
        : route('admin.requests-moderation.reject', ['relay' => $r->id]);
    $_urlDemande = fn ($r) => route('organization.requests.show', ['organization' => $r->organization?->slug ?? $_org?->slug, 'request' => $r->serviceRequest?->publicRouteKey() ?? $r->service_request_id]);
    $_total = $total ?? $relais->count();
@endphp
<div {{ $attributes->merge(['class' => 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-5']) }}
     data-marqueur="relais-demandes-aide">
    <div class="mb-1 flex items-center justify-between gap-3">
        <h2 class="text-sm font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ __('requests.relay_moderation.title') }}</h2>
        <div class="flex items-center gap-3">
            @if($_total > 0)
                <span class="inline-flex min-w-[1.5rem] items-center justify-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                      data-marqueur="relais-compteur">{{ $_total }}</span>
            @endif
            @if($lienPage && $_total > $relais->count())
                <a href="{{ $lienPage }}" class="text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-300">{{ __('requests.relay_moderation.see_all') }}</a>
            @endif
        </div>
    </div>
    <p class="mb-3 max-w-prose text-xs text-gray-500 dark:text-gray-400">{{ __('requests.relay_moderation.intro') }}</p>

    @if($relais->isEmpty())
        <p class="text-sm text-gray-400 dark:text-gray-500" data-marqueur="relais-vide">{{ __('requests.relay_moderation.empty') }}</p>
    @else
        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
            @foreach($relais as $r)
                <li class="flex flex-wrap items-start justify-between gap-3 py-3" data-marqueur="relais" data-relais="{{ $r->id }}">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $r->serviceRequest->title }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('requests.relay_moderation.by', ['name' => $r->requester?->publicDisplayName() ?? __('profile.deactivated_user')]) }}
                            · <span class="font-medium text-gray-700 dark:text-gray-300">{{ __('requests.relay_moderation.loop', ['loop' => $r->loop->name]) }}</span>
                            @unless($_org)
                                · {{ __('requests.relay_moderation.organization', ['name' => $r->organization?->name]) }}
                            @endunless
                            · {{ $r->created_at?->diffForHumans() }}
                        </p>
                        @if(filled($r->serviceRequest->description))
                            <p class="mt-1 line-clamp-2 text-sm text-gray-600 dark:text-gray-300">{{ $r->serviceRequest->description }}</p>
                        @endif
                        <a href="{{ $_urlDemande($r) }}" class="mt-1 inline-block text-xs font-semibold text-indigo-600 hover:underline dark:text-indigo-300">{{ __('requests.relay_moderation.read') }}</a>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        <form method="POST" action="{{ $_urlValider($r) }}">
                            @csrf
                            <button type="submit" data-marqueur="relais-valider"
                                    class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-green-700">
                                {{ __('requests.relay_moderation.approve') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ $_urlRefuser($r) }}">
                            @csrf
                            <button type="submit" data-marqueur="relais-refuser"
                                    class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-100 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700">
                                {{ __('requests.relay_moderation.reject') }}
                            </button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>

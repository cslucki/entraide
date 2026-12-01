<x-admin-layout :title="__('relances.progress_title')">
    {{-- TASK-1925 R2 — progression d'une relance, sur le modele de la newsletter :
         la page met les lots de 50 en file l'un apres l'autre, puis relit l'etat
         jusqu'a la derniere livraison. Quitter la page suspend la mise en file ;
         y revenir la reprend la ou elle en etait. --}}
    <div class="max-w-3xl space-y-6" data-admin-relances-progress
         x-data="{
            etat: @js($progression),
            arret: false,
            get traites() { return this.etat.sent + this.etat.failed + this.etat.ambiguous + this.etat.skipped; },
            get pourcent() { return this.etat.total > 0 ? Math.round(this.traites / this.etat.total * 100) : 100; },
            async appel(url, methode) {
                const r = await fetch(url, { method: methode, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                if (!r.ok) { this.arret = true; return; }
                this.etat = await r.json();
            },
            async avancer() {
                while (!this.arret && !this.etat.done) {
                    if (this.etat.pending > 0) {
                        await this.appel(@js(route('admin.relances.batch', $send)), 'POST');
                    } else {
                        await new Promise(r => setTimeout(r, 2000));
                        await this.appel(@js(route('admin.relances.progress', $send)), 'GET');
                    }
                }
            },
         }"
         x-init="avancer()">
        <a href="{{ route('admin.relances') }}" class="text-sm text-indigo-600 hover:underline dark:text-indigo-400">&larr; {{ __('relances.nav') }}</a>

        <div class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
            <p class="text-sm text-gray-600 dark:text-gray-300" data-admin-relances-progress-summary>
                {{ $send->created_at->timezone('Europe/Paris')->format('d/m/Y H:i') }}
                — <strong>{{ __('relances.publics.'.$send->member_filter) }}</strong>
                — {{ $send->organizations->isEmpty() ? __('relances.history_all_orgs') : $send->organizations->pluck('name')->join(', ') }}
                @if($send->optionRelance('show_requests')) — {{ __('relances.option_requests') }} @endif
                @if($send->optionRelance('show_offers')) — {{ __('relances.option_offers') }} @endif
                @if($exclues->isNotEmpty()) — {{ __('relances.option_excluded', ['list' => $exclues->join(', ')]) }} @endif
            </p>

            <div class="mt-4 flex items-center justify-between text-sm">
                <strong class="text-gray-900 dark:text-gray-100"><span x-text="traites"></span> / <span x-text="etat.total"></span></strong>
                <span class="text-gray-500" x-text="etat.done ? @js(__('relances.progress_done')) : (arret ? @js(__('relances.progress_stopped')) : @js(__('relances.progress_running')))" data-admin-relances-status></span>
            </div>
            <div class="mt-2 h-2.5 w-full rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" :aria-valuenow="pourcent" aria-valuemin="0" aria-valuemax="100">
                <div class="h-2.5 rounded-full bg-indigo-600 transition-all" :style="'width:' + pourcent + '%'"></div>
            </div>

            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                <div><dt class="text-xs text-gray-500">{{ __('relances.progress_sent') }}</dt><dd class="font-semibold text-emerald-600" x-text="etat.sent"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('relances.progress_queued') }}</dt><dd class="font-semibold text-gray-900 dark:text-gray-100" x-text="etat.pending + etat.queued"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('relances.progress_skipped') }}</dt><dd class="font-semibold text-gray-500" x-text="etat.skipped"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('relances.progress_failed') }}</dt><dd class="font-semibold text-red-600" x-text="etat.failed"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('relances.progress_ambiguous') }}</dt><dd class="font-semibold text-amber-600" x-text="etat.ambiguous"></dd></div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                {{ __('relances.progress_skipped_help') }}
                {{ __('relances.progress_logs') }} <a href="{{ route('admin.email-logs', ['source' => 'relance']) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('relances.progress_logs_link') }}</a>.
            </p>
        </div>
    </div>
</x-admin-layout>

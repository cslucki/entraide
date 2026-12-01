{{-- TASK-1924 L5 — progression d'une newsletter de l'Organization : la page
     met les lots de 50 en file l'un apres l'autre, puis relit l'etat jusqu'a
     la derniere livraison (meme mecanique que /admin/newsletter/{send}). --}}
@php $slug = $organization->slug; @endphp
<x-org-admin-layout :title="__('org_email.newsletter_progress_title')" :organization="$organization">
    <div class="max-w-3xl space-y-6" data-org-newsletter-progress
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
                        await this.appel(@js(route('organization.admin.newsletter.batch', ['organization' => $slug, 'send' => $send->id])), 'POST');
                    } else {
                        await new Promise(r => setTimeout(r, 2000));
                        await this.appel(@js(route('organization.admin.newsletter.progress', ['organization' => $slug, 'send' => $send->id])), 'GET');
                    }
                }
            },
         }"
         x-init="avancer()">
        <a href="{{ route('organization.admin.newsletter', ['organization' => $slug]) }}" class="text-sm text-indigo-600 hover:underline dark:text-indigo-400">{{ __('org_email.newsletter_back') }}</a>

        <div class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
            <h1 class="text-lg font-semibold text-gray-900 dark:text-gray-100">{{ __('org_email.newsletter_progress_title') }}</h1>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                {{ __('org_email.newsletter_progress_summary', [
                    'date' => $send->created_at->timezone('Europe/Paris')->format('d/m/Y H:i'),
                    'events' => (int) $send->event_count,
                    'newcomers' => (int) $send->newcomer_count,
                    'requests' => (int) $send->demand_count,
                    'offers' => (int) $send->offer_count,
                    'posts' => (int) $send->blog_count,
                ]) }}
            </p>

            <div class="mt-4 flex items-center justify-between text-sm">
                <strong class="text-gray-900 dark:text-gray-100"><span x-text="traites"></span> / <span x-text="etat.total"></span></strong>
                <span class="text-gray-500" x-text="etat.done ? @js(__('org_email.newsletter_progress_done')) : (arret ? @js(__('org_email.newsletter_progress_stopped')) : @js(__('org_email.newsletter_progress_running')))" data-org-newsletter-status></span>
            </div>
            <div class="mt-2 h-2.5 w-full rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" :aria-valuenow="pourcent" aria-valuemin="0" aria-valuemax="100">
                <div class="h-2.5 rounded-full bg-indigo-600 transition-all" :style="'width:' + pourcent + '%'"></div>
            </div>

            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                <div><dt class="text-xs text-gray-500">{{ __('org_email.newsletter_progress_sent') }}</dt><dd class="font-semibold text-emerald-600" x-text="etat.sent"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('org_email.newsletter_progress_queued') }}</dt><dd class="font-semibold text-gray-900 dark:text-gray-100" x-text="etat.pending + etat.queued"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('org_email.newsletter_progress_skipped') }}</dt><dd class="font-semibold text-gray-500" x-text="etat.skipped"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('org_email.newsletter_progress_failed') }}</dt><dd class="font-semibold text-red-600" x-text="etat.failed"></dd></div>
                <div><dt class="text-xs text-gray-500">{{ __('org_email.newsletter_progress_ambiguous') }}</dt><dd class="font-semibold text-amber-600" x-text="etat.ambiguous"></dd></div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                {{ __('org_email.newsletter_progress_help') }}
                <a href="{{ route('organization.admin.email-logs', ['organization' => $slug, 'source' => 'newsletter']) }}" class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('org_email.newsletter_progress_logs') }}</a>.
            </p>
        </div>
    </div>
</x-org-admin-layout>
